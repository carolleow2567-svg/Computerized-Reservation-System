<?php

session_start();

// Protect this page: passenger must be logged in
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'passenger'
) {
    header('Location: login.php');
    exit;
}

$pdo = require __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/config/m2.php';
require_once __DIR__ . '/../app/models/PassengerDashboard.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$userId = (int) $_SESSION['user_id'];
$fullName = $_SESSION['full_name'] ?? $_SESSION['user_name'] ?? 'Passenger';
$firstName = explode(' ', trim($fullName))[0] ?: 'Passenger';

$dash = new PassengerDashboard($pdo);
$stations = $dash->activeStations();
$nextTrip = $dash->nextTrip($userId);

$originId = $dash->homeStationId($userId) ?? $dash->busiestOriginId();
$destinations = $originId ? $dash->popularDestinations($originId) : [];
$originName = '';
foreach ($stations as $st) {
    if ((int) $st['station_id'] === $originId) {
        $originName = $st['station_name'];
    }
}

// Search form defaults: from the home station to the most popular destination.
$defaultTo = $destinations ? (int) $destinations[0]['station_id'] : 0;
$today = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));

$tileClasses = ['t1', 't2', 't3', 't4'];
$hours = static function (?int $minutes): string {
    $minutes = (int) $minutes;
    return intdiv($minutes, 60) . 'h ' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) . 'm';
};
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Passenger Home - RailMY CRS</title>
    <link rel="stylesheet" href="assets/css/passenger-nav.css?v=20261213-2">
    <link rel="stylesheet" href="assets/css/home.css?v=20261213-3">
    <link rel="stylesheet" href="assets/css/train-search-form.css?v=20261213-1">
</head>

<body>
    <?php $navActive = 'home'; require __DIR__ . '/../app/views/partials/passenger_nav.php'; ?>

    <section class="hm-hero">
        <div class="hm-hero-inner">
            <h1>Welcome back, <?= e($firstName) ?></h1>
            <p>Plan your next journey across Peninsular Malaysia.</p>
            <svg class="hm-track" viewBox="0 0 300 60" aria-hidden="true">
                <path d="M0 52H300" stroke="#8FA9D6" stroke-width="2" fill="none"/>
                <path d="M10 52v-14M50 52v-14M90 52v-14M130 52v-14M170 52v-14M210 52v-14M250 52v-14M290 52v-14" stroke="#8FA9D6" stroke-width="2"/>
            </svg>
        </div>
    </section>

    <main class="home-container hm-main">

        <section class="hm-search" aria-label="Quick train search">
            <h2>Quick train search</h2>
            <form method="get" action="train-search.php" class="hm-search-form">
                <div class="hm-field">
                    <label for="from">From</label>
                    <select id="from" name="from" required>
                        <?php foreach ($stations as $st): ?>
                            <option value="<?= (int) $st['station_id'] ?>"<?= (int) $st['station_id'] === $originId ? ' selected' : '' ?>><?= e($st['station_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="hm-field">
                    <label for="to">To</label>
                    <select id="to" name="to" required>
                        <?php foreach ($stations as $st): ?>
                            <option value="<?= (int) $st['station_id'] ?>"<?= (int) $st['station_id'] === $defaultTo ? ' selected' : '' ?>><?= e($st['station_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="hm-field">
                    <label for="date">Travel date</label>
                    <input type="date" id="date" name="date" value="<?= e($today) ?>" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" required>
                </div>
                <div class="hm-field">
                    <label for="n-out">Passengers</label>
                    <div class="hm-stepper">
                        <button type="button" data-step="-1" aria-label="Fewer passengers">&minus;</button>
                        <output id="n-out" for="n">1</output>
                        <input type="hidden" id="n" name="n" value="1" data-max="<?= (int) MAX_PASSENGERS ?>">
                        <button type="button" data-step="1" aria-label="More passengers">+</button>
                    </div>
                </div>
                <button type="submit" class="hm-btn hm-btn-gold rail-search-submit">Search trains</button>
            </form>
        </section>

        <section class="hm-section" aria-labelledby="next-trip">
            <div class="hm-section-head">
                <h2 id="next-trip">Your next trip</h2>
                <a href="booking-history.php">View all bookings</a>
            </div>
            <?php if ($nextTrip): ?>
                <div class="hm-card hm-trip">
                    <div>
                        <p class="hm-trip-meta"><span class="hm-chip">Confirmed</span> Ref <?= e($nextTrip['booking_reference']) ?></p>
                        <h3><?= e($nextTrip['origin']) ?> &rarr; <?= e($nextTrip['destination']) ?></h3>
                        <p class="hm-trip-time"><?= e(date('D, d M Y', strtotime($nextTrip['departure_datetime']))) ?> &middot; <?= e(date('H:i', strtotime($nextTrip['departure_datetime']))) ?> &rarr; <?= e(date('H:i', strtotime($nextTrip['arrival_datetime']))) ?></p>
                        <p class="hm-trip-detail"><?= e($nextTrip['train_number']) ?> &middot; <?= e($nextTrip['train_type']) ?><?= $nextTrip['seat_info'] ? ' &middot; ' . e($nextTrip['seat_info']) : '' ?></p>
                    </div>
                    <div class="hm-trip-actions">
                        <a class="hm-btn hm-btn-navy" href="eticket.php?id=<?= (int) $nextTrip['booking_id'] ?>">View e-ticket</a>
                        <a class="hm-btn hm-btn-outline" href="booking-history.php">Manage booking</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="hm-card hm-trip hm-empty">
                    <div>
                        <h3>No upcoming trips yet</h3>
                        <p class="hm-trip-time">Confirmed bookings will appear here once you book a journey.</p>
                    </div>
                    <div class="hm-trip-actions">
                        <a class="hm-btn hm-btn-gold" href="train-search.php">Search trains</a>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <section class="hm-section" aria-labelledby="quick-access">
            <div class="hm-section-head"><h2 id="quick-access">Quick access</h2></div>
            <div class="hm-grid hm-grid-4">
                <a class="hm-card hm-link" href="booking-history.php"><strong>Booking history</strong><span>Upcoming, completed and cancelled trips</span></a>
                <a class="hm-card hm-link" href="train-search.php"><strong>Search trains</strong><span>Timetables, classes and fares</span></a>
                <a class="hm-card hm-link" href="help-contact.php"><strong>Help &amp; support</strong><span>FAQs and contact our team</span></a>
                <a class="hm-card hm-link" href="passenger-profile.php"><strong>My profile</strong><span>Details, password and settings</span></a>
            </div>
        </section>

        <?php if ($destinations): ?>
        <section class="hm-section" aria-labelledby="popular">
            <div class="hm-section-head"><h2 id="popular">Popular destinations from <?= e($originName) ?></h2></div>
            <div class="hm-grid hm-grid-4">
                <?php foreach ($destinations as $i => $dest): ?>
                    <?php $date = $dash->nextDepartureDate((int) $originId, (int) $dest['station_id']); ?>
                    <article class="hm-card hm-dest">
                        <div class="hm-tile <?= e($tileClasses[$i % 4]) ?>"><?= e(strtoupper($dest['station_code'])) ?></div>
                        <h3><?= e($dest['city']) ?></h3>
                        <p class="hm-dest-desc"><?= e($dest['station_name']) ?>, <?= e($hours((int) $dest['minutes'])) ?></p>
                        <div class="hm-dest-foot">
                            <span>From <strong>RM <?= e(number_format((float) $dest['from_fare'], 2)) ?></strong></span>
                            <a class="hm-btn hm-btn-outline hm-btn-sm"
                               href="train-search.php?from=<?= (int) $originId ?>&amp;to=<?= (int) $dest['station_id'] ?>&amp;date=<?= e($date) ?>&amp;n=1">Book</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="hm-section" aria-labelledby="promos">
            <div class="hm-section-head"><h2 id="promos">Promotions &amp; offers</h2></div>
            <div class="hm-grid hm-grid-3">
                <article class="hm-card hm-promo">
                    <span class="hm-tag">Code RAILMY10</span>
                    <h3>10% off your booking</h3>
                    <p>Enter the code at payment. Valid for ETS Gold and Platinum until 31 Dec 2026.</p>
                </article>
                <article class="hm-card hm-promo">
                    <span class="hm-tag">Code STUDENT</span>
                    <h3>15% student discount</h3>
                    <p>Show a valid student ID when boarding. Applied to the base fare.</p>
                </article>
                <article class="hm-card hm-promo">
                    <span class="hm-tag">Automatic</span>
                    <h3>Family &amp; senior fares</h3>
                    <p>Children aged 12 and below pay 50%. Passengers aged 60 and above pay 20% less.</p>
                </article>
            </div>
        </section>

    </main>

<?php require __DIR__ . '/../app/views/partials/passenger_footer.php'; ?>
    <script src="assets/js/home.js"></script>
</body>
</html>
