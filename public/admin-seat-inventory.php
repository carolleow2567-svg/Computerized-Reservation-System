<?php

require_once __DIR__ . '/../app/helpers/m7_admin_guard.php';
require_once __DIR__ . '/../app/config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$schedulesQuery = $pdo->query("
    SELECT
        schedule.schedule_id,
        schedule.train_id,
        train.train_number,
        train.train_name,
        schedule.departure_datetime,
        origin.station_name AS origin_name,
        destination.station_name AS destination_name
    FROM schedules schedule
    INNER JOIN trains train
        ON train.train_id = schedule.train_id
    INNER JOIN stations origin
        ON origin.station_id = schedule.origin_station_id
    INNER JOIN stations destination
        ON destination.station_id = schedule.destination_station_id
    WHERE schedule.status IN ('scheduled', 'delayed')
    ORDER BY schedule.departure_datetime
");

$schedules = $schedulesQuery->fetchAll(PDO::FETCH_ASSOC);

$scheduleId = (int) (
    $_GET['schedule_id']
    ?? ($schedules[0]['schedule_id'] ?? 0)
);

$selected = null;

foreach ($schedules as $schedule) {
    if ((int) $schedule['schedule_id'] === $scheduleId) {
        $selected = $schedule;
        break;
    }
}

if (!$selected && $schedules) {
    $selected = $schedules[0];
    $scheduleId = (int) $selected['schedule_id'];
}

$stops = [];
$coaches = [];

if ($selected) {
    $stopsQuery = $pdo->prepare("
        SELECT
            schedule_stop.station_id,
            station.station_name,
            schedule_stop.stop_seq
        FROM v_schedule_stops schedule_stop
        INNER JOIN stations station
            ON station.station_id = schedule_stop.station_id
        WHERE schedule_stop.schedule_id = ?
        ORDER BY schedule_stop.stop_seq
    ");
    $stopsQuery->execute([$scheduleId]);
    $stops = $stopsQuery->fetchAll(PDO::FETCH_ASSOC);

    $coachesQuery = $pdo->prepare("
        SELECT
            coach_id,
            coach_code,
            class_name,
            total_rows
        FROM coaches
        WHERE train_id = ?
        ORDER BY coach_code
    ");
    $coachesQuery->execute([(int) $selected['train_id']]);
    $coaches = $coachesQuery->fetchAll(PDO::FETCH_ASSOC);
}

$classes = array_unique(array_column($coaches, 'class_name'));

$trains = [];

foreach ($schedules as $schedule) {
    $trains[$schedule['train_id']] = $schedule;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seat Inventory | CRS Admin</title>

    <link rel="stylesheet" href="assets/css/m7.css">
    <link rel="stylesheet" href="assets/css/seat-inventory.css">

    <meta
        name="csrf-token"
        content="<?= e($_SESSION['csrf_token']) ?>"
    >
</head>
<body>
<?php
$adminActive = 'seats';
$adminCrumb = 'Seat Inventory';

require __DIR__ . '/../app/views/partials/admin_start.php';
?>

<header class="page-header">
    <div>
        <h1>Manage seat inventory</h1>
        <p>Manage coach layouts and seat availability for each train schedule.</p>
    </div>

    <button class="btn-primary" id="addCoachBtn" type="button">
        + Add coach
    </button>
</header>

<?php if (!$schedules): ?>
    <section class="table-section">
        <p class="empty">No scheduled or delayed journeys are available.</p>
    </section>
<?php else: ?>
    <section class="table-section inventory-filters">
        <div class="inventory-filter-grid">
            <div class="inventory-field">
                <label for="trainSelect">Train</label>
                <select id="trainSelect">
                    <?php foreach ($trains as $train): ?>
                        <option
                            value="<?= (int) $train['train_id'] ?>"
                            <?= (int) $train['train_id'] === (int) $selected['train_id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e($train['train_number'] . ' · ' . $train['origin_name'] . ' → ' . $train['destination_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="inventory-field">
                <label for="scheduleSelect">Schedule</label>
                <select id="scheduleSelect">
                    <?php foreach ($schedules as $schedule): ?>
                        <option
                            value="<?= (int) $schedule['schedule_id'] ?>"
                            data-train="<?= (int) $schedule['train_id'] ?>"
                            data-date="<?= e(date('D, d M Y', strtotime($schedule['departure_datetime']))) ?>"
                            <?= (int) $schedule['schedule_id'] === $scheduleId
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e(
                                date(
                                    'D d M · H:i',
                                    strtotime($schedule['departure_datetime'])
                                )
                            ) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="inventory-field">
                <label for="fromSelect">Segment from</label>
                <select id="fromSelect">
                    <?php foreach ($stops as $index => $stop): ?>
                        <option
                            value="<?= (int) $stop['station_id'] ?>"
                            <?= $index === 0 ? 'selected' : '' ?>
                        >
                            <?= e($stop['station_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="inventory-field">
                <label for="toSelect">Segment to</label>
                <select id="toSelect">
                    <?php foreach ($stops as $index => $stop): ?>
                        <option
                            value="<?= (int) $stop['station_id'] ?>"
                            <?= $index === count($stops) - 1 ? 'selected' : '' ?>
                        >
                            <?= e($stop['station_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="inventory-field">
                <label for="classSelect">Class</label>
                <select id="classSelect">
                    <option value="">All</option>
                    <?php foreach ($classes as $className): ?>
                        <option value="<?= e($className) ?>">
                            <?= e($className) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="inventory-field">
                <label for="coachSelect">Coach</label>
                <select id="coachSelect">
                    <option value="">All</option>
                    <?php foreach ($coaches as $coach): ?>
                        <option value="<?= (int) $coach['coach_id'] ?>">
                            <?= e($coach['coach_code']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="inventory-field">
                <label for="statusSelect">Seat status</label>
                <select id="statusSelect">
                    <option value="">All</option>
                    <option value="available">Available</option>
                    <option value="occupied">Occupied</option>
                    <option value="reserved">Reserved</option>
                    <option value="unavailable">Unavailable</option>
                </select>
            </div>

            <div class="inventory-field">
                <label for="seatSearch">Seat number</label>
                <input
                    type="search"
                    id="seatSearch"
                    placeholder="e.g. 4B"
                >
            </div>
        </div>

        <div class="inventory-filter-footer">
            <p id="routeNote">
                Viewing
                <strong><?= e($selected['train_number']) ?></strong>
                &middot; <?= e(date('D, d M Y', strtotime($selected['departure_datetime']))) ?>
                &middot; segment
                <strong><?= e($selected['origin_name'] . ' → ' . $selected['destination_name']) ?></strong>
            </p>

            <button
                class="btn-secondary"
                id="resetFiltersBtn"
                type="button"
            >
                Reset to full route
            </button>
        </div>
    </section>

    <section class="inventory-summary">
        <article class="inventory-stat">
            <span>Total seats</span>
            <strong id="total">0</strong>
            <small id="totalNote">0 coach(es) in view</small>
        </article>

        <article class="inventory-stat">
            <span>Available seats</span>
            <strong id="available">0</strong>
            <small>for this segment</small>
        </article>

        <article class="inventory-stat">
            <span>Occupied seats</span>
            <strong id="occupied">0</strong>
            <small id="occupancyNote">0% occupancy</small>
        </article>

        <article class="inventory-stat">
            <span>Reserved seats</span>
            <strong id="reserved">0</strong>
            <small>operations hold</small>
        </article>

        <article class="inventory-stat">
            <span>Unavailable / maintenance</span>
            <strong id="unavailable">0</strong>
            <small>out of service</small>
        </article>
    </section>

    <div class="inventory-content-grid">
        <section class="table-section">
            <div class="table-heading">
                <h2>Coach seat map</h2>
                <span class="mut">Select a seat to view its details</span>
            </div>

            <div id="coachTabs" class="inventory-coach-tabs"></div>

            <div class="inventory-legend">
                <span><i class="available">A</i>Available</span>
                <span><i class="occupied">O</i>Occupied</span>
                <span><i class="reserved">R</i>Reserved</span>
                <span><i class="unavailable">U</i>Unavailable</span>
                <span><i class="selected">S</i>Selected</span>
            </div>

            <div class="inventory-seat-map-wrap">
                <div id="seatMap" class="inventory-seat-map"></div>
            </div>

            <p
                id="inventoryMessage"
                class="inventory-message"
                role="status"
                aria-live="polite"
            ></p>
        </section>

        <aside class="table-section inventory-detail-panel">
            <h2>Seat information</h2>
            <p class="mut inventory-detail-hint">
                Select a seat on the map or in the table to see its allocation details and available actions.
            </p>

            <div id="seatInfo" class="inventory-seat-info">
                No seat selected
            </div>

            <div id="seatActions" class="inventory-seat-actions"></div>
        </aside>
    </div>

    <section class="table-section card-flush">
        <div class="table-heading">
            <h2>Coaches on selected train</h2>

            <button
                type="button"
                class="btn-secondary"
                id="addCoachTableBtn"
            >
                + Add coach
            </button>
        </div>

        <div class="table-wrapper">
            <table class="inventory-coach-table">
                <thead>
                    <tr>
                        <th>Coach</th>
                        <th>Class</th>
                        <th>Rows</th>
                        <th>Seats</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="coachTable">
                    <tr>
                        <td colspan="5" class="empty">Loading…</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="table-section card-flush" aria-label="Seat table">
        <div class="table-heading">
            <h2>Seat table</h2>
            <span id="seatTableCount">0 seat(s) match the filters</span>
        </div>

        <div class="table-wrapper">
            <table id="seatInventoryTable" class="inventory-seat-table">
                <thead>
                    <tr>
                        <th><button type="button" class="inventory-sort-button" data-seat-sort="seat">Seat <span aria-hidden="true"></span></button></th>
                        <th><button type="button" class="inventory-sort-button" data-seat-sort="coach">Coach <span aria-hidden="true"></span></button></th>
                        <th>Class</th>
                        <th>Train</th>
                        <th>Schedule</th>
                        <th><button type="button" class="inventory-sort-button" data-seat-sort="status">Status <span aria-hidden="true"></span></button></th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="seatTable">
                    <tr>
                        <td colspan="7" class="empty">Loading seat inventory…</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="inventory-pagination">
            <span id="seatTablePageInfo">Page 1 of 1</span>
            <div class="inventory-pagination-buttons" id="seatTablePaginationButtons">
                <button type="button" id="seatTablePrev" disabled>Prev</button>
                <button type="button" id="seatTableNext" disabled>Next</button>
            </div>
        </div>
    </section>
<?php endif; ?>

<script>
    window.SEAT_INVENTORY_CONFIG = {
        api: 'seat-inventory-api.php',
        trainId: <?= (int) ($selected['train_id'] ?? 0) ?>,
        csrfToken: <?= json_encode($_SESSION['csrf_token']) ?>
    };
</script>

<script src="assets/js/seat-inventory.js" defer></script>

<?php require __DIR__ . '/../app/views/partials/admin_end.php'; ?>
</body>
</html>
