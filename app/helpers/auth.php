<?php

/**
 * Start a PHP session with secure cookie settings before output is sent.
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
        || (
            isset($_SERVER['SERVER_PORT'])
            && (int) $_SERVER['SERVER_PORT'] === 443
        )
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Check whether a user is authenticated.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/**
 * Check whether the authenticated user has the administrator role.
 */
function is_admin(): bool
{
    return is_logged_in()
        && ($_SESSION['role'] ?? '') === 'admin';
}

/**
 * Require an authenticated administrator.
 */
function require_admin(): void
{
    start_secure_session();

    if (!is_admin()) {
        header('Location: admin-login.php?error=unauthorized');
        exit;
    }
}

/**
 * Escape output for safe HTML rendering.
 */
if (!function_exists('esc')) {
    function esc($value): string
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}
