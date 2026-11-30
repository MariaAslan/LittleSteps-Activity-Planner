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

if (!isset($_SESSION['userID'])) {
    respond(401, ['message' => 'Please log in.']);
}

try {
    require_once __DIR__ . '/../database.php';

    // Return activities belonging to the authenticated user's children.
    $statement = $db->prepare(
        'SELECT activities.activityID,
                activities.childID,
                activities.activityName,
                activities.activityDate,
                activities.activityTime,
                activities.notes,
                children.childName
         FROM activities
         INNER JOIN children
             ON activities.childID = children.childID
         WHERE children.userID = :userID
         ORDER BY activities.activityDate,
                  activities.activityTime,
                  activities.activityID'
    );

    $statement->bindValue(
        ':userID',
        (int) $_SESSION['userID'],
        PDO::PARAM_INT
    );

    $statement->execute();
    $activities = $statement->fetchAll(PDO::FETCH_ASSOC);
    $statement->closeCursor();

    // Keep IDs numeric in the JSON response.
    foreach ($activities as &$activity) {
        $activity['activityID'] = (int) $activity['activityID'];
        $activity['childID'] = (int) $activity['childID'];
    }
    unset($activity);

    respond(200, ['activities' => $activities]);
} catch (Throwable $error) {
    error_log($error->getMessage());

    respond(500, [
        'message' => 'Could not load activities. Please try again.'
    ]);
}