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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['message' => 'Method not allowed.']);
}

// Only authenticated users can access child profiles.
if (!isset($_SESSION['userID'])) {
    respond(401, ['message' => 'Please log in.']);
}

try {
    require_once __DIR__ . '/../database.php';

    // Read only the children belonging to the logged-in user.
    $statement = $db->prepare(
        'SELECT childID, childName, birthDate
         FROM children
         WHERE userID = :userID
         ORDER BY childName, childID'
    );

    $statement->bindValue(
        ':userID',
        (int) $_SESSION['userID'],
        PDO::PARAM_INT
    );

    $statement->execute();
    $children = $statement->fetchAll(PDO::FETCH_ASSOC);
    $statement->closeCursor();

    // Return numeric IDs consistently.
    foreach ($children as &$child) {
        $child['childID'] = (int) $child['childID'];
    }
    unset($child);

    respond(200, ['children' => $children]);
} catch (Throwable $error) {
    error_log($error->getMessage());

    respond(500, [
        'message' => 'Could not load children. Please try again.'
    ]);
}