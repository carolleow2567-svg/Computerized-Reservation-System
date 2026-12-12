<?php

require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

$token = (string) ($_POST['csrf_token'] ?? '');

if (
    $token === ''
    || !hash_equals($_SESSION['csrf_token'] ?? '', $token)
) {
    http_response_code(403);
    exit('Invalid or expired form. Refresh and try again.');
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $cookie = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $cookie['path'],
        $cookie['domain'],
        $cookie['secure'],
        $cookie['httponly']
    );
}

session_destroy();

header('Location: admin-login.php?logged_out=1');
exit;
