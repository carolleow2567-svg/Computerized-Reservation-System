<?php
/**
 * Shared helpers used by several members' pages:
 * session start, output escaping, CSRF tokens, passenger login guard.
 * (Moved here from m2_helpers.php so no page depends on a file named after one member.)
 */
require_once __DIR__ . '/../config/m2.php';
date_default_timezone_set('Asia/Kuala_Lumpur');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

/** Escape text before printing it in HTML (XSS protection). */
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/** CSRF token. Same session key as the rest of the project: csrf_token */
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_check')) {
    function csrf_check(): void
    {
        $sent = $_POST['csrf_token'] ?? '';
        if (!is_string($sent) || !hash_equals($_SESSION['csrf_token'] ?? '', $sent)) {
            http_response_code(403);
            exit('Invalid or expired form. Please go back, refresh the page and try again.');
        }
    }
}

/**
 * Passenger-only guard. M1's login sets:
 *   $_SESSION['user_id'], $_SESSION['full_name'], $_SESSION['role'] = 'passenger'
 * Returns the logged-in user's id, or sends the visitor to the login page.
 */
if (!function_exists('require_passenger')) {
    function require_passenger(?PDO $pdo = null): int
    {
        // Development shortcut. It is OFF (DEV_LOGIN = false in app/config/m2.php) and must stay off.
        if (DEV_LOGIN && $pdo !== null && empty($_SESSION['user_id'])) {
            $stmt = $pdo->prepare("SELECT user_id, full_name FROM users WHERE email = ? AND role = 'passenger'");
            $stmt->execute([DEV_EMAIL]);
            if ($demo = $stmt->fetch()) {
                session_regenerate_id(true);
                $_SESSION['user_id']   = (int) $demo['user_id'];
                $_SESSION['full_name'] = $demo['full_name'];
                $_SESSION['role']      = 'passenger';
            }
        }
        if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'passenger') {
            header('Location: ' . URL_LOGIN);
            exit;
        }
        return (int) $_SESSION['user_id'];
    }
}

if (!function_exists('money')) {
    function money($amount): string
    {
        return 'RM ' . number_format((float) $amount, 2);
    }
}

if (!function_exists('duration_text')) {
    function duration_text(int $mins): string
    {
        return intdiv($mins, 60) . 'h ' . str_pad((string) ($mins % 60), 2, '0', STR_PAD_LEFT) . 'm';
    }
}
