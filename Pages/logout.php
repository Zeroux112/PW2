<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token)
    || empty($_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $token)
) {
    http_response_code(403);
    exit('Request could not be verified. Go back and refresh the page.');
}

$_SESSION = [];

$settings = session_get_cookie_params();

setcookie(session_name(), '', [
    'expires' => time() - 3600,
    'path' => $settings['path'],
    'domain' => $settings['domain'],
    'secure' => $settings['secure'],
    'httponly' => $settings['httponly'],
    'samesite' => $settings['samesite'] ?? 'Lax'
]);

session_destroy();

header('Location: login.php');
exit;