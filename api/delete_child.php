<?php
require_once __DIR__ . '/../session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Return JSON responses to Angular.
function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Deletion requires a POST request and an authenticated session.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['message' => 'Please use the delete button.']);
}

if (!isset($_SESSION['userID'])) {
    respond(401, ['message' => 'Please log in.']);
}

$childID = filter_input(
    INPUT_POST,
    'childID',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$childID) {
    respond(400, ['message' => 'Invalid child ID.']);
}

try {
    require_once __DIR__ . '/../database.php';

    // The ownership condition prevents deleting another user's child.
    $statement = $db->prepare(
        'DELETE FROM children
         WHERE childID = :childID AND userID = :userID'
    );

    $statement->bindValue(':childID', $childID, PDO::PARAM_INT);
    $statement->bindValue(
        ':userID',
        (int) $_SESSION['userID'],
        PDO::PARAM_INT
    );

    $statement->execute();
    $deleted = $statement->rowCount();
    $statement->closeCursor();

    if ($deleted === 0) {
        respond(404, ['message' => 'Child not found.']);
    }

    respond(200, [
        'message' => 'Child deleted successfully.',
        'childID' => $childID
    ]);
} catch (Throwable $error) {
    error_log($error->getMessage());

    respond(500, [
        'message' => 'Could not delete the child. Please try again.'
    ]);
}