<?php
// public/admin-dashboard.php - Fully Dynamic Admin Dashboard (M6)
require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();

require_once __DIR__ . '/../app/config/database.php';

// Strict Role-Based Access Control: Admin only
require_admin();

try {
    // 1. Total Passengers
    $totalPassengers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'passenger'")->fetchColumn();

    // 2. Total Bookings
    $totalBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();

    // 3. Confirmed Bookings
    $confirmedBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'confirmed'")->fetchColumn();

    // 4. Cancelled Bookings
    $cancelledBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'cancelled'")->fetchColumn();

    // 5. Pending Bookings
    $pendingBookings = max(0, $totalBookings - $confirmedBookings - $cancelledBookings);

    // 6. Total Revenue (Confirmed bookings) & Cancelled / Pending Revenue
    $totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE booking_status = 'confirmed'")->fetchColumn();
    $cancelledRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE booking_status = 'cancelled'")->fetchColumn();
    $pendingRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE booking_status = 'pending'")->fetchColumn();
    $avgTicketFare = $confirmedBookings > 0 ? ($totalRevenue / $confirmedBookings) : 0.0;

    // 7. Active Trains count
    $activeTrains = (int)$pdo->query("SELECT COUNT(*) FROM trains WHERE status = 'active'")->fetchColumn();

    // 8. Seat occupancy across active and upcoming schedules.
    // Count each schedule-seat pair once to keep the figures consistent.
    $totalSeats = 0;
    $occupiedSeats = 0;
    $unavailableSeats = 0;
    $availableSeats = 0;
    $seatOccupancy = 0.0;
    $trainOccupancy = [];

    $seatsTableExists = $pdo->query("SHOW TABLES LIKE 'seats'")->fetch();
    $schedulesTableExists = $pdo->query("SHOW TABLES LIKE 'schedules'")->fetch();
    $coachesTableExists = $pdo->query("SHOW TABLES LIKE 'coaches'")->fetch();
    $allocationsTableExists = $pdo->query("SHOW TABLES LIKE 'seat_allocations'")->fetch();

    if ($seatsTableExists && $schedulesTableExists && $coachesTableExists) {
        $activeScheduleFilter = "s.status IN ('scheduled', 'delayed')";

        $totalSeats = (int) $pdo->query("
            SELECT COUNT(
                DISTINCT CONCAT(s.schedule_id, ':', se.seat_id)
            )
            FROM schedules s
            INNER JOIN coaches co
                ON co.train_id = s.train_id
            INNER JOIN seats se
                ON se.coach_id = co.coach_id
            WHERE {$activeScheduleFilter}
        ")->fetchColumn();

        $unavailableSeats = (int) $pdo->query("
            SELECT COUNT(
                DISTINCT CONCAT(s.schedule_id, ':', se.seat_id)
            )
            FROM schedules s
            INNER JOIN coaches co
                ON co.train_id = s.train_id
            INNER JOIN seats se
                ON se.coach_id = co.coach_id
            WHERE {$activeScheduleFilter}
              AND se.status = 'unavailable'
        ")->fetchColumn();

        if ($allocationsTableExists) {
            $occupiedSeats = (int) $pdo->query("
                SELECT COUNT(
                    DISTINCT CONCAT(sa.schedule_id, ':', sa.seat_id)
                )
                FROM seat_allocations sa
                INNER JOIN schedules s
                    ON s.schedule_id = sa.schedule_id
                INNER JOIN coaches co
                    ON co.train_id = s.train_id
                INNER JOIN seats se
                    ON se.seat_id = sa.seat_id
                   AND se.coach_id = co.coach_id
                WHERE sa.allocation_status = 'confirmed'
                  AND {$activeScheduleFilter}
            ")->fetchColumn();

            try {
                $trainOccupancyQuery = $pdo->query("
                    SELECT
                        t.train_number,
                        t.train_name,
                        COUNT(
                            DISTINCT CONCAT(s.schedule_id, ':', se.seat_id)
                        ) AS total_seats,
                        COUNT(
                            DISTINCT CASE
                                WHEN sa.allocation_status = 'confirmed'
                                THEN CONCAT(sa.schedule_id, ':', se.seat_id)
                            END
                        ) AS occ_seats
                    FROM trains t
                    INNER JOIN schedules s
                        ON s.train_id = t.train_id
                       AND s.status IN ('scheduled', 'delayed')
                    INNER JOIN coaches co
                        ON co.train_id = t.train_id
                    INNER JOIN seats se
                        ON se.coach_id = co.coach_id
                    LEFT JOIN seat_allocations sa
                        ON sa.schedule_id = s.schedule_id
                       AND sa.seat_id = se.seat_id
                       AND sa.allocation_status = 'confirmed'
                    GROUP BY
                        t.train_id,
                        t.train_number,
                        t.train_name
                    HAVING total_seats > 0
                    ORDER BY
                        (occ_seats / total_seats) DESC,
                        occ_seats DESC,
                        t.train_number ASC
                    LIMIT 5
                ");

                $trainOccupancy = $trainOccupancyQuery->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $exception) {
                error_log(
                    'CRS per-train occupancy query: '
                    . $exception->getMessage()
                );
                $trainOccupancy = [];
            }
        }

        $occupiedSeats = min($occupiedSeats, $totalSeats);
        $unavailableSeats = min(
            $unavailableSeats,
            max(0, $totalSeats - $occupiedSeats)
        );
        $availableSeats = max(
            0,
            $totalSeats - $occupiedSeats - $unavailableSeats
        );

        $seatOccupancy = $totalSeats > 0
            ? min(
                100.0,
                max(
                    0.0,
                    round(($occupiedSeats / $totalSeats) * 100, 1)
                )
            )
            : 0.0;
    }

    // 9. Top 10 Most Recent Passengers (for Total Passengers hover card)
    $recentPassengers = $pdo->query("
        SELECT full_name, email, phone_number, created_at
        FROM users
        WHERE role = 'passenger'
        ORDER BY created_at DESC, user_id DESC
        LIMIT 10
    ")->fetchAll();

    // 10. Recent Booking Activity (All, Confirmed Top 10, Cancelled Top 10)
    $bookingSelectBase = "
        SELECT 
            b.booking_reference,
            b.total_amount,
            b.booking_status,
            b.booking_date,
            u.full_name AS account_holder,
            (
                SELECT GROUP_CONCAT(
                    bp.passenger_name
                    ORDER BY bp.passenger_id
                    SEPARATOR ', '
                )
                FROM booking_passengers bp
                WHERE bp.booking_id = b.booking_id
            ) AS passenger_names,
            (
                SELECT COUNT(*)
                FROM booking_passengers bp
                WHERE bp.booking_id = b.booking_id
            ) AS passenger_count,
            COALESCE(t.train_name, 'Intercity Express') AS train_name,
            COALESCE(t.train_number, 'TR-100') AS train_number,
            COALESCE(s_orig.station_name, 'Origin') AS origin,
            COALESCE(s_dest.station_name, 'Destination') AS destination
        FROM bookings b
        LEFT JOIN users u ON b.user_id = u.user_id
        LEFT JOIN schedules sch ON b.schedule_id = sch.schedule_id
        LEFT JOIN trains t ON sch.train_id = t.train_id
        LEFT JOIN stations s_orig ON sch.origin_station_id = s_orig.station_id
        LEFT JOIN stations s_dest ON sch.destination_station_id = s_dest.station_id
    ";

    $recentBookings = $pdo->query($bookingSelectBase . " ORDER BY b.booking_date DESC LIMIT 50")->fetchAll();
    $hoverAllBookings = array_slice($recentBookings, 0, 10);
    $hoverConfirmedBookings = $pdo->query($bookingSelectBase . " WHERE b.booking_status = 'confirmed' ORDER BY b.booking_date DESC LIMIT 10")->fetchAll();
    $hoverCancelledBookings = $pdo->query($bookingSelectBase . " WHERE b.booking_status = 'cancelled' ORDER BY b.booking_date DESC LIMIT 10")->fetchAll();

    // 11. Daily Revenue & Cancelled Series (Last 10 active days for Revenue Graphs)
    $dailyRows = $pdo->query("
        SELECT DATE(booking_date) AS day,
               SUM(CASE WHEN booking_status = 'confirmed' THEN total_amount ELSE 0 END) AS confirmed_rev,
               SUM(CASE WHEN booking_status = 'cancelled' THEN total_amount ELSE 0 END) AS cancelled_rev,
               SUM(CASE WHEN booking_status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_cnt,
               SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_cnt
        FROM bookings
        GROUP BY DATE(booking_date)
        ORDER BY day DESC
        LIMIT 10
    ")->fetchAll();
    $dailySeries = array_reverse($dailyRows);

    $confirmedPct = $totalBookings > 0 ? round(($confirmedBookings / $totalBookings) * 100, 1) : 0;
    $cancelledPct = $totalBookings > 0 ? round(($cancelledBookings / $totalBookings) * 100, 1) : 0;
    $pendingPct   = $totalBookings > 0 ? round(($pendingBookings / $totalBookings) * 100, 1) : 0;

} catch (PDOException $e) {
    die("Database query error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | CRS</title>
    <link rel="stylesheet" href="assets/css/m7.css">
    <link rel="stylesheet" href="assets/css/m6.css">
    
</head>
<body class="m6-dashboard">

<?php
$adminActive = 'dashboard';
$adminCrumb = 'Dashboard';
require __DIR__ . '/../app/views/partials/admin_start.php';
?>
<div class="m6-content m6-dashboard">
        <header class="page-header m6-page-header">
            <div>
                <h1>Dashboard Overview</h1>
                <p>Live passenger, booking, revenue, and seat occupancy summary.</p>
            </div>
            <div class="topbar-actions">
                <a href="admin-trains.php" class="quick-pill">Trains</a>
                <a href="admin-schedules.php" class="quick-pill">Schedules</a>
                <a href="admin-bookings.php" class="quick-pill">Bookings</a>
                <a href="seat-selection.php" class="quick-pill">Seats</a>
                <a href="admin-profile.php" class="quick-pill">Profile</a>

                <button type="button" id="toggleEditLayout" class="btn-secondary">Move Panels</button>
                <button type="button" id="resetLayoutBtn" class="btn-secondary">Reset Layout</button>
                <div class="clock-pill" id="liveClock"><?= date('Y-m-d H:i:s') ?></div>
                <a href="admin-train-create.php" class="btn-primary">+ Add Train</a>
            </div>
        </header>

        <!-- Reorderable Sections Container -->
        <div id="sectionsStack" class="sections-stack">

            <!-- Section 1: KPI Cards with Live Hover Inspectors -->
            <section class="dash-section" data-section-id="sec-kpis">
                <div id="kpiGrid" class="kpi-grid">
                    <!-- 1. Total Passengers -->
                    <div class="panel kpi-card" data-kpi-id="kpi-passengers">
                        <div class="kpi-top">
                            <span class="kpi-label">Total Passengers</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot dark"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($totalPassengers) ?></div>
                        <div class="kpi-sub">
                            <span>Registered passenger accounts</span>
                            <span class="kpi-hint">Hover: Top 10</span>
                        </div>

                        <div class="kpi-popover">
                            <div class="pop-head">
                                <span>Top 10 Recent Passengers</span>
                                <span class="mono" style="color:var(--accent-text);"><?= count($recentPassengers) ?> shown</span>
                            </div>
                            <div class="pop-list">
                                <?php if (empty($recentPassengers)): ?>
                                    <div class="pop-row"><span class="pop-row-sub">No passengers found.</span></div>
                                <?php else: ?>
                                    <?php foreach ($recentPassengers as $rp): ?>
                                        <div class="pop-row">
                                            <div class="pop-row-main">
                                                <div class="pop-row-title"><?= esc($rp['full_name']) ?></div>
                                                <div class="pop-row-sub"><?= esc($rp['email']) ?></div>
                                            </div>
                                            <div class="pop-row-right"><?= date('M d', strtotime($rp['created_at'])) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Total Bookings -->
                    <div class="panel kpi-card" data-kpi-id="kpi-bookings">
                        <div class="kpi-top">
                            <span class="kpi-label">Total Bookings</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($totalBookings) ?></div>
                        <div class="kpi-sub">
                            <span>All recorded reservations</span>
                            <span class="kpi-hint">Hover: Recent 10</span>
                        </div>

                        <div class="kpi-popover">
                            <div class="pop-head">
                                <span>10 Most Recent Bookings</span>
                                <span class="mono"><?= number_format($totalBookings) ?> total</span>
                            </div>
                            <div class="pop-list">
                                <?php if (empty($hoverAllBookings)): ?>
                                    <div class="pop-row"><span class="pop-row-sub">No bookings yet.</span></div>
                                <?php else: ?>
                                    <?php foreach ($hoverAllBookings as $hb): ?>
                                        <div class="pop-row">
                                            <div class="pop-row-main">
                                                <div class="pop-row-title">
    <span class="mono"><?= esc($hb['booking_reference']) ?></span>
    ·
    <?= esc(
        !empty($hb['passenger_names'])
            ? $hb['passenger_names']
            : (($hb['account_holder'] ?? 'Guest') . ' (account holder)')
    ) ?>
</div>
                                                <div class="pop-row-sub"><?= esc($hb['train_number']) ?> · <?= ucfirst(esc($hb['booking_status'])) ?></div>
                                            </div>
                                            <div class="pop-row-right">RM <?= number_format($hb['total_amount'], 0) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Confirmed Bookings -->
                    <div class="panel kpi-card" data-kpi-id="kpi-confirmed">
                        <div class="kpi-top">
                            <span class="kpi-label">Confirmed Bookings</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot green"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($confirmedBookings) ?></div>
                        <div class="kpi-sub">
                            <span><?= $confirmedPct ?>% confirmation rate</span>
                            <span class="kpi-hint">Hover: Recent 10</span>
                        </div>

                        <div class="kpi-popover">
                            <div class="pop-head">
                                <span>10 Most Recent Confirmed</span>
                                <span class="mono" style="color:var(--accent-text);"><?= $confirmedPct ?>%</span>
                            </div>
                            <div class="pop-list">
                                <?php if (empty($hoverConfirmedBookings)): ?>
                                    <div class="pop-row"><span class="pop-row-sub">No confirmed bookings.</span></div>
                                <?php else: ?>
                                    <?php foreach ($hoverConfirmedBookings as $hc): ?>
                                        <div class="pop-row">
                                            <div class="pop-row-main">
                                                <div class="pop-row-title">
    <span class="mono"><?= esc($hc['booking_reference']) ?></span>
    ·
    <?= esc(
        !empty($hc['passenger_names'])
            ? $hc['passenger_names']
            : (($hc['account_holder'] ?? 'Guest') . ' (account holder)')
    ) ?>
</div>
                                                <div class="pop-row-sub"><?= esc($hc['origin']) ?> &rarr; <?= esc($hc['destination']) ?></div>
                                            </div>
                                            <div class="pop-row-right" style="color:var(--accent-text);">RM <?= number_format($hc['total_amount'], 2) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Cancelled Bookings -->
                    <div class="panel kpi-card" data-kpi-id="kpi-cancelled">
                        <div class="kpi-top">
                            <span class="kpi-label">Cancelled Bookings</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot red"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($cancelledBookings) ?></div>
                        <div class="kpi-sub">
                            <span><?= $cancelledPct ?>% cancellation rate</span>
                            <span class="kpi-hint">Hover: Recent 10</span>
                        </div>

                        <div class="kpi-popover">
                            <div class="pop-head">
                                <span>10 Most Recent Cancelled</span>
                                <span class="mono" style="color:var(--danger-text);">-RM <?= number_format($cancelledRevenue, 0) ?></span>
                            </div>
                            <div class="pop-list">
                                <?php if (empty($hoverCancelledBookings)): ?>
                                    <div class="pop-row"><span class="pop-row-sub">No cancelled bookings.</span></div>
                                <?php else: ?>
                                    <?php foreach ($hoverCancelledBookings as $hx): ?>
                                        <div class="pop-row">
                                            <div class="pop-row-main">
                                                <div class="pop-row-title">
    <span class="mono"><?= esc($hx['booking_reference']) ?></span>
    ·
    <?= esc(
        !empty($hx['passenger_names'])
            ? $hx['passenger_names']
            : (($hx['account_holder'] ?? 'Guest') . ' (account holder)')
    ) ?>
</div>
                                                <div class="pop-row-sub"><?= esc($hx['train_number']) ?> · <?= date('M d, H:i', strtotime($hx['booking_date'])) ?></div>
                                            </div>
                                            <div class="pop-row-right" style="color:var(--danger-text);">-RM <?= number_format($hx['total_amount'], 2) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- 5. Total Revenue (with SVG Revenue Diagram on Hover) -->
                    <div class="panel kpi-card" data-kpi-id="kpi-revenue">
                        <div class="kpi-top">
                            <span class="kpi-label">Total Revenue</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot green"></span>
                            </div>
                        </div>
                        <div class="kpi-val">RM <?= number_format($totalRevenue, 2) ?></div>
                        <div class="kpi-sub">
                            <span>From confirmed bookings</span>
                            <span class="kpi-hint">Hover: Diagram</span>
                        </div>

                        <div class="kpi-popover">
                            <div class="pop-head">
                                <span>Revenue vs Cancelled Diagram</span>
                                <span class="mono" style="color:var(--accent-text);">Avg RM <?= number_format($avgTicketFare, 0) ?></span>
                            </div>
                            <?php
                            $popMaxRev = 1;
                            foreach ($dailySeries as $dr) {
                                $popMaxRev = max($popMaxRev, (float)$dr['confirmed_rev'], (float)$dr['cancelled_rev']);
                            }
                            ?>
                            <svg viewBox="0 0 340 92" style="width:100%;height:92px;display:block;margin-bottom:8px;">
                                <?php
                                $nDays = max(1, count($dailySeries));
                                $slotW = 340 / $nDays;
                                foreach ($dailySeries as $idx => $dr):
                                    $cH = round(((float)$dr['confirmed_rev'] / $popMaxRev) * 66);
                                    $xH = round(((float)$dr['cancelled_rev'] / $popMaxRev) * 66);
                                    $bx = $idx * $slotW + 4;
                                    $bw = max(6, ($slotW - 10) / 2);
                                ?>
                                    <rect x="<?= round($bx, 1) ?>" y="<?= 74 - $cH ?>" width="<?= round($bw, 1) ?>" height="<?= max(2, $cH) ?>" rx="2" fill="var(--accent)" />
                                    <rect x="<?= round($bx + $bw + 2, 1) ?>" y="<?= 74 - $xH ?>" width="<?= round($bw, 1) ?>" height="<?= max(2, $xH) ?>" rx="2" fill="var(--danger)" opacity="0.85" />
                                    <text
                                        x="<?= round($bx + $bw, 1) ?>"
                                        y="88"
                                        text-anchor="middle"
                                        font-size="8.5"
                                        fill="var(--ink-muted)"
                                        font-family="IBM Plex Mono, monospace"
                                    >
                                        <?= date('d', strtotime($dr['day'])) ?>
                                    </text>
                                <?php endforeach; ?>
                            </svg>
                            <div class="pop-row">
                                <div class="pop-row-main"><div class="pop-row-title">Confirmed Revenue</div></div>
                                <div class="pop-row-right" style="color:var(--accent-text);">RM <?= number_format($totalRevenue, 2) ?></div>
                            </div>
                            <div class="pop-row" style="margin-top:4px;">
                                <div class="pop-row-main"><div class="pop-row-title">Cancelled Value</div></div>
                                <div class="pop-row-right" style="color:var(--danger-text);">-RM <?= number_format($cancelledRevenue, 2) ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- 6. Seat Occupancy (with SVG Occupancy Diagram on Hover) -->
                    <div class="panel kpi-card" data-kpi-id="kpi-occupancy">
                        <div class="kpi-top">
                            <span class="kpi-label">Seat Occupancy</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot amber"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= $seatOccupancy ?>%</div>
                        <div class="kpi-sub">
                            <span><?= $occupiedSeats ?> of <?= $totalSeats ?> seats occupied</span>
                            <span class="kpi-hint">Hover: Diagram</span>
                        </div>

                        <div class="kpi-popover">
                            <div class="pop-head">
                                <span>Seat Utilization Diagram</span>
                                <span class="mono"><?= $occupiedSeats ?> / <?= $totalSeats ?></span>
                            </div>
                            <div style="display:flex;align-items:center;gap:14px;margin-bottom:10px;">
                                <?php
                                $pR = 26;
                                $pC = 2 * M_PI * $pR;
                                $pOff = $pC * (1 - ($seatOccupancy / 100));
                                ?>
                                <svg viewBox="0 0 68 68" style="width:64px;height:64px;transform:rotate(-90deg);flex-shrink:0;">
                                    <circle cx="34" cy="34" r="<?= $pR ?>" fill="none" stroke="var(--surface-alt)" stroke-width="8" />
                                    <circle cx="34" cy="34" r="<?= $pR ?>" fill="none" stroke="var(--accent)" stroke-width="8" stroke-linecap="round"
                                            stroke-dasharray="<?= round($pC, 2) ?>" stroke-dashoffset="<?= round($pOff, 2) ?>" />
                                </svg>
                                <div style="font-size:11.5px;line-height:1.55;">
                                    <div><strong style="color:var(--accent-text);"><?= number_format($occupiedSeats) ?></strong> Occupied</div>
                                    <div><strong><?= number_format($availableSeats) ?></strong> Available</div>
                                    <div><strong style="color:var(--danger-text);"><?= number_format($unavailableSeats) ?></strong> Maintenance</div>
                                </div>
                            </div>
                            <div class="occ-bars" style="margin-top:0;">
                                <?php foreach (array_slice($trainOccupancy, 0, 4) as $to): ?>
                                    <?php $pct = $to['total_seats'] > 0 ? round(($to['occ_seats'] / $to['total_seats']) * 100, 1) : 0; ?>
                                    <div class="occ-bar-item">
                                        <div class="occ-bar-top">
                                            <span class="mono"><?= esc($to['train_number']) ?></span>
                                            <span><?= $pct ?>% (<?= (int)$to['occ_seats'] ?>/<?= (int)$to['total_seats'] ?>)</span>
                                        </div>
                                        <div class="occ-bar-track"><div class="occ-bar-fill" style="width:<?= $pct ?>%;"></div></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Section 2: Analytics Row (Revenue Trend Graph, Status/Cancelled Breakdown, Seat Occupancy Diagram) -->
            <section class="dash-section" data-section-id="sec-analytics">
                <div id="analyticsGrid" class="analytics-grid">
                    <!-- Panel A: Revenue & Cancelled Trend Graph -->
                    <div class="panel" data-ana-id="ana-revenue">
                        <div class="panel-head-row">
                            <div>
                                <div class="panel-title">Revenue &amp; Cancelled Graph</div>
                                <div class="panel-sub" style="margin-bottom:8px;">Daily confirmed revenue vs cancelled value</div>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag panel">⋮⋮</span>
                            </div>
                        </div>

                        <div class="rev-chart-wrap">
                            <div id="revHoverTip" class="rev-tooltip">Hover bars for day details</div>
                            <?php
                            $maxDayRev = 1;
                            foreach ($dailySeries as $dr) {
                                $maxDayRev = max($maxDayRev, (float)$dr['confirmed_rev'], (float)$dr['cancelled_rev']);
                            }
                            ?>
                            <svg viewBox="0 0 420 112" style="width:100%;height:112px;display:block;">
                                <line x1="0" y1="88" x2="420" y2="88" stroke="var(--border)" stroke-width="1" />
                                <?php
                                $countDays = max(1, count($dailySeries));
                                $colW = 420 / $countDays;
                                foreach ($dailySeries as $i => $dRow):
                                    $confH = round(((float)$dRow['confirmed_rev'] / $maxDayRev) * 68);
                                    $cancH = round(((float)$dRow['cancelled_rev'] / $maxDayRev) * 68);
                                    $gx = $i * $colW + 5;
                                    $barW = max(6, min(14, ($colW - 12) / 2));
                                    $dayLabel = date('M d', strtotime($dRow['day']));
                                ?>
                                    <g class="rev-bar-group"
                                       data-day="<?= esc($dayLabel) ?>"
                                       data-conf="<?= number_format((float)$dRow['confirmed_rev'], 2) ?>"
                                       data-canc="<?= number_format((float)$dRow['cancelled_rev'], 2) ?>"
                                       data-cnt="<?= (int)$dRow['confirmed_cnt'] ?>/<?= (int)$dRow['cancelled_cnt'] ?>">
                                        <rect x="<?= round($gx, 1) ?>" y="<?= 88 - max(2, $confH) ?>" width="<?= round($barW, 1) ?>" height="<?= max(2, $confH) ?>" rx="3" fill="var(--accent)" />
                                        <rect x="<?= round($gx + $barW + 2, 1) ?>" y="<?= 88 - max(2, $cancH) ?>" width="<?= round($barW, 1) ?>" height="<?= max(2, $cancH) ?>" rx="3" fill="var(--danger)" opacity="0.85" />
                                        <text
                                            x="<?= round($gx + $barW, 1) ?>"
                                            y="104"
                                            text-anchor="middle"
                                            font-size="9.5"
                                            fill="var(--ink-muted)"
                                            font-family="IBM Plex Mono, monospace"
                                        >
                                            <?= date('d/m', strtotime($dRow['day'])) ?>
                                        </text>
                                    </g>
                                <?php endforeach; ?>
                            </svg>
                        </div>
                        <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--ink-soft);margin-top:4px;padding-top:6px;border-top:1px solid var(--border);">
                            <span><span class="kpi-dot green" style="display:inline-block;margin-right:4px;"></span>Confirmed: <strong>RM <?= number_format($totalRevenue, 0) ?></strong></span>
                            <span><span class="kpi-dot red" style="display:inline-block;margin-right:4px;"></span>Cancelled: <strong>RM <?= number_format($cancelledRevenue, 0) ?></strong></span>
                        </div>
                    </div>

                    <!-- Panel B: Booking Status Distribution -->
                    <div class="panel" data-ana-id="ana-status">
                        <div class="panel-head-row">
                            <div>
                                <div class="panel-title">Bookings &amp; Cancellations</div>
                                <div class="panel-sub" style="margin-bottom:10px;"><?= number_format($totalBookings) ?> total reservations</div>
                            </div>
                            <span class="panel-grip" title="Drag panel">⋮⋮</span>
                        </div>

                        <div class="segmented-bar" style="margin-bottom:12px;">
                            <div class="seg-confirmed" style="width: <?= $confirmedPct ?>%"></div>
                            <div class="seg-pending" style="width: <?= $pendingPct ?>%"></div>
                            <div class="seg-cancelled" style="width: <?= $cancelledPct ?>%"></div>
                        </div>

                        <div class="legend-row">
                            <div class="legend-item">
                                <div class="l-head"><span class="kpi-dot green"></span> Confirmed</div>
                                <div class="l-val"><?= number_format($confirmedBookings) ?> <span style="font-size:11px;font-weight:500;color:var(--ink-muted)">(<?= $confirmedPct ?>%)</span></div>
                            </div>
                            <div class="legend-item">
                                <div class="l-head"><span class="kpi-dot amber"></span> Pending</div>
                                <div class="l-val"><?= number_format($pendingBookings) ?> <span style="font-size:11px;font-weight:500;color:var(--ink-muted)">(<?= $pendingPct ?>%)</span></div>
                            </div>
                            <div class="legend-item">
                                <div class="l-head"><span class="kpi-dot red"></span> Cancelled</div>
                                <div class="l-val"><?= number_format($cancelledBookings) ?> <span style="font-size:11px;font-weight:500;color:var(--ink-muted)">(<?= $cancelledPct ?>%)</span></div>
                            </div>
                        </div>
                    </div>

                    <!-- Panel C: Seat Occupancy Diagram -->
                    <div class="panel" data-ana-id="ana-fleet">
                        <div class="panel-head-row">
                            <div>
                                <div class="panel-title">Seat Occupancy Diagram</div>
                                <div class="panel-sub" style="margin-bottom:8px;"><?= $activeTrains ?> active trains · <?= number_format($totalSeats) ?> seats</div>
                            </div>
                            <span class="panel-grip" title="Drag panel">⋮⋮</span>
                        </div>

                        <?php
                        $radius = 32;
                        $circumference = 2 * M_PI * $radius;
                        $offset = $circumference * (1 - ($seatOccupancy / 100));
                        ?>
                        <div style="display:flex;align-items:center;gap:14px;">
                            <svg class="gauge-svg" viewBox="0 0 80 80" style="width:76px;height:76px;">
                                <circle class="gauge-bg" cx="40" cy="40" r="<?= $radius ?>" stroke-width="8" />
                                <circle class="gauge-fill" cx="40" cy="40" r="<?= $radius ?>" stroke-width="8"
                                        stroke-dasharray="<?= round($circumference, 2) ?>"
                                        stroke-dashoffset="<?= round($offset, 2) ?>" />
                            </svg>
                            <div style="flex:1;min-width:0;">
                                <div class="occ-bars" style="margin-top:0;">
                                    <?php foreach (array_slice($trainOccupancy, 0, 3) as $to): ?>
                                        <?php $pct = $to['total_seats'] > 0 ? round(($to['occ_seats'] / $to['total_seats']) * 100, 1) : 0; ?>
                                        <div class="occ-bar-item">
                                            <div class="occ-bar-top">
                                                <span class="mono"><?= esc($to['train_number']) ?></span>
                                                <span><?= $pct ?>%</span>
                                            </div>
                                            <div class="occ-bar-track"><div class="occ-bar-fill" style="width:<?= $pct ?>%;"></div></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Section 3: Recent Booking Activity -->
            <section class="dash-section" data-section-id="sec-bookings">
                <div class="panel table-panel">
                    <div class="table-toolbar">
                        <div>
                            <div class="panel-title" style="display:flex;align-items:center;gap:8px;">Recent Booking Activity <span class="panel-grip" title="Drag section">⋮⋮</span></div>
                            <div class="panel-sub" style="margin-bottom:0;">Filter by status or search passenger, reference, or train</div>
                        </div>
                        <div class="filter-controls">
                            <input type="text" id="bookingSearch" class="search-input" placeholder="Search ref, passenger, train...">
                            <button type="button" class="filter-pill active" data-status="all">All</button>
                            <button type="button" class="filter-pill" data-status="confirmed">Confirmed</button>
                            <button type="button" class="filter-pill" data-status="pending">Pending</button>
                            <button type="button" class="filter-pill" data-status="cancelled">Cancelled</button>
                        </div>
                    </div>

                    <?php if (empty($recentBookings)): ?>
                        <div class="empty-state">
                            No bookings recorded yet. Run <a href="setup_crs_database.php" style="color:var(--accent);">setup_crs_database.php</a> to load sample records.
                        </div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table id="bookingsTable">
                                <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Passenger</th>
                                        <th>Train & Route</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Booked At</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentBookings as $b): ?>
                                        <?php $statusVal = strtolower($b['booking_status']); ?>
                                        <tr data-status="<?= esc($statusVal) ?>">
                                            <td class="mono"><?= esc($b['booking_reference']) ?></td>
                                            <td>
                                                <?php if (!empty($b['passenger_names'])): ?>
                                                    <div style="font-weight:600;color:var(--ink);"><?= esc($b['passenger_names']) ?></div>
                                                    <div style="font-size:12px;color:var(--ink-muted);"><?= (int)$b['passenger_count'] ?> passenger(s)</div>
                                                <?php else: ?>
                                                    <div style="font-weight:600;color:var(--ink);"><?= esc($b['account_holder'] ?? 'Unknown account holder') ?></div>
                                                    <div style="font-size:12px;color:var(--ink-muted);">Account holder · Passenger record unavailable</div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="font-weight:500;">
                                                    <?= esc($b['train_name']) ?>
                                                    <span class="tag" style="margin-left:4px;"><?= esc($b['train_number']) ?></span>
                                                </div>
                                                <div style="font-size:12px;color:var(--ink-muted);"><?= esc($b['origin']) ?> &rarr; <?= esc($b['destination']) ?></div>
                                            </td>
                                            <td class="mono">RM <?= number_format($b['total_amount'], 2) ?></td>
                                            <td>
                                                <span class="status-badge status-<?= esc($statusVal) ?>"><?= esc($statusVal) ?></span>
                                            </td>
                                            <td class="mono" style="color:var(--ink-soft);">
                                                <?= date('M d, Y H:i', strtotime($b['booking_date'])) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <button type="button" id="showMoreRow" class="show-more-row" style="display:none;"></button>
                            <div id="noMatchRow" class="empty-state" style="display:none;">No bookings match your current filter.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

        </div>
    </div>
<?php require __DIR__ . '/../app/views/partials/admin_end.php'; ?>

<script>
    // 1. Dynamic Drag-and-Drop Panel & Section Placement
    // 3. Dynamic Drag-and-Drop Panel & Section Placement
    const toggleEditLayout = document.getElementById('toggleEditLayout');
    const resetLayoutBtn = document.getElementById('resetLayoutBtn');
    const sectionsStack = document.getElementById('sectionsStack');
    const kpiGrid = document.getElementById('kpiGrid');
    const analyticsGrid = document.getElementById('analyticsGrid');

    let editMode = false;

    function makeSortable(container, itemSelector, attrName, storageKey) {
        const items = Array.from(container.querySelectorAll(`:scope > ${itemSelector}`));

        // Restore saved order
        const savedOrder = JSON.parse(localStorage.getItem(storageKey) || 'null');
        if (Array.isArray(savedOrder)) {
            savedOrder.forEach(id => {
                const match = items.find(el => el.getAttribute(attrName) === id);
                if (match) container.appendChild(match);
            });
        }

        let draggedEl = null;

        container.addEventListener('dragstart', (e) => {
            if (!editMode) { e.preventDefault(); return; }
            const target = e.target.closest(itemSelector);
            if (!target || target.parentElement !== container) return;
            draggedEl = target;
            target.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
        });

        container.addEventListener('dragend', () => {
            if (draggedEl) {
                draggedEl.classList.remove('dragging');
                draggedEl = null;
            }
            container.querySelectorAll(itemSelector).forEach(el => el.classList.remove('drag-over'));
            const currentOrder = Array.from(container.querySelectorAll(`:scope > ${itemSelector}`))
                .map(el => el.getAttribute(attrName));
            localStorage.setItem(storageKey, JSON.stringify(currentOrder));
        });

        container.addEventListener('dragover', (e) => {
            if (!editMode || !draggedEl) return;
            e.preventDefault();
            const overEl = e.target.closest(itemSelector);
            if (!overEl || overEl === draggedEl || overEl.parentElement !== container) return;

            container.querySelectorAll(itemSelector).forEach(el => el.classList.remove('drag-over'));
            overEl.classList.add('drag-over');

            const rect = overEl.getBoundingClientRect();
            const isAfter = (e.clientY - rect.top) > (rect.height / 2) || (e.clientX - rect.left) > (rect.width / 2);
            if (isAfter) {
                container.insertBefore(draggedEl, overEl.nextSibling);
            } else {
                container.insertBefore(draggedEl, overEl);
            }
        });
    }

    makeSortable(sectionsStack, '.dash-section', 'data-section-id', 'crs_m6_sec_order');
    makeSortable(kpiGrid, '.panel', 'data-kpi-id', 'crs_m6_kpi_order');
    makeSortable(analyticsGrid, '.panel', 'data-ana-id', 'crs_m6_ana_order');

    function setDraggableState(enabled) {
        editMode = enabled;
        document.body.classList.toggle('edit-layout', enabled);
        toggleEditLayout.classList.toggle('active', enabled);
        document.querySelectorAll('#sectionsStack > .dash-section, #kpiGrid > .panel, #analyticsGrid > .panel')
            .forEach(el => el.setAttribute('draggable', enabled ? 'true' : 'false'));
    }

    toggleEditLayout.addEventListener('click', () => {
        setDraggableState(!editMode);
    });

    resetLayoutBtn.addEventListener('click', () => {
        localStorage.removeItem('crs_m6_sec_order');
        localStorage.removeItem('crs_m6_kpi_order');
        localStorage.removeItem('crs_m6_ana_order');
        location.reload();
    });

    // 4. Live Clock
    const clockEl = document.getElementById('liveClock');
    function updateClock() {
        const now = new Date();
        const pad = n => String(n).padStart(2, '0');
        clockEl.textContent = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())} ${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
    }
    setInterval(updateClock, 1000);

    // 5. Interactive Table Search, Status Filter & Show-5-More Pagination
    const searchInput = document.getElementById('bookingSearch');
    const filterButtons = document.querySelectorAll('.filter-pill');
    const tableRows = document.querySelectorAll('#bookingsTable tbody tr');
    const showMoreRow = document.getElementById('showMoreRow');
    const noMatchRow = document.getElementById('noMatchRow');
    const defaultRowsPref = parseInt(localStorage.getItem('crs_m6_default_rows') || '5', 10) || 5;
    let activeStatus = 'all';
    let visibleLimit = defaultRowsPref;

    // Sync custom admin profile ring/title from Profile Customizer
    try {
        const prof = JSON.parse(localStorage.getItem('crs_m6_profile_prefs') || 'null');
        if (prof) {
            if (prof.title) {
                const roleEl = document.getElementById('sidebarCustomRole');
                if (roleEl) roleEl.textContent = prof.title;
            }
            if (prof.ringColor) {
                const avBox = document.getElementById('sidebarAvatarBox');
                if (avBox) avBox.style.borderColor = prof.ringColor;
            }
        }
    } catch (_) {}

    function filterBookings() {
        const query = (searchInput?.value || '').trim().toLowerCase();
        const matchingRows = [];

        tableRows.forEach(row => {
            const status = row.getAttribute('data-status');
            const text = row.textContent.toLowerCase();
            const matchesStatus = activeStatus === 'all' || status === activeStatus;
            const matchesQuery = !query || text.includes(query);

            if (matchesStatus && matchesQuery) {
                matchingRows.push(row);
            } else {
                row.style.display = 'none';
            }
        });

        matchingRows.forEach((row, index) => {
            row.style.display = index < visibleLimit ? '' : 'none';
        });

        if (noMatchRow) {
            noMatchRow.style.display = matchingRows.length === 0 ? 'block' : 'none';
        }

        if (showMoreRow) {
            const total = matchingRows.length;
            if (total <= defaultRowsPref) {
                showMoreRow.style.display = 'none';
            } else if (visibleLimit < total) {
                const nextBatch = Math.min(5, total - visibleLimit);
                const remaining = total - visibleLimit;
                showMoreRow.style.display = 'flex';
                showMoreRow.textContent = `Show ${nextBatch} more (${remaining} remaining) ↓`;
            } else {
                showMoreRow.style.display = 'flex';
                showMoreRow.textContent = `Showing all ${total} bookings · Show first ${defaultRowsPref} ↑`;
            }
        }
    }

    if (showMoreRow) {
        showMoreRow.addEventListener('click', () => {
            const query = (searchInput?.value || '').trim().toLowerCase();
            const totalMatching = Array.from(tableRows).filter(row => {
                const status = row.getAttribute('data-status');
                const text = row.textContent.toLowerCase();
                return (activeStatus === 'all' || status === activeStatus) && (!query || text.includes(query));
            }).length;

            if (visibleLimit < totalMatching) {
                visibleLimit += 5;
            } else {
                visibleLimit = defaultRowsPref;
            }
            filterBookings();
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            visibleLimit = defaultRowsPref;
            filterBookings();
        });
    }

    filterButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            filterButtons.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            activeStatus = btn.getAttribute('data-status');
            visibleLimit = defaultRowsPref;
            filterBookings();
        });
    });

    // 6. Smart Edge-Clamping for KPI Hover Popovers + Revenue Graph Tooltips
    document.querySelectorAll('.kpi-card').forEach(card => {
        card.addEventListener('mouseenter', () => {
            const pop = card.querySelector('.kpi-popover');
            if (!pop) return;
            pop.classList.remove('align-right');
            const rect = card.getBoundingClientRect();
            if (rect.left + 400 > window.innerWidth) {
                pop.classList.add('align-right');
            }
        });
    });

    const revHoverTip = document.getElementById('revHoverTip');
    document.querySelectorAll('.rev-bar-group').forEach(grp => {
        grp.addEventListener('mouseenter', () => {
            if (!revHoverTip) return;
            const d = grp.getAttribute('data-day');
            const conf = grp.getAttribute('data-conf');
            const canc = grp.getAttribute('data-canc');
            const cnt = grp.getAttribute('data-cnt');
            revHoverTip.textContent = `${d}: +RM ${conf} | -RM ${canc} (${cnt})`;
        });
    });

    filterBookings();
</script>
</body>
</html>
