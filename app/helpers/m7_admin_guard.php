<?php

// M7 admin guard: include at the very top of every M7 admin page,
// before any POST handling or output. Self-contained so M7 does not
// depend on another module's helpers being present.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: admin-login.php?error=unauthorized');
    exit;
}

// Shared HTML escaping helper for M7 pages.
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
