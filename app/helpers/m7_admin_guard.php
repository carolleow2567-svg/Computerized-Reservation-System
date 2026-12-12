<?php

require_once __DIR__ . '/auth.php';

start_secure_session();

if (!is_admin()) {
    header('Location: admin-login.php?error=unauthorized');
    exit;
}

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}
