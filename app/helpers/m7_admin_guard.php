<?php

require_once __DIR__ . '/auth.php';

start_secure_session();
require_admin();

/**
 * Shared HTML escaping helper for M7 pages.
 */
if (!function_exists('e')) {
    function e($value): string
    {
        return esc($value);
    }
}
