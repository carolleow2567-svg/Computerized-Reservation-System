<?php
// app/helpers/auth.php - Member 6 RBAC Authentication & Hardened Session Guard

/**
 * Start a hardened PHP session with strict cookie flags before any output.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Check if current user is logged in.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check if current user is an admin.
 */
function is_admin(): bool
{
    return is_logged_in() && isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Enforce Admin Role (Redirects unauthenticated or passenger users).
 */
function require_admin(): void
{
    start_secure_session();
    if (!is_admin()) {
        header("Location: admin-login.php?error=unauthorized");
        exit();
    }
}

/**
 * Helper to escape HTML safely.
 */
function esc($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
