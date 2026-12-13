<?php
require_once __DIR__ . '/../session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed.']);
}

if (!isset($_SESSION['userID'])) {
    respond(401, ['error' => 'Please log in.']);
}

// Angular sends the form fields as JSON.
$body = json_decode(file_get_contents('php://input'));

if (!$body instanceof stdClass) {
    respond(400, ['error' => 'Request body must contain a valid JSON object.']);
}

$data = get_object_vars($body);

$childID = $data['childID'] ?? null;
$activityName = $data['activityName'] ?? '';
$activityDate = $data['activityDate'] ?? '';
$activityTime = $data['activityTime'] ?? '';
$notes = $data['notes'] ?? '';

if (
    !is_int($childID) ||
    $childID < 1 ||
    !is_string($activityName) ||
    !is_string($activityDate) ||
    !is_string($activityTime) ||
    !is_string($notes)
) {
    respond(422, ['error' => 'Please enter valid activity details.']);
}

$activityName = trim($activityName);
$notes = trim($notes);

if ($activityName === '') {
    respond(422, ['error' => 'Please enter an activity name.']);
}

// Reject invalid calendar dates.
$date = DateTimeImmutable::createFromFormat('!Y-m-d', $activityDate);

if (
    !$date ||
    $date->format('Y-m-d') !== $activityDate ||
    (int) $date->format('Y') < 1000
) {
    respond(422, ['error' => 'Please enter a valid activity date.']);
}

if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $activityTime)) {
    respond(422, ['error' => 'Please enter a valid activity time.']);
}

try {
    require_once __DIR__ . '/../database.php';

    // Verify that the selected child belongs to this user.
    $statement = $db->prepare(
        'SELECT childID, childName
         FROM children
         WHERE childID = :childID AND userID = :userID
         LIMIT 1'
    );

    $statement->bindValue(':childID', $childID, PDO::PARAM_INT);
    $statement->bindValue(
        ':userID',
        (int) $_SESSION['userID'],
        PDO::PARAM_INT
    );

    $statement->execute();
    $child = $statement->fetch(PDO::FETCH_ASSOC);
    $statement->closeCursor();

    if (!$child) {
        respond(404, ['error' => 'The selected child was not found.']);
    }

    $savedTime = $activityTime . ':00';

    $statement = $db->prepare(
        'INSERT INTO activities
            (childID, activityName, activityDate, activityTime, notes)
         VALUES
            (:childID, :activityName, :activityDate, :activityTime, :notes)'
    );

    $statement->bindValue(':childID', $childID, PDO::PARAM_INT);
    $statement->bindValue(':activityName', $activityName);
    $statement->bindValue(':activityDate', $activityDate);
    $statement->bindValue(':activityTime', $savedTime);
    $statement->bindValue(':notes', $notes);
    $statement->execute();

    $activityID = (int) $db->lastInsertId();
    $statement->closeCursor();

    respond(201, [
        'message' => 'Activity added successfully.',
        'activity' => [
            'activityID' => $activityID,
            'childID' => $childID,
            'activityName' => $activityName,
            'activityDate' => $activityDate,
            'activityTime' => $savedTime,
            'notes' => $notes,
            'childName' => $child['childName'],
        ],
    ]);
} catch (Throwable $error) {
    error_log('add_activity.php: ' . $error->getMessage());

    respond(500, [
        'error' => 'Could not save the activity. Please try again.',
    ]);
}