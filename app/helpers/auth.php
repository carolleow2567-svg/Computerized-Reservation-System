<?php
// app/helpers/auth.php - Member 6 RBAC Authentication & Session Guard
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if current user is logged in
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check if current user is an admin
 */
function is_admin(): bool
{
    return is_logged_in() && isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Enforce Admin Role (Redirects unauthenticated or passenger users)
 */
function require_admin(): void
{
    if (!is_admin()) {
        header("Location: admin-login.php?error=unauthorized");
        exit();
    }
}

/**
 * Helper to escape HTML safely
 */
function esc($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
