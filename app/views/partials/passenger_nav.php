<?php
/**
 * Shared passenger navigation bar (one look for every passenger page).
 * Before including, optionally set $navActive to one of:
 * home | search | bookings | help | profile
 */
$navActive = $navActive ?? '';
$navName = (string) ($_SESSION['full_name'] ?? $_SESSION['user_name'] ?? 'Passenger');
$navNameParts = preg_split('/\\s+/', trim($navName), -1, PREG_SPLIT_NO_EMPTY);
$navInitialParts = [];

if (!empty($navNameParts)) {
    $navInitialParts[] = $navNameParts[0];
    $lastNamePart = $navNameParts[count($navNameParts) - 1];

    if ($lastNamePart !== $navNameParts[0]) {
        $navInitialParts[] = $lastNamePart;
    }
}

$navInitials = '';

foreach ($navInitialParts as $namePart) {
    $initial = function_exists('mb_substr')
        ? mb_substr($namePart, 0, 1, 'UTF-8')
        : substr($namePart, 0, 1);

    $navInitials .= $initial;
}

$navInit = function_exists('mb_strtoupper')
    ? mb_strtoupper($navInitials, 'UTF-8')
    : strtoupper($navInitials);
$navItems  = [
    'home'     => ['Home',          'home.php'],
    'search'   => ['Search Trains', 'train-search.php'],
    'bookings' => ['My Bookings',   'booking-history.php'],
    'help'     => ['Help',          'help-contact.php'],
];
$navEsc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<header class="pn-bar">
  <div class="pn-inner">
    <a class="pn-brand" href="home.php">
      <svg width="24" height="28" viewBox="0 0 24 28" fill="none" aria-hidden="true">
        <rect x="4" y="2" width="16" height="17" rx="4.5" fill="#F5A623"/>
        <rect x="7" y="5.5" width="10" height="6.5" rx="1.5" fill="#0B2249"/>
        <circle cx="8.5" cy="15.5" r="1.6" fill="#0B2249"/>
        <circle cx="15.5" cy="15.5" r="1.6" fill="#0B2249"/>
        <path d="M8.5 20L3.5 26M15.5 20L20.5 26" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round"/>
      </svg>
      <span>RailMY</span>
    </a>
    <nav class="pn-links" aria-label="Main">
      <?php foreach ($navItems as $key => [$label, $href]): ?>
        <a href="<?= $navEsc($href) ?>"<?= $navActive === $key ? ' class="on" aria-current="page"' : '' ?>><?= $navEsc($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="pn-user">
      <a class="pn-me<?= $navActive === 'profile' ? ' on' : '' ?>" href="passenger-profile.php">
        <span class="pn-av"><?= $navEsc($navInit) ?></span><?= $navEsc($navName) ?>
      </a>
      <a class="pn-logout" href="logout.php">Logout</a>
    </div>
  </div>
</header>
