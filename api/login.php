<?php
require_once __DIR__ . '/../session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Return JSON responses to the Angular application.
function respond(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['message' => 'Please use the login form.']);
}

$email = $_POST['email'] ?? '';
$loginPassword = $_POST['password'] ?? '';

if (!is_string($email) || !is_string($loginPassword)) {
    respond(400, ['message' => 'Invalid login details.']);
}

$email = trim($email);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $loginPassword === '') {
    respond(400, ['message' => 'Enter your email and password.']);
}

try {
    require __DIR__ . '/../database.php';

    // Find the account using a prepared statement.
    $statement = $db->prepare(
        'SELECT userID, fullName, password
         FROM users
         WHERE email = :email'
    );

    $statement->execute(['email' => $email]);
    $user = $statement->fetch(PDO::FETCH_ASSOC);
    $statement->closeCursor();
    // Temporary diagnostic: does not log the password.
error_log(
    'LittleSteps login check: database='
    . $db->query('SELECT DATABASE()')->fetchColumn()
    . '; userID=' . ($user ? $user['userID'] : 'not found')
    . '; passwordMatches='
    . (($user && password_verify($loginPassword, $user['password']))
        ? 'yes' : 'no')
);

    if (!$user || !password_verify($loginPassword, $user['password'])) {
        respond(401, ['message' => 'Incorrect email or password.']);
    }

    // Start an authenticated session after verifying the password.
    session_regenerate_id(true);
    $_SESSION['userID'] = (int) $user['userID'];
    $_SESSION['fullName'] = $user['fullName'];

    respond(200, [
        'message' => 'Login successful.',
        'user' => [
            'userID' => (int) $user['userID'],
            'fullName' => $user['fullName']
        ]
    ]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    respond(500, ['message' => 'Could not log in. Please try again.']);
}