<?php
/**
 * Shared administrator layout for M6, M7 and M8 pages.
 * Set $adminActive and $adminCrumb before including this file.
 */
require_once __DIR__ . '/../../helpers/m7_admin_guard.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$adminActive = $adminActive ?? '';
$adminCrumb = $adminCrumb ?? '';
$adminNav = [
    'dashboard' => [
        'admin-dashboard.php',
        'Dashboard',
        '<rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect>',
    ],
    'profile' => [
        'admin-profile.php',
        'Admin Profile',
        '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
    ],
    'trains' => [
        'admin-trains.php',
        'Manage Trains',
        '<rect x="5" y="3" width="14" height="14" rx="3"></rect><path d="M5 11h14M8 21l2-4M16 21l-2-4"></path>',
    ],
    'schedules' => [
        'admin-schedules.php',
        'Manage Schedules',
        '<rect x="3" y="4" width="18" height="17" rx="2"></rect><path d="M3 9h18M8 2v4M16 2v4"></path>',
    ],
    'bookings' => [
        'admin-bookings.php',
        'Manage Bookings',
        '<rect x="4" y="3" width="16" height="18" rx="2"></rect><path d="M8 8h8M8 12h8M8 16h5"></path>',
    ],
    'seats' => [
        'admin-seat-inventory.php',
        'Seat Inventory',
        '<path d="M7 13h10l1 5H6l1-5Z"></path><path d="M7 13V6a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v7"></path>',
    ],
];
?>
<div class="shell">

    <aside class="side" id="adminSidebar">
        <div class="sidebar-brand-row">
        <a class="logo" href="admin-dashboard.php">
            <svg width="32" height="32" viewBox="0 0 40 40" aria-hidden="true">
                <rect width="40" height="40" rx="8" fill="#0F766E"></rect>
                <rect x="10" y="8" width="20" height="18" rx="4" fill="#fff"></rect>
                <rect x="13" y="12" width="14" height="6" rx="1.5" fill="#0F766E"></rect>
                <circle cx="15" cy="22" r="1.6" fill="#0F766E"></circle>
                <circle cx="25" cy="22" r="1.6" fill="#0F766E"></circle>
                <path d="M12 33l4-5M28 33l-4-5" stroke="#fff" stroke-width="2" stroke-linecap="round"></path>
            </svg>
            RailMY Admin
        </a>
        <button type="button" class="sidebar-close" id="adminSidebarClose" aria-label="Close sidebar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"></path></svg></button>
        </div>

        <div class="sec">Operations</div>

        <nav aria-label="Admin navigation">
            <?php foreach ($adminNav as $key => [$href, $label, $icon]): ?>
                <a class="ni<?= $key === $adminActive ? ' on' : '' ?>" href="<?= $href ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><?= $icon ?></svg>
                    <?= $label ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <div class="main">

        <header class="tb">
            <div class="tb-crumb-row">
                <button type="button" class="sidebar-toggle" id="adminSidebarToggle" aria-label="Toggle sidebar" aria-expanded="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"></path></svg></button>
                <div class="mut">
                Admin / <span class="b crumb"><?= htmlspecialchars($adminCrumb, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>
            <div class="tb-user">
                <span class="role-tag">Role: <span id="sidebarCustomRole">Administrator</span></span>
                <span class="tb-avatar" id="sidebarAvatarBox" aria-hidden="true">AD</span>
                <form method="POST" action="admin-logout.php" class="sidebar-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <button class="sidebar-logout" type="submit">Log out</button>
                </form>
            </div>
        </header>

        <main class="pg">
