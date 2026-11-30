<?php
require_once __DIR__ . '/../session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Send a JSON response to Angular.
function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Creating a child requires a POST request and a valid session.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['message' => 'Please use the add child form.']);
}

if (!isset($_SESSION['userID'])) {
    respond(401, ['message' => 'Please log in.']);
}

$childName = $_POST['childName'] ?? '';
$birthDate = $_POST['birthDate'] ?? '';

if (!is_string($childName) || !is_string($birthDate)) {
    respond(400, ['message' => 'Invalid child details.']);
}

$childName = trim($childName);
$birthDate = trim($birthDate);

if ($childName === '') {
    respond(400, ['message' => 'Please enter the child’s name.']);
}

// The birth date is optional, but must be valid when provided.
if ($birthDate !== '') {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);

    if (!$date || $date->format('Y-m-d') !== $birthDate) {
        respond(400, ['message' => 'Enter a valid birth date.']);
    }

    if ($date > new DateTimeImmutable('today')) {
        respond(400, ['message' => 'Birth date cannot be in the future.']);
    }
}

try {
    require_once __DIR__ . '/../database.php';

    // Ownership comes from the session, never from submitted form data.
    $statement = $db->prepare(
        'INSERT INTO children (userID, childName, birthDate)
         VALUES (:userID, :childName, :birthDate)'
    );

    $statement->bindValue(
        ':userID',
        (int) $_SESSION['userID'],
        PDO::PARAM_INT
    );
    $statement->bindValue(':childName', $childName);

    $statement->bindValue(
        ':birthDate',
        $birthDate === '' ? null : $birthDate,
        $birthDate === '' ? PDO::PARAM_NULL : PDO::PARAM_STR
    );

    $statement->execute();
    $childID = (int) $db->lastInsertId();
    $statement->closeCursor();

    respond(201, [
        'message' => 'Child added successfully.',
        'child' => [
            'childID' => $childID,
            'childName' => $childName,
            'birthDate' => $birthDate === '' ? null : $birthDate
        ]
    ]);
} catch (Throwable $error) {
    error_log($error->getMessage());

    respond(500, [
        'message' => 'Could not add the child. Please try again.'
    ]);
}