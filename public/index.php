<?php
// Entry point: send visitors to the right place.
session_start();

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . (($_SESSION['role'] ?? '') === 'admin' ? 'admin-dashboard.php' : 'home.php'));
} else {
    header('Location: login.php');
}
exit;
