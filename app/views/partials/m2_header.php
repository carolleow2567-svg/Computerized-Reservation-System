<?php
/** Expects: $pageTitle (string), $step (1 = Search, 2 = Seats) */
$pageTitle = $pageTitle ?? 'RailMY';
$step      = $step ?? 0;
$userName  = $_SESSION['full_name'] ?? $_SESSION['user_name'] ?? 'Passenger';
$initials  = strtoupper(mb_substr($userName, 0, 2));
$stepNames = ['Search', 'Seats', 'Passenger details', 'Payment', 'E-ticket'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | RailMY</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;600;700;800&display=swap">
<link rel="stylesheet" href="assets/css/m2.css">
</head>
<body>
<header class="top"><div class="wrap nav">
  <a class="brand" href="<?= e(URL_HOME) ?>" style="display:inline-flex;align-items:center;gap:10px;text-decoration:none;">
    <svg width="24" height="28" viewBox="0 0 24 28" fill="none" aria-hidden="true">
      <rect x="4" y="2" width="16" height="17" rx="4.5" fill="#F5A623"/>
      <rect x="7" y="5.5" width="10" height="6.5" rx="1.5" fill="#0B2249"/>
      <circle cx="8.5" cy="15.5" r="1.6" fill="#0B2249"/>
      <circle cx="15.5" cy="15.5" r="1.6" fill="#0B2249"/>
      <path d="M8.5 20L3.5 26M15.5 20L20.5 26" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round"/>
    </svg>
    <span>RailMY</span>
  </a>
  <nav class="links" aria-label="Main">
    <a href="<?= e(URL_HOME) ?>">Home</a>
    <a class="on" href="train-search.php">Search Trains</a>
    <a href="<?= e(URL_HISTORY) ?>">My Bookings</a>
    <a href="<?= e(URL_HELP) ?>">Help</a>
  </nav>
  <a class="me" href="<?= e(URL_PROFILE) ?>"><span class="av"><?= e($initials) ?></span><?= e($userName) ?></a>
  <a href="logout.php" style="margin-left:14px;background:#F5A623;color:#0B2249;text-decoration:none;font-weight:700;padding:8px 14px;border-radius:8px;">Logout</a>
</div></header>
<main class="wrap page">
<?php if ($step): ?>
  <ol class="steps" aria-label="Booking progress">
  <?php foreach ($stepNames as $i => $label): $n = $i + 1; ?>
    <li class="<?= $n < $step ? 'done' : ($n === $step ? 'on' : '') ?>"<?= $n === $step ? ' aria-current="step"' : '' ?>><?= $n ?> <?= e($label) ?></li>
  <?php endforeach; ?>
  </ol>
<?php endif; ?>
