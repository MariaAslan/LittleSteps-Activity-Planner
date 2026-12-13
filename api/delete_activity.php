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

// Angular sends the activity ID as JSON.
$body = json_decode(file_get_contents('php://input'));

if (!$body instanceof stdClass) {
    respond(400, ['error' => 'Request body must contain a valid JSON object.']);
}

$activityID = $body->activityID ?? null;

if (!is_int($activityID) || $activityID < 1) {
    respond(422, ['error' => 'Please provide a valid activity ID.']);
}

try {
    require_once __DIR__ . '/../database.php';

    // Delete only activities belonging to the authenticated user's children.
    $statement = $db->prepare(
        'DELETE activities
         FROM activities
         INNER JOIN children
             ON activities.childID = children.childID
         WHERE activities.activityID = :activityID
           AND children.userID = :userID'
    );

    $statement->bindValue(':activityID', $activityID, PDO::PARAM_INT);
    $statement->bindValue(
        ':userID',
        (int) $_SESSION['userID'],
        PDO::PARAM_INT
    );

    $statement->execute();
    $deleted = $statement->rowCount();
    $statement->closeCursor();

    if ($deleted === 0) {
        respond(404, ['error' => 'The activity was not found.']);
    }

    respond(200, [
        'message' => 'Activity deleted successfully.',
    ]);
} catch (Throwable $error) {
    error_log('delete_activity.php: ' . $error->getMessage());

    respond(500, [
        'error' => 'Could not delete the activity. Please try again.',
    ]);
}