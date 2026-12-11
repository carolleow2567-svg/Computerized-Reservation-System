<?php
// public/admin-logout.php - Secure Admin Session Termination (M6)
require_once __DIR__ . '/../app/helpers/auth.php';
start_secure_session();

// Wipe all session variables
$_SESSION = [];

// Destroy session cookie on client side
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy session on server
session_destroy();

header("Location: admin-login.php?logged_out=1");
exit();
