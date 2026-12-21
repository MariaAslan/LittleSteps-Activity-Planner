<?php

// JSON endpoint used by the Angular planner.
require_once __DIR__ . '/../session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function plannerRespond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function plannerFail(string $message, int $status = 422): void
{
    plannerRespond($status, ['error' => $message]);
}

function plannerPositiveId($value): int
{
    if (!is_int($value) || $value < 1) {
        plannerFail('Invalid record ID.');
    }

    return $value;
}

function plannerText(array $data, string $key): string
{
    $value = $data[$key] ?? '';

    if (!is_string($value)) {
        plannerFail('Invalid ' . $key . '.');
    }

    return trim($value);
}

function plannerDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date
        && $date->format('Y-m-d') === $value
        && (int) $date->format('Y') >= 1000;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    plannerFail('Method not allowed.', 405);
}

if (!isset($_SESSION['userID'])) {
    plannerFail('Please log in.', 401);
}

$userID = (int) $_SESSION['userID'];

// Bind planner write requests to the authenticated session.
if (empty($_SESSION['plannerCsrfToken'])) {
    $_SESSION['plannerCsrfToken'] = bin2hex(random_bytes(32));
}

try {
    require_once __DIR__ . '/../database.php';

    $db->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // Return all data belonging to the current user.
    if ($method === 'GET') {
        $statement = $db->prepare(
            'SELECT userID, fullName
             FROM users
             WHERE userID = ?'
        );

        $statement->execute([$userID]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            plannerFail('Please log in again.', 401);
        }

        $user['userID'] = (int) $user['userID'];

        $statement = $db->prepare(
            'SELECT childID, childName, birthDate
             FROM children
             WHERE userID = ?
             ORDER BY childName'
        );

        $statement->execute([$userID]);
        $children = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($children as &$child) {
            $child['childID'] = (int) $child['childID'];
        }

        unset($child);

        $statement = $db->prepare(
            'SELECT
                a.activityID,
                a.childID,
                a.activityName,
                a.activityDate,
                a.activityTime,
                a.notes,
                c.childName
             FROM activities a
             INNER JOIN children c
                ON a.childID = c.childID
             WHERE c.userID = ?
             ORDER BY
                a.activityDate,
                a.activityTime,
                a.activityID'
        );

        $statement->execute([$userID]);
        $activities = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($activities as &$activity) {
            $activity['activityID'] = (int) $activity['activityID'];
            $activity['childID'] = (int) $activity['childID'];
        }

        unset($activity);

        $statement = $db->prepare(
            'SELECT
                r.reminderID,
                r.activityID,
                r.reminderDateTime,
                r.isCompleted,
                a.activityName,
                c.childID,
                c.childName
             FROM reminders r
             INNER JOIN activities a
                ON r.activityID = a.activityID
             INNER JOIN children c
                ON a.childID = c.childID
             WHERE c.userID = ?
             ORDER BY
                r.isCompleted,
                r.reminderDateTime,
                r.reminderID'
        );

        $statement->execute([$userID]);
        $reminders = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($reminders as &$reminder) {
            foreach (
                ['reminderID', 'activityID', 'childID', 'isCompleted']
                as $key
            ) {
                $reminder[$key] = (int) $reminder[$key];
            }
        }

        unset($reminder);

        plannerRespond(200, [
            'user' => $user,
            'children' => $children,
            'activities' => $activities,
            'reminders' => $reminders,
            'csrfToken' => $_SESSION['plannerCsrfToken'],
        ]);
    }

    $body = json_decode(file_get_contents('php://input'));

    if (!$body instanceof stdClass) {
        plannerFail('A JSON object is required.', 400);
    }

    $data = get_object_vars($body);
    $token = $data['csrfToken'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['plannerCsrfToken'], $token)
    ) {
        plannerFail(
            'Your session changed. Refresh the dashboard and try again.',
            403
        );
    }

    $action = $data['action'] ?? '';

    if (!is_string($action)) {
        plannerFail('Invalid action.', 400);
    }

    // Update an activity after checking both the old and new child owner.
    if ($action === 'updateActivity') {
        $activityID = plannerPositiveId($data['activityID'] ?? null);
        $childID = plannerPositiveId($data['childID'] ?? null);

        $name = plannerText($data, 'activityName');
        $date = plannerText($data, 'activityDate');
        $time = plannerText($data, 'activityTime');
        $notes = plannerText($data, 'notes');

        $nameLength = preg_match_all('/./us', $name);

        if (
            $name === ''
            || $nameLength === false
            || $nameLength > 150
        ) {
            plannerFail('Activity name must contain 1–150 characters.');
        }

        if (strlen($notes) > 60000) {
            plannerFail('The notes are too long.');
        }

        if (!plannerDate($date)) {
            plannerFail('Please enter a valid date.');
        }

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)) {
            plannerFail('Please enter a valid time.');
        }

        $db->beginTransaction();

        $statement = $db->prepare(
            'SELECT a.activityID
             FROM activities a
             INNER JOIN children c
                ON a.childID = c.childID
             WHERE a.activityID = ?
               AND c.userID = ?
             FOR UPDATE'
        );

        $statement->execute([$activityID, $userID]);

        if (!$statement->fetchColumn()) {
            $db->rollBack();
            plannerFail('Activity not found.', 404);
        }

        $statement = $db->prepare(
            'SELECT childID
             FROM children
             WHERE childID = ?
               AND userID = ?
             FOR UPDATE'
        );

        $statement->execute([$childID, $userID]);

        if (!$statement->fetchColumn()) {
            $db->rollBack();
            plannerFail('Child not found.', 404);
        }

        $statement = $db->prepare(
            'UPDATE activities
             SET childID = ?,
                 activityName = ?,
                 activityDate = ?,
                 activityTime = ?,
                 notes = ?
             WHERE activityID = ?'
        );

        $statement->execute([
            $childID,
            $name,
            $date,
            $time . ':00',
            $notes,
            $activityID,
        ]);

        $db->commit();

        // Saving unchanged values is also successful.
        plannerRespond(200, [
            'message' => 'Activity updated.',
        ]);
    }

    // Add a future reminder in Toronto local time.
    if ($action === 'addReminder') {
        $activityID = plannerPositiveId($data['activityID'] ?? null);
        $value = plannerText($data, 'reminderDateTime');

        $timezone = new DateTimeZone('America/Toronto');

        $when = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $value,
            $timezone
        );

        if (
            !$when
            || $when->format('Y-m-d\TH:i') !== $value
            || (int) $when->format('Y') < 1000
        ) {
            plannerFail('Please enter a valid Toronto date and time.');
        }

        if ($when <= new DateTimeImmutable('now', $timezone)) {
            plannerFail('Choose a future reminder time.');
        }

        // Reject ambiguous times during the autumn clock change.
        $before = $when->setTimestamp(
            $when->getTimestamp() - 3600
        );

        $after = $when->setTimestamp(
            $when->getTimestamp() + 3600
        );

        if (
            $before->format('Y-m-d\TH:i') === $value
            || $after->format('Y-m-d\TH:i') === $value
        ) {
            plannerFail(
                'This time is ambiguous during the clock change. Choose another time.'
            );
        }

        // INSERT succeeds only when the activity belongs to this user.
        $statement = $db->prepare(
            'INSERT INTO reminders
                (activityID, reminderDateTime, isCompleted)
             SELECT a.activityID, ?, 0
             FROM activities a
             INNER JOIN children c
                ON a.childID = c.childID
             WHERE a.activityID = ?
               AND c.userID = ?'
        );

        $statement->execute([
            $when->format('Y-m-d H:i:s'),
            $activityID,
            $userID,
        ]);

        if ($statement->rowCount() !== 1) {
            plannerFail('Activity not found.', 404);
        }

        plannerRespond(201, [
            'message' => 'Reminder added.',
        ]);
    }

    // Complete only a reminder belonging to the current user.
    if ($action === 'completeReminder') {
        $reminderID = plannerPositiveId($data['reminderID'] ?? null);

        $statement = $db->prepare(
            'UPDATE reminders r
             INNER JOIN activities a
                ON r.activityID = a.activityID
             INNER JOIN children c
                ON a.childID = c.childID
             SET r.isCompleted = 1
             WHERE r.reminderID = ?
               AND c.userID = ?
               AND r.isCompleted = 0'
        );

        $statement->execute([$reminderID, $userID]);

        if ($statement->rowCount() === 0) {
            // Already-completed reminders return success for their owner.
            $statement = $db->prepare(
                'SELECT r.reminderID
                 FROM reminders r
                 INNER JOIN activities a
                    ON r.activityID = a.activityID
                 INNER JOIN children c
                    ON a.childID = c.childID
                 WHERE r.reminderID = ?
                   AND c.userID = ?'
            );

            $statement->execute([$reminderID, $userID]);

            if (!$statement->fetchColumn()) {
                plannerFail('Reminder not found.', 404);
            }
        }

        plannerRespond(200, [
            'message' => 'Reminder completed.',
        ]);
    }

    plannerFail('Unknown action.', 400);
} catch (Throwable $error) {
    if (
        isset($db)
        && $db instanceof PDO
        && $db->inTransaction()
    ) {
        $db->rollBack();
    }

    error_log('planner.php: ' . $error->getMessage());

    plannerRespond(500, [
        'error' => 'Could not process the request. Please try again.',
    ]);
}