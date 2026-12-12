<?php
/** Expects: $pageTitle (string), $step (1 = Search, 2 = Seats, 3 = Passenger details, 4 = Payment, 5 = E-ticket) */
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
<?php if (isset($pageStyles) && is_array($pageStyles)): ?>
  <?php foreach ($pageStyles as $pageStyle): ?>
    <link rel="stylesheet" href="<?= e($pageStyle) ?>">
  <?php endforeach; ?>
<?php endif; ?>
<link rel="stylesheet" href="assets/css/passenger-nav.css">
</head>
<body>
<?php $navActive = $navActive ?? 'search'; require __DIR__ . '/passenger_nav.php'; ?>
<main class="wrap page">
<?php if ($step): ?>
  <ol class="steps" aria-label="Booking progress">
  <?php foreach ($stepNames as $i => $label): $n = $i + 1; ?>
    <li class="<?= $n < $step ? 'done' : ($n === $step ? 'on' : '') ?>"<?= $n === $step ? ' aria-current="step"' : '' ?>><?= $n ?> <?= e($label) ?></li>
  <?php endforeach; ?>
  </ol>
<?php endif; ?>
