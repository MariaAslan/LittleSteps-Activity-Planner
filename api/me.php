<?php
require_once __DIR__ . '/../session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Only return user details when an authenticated session exists.
if (!isset($_SESSION['userID'])) {
    http_response_code(401);
    echo json_encode(['message' => 'Please log in.']);
    exit;
}

echo json_encode([
    'user' => [
        'userID' => (int) $_SESSION['userID'],
        'fullName' => $_SESSION['fullName'] ?? ''
    ]
]);