<?php
// public/admin-dashboard.php - Fully Dynamic Admin Dashboard (M6)
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';

// Strict Role-Based Access Control: Admin only (starts hardened session internally)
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

    // 8. Seat Occupancy Rate calculation + Per-Train Occupancy Breakdown
    // Scope: available physical seats across active/upcoming schedules ('scheduled', 'delayed'),
    // counting distinct (schedule_id, seat_id) slots so numerator and denominator share the same domain.
    $activeSchedulesCount = 0;
    $totalSeats = 0;
    $occupiedSeats = 0;
    $unavailableSeats = 0;
    $seatOccupancy = 0.0;
    $trainOccupancy = [];

    $tableCheck = $pdo->query("SHOW TABLES LIKE 'seats'")->fetch();
    if ($tableCheck) {
        $unavailableSeats = (int)$pdo->query("SELECT COUNT(*) FROM seats WHERE status = 'unavailable'")->fetchColumn();
        $schedulesCheck = $pdo->query("SHOW TABLES LIKE 'schedules'")->fetch();
        $coachesCheck = $pdo->query("SHOW TABLES LIKE 'coaches'")->fetch();
        $allocCheck = $pdo->query("SHOW TABLES LIKE 'seat_allocations'")->fetch();

        if ($schedulesCheck && $coachesCheck) {
            $activeSchedulesCount = (int)$pdo->query("SELECT COUNT(*) FROM schedules WHERE status IN ('scheduled', 'delayed')")->fetchColumn();
            $totalSeats = (int)$pdo->query("
                SELECT COUNT(DISTINCT CONCAT(s.schedule_id, ':', se.seat_id))
                FROM schedules s
                JOIN coaches co ON co.train_id = s.train_id
                JOIN seats se ON se.coach_id = co.coach_id
                WHERE s.status IN ('scheduled', 'delayed')
                  AND se.status = 'available'
            ")->fetchColumn();

            if ($allocCheck && $totalSeats > 0) {
                $occupiedSeats = (int)$pdo->query("
                    SELECT COUNT(DISTINCT CONCAT(sa.schedule_id, ':', sa.seat_id))
                    FROM seat_allocations sa
                    JOIN schedules s ON s.schedule_id = sa.schedule_id
                    JOIN coaches co ON co.train_id = s.train_id
                    JOIN seats se ON se.seat_id = sa.seat_id AND se.coach_id = co.coach_id
                    WHERE sa.allocation_status = 'confirmed'
                      AND s.status IN ('scheduled', 'delayed')
                      AND se.status = 'available'
                ")->fetchColumn();

                try {
                    $trainOccStmt = $pdo->query("
                        SELECT t.train_number, t.train_name,
                               COUNT(DISTINCT CONCAT(s.schedule_id, ':', se.seat_id)) AS total_seats,
                               COUNT(DISTINCT CASE
                                   WHEN sa.allocation_status = 'confirmed'
                                   THEN CONCAT(sa.schedule_id, ':', se.seat_id)
                               END) AS occ_seats
                        FROM trains t
                        JOIN schedules s ON s.train_id = t.train_id AND s.status IN ('scheduled', 'delayed')
                        JOIN coaches co ON co.train_id = t.train_id
                        JOIN seats se ON se.coach_id = co.coach_id AND se.status = 'available'
                        LEFT JOIN seat_allocations sa
                               ON sa.schedule_id = s.schedule_id
                              AND sa.seat_id = se.seat_id
                              AND sa.allocation_status = 'confirmed'
                        GROUP BY t.train_id, t.train_number, t.train_name
                        HAVING total_seats > 0
                        ORDER BY (occ_seats / total_seats) DESC, occ_seats DESC, t.train_number ASC
                        LIMIT 5
                    ");
                    $trainOccupancy = $trainOccStmt->fetchAll();
                } catch (Throwable $e) {
                    error_log('CRS M6 Per-Train Occupancy Query Error: ' . $e->getMessage());
                    $trainOccupancy = [];
                }
            }
        } else {
            $totalSeats = (int)$pdo->query("SELECT COUNT(*) FROM seats WHERE status = 'available'")->fetchColumn();
            $occupiedSeats = 0;
        }

        $occupiedSeats = min($occupiedSeats, $totalSeats);
        $seatOccupancy = $totalSeats > 0 ? min(100.0, max(0.0, round(($occupiedSeats / $totalSeats) * 100, 1))) : 0.0;
    }
    $availableSeats = max(0, $totalSeats - $occupiedSeats);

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
            u.full_name AS passenger_name,
            u.email AS passenger_email,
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

    // 12. Pending Enquiries badge count (links to dedicated admin-enquiries.php)
    $pendingEnquiriesCount = 0;
    if ($pdo->query("SHOW TABLES LIKE 'enquiries'")->fetch()) {
        $pendingEnquiriesCount = (int)$pdo->query("SELECT COUNT(*) FROM enquiries WHERE status = 'pending'")->fetchColumn();
    }

} catch (PDOException $e) {
    error_log('CRS M6 Admin Dashboard Error: ' . $e->getMessage());
    http_response_code(500);
    die("Unable to load dashboard metrics right now. Please try again later.");
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | CRS</title>
    <script>
        (function () {
            let saved = localStorage.getItem('crs_m6_theme') || 'light';
            if (saved === 'light-dark') saved = 'snowy';
            if (saved === 'cream') saved = 'lofi';
            document.documentElement.setAttribute('data-theme', saved);
            if (localStorage.getItem('crs_m6_bg_off') === '1') {
                document.documentElement.classList.add('bg-disabled');
            }
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700&family=IBM+Plex+Mono:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Theme 1: Hypnotic White (Blurred Halftone Background) */
        :root, [data-theme="light"] {
            --bg: #ededed;
            --surface: rgba(255, 255, 255, 0.86);
            --surface-alt: rgba(244, 244, 245, 0.90);
            --ink: #111827;
            --ink-soft: #4b5563;
            --ink-muted: #71717a;
            --border: #d4d4d8;
            --row-border: #e4e4e7;
            --grid-dot: transparent;
            --accent: #059669;
            --accent-hover: #047857;
            --accent-soft: #dcfce7;
            --accent-text: #166534;
            --danger: #dc2626;
            --danger-soft: #fee2e2;
            --danger-text: #991b1b;
            --warn: #d97706;
            --warn-soft: #fef3c7;
            --warn-text: #92400e;
            --brand-bg: #111827;
            --brand-ink: #ffffff;
            --sidebar-w: 248px;
        }

        /* Theme 2: Chill Lofi (Replaces Cream, Blurred Lofi Studio GIF) */
        [data-theme="lofi"] {
            --bg: #1b120e;
            --surface: rgba(34, 22, 17, 0.80);
            --surface-alt: rgba(52, 33, 25, 0.86);
            --ink: #fef3e2;
            --ink-soft: #e0bfa4;
            --ink-muted: #b08a6f;
            --border: rgba(245, 169, 108, 0.24);
            --row-border: rgba(245, 169, 108, 0.13);
            --grid-dot: transparent;
            --accent: #fb923c;
            --accent-hover: #ea580c;
            --accent-soft: rgba(251, 146, 60, 0.18);
            --accent-text: #fdba74;
            --danger: #f43f5e;
            --danger-soft: rgba(244, 63, 94, 0.18);
            --danger-text: #fda4af;
            --warn: #fbbf24;
            --warn-soft: rgba(251, 191, 36, 0.18);
            --warn-text: #fde68a;
            --brand-bg: #fb923c;
            --brand-ink: #1b120e;
        }

        /* Theme 5: Cyberpunk (Blurred Synthwave Grid GIF) */
        [data-theme="cyberpunk"] {
            --bg: #090414;
            --surface: rgba(18, 10, 36, 0.80);
            --surface-alt: rgba(31, 16, 58, 0.86);
            --ink: #f8f5ff;
            --ink-soft: #d4b8ff;
            --ink-muted: #9b7fd1;
            --border: rgba(255, 42, 133, 0.30);
            --row-border: rgba(34, 211, 238, 0.14);
            --grid-dot: transparent;
            --accent: #22d3ee;
            --accent-hover: #06b6d4;
            --accent-soft: rgba(34, 211, 238, 0.16);
            --accent-text: #67e8f9;
            --danger: #ff2a85;
            --danger-soft: rgba(255, 42, 133, 0.18);
            --danger-text: #ff8ec2;
            --warn: #facc15;
            --warn-soft: rgba(250, 204, 21, 0.16);
            --warn-text: #fde047;
            --brand-bg: #ff2a85;
            --brand-ink: #ffffff;
        }

        /* Theme 3: Dark Snowy (Blurred Animated GIF Background) */
        [data-theme="snowy"] {
            --bg: #0c131d;
            --surface: rgba(13, 21, 34, 0.78);
            --surface-alt: rgba(23, 35, 54, 0.82);
            --ink: #eef4fb;
            --ink-soft: #b2c5da;
            --ink-muted: #7b94b0;
            --border: rgba(148, 179, 212, 0.22);
            --row-border: rgba(148, 179, 212, 0.12);
            --grid-dot: transparent;
            --accent: #f59e0b;
            --accent-hover: #d97706;
            --accent-soft: rgba(245, 158, 11, 0.18);
            --accent-text: #fcd34d;
            --danger: #f43f5e;
            --danger-soft: rgba(244, 63, 94, 0.18);
            --danger-text: #fda4af;
            --warn: #fbbf24;
            --warn-soft: rgba(251, 191, 36, 0.18);
            --warn-text: #fde68a;
            --brand-bg: #f59e0b;
            --brand-ink: #0c131d;
        }

        /* Theme 4: Festive Black (Blurred Fireworks Background) */
        [data-theme="midnight"] {
            --bg: #030508;
            --surface: rgba(11, 15, 23, 0.84);
            --surface-alt: rgba(18, 24, 36, 0.88);
            --ink: #f8fafc;
            --ink-soft: #94a3b8;
            --ink-muted: #64748b;
            --border: #1e293b;
            --row-border: #151e2e;
            --grid-dot: transparent;
            --accent: #3b82f6;
            --accent-hover: #2563eb;
            --accent-soft: rgba(59, 130, 246, 0.16);
            --accent-text: #93c5fd;
            --danger: #f43f5e;
            --danger-soft: rgba(244, 63, 94, 0.16);
            --danger-text: #fda4af;
            --warn: #f59e0b;
            --warn-soft: rgba(245, 158, 11, 0.16);
            --warn-text: #fcd34d;
            --brand-bg: #3b82f6;
            --brand-ink: #ffffff;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background-color: var(--bg);
            color: var(--ink);
            min-height: 100vh;
            overflow-x: hidden;
            position: relative;
            transition: background-color 0.25s ease, color 0.25s ease;
        }

        h1, h2, h3, .kpi-val, .g-big, .l-val, .brand-mark {
            font-family: 'Space Grotesk', sans-serif;
        }

        .bg-grid {
            position: fixed;
            inset: 0;
            background-image: radial-gradient(var(--grid-dot) 1px, transparent 1px);
            background-size: 24px 24px;
            z-index: 0;
            pointer-events: none;
            transition: opacity 0.3s ease;
        }

        /* Blurred Animated GIF Background for Dark Snowy */
        .snowy-bg {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            opacity: 0;
            overflow: hidden;
            transition: opacity 0.4s ease;
        }

        .snowy-bg::before {
            content: "";
            position: absolute;
            inset: -24px;
            background: url('assets/images/m6-snowy-train.gif') center center / cover no-repeat;
            filter: blur(6px);
            transform: scale(1.05);
        }

        .snowy-bg::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(8, 13, 22, 0.50) 0%, rgba(8, 13, 22, 0.40) 50%, rgba(8, 13, 22, 0.62) 100%);
        }

        [data-theme="snowy"] .snowy-bg {
            opacity: 1;
        }

        /* Blurred Hypnotic White, Chill Lofi, Cyberpunk & Festive Black Backgrounds */
        .hypnotic-bg,
        .lofi-bg,
        .cyberpunk-bg,
        .festive-bg {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            opacity: 0;
            overflow: hidden;
            transition: opacity 0.4s ease;
        }

        .hypnotic-bg::before {
            content: "";
            position: absolute;
            inset: -24px;
            background: url('assets/images/white.gif') center center / cover no-repeat;
            filter: blur(5px);
            transform: scale(1.05);
        }

        .hypnotic-bg::after {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(240, 240, 243, 0.50);
        }

        .lofi-bg::before {
            content: "";
            position: absolute;
            inset: -24px;
            background: url('assets/images/Chill%20lofi%20Background.gif') center center / cover no-repeat, url('../Chill%20lofi%20Background.gif') center center / cover no-repeat;
            filter: blur(5px);
            transform: scale(1.05);
        }

        .lofi-bg::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(24, 14, 10, 0.48) 0%, rgba(28, 16, 12, 0.36) 50%, rgba(18, 10, 8, 0.60) 100%);
        }

        .cyberpunk-bg::before {
            content: "";
            position: absolute;
            inset: -24px;
            background: url('assets/images/cyberpunk%20background.gif') center center / cover no-repeat, url('../cyberpunk%20background.gif') center center / cover no-repeat;
            filter: blur(4px);
            transform: scale(1.05);
        }

        .cyberpunk-bg::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(11, 4, 24, 0.46) 0%, rgba(16, 6, 34, 0.32) 50%, rgba(8, 3, 18, 0.58) 100%);
        }

        .festive-bg::before {
            content: "";
            position: absolute;
            inset: -24px;
            background: url('assets/images/black.gif') center center / cover no-repeat;
            filter: blur(4px);
            transform: scale(1.05);
        }

        .festive-bg::after {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(3, 5, 8, 0.30);
        }

        [data-theme="light"] .hypnotic-bg,
        [data-theme="lofi"] .lofi-bg,
        [data-theme="cyberpunk"] .cyberpunk-bg,
        [data-theme="midnight"] .festive-bg {
            opacity: 1;
        }

        [data-theme="light"] .bg-grid,
        [data-theme="lofi"] .bg-grid,
        [data-theme="snowy"] .bg-grid,
        [data-theme="cyberpunk"] .bg-grid,
        [data-theme="midnight"] .bg-grid {
            opacity: 0;
        }

        [data-theme="light"] .panel,
        [data-theme="light"] .sidebar,
        [data-theme="light"] .dock-handle,
        [data-theme="light"] .dock-body,
        [data-theme="light"] .clock-pill,
        [data-theme="light"] .kpi-popover,
        [data-theme="lofi"] .panel,
        [data-theme="lofi"] .sidebar,
        [data-theme="lofi"] .dock-handle,
        [data-theme="lofi"] .dock-body,
        [data-theme="lofi"] .clock-pill,
        [data-theme="lofi"] .kpi-popover,
        [data-theme="snowy"] .panel,
        [data-theme="snowy"] .sidebar,
        [data-theme="snowy"] .dock-handle,
        [data-theme="snowy"] .dock-body,
        [data-theme="snowy"] .clock-pill,
        [data-theme="snowy"] .kpi-popover,
        [data-theme="cyberpunk"] .panel,
        [data-theme="cyberpunk"] .sidebar,
        [data-theme="cyberpunk"] .dock-handle,
        [data-theme="cyberpunk"] .dock-body,
        [data-theme="cyberpunk"] .clock-pill,
        [data-theme="cyberpunk"] .kpi-popover,
        [data-theme="midnight"] .panel,
        [data-theme="midnight"] .sidebar,
        [data-theme="midnight"] .dock-handle,
        [data-theme="midnight"] .dock-body,
        [data-theme="midnight"] .clock-pill,
        [data-theme="midnight"] .kpi-popover {
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }

        /* Background Off Mode */
        html.bg-disabled .hypnotic-bg,
        html.bg-disabled .lofi-bg,
        html.bg-disabled .snowy-bg,
        html.bg-disabled .cyberpunk-bg,
        html.bg-disabled .festive-bg,
        html.bg-disabled .bg-grid {
            display: none !important;
        }

        /* App Shell & Dynamic Sidebar Placement */
        .app-shell {
            display: flex;
            min-height: 100vh;
            position: relative;
            z-index: 5;
        }

        .sidebar {
            width: var(--sidebar-w);
            background: var(--surface);
            border-right: 1px solid var(--border);
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 20px 14px;
            z-index: 20;
            transition: width 0.25s cubic-bezier(0.22, 1, 0.36, 1), padding 0.25s ease, background-color 0.25s ease, border-color 0.25s ease, left 0.25s ease, right 0.25s ease;
        }

        .main {
            flex: 1;
            width: 100%;
            min-width: 0;
            margin-left: var(--sidebar-w);
            margin-right: 0;
            padding: 16px 24px 20px;
            transition: margin 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        body.sidebar-right .sidebar {
            left: auto;
            right: 0;
            border-right: none;
            border-left: 1px solid var(--border);
        }

        body.sidebar-right .main {
            margin-left: 0;
            margin-right: var(--sidebar-w);
        }

        /* Collapsible Sidebar State */
        body.sidebar-collapsed .sidebar {
            width: 72px;
            padding: 20px 10px;
        }

        body.sidebar-collapsed .main {
            margin-left: 72px;
        }

        body.sidebar-right.sidebar-collapsed .main {
            margin-left: 0;
            margin-right: 72px;
        }

        body.sidebar-collapsed .brand {
            justify-content: center;
            padding: 6px 0 16px;
        }

        body.sidebar-collapsed .brand-mark,
        body.sidebar-collapsed .brand-text,
        body.sidebar-collapsed .nav-group-label,
        body.sidebar-collapsed .nav-label,
        body.sidebar-collapsed .tag,
        body.sidebar-collapsed .admin-meta,
        body.sidebar-collapsed .logout-label {
            display: none;
        }

        body.sidebar-collapsed .nav-link {
            justify-content: center;
            padding: 10px 0;
        }

        body.sidebar-collapsed .admin-user {
            justify-content: center;
            padding: 6px 0 12px;
        }

        body.sidebar-collapsed .btn-logout {
            padding: 9px 0;
        }

        body.sidebar-collapsed .sidebar-collapse-btn svg {
            transform: rotate(180deg);
        }

        body.sidebar-right .sidebar-collapse-btn svg {
            transform: rotate(180deg);
        }

        body.sidebar-right.sidebar-collapsed .sidebar-collapse-btn svg {
            transform: rotate(0deg);
        }

        /* Stationary Handle + Seamless Slide-Out Drawer */
        .dock-handle {
            position: fixed;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            z-index: 70;
            width: 30px;
            height: 44px;
            border: 1px solid var(--border);
            border-right: none;
            border-radius: 10px 0 0 10px;
            background: var(--surface);
            color: var(--ink);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: -4px 6px 18px rgba(0, 0, 0, 0.14);
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.25s ease;
        }

        body.sidebar-right .dock-handle {
            right: auto;
            left: 0;
            border-right: 1px solid var(--border);
            border-left: none;
            border-radius: 0 10px 10px 0;
            box-shadow: 4px 6px 18px rgba(0, 0, 0, 0.14);
        }

        .dock-handle:hover {
            background: var(--surface-alt);
            color: var(--accent);
        }

        .dock-handle svg {
            width: 14px;
            height: 14px;
        }

        .dock-body {
            position: fixed;
            right: 30px;
            top: 50%;
            z-index: 65;
            padding: 16px;
            width: 224px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-right: none;
            border-radius: 12px 0 0 12px;
            box-shadow: -10px 14px 32px rgba(0, 0, 0, 0.18);
            transform-origin: right center;
            transform: translateY(-50%) translateX(16px) scaleX(0.92);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.22s ease, transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.25s ease, border-color 0.25s ease;
        }

        body.sidebar-right .dock-body {
            right: auto;
            left: 30px;
            border-right: 1px solid var(--border);
            border-left: none;
            border-radius: 0 12px 12px 0;
            box-shadow: 10px 14px 32px rgba(0, 0, 0, 0.18);
            transform-origin: left center;
            transform: translateY(-50%) translateX(-16px) scaleX(0.92);
        }

        .side-dock.open .dock-body {
            opacity: 1;
            transform: translateY(-50%) translateX(0) scaleX(1);
            pointer-events: auto;
        }

        .side-dock.open .dock-handle {
            background: var(--surface-alt);
            color: var(--accent);
        }

        .dock-section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--ink-muted);
            margin-bottom: 8px;
        }

        .dock-divider {
            height: 1px;
            background: var(--border);
            margin: 14px 0;
        }

        .theme-list {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .dock-btn {
            display: flex;
            align-items: center;
            gap: 9px;
            width: 100%;
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface-alt);
            color: var(--ink-soft);
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .dock-btn svg {
            width: 15px;
            height: 15px;
            flex-shrink: 0;
        }

        .dock-btn:hover {
            color: var(--ink);
            border-color: var(--accent);
        }

        .dock-btn.active {
            background: var(--accent);
            color: #ffffff;
            border-color: var(--accent);
            font-weight: 600;
        }

        .dock-split {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            margin-bottom: 8px;
        }

        .dock-split .dock-btn {
            justify-content: center;
            padding: 7px 6px;
            font-size: 12px;
        }

        /* Sidebar Content */
        .brand {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 8px 6px 18px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 16px;
        }

        .brand-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .sidebar-collapse-btn {
            width: 28px;
            height: 28px;
            border-radius: 7px;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--ink-soft);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }

        .sidebar-collapse-btn:hover {
            color: var(--ink);
            border-color: var(--accent);
        }

        .sidebar-collapse-btn svg {
            width: 14px;
            height: 14px;
            transition: transform 0.25s ease;
        }

        .brand-mark {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: var(--brand-bg);
            color: var(--brand-ink);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
            letter-spacing: -0.02em;
        }

        .brand-text h2 {
            font-size: 14px;
            font-weight: 700;
            color: var(--ink);
            line-height: 1.2;
        }

        .brand-text span {
            font-size: 11.5px;
            color: var(--ink-muted);
        }

        .nav-group-label {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--ink-muted);
            padding: 12px 10px 6px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 9px 11px;
            border-radius: 8px;
            color: var(--ink-soft);
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 500;
            margin-bottom: 2px;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .nav-link-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .nav-link svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
        }

        .nav-link:hover {
            background: var(--surface-alt);
            color: var(--ink);
        }

        .nav-link.active {
            background: var(--accent-soft);
            color: var(--accent-text);
            font-weight: 600;
        }

        .tag {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 4px;
            background: var(--surface-alt);
            color: var(--ink-soft);
            border: 1px solid var(--border);
        }

        .sidebar-footer {
            border-top: 1px solid var(--border);
            padding-top: 14px;
        }

        .admin-user {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 6px 8px 12px;
        }

        .admin-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .admin-avatar svg {
            width: 18px;
            height: 18px;
        }

        .admin-meta {
            min-width: 0;
        }

        .admin-meta .name {
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .admin-meta .email {
            font-size: 11.5px;
            color: var(--ink-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .btn-logout {
            display: block;
            width: 100%;
            text-align: center;
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--danger);
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-logout:hover {
            background: var(--danger-soft);
            border-color: var(--danger);
        }

        /* Topbar */
        .topbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 14px;
        }

        .topbar h1 {
            font-size: 21px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--ink);
        }

        .topbar p {
            font-size: 12.5px;
            color: var(--ink-soft);
            margin-top: 2px;
        }

        .topbar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .quick-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 10px;
            border-radius: 7px;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--ink-soft);
            text-decoration: none;
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
        }

        .quick-pill:hover {
            border-color: var(--accent);
            color: var(--ink);
            background: var(--surface-alt);
        }

        .clock-pill {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 11.5px;
            color: var(--ink-soft);
            background: var(--surface);
            border: 1px solid var(--border);
            padding: 6px 10px;
            border-radius: 7px;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 7px;
            background: var(--accent);
            color: #ffffff;
            text-decoration: none;
            font-size: 12.5px;
            font-weight: 600;
            transition: background-color 0.15s ease;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
        }

        /* Dynamic Reorderable Sections & Panels (Dashed outline only, zero height shift) */
        .sections-stack {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .dash-section {
            position: relative;
            border-radius: 12px;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }

        body.edit-layout .dash-section {
            outline: 1.5px dashed var(--accent);
            outline-offset: 3px;
            cursor: grab;
        }

        body.edit-layout .panel[draggable="true"] {
            cursor: grab;
            outline: 1.5px dashed var(--accent);
            outline-offset: -1.5px;
        }

        .panel-grip {
            display: none;
            color: var(--accent);
            font-size: 13px;
            letter-spacing: -1px;
            cursor: grab;
            user-select: none;
        }

        body.edit-layout .panel-grip {
            display: inline-block;
        }

        .reorder-controls {
            display: none;
            align-items: center;
            gap: 4px;
        }

        body.edit-layout .reorder-controls {
            display: inline-flex;
        }

        .reorder-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            padding: 0;
            border-radius: 5px;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--ink);
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .reorder-btn:hover {
            background: var(--accent-soft);
            border-color: var(--accent);
            color: var(--accent-text);
        }

        .dash-shell button:focus-visible,
        .dash-shell a:focus-visible,
        .dash-shell input:focus-visible,
        .dash-shell select:focus-visible,
        .rev-bar-group:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .dragging {
            opacity: 0.45 !important;
            transform: scale(0.985);
        }

        .drag-over {
            outline: 2px dashed var(--accent);
            outline-offset: 4px;
            border-radius: 12px;
        }

        /* KPI Grid */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .panel {
            position: relative;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 13px 15px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            transition: background-color 0.25s ease, border-color 0.2s ease, transform 0.2s ease;
        }

        .panel:hover,
        .kpi-card.pop-open,
        .kpi-card:focus-within {
            transform: translateY(-1px);
            z-index: 80;
        }

        /* Smart Hover / Click / Keyboard Inspector Popover on KPI Cards */
        .kpi-card {
            cursor: default;
        }

        .kpi-hint {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10px;
            color: var(--ink-muted);
            opacity: 0.85;
        }

        .kpi-inspect-btn {
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 5px;
            padding: 2px 7px;
            cursor: pointer;
            transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
        }

        .kpi-inspect-btn:hover,
        .kpi-card.pop-open .kpi-inspect-btn {
            border-color: var(--accent);
            background: var(--accent-soft);
            color: var(--accent-text);
            opacity: 1;
        }

        .kpi-popover {
            position: absolute;
            top: calc(100% + 8px);
            left: 0;
            width: 390px;
            max-width: 92vw;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 13px 14px;
            box-shadow: 0 20px 44px -10px rgba(0, 0, 0, 0.28);
            z-index: 120;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transform: translateY(6px);
            transition: opacity 0.18s ease, transform 0.18s ease, visibility 0.18s ease;
        }

        /* Invisible hover bridge so moving cursor into popover doesn't close it */
        .kpi-popover::before {
            content: "";
            position: absolute;
            top: -12px;
            left: 0;
            right: 0;
            height: 14px;
        }

        .kpi-popover.align-right {
            left: auto;
            right: 0;
        }

        .kpi-card:hover .kpi-popover,
        .kpi-card.pop-open .kpi-popover {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
            transform: translateY(0);
        }

        body.edit-layout .kpi-popover {
            display: none !important;
        }

        .pop-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 8px;
            margin-bottom: 8px;
            border-bottom: 1px solid var(--border);
            font-size: 12px;
            font-weight: 700;
            color: var(--ink);
        }

        .pop-list {
            max-height: 240px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .pop-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            padding: 5px 7px;
            border-radius: 7px;
            background: var(--surface-alt);
            font-size: 11.5px;
        }

        .pop-row-main {
            min-width: 0;
            flex: 1;
        }

        .pop-row-title {
            font-weight: 600;
            color: var(--ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pop-row-sub {
            font-size: 10.5px;
            color: var(--ink-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pop-row-right {
            text-align: right;
            flex-shrink: 0;
            font-family: 'IBM Plex Mono', monospace;
            font-size: 11px;
            font-weight: 600;
            color: var(--ink);
        }

        .kpi-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
        }

        .kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--ink-soft);
        }

        .kpi-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--ink-muted);
        }

        .kpi-dot.green { background: var(--accent); }
        .kpi-dot.red { background: var(--danger); }
        .kpi-dot.amber { background: var(--warn); }
        .kpi-dot.dark { background: var(--ink); }

        .kpi-val {
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.03em;
            font-variant-numeric: tabular-nums;
            color: var(--ink);
            line-height: 1.15;
        }

        .kpi-sub {
            font-size: 11.5px;
            color: var(--ink-muted);
            margin-top: 4px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* Analytics Split Row (3 Panels side-by-side) */
        .analytics-grid {
            display: grid;
            grid-template-columns: 1.45fr 1fr 1fr;
            gap: 12px;
        }

        .rev-chart-wrap {
            position: relative;
            width: 100%;
            height: 118px;
        }

        .rev-bar-group rect {
            transition: opacity 0.15s ease;
            cursor: pointer;
        }

        .rev-bar-group:hover rect {
            opacity: 0.8;
        }

        .rev-tooltip {
            position: absolute;
            top: 0;
            right: 0;
            padding: 4px 8px;
            border-radius: 6px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            font-family: 'IBM Plex Mono', monospace;
            font-size: 10.5px;
            color: var(--ink);
            pointer-events: none;
        }

        .occ-bars {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-top: 10px;
        }

        .occ-bar-item .occ-bar-top {
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            margin-bottom: 3px;
            color: var(--ink-soft);
        }

        .occ-bar-track {
            height: 6px;
            border-radius: 999px;
            background: var(--surface-alt);
            overflow: hidden;
            border: 1px solid var(--border);
        }

        .occ-bar-fill {
            height: 100%;
            border-radius: 999px;
            background: var(--accent);
        }

        .panel-head-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
        }

        .panel-title {
            font-size: 14.5px;
            font-weight: 600;
            color: var(--ink);
            margin-bottom: 4px;
        }

        .panel-sub {
            font-size: 12.5px;
            color: var(--ink-soft);
            margin-bottom: 18px;
        }

        .segmented-bar {
            height: 12px;
            border-radius: 999px;
            background: var(--surface-alt);
            overflow: hidden;
            display: flex;
            margin-bottom: 16px;
            border: 1px solid var(--border);
        }

        .seg-confirmed { background: var(--accent); transition: width 0.8s ease; }
        .seg-pending { background: var(--warn); transition: width 0.8s ease; }
        .seg-cancelled { background: var(--danger); transition: width 0.8s ease; }

        .legend-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            padding-top: 12px;
            border-top: 1px solid var(--border);
        }

        .legend-item .l-head {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: var(--ink-soft);
            margin-bottom: 4px;
        }

        .legend-item .l-val {
            font-size: 18px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: var(--ink);
        }

        /* Occupancy Gauge */
        .gauge-wrap {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .gauge-svg {
            width: 96px;
            height: 96px;
            transform: rotate(-90deg);
            flex-shrink: 0;
        }

        .gauge-bg {
            fill: none;
            stroke: var(--surface-alt);
            stroke-width: 9;
        }

        .gauge-fill {
            fill: none;
            stroke: var(--accent);
            stroke-width: 9;
            stroke-linecap: round;
            transition: stroke-dashoffset 1s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .gauge-info .g-big {
            font-size: 26px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: var(--ink);
        }

        .gauge-info .g-meta {
            font-size: 12.5px;
            color: var(--ink-soft);
            margin-top: 4px;
        }

        /* Table Panel */
        .table-panel {
            padding: 0;
            overflow: hidden;
        }

        .table-toolbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 13px 16px;
            border-bottom: 1px solid var(--border);
        }

        .filter-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .search-input {
            padding: 7px 12px;
            font-size: 13px;
            font-family: inherit;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface-alt);
            color: var(--ink);
            outline: none;
            width: 220px;
        }

        .search-input::placeholder {
            color: var(--ink-muted);
        }

        .search-input:focus {
            background: var(--surface);
            border-color: var(--accent);
        }

        .filter-pill {
            padding: 6px 11px;
            font-size: 12px;
            font-weight: 600;
            font-family: inherit;
            border-radius: 7px;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--ink-soft);
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .filter-pill:hover {
            color: var(--ink);
        }

        .filter-pill.active {
            background: var(--ink);
            color: var(--surface);
            border-color: var(--ink);
        }

        .table-scroll {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 720px;
        }

        th {
            text-align: left;
            padding: 9px 16px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--ink-soft);
            background: var(--surface-alt);
            border-bottom: 1px solid var(--border);
        }

        td {
            padding: 9px 16px;
            font-size: 13px;
            border-bottom: 1px solid var(--row-border);
            vertical-align: middle;
        }

        .show-more-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            width: 100%;
            padding: 9px 16px;
            border: none;
            border-top: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--accent-text);
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .show-more-row:hover {
            background: var(--accent-soft);
        }

        tbody tr:hover td {
            background: var(--surface-alt);
        }

        .mono {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 12.5px;
            font-weight: 500;
        }

        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .status-confirmed {
            background: var(--accent-soft);
            color: var(--accent-text);
        }

        .status-cancelled {
            background: var(--danger-soft);
            color: var(--danger-text);
        }

        .status-pending {
            background: var(--warn-soft);
            color: var(--warn-text);
        }

        .empty-state {
            padding: 36px 20px;
            text-align: center;
            color: var(--ink-soft);
            font-size: 13.5px;
        }

        @media (max-width: 1024px) {
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .analytics-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 768px) {
            .sidebar {
                position: static;
                width: 100%;
                border-right: none;
                border-left: none !important;
                border-bottom: 1px solid var(--border);
            }
            .app-shell { flex-direction: column; }
            .main, body.sidebar-right .main { margin-left: 0; margin-right: 0; padding: 20px; }
            .kpi-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<div class="bg-grid"></div>
<div class="hypnotic-bg" aria-hidden="true"></div>
<div class="lofi-bg" aria-hidden="true"></div>
<div class="snowy-bg" aria-hidden="true"></div>
<div class="cyberpunk-bg" aria-hidden="true"></div>
<div class="festive-bg" aria-hidden="true"></div>

<!-- Collapsible Side-Docked Theme & Layout Customizer -->
<aside id="sideDock" class="side-dock" aria-label="Customize Dashboard">
    <button type="button" id="dockToggle" class="dock-handle" title="Themes & Layout Options">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/>
            <circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/>
            <circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/>
            <circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/>
            <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>
        </svg>
    </button>
    <div class="dock-body">
        <div class="dock-section-title">Themes</div>
        <div class="theme-list">
            <button type="button" class="dock-btn" data-set-theme="light">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                Hypnotic White
            </button>
            <button type="button" class="dock-btn" data-set-theme="lofi">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><line x1="6" y1="2" x2="6" y2="4"/><line x1="10" y1="2" x2="10" y2="4"/><line x1="14" y1="2" x2="14" y2="4"/></svg>
                Chill Lofi
            </button>
            <button type="button" class="dock-btn" data-set-theme="snowy">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="2" y1="12" x2="22" y2="12"/><line x1="12" y1="2" x2="12" y2="22"/><path d="m20 16-4-4 4-4M4 8l4 4-4 4M16 4l-4 4-4-4M8 20l4-4 4 4"/></svg>
                Dark Snowy
            </button>
            <button type="button" class="dock-btn" data-set-theme="cyberpunk">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                Cyberpunk
            </button>
            <button type="button" class="dock-btn" data-set-theme="midnight">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                Festive Black
            </button>
        </div>

        <div class="dock-divider"></div>

        <div class="dock-section-title">Sidebar Position</div>
        <div class="dock-split">
            <button type="button" class="dock-btn active" data-sidebar-pos="left">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/></svg>
                Left
            </button>
            <button type="button" class="dock-btn" data-sidebar-pos="right">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M15 3v18"/></svg>
                Right
            </button>
        </div>

        <div class="dock-divider"></div>

        <div class="dock-section-title">Panel Placement</div>
        <div class="theme-list">
            <button type="button" id="toggleEditLayout" class="dock-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 9l-3 3 3 3M9 5l3-3 3 3M15 19l-3 3-3-3M19 9l3 3-3 3M2 12h20M12 2v20"/></svg>
                Move Panels
            </button>
            <button type="button" id="toggleBgBtn" class="dock-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
                <span id="toggleBgLabel">Background: On</span>
            </button>
            <button type="button" id="resetLayoutBtn" class="dock-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                Reset Layout
            </button>
        </div>
    </div>
</aside>

<div class="app-shell">
    <!-- Navigation Sidebar -->
    <aside class="sidebar">
        <div>
            <div class="brand">
                <div class="brand-left">
                    <div class="brand-mark">CRS</div>
                    <div class="brand-text">
                        <h2>Rail Operations</h2>
                        <span>Admin Console</span>
                    </div>
                </div>
                <button type="button" id="sidebarCollapseBtn" class="sidebar-collapse-btn" title="Collapse / Expand Sidebar">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                </button>
            </div>

            <nav>
                <div class="nav-group-label">Overview</div>
                <a href="admin-dashboard.php" class="nav-link active" title="Dashboard">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        <span class="nav-label">Dashboard</span>
                    </span>
                </a>
                <a href="admin-profile.php" class="nav-link" title="Admin Profile & Customizer">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span class="nav-label">Admin Profile</span>
                    </span>
                </a>

                <div class="nav-group-label">Administration</div>
                <a href="trains.php" class="nav-link" title="Manage Trains (M7)">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="3" width="16" height="14" rx="3"/><path d="M4 11h16M8 17l-2 4M16 17l2 4M8 15h.01M16 15h.01"/></svg>
                        <span class="nav-label">Manage Trains</span>
                    </span>
                    <span class="tag">M7</span>
                </a>
                <a href="schedules.php" class="nav-link" title="Schedules (M7)">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        <span class="nav-label">Schedules</span>
                    </span>
                    <span class="tag">M7</span>
                </a>
                <a href="bookings.php" class="nav-link" title="Manage Bookings (M7)">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7V5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4v-2a2 2 0 0 0 0-4Z"/></svg>
                        <span class="nav-label">Manage Bookings</span>
                    </span>
                    <span class="tag">M7</span>
                </a>
                <a href="seat-selection.php" class="nav-link" title="Seat Inventory (M8)">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 13h10l1 5H6l1-5Z"/><path d="M7 13V6a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v7"/></svg>
                        <span class="nav-label">Seat Inventory</span>
                    </span>
                    <span class="tag">M8</span>
                </a>
                <a href="admin-enquiries.php" class="nav-link" title="Passenger Enquiries & Quick Replies (M5)">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <span class="nav-label">Enquiries</span>
                    </span>
                    <span class="tag">M5<?= $pendingEnquiriesCount > 0 ? ' · ' . $pendingEnquiriesCount : '' ?></span>
                </a>

                <div class="nav-group-label">Passenger View</div>
                <a href="index.php" target="_blank" class="nav-link" title="Open Passenger Portal">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        <span class="nav-label">Open Portal</span>
                    </span>
                </a>
            </nav>
        </div>

        <div class="sidebar-footer">
            <a href="admin-profile.php" class="admin-user" style="text-decoration:none;border-radius:8px;transition:background-color 0.15s;" title="Customize Admin Profile">
                <div class="admin-avatar" id="sidebarAvatarBox">
                    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="50" cy="27.5" r="19" fill="var(--ink)" />
                        <path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" fill="var(--ink)" />
                    </svg>
                </div>
                <div class="admin-meta">
                    <div class="name"><?= esc($_SESSION['full_name'] ?? 'Administrator') ?></div>
                    <div class="email" id="sidebarCustomRole"><?= esc($_SESSION['email'] ?? 'admin@crs.com') ?></div>
                </div>
            </a>
            <a href="admin-logout.php" class="btn-logout" title="Sign Out" style="display:flex;align-items:center;justify-content:center;gap:6px;">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span class="logout-label">Sign Out</span>
            </a>
        </div>
    </aside>

    <!-- Main Dashboard Content -->
    <main class="main">
        <header class="topbar">
            <div>
                <h1>Dashboard Overview</h1>
                <p>Live passenger, booking, revenue, and seat occupancy summary.</p>
            </div>
            <div class="topbar-actions">
                <a href="trains.php" class="quick-pill">Trains</a>
                <a href="schedules.php" class="quick-pill">Schedules</a>
                <a href="bookings.php" class="quick-pill">Bookings</a>
                <a href="admin-enquiries.php" class="quick-pill">Enquiries<?= $pendingEnquiriesCount > 0 ? ' (' . $pendingEnquiriesCount . ')' : '' ?></a>
                <a href="seat-selection.php" class="quick-pill">Seats</a>
                <a href="admin-profile.php" class="quick-pill">Profile</a>
                <button type="button" id="quickThemeBtn" class="quick-pill">Themes</button>
                <div class="clock-pill" id="liveClock"><?= date('Y-m-d H:i:s') ?></div>
                <a href="train-create.php" class="btn-primary">+ Add Train</a>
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
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Total Passengers earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Total Passengers later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag card" aria-hidden="true">⋮⋮</span>
                                <span class="kpi-dot dark"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($totalPassengers) ?></div>
                        <div class="kpi-sub">
                            <span>Registered passenger accounts</span>
                            <button type="button" class="kpi-hint kpi-inspect-btn" aria-expanded="false" aria-controls="pop-passengers">Inspect: Top 10</button>
                        </div>

                        <div id="pop-passengers" class="kpi-popover" role="region" aria-label="Top 10 Recent Passengers">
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
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Total Bookings earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Total Bookings later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag card" aria-hidden="true">⋮⋮</span>
                                <span class="kpi-dot"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($totalBookings) ?></div>
                        <div class="kpi-sub">
                            <span>All recorded reservations</span>
                            <button type="button" class="kpi-hint kpi-inspect-btn" aria-expanded="false" aria-controls="pop-bookings">Inspect: Recent 10</button>
                        </div>

                        <div id="pop-bookings" class="kpi-popover" role="region" aria-label="10 Most Recent Bookings">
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
                                                <div class="pop-row-title"><span class="mono"><?= esc($hb['booking_reference']) ?></span> · <?= esc($hb['passenger_name'] ?? 'Guest') ?></div>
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
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Confirmed Bookings earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Confirmed Bookings later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag card" aria-hidden="true">⋮⋮</span>
                                <span class="kpi-dot green"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($confirmedBookings) ?></div>
                        <div class="kpi-sub">
                            <span><?= $confirmedPct ?>% confirmation rate</span>
                            <button type="button" class="kpi-hint kpi-inspect-btn" aria-expanded="false" aria-controls="pop-confirmed">Inspect: Recent 10</button>
                        </div>

                        <div id="pop-confirmed" class="kpi-popover" role="region" aria-label="10 Most Recent Confirmed Bookings">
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
                                                <div class="pop-row-title"><span class="mono"><?= esc($hc['booking_reference']) ?></span> · <?= esc($hc['passenger_name'] ?? 'Guest') ?></div>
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
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Cancelled Bookings earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Cancelled Bookings later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag card" aria-hidden="true">⋮⋮</span>
                                <span class="kpi-dot red"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($cancelledBookings) ?></div>
                        <div class="kpi-sub">
                            <span><?= $cancelledPct ?>% cancellation rate</span>
                            <button type="button" class="kpi-hint kpi-inspect-btn" aria-expanded="false" aria-controls="pop-cancelled">Inspect: Recent 10</button>
                        </div>

                        <div id="pop-cancelled" class="kpi-popover" role="region" aria-label="10 Most Recent Cancelled Bookings">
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
                                                <div class="pop-row-title"><span class="mono"><?= esc($hx['booking_reference']) ?></span> · <?= esc($hx['passenger_name'] ?? 'Guest') ?></div>
                                                <div class="pop-row-sub"><?= esc($hx['train_number']) ?> · <?= date('M d, H:i', strtotime($hx['booking_date'])) ?></div>
                                            </div>
                                            <div class="pop-row-right" style="color:var(--danger-text);">-RM <?= number_format($hx['total_amount'], 2) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- 5. Total Revenue (with SVG Revenue Diagram on Hover/Click) -->
                    <div class="panel kpi-card" data-kpi-id="kpi-revenue">
                        <div class="kpi-top">
                            <span class="kpi-label">Total Revenue</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Total Revenue earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Total Revenue later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag card" aria-hidden="true">⋮⋮</span>
                                <span class="kpi-dot green"></span>
                            </div>
                        </div>
                        <div class="kpi-val">RM <?= number_format($totalRevenue, 2) ?></div>
                        <div class="kpi-sub">
                            <span>From confirmed bookings</span>
                            <button type="button" class="kpi-hint kpi-inspect-btn" aria-expanded="false" aria-controls="pop-revenue">Inspect: Diagram</button>
                        </div>

                        <div id="pop-revenue" class="kpi-popover" role="region" aria-label="Revenue vs Cancelled Diagram">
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
                                    <text x="<?= round($bx + $bw, 1) ?>" y="88" text-anchor="middle" font-size="8.5" fill="var(--ink-muted)" font-family="IBM Plex Mono, monospace"><?= date('d', strtotime($dr['day'])) ?></text>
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

                    <!-- 6. Seat Occupancy (with SVG Occupancy Diagram on Hover/Click) -->
                    <div class="panel kpi-card" data-kpi-id="kpi-occupancy">
                        <div class="kpi-top">
                            <span class="kpi-label">Seat Occupancy</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Seat Occupancy earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Seat Occupancy later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag card" aria-hidden="true">⋮⋮</span>
                                <span class="kpi-dot amber"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= $seatOccupancy ?>%</div>
                        <div class="kpi-sub">
                            <span><?= number_format($occupiedSeats) ?> / <?= number_format($totalSeats) ?> active schedule slots</span>
                            <button type="button" class="kpi-hint kpi-inspect-btn" aria-expanded="false" aria-controls="pop-occupancy">Inspect: Diagram</button>
                        </div>

                        <div id="pop-occupancy" class="kpi-popover" role="region" aria-label="Active Schedule Seat Utilization">
                            <div class="pop-head">
                                <span>Active Schedule Occupancy (<?= number_format($activeSchedulesCount) ?> runs)</span>
                                <span class="mono"><?= number_format($occupiedSeats) ?> / <?= number_format($totalSeats) ?></span>
                            </div>
                            <div style="display:flex;align-items:center;gap:14px;margin-bottom:10px;">
                                <?php
                                $pR = 26;
                                $pC = 2 * M_PI * $pR;
                                $pOff = $pC * (1 - ($seatOccupancy / 100));
                                ?>
                                <svg viewBox="0 0 68 68" style="width:64px;height:64px;transform:rotate(-90deg);flex-shrink:0;" aria-hidden="true">
                                    <circle cx="34" cy="34" r="<?= $pR ?>" fill="none" stroke="var(--surface-alt)" stroke-width="8" />
                                    <circle cx="34" cy="34" r="<?= $pR ?>" fill="none" stroke="var(--accent)" stroke-width="8" stroke-linecap="round"
                                            stroke-dasharray="<?= round($pC, 2) ?>" stroke-dashoffset="<?= round($pOff, 2) ?>" />
                                </svg>
                                <div style="font-size:11.5px;line-height:1.55;">
                                    <div><strong style="color:var(--accent-text);"><?= number_format($occupiedSeats) ?></strong> Occupied Slots</div>
                                    <div><strong><?= number_format($availableSeats) ?></strong> Available Slots</div>
                                    <div><strong style="color:var(--danger-text);"><?= number_format($unavailableSeats) ?></strong> Physical Maint. Seats</div>
                                </div>
                            </div>
                            <div class="occ-bars" style="margin-top:0;">
                                <?php if (empty($trainOccupancy)): ?>
                                    <div class="pop-row-sub">No active schedules available.</div>
                                <?php else: ?>
                                    <?php foreach (array_slice($trainOccupancy, 0, 4) as $to): ?>
                                        <?php $pct = $to['total_seats'] > 0 ? min(100.0, max(0.0, round(($to['occ_seats'] / $to['total_seats']) * 100, 1))) : 0.0; ?>
                                        <div class="occ-bar-item">
                                            <div class="occ-bar-top">
                                                <span class="mono"><?= esc($to['train_number']) ?></span>
                                                <span><?= $pct ?>% (<?= (int)$to['occ_seats'] ?>/<?= (int)$to['total_seats'] ?>)</span>
                                            </div>
                                            <div class="occ-bar-track"><div class="occ-bar-fill" style="width:<?= $pct ?>%;"></div></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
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
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Revenue Graph earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Revenue Graph later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag panel" aria-hidden="true">⋮⋮</span>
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
                                       tabindex="0"
                                       role="button"
                                       aria-label="<?= esc($dayLabel) ?>: Confirmed RM <?= number_format((float)$dRow['confirmed_rev'], 2) ?>, Cancelled RM <?= number_format((float)$dRow['cancelled_rev'], 2) ?>"
                                       data-day="<?= esc($dayLabel) ?>"
                                       data-conf="<?= number_format((float)$dRow['confirmed_rev'], 2) ?>"
                                       data-canc="<?= number_format((float)$dRow['cancelled_rev'], 2) ?>"
                                       data-cnt="<?= (int)$dRow['confirmed_cnt'] ?>/<?= (int)$dRow['cancelled_cnt'] ?>">
                                        <rect x="<?= round($gx, 1) ?>" y="<?= 88 - max(2, $confH) ?>" width="<?= round($barW, 1) ?>" height="<?= max(2, $confH) ?>" rx="3" fill="var(--accent)" />
                                        <rect x="<?= round($gx + $barW + 2, 1) ?>" y="<?= 88 - max(2, $cancH) ?>" width="<?= round($barW, 1) ?>" height="<?= max(2, $cancH) ?>" rx="3" fill="var(--danger)" opacity="0.85" />
                                        <text x="<?= round($gx + $barW, 1) ?>" y="104" text-anchor="middle" font-size="9.5" fill="var(--ink-muted)" font-family="IBM Plex Mono, monospace"><?= date('d/m', strtotime($dRow['day'])) ?></text>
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
                            <div style="display:flex;align-items:center;gap:8px;">
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Bookings and Cancellations earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Bookings and Cancellations later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag panel" aria-hidden="true">⋮⋮</span>
                            </div>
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
                                <div class="panel-sub" style="margin-bottom:8px;"><?= number_format($activeSchedulesCount) ?> active schedules · <?= number_format($totalSeats) ?> slots</div>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <div class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Seat Occupancy Diagram earlier">&larr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Seat Occupancy Diagram later">&rarr;</button>
                                </div>
                                <span class="panel-grip" title="Drag panel" aria-hidden="true">⋮⋮</span>
                            </div>
                        </div>

                        <?php
                        $radius = 32;
                        $circumference = 2 * M_PI * $radius;
                        $offset = $circumference * (1 - ($seatOccupancy / 100));
                        ?>
                        <div style="display:flex;align-items:center;gap:14px;">
                            <svg class="gauge-svg" viewBox="0 0 80 80" style="width:76px;height:76px;" aria-hidden="true">
                                <circle class="gauge-bg" cx="40" cy="40" r="<?= $radius ?>" stroke-width="8" />
                                <circle class="gauge-fill" cx="40" cy="40" r="<?= $radius ?>" stroke-width="8"
                                        stroke-dasharray="<?= round($circumference, 2) ?>"
                                        stroke-dashoffset="<?= round($offset, 2) ?>" />
                            </svg>
                            <div style="flex:1;min-width:0;">
                                <div class="occ-bars" style="margin-top:0;">
                                    <?php if (empty($trainOccupancy)): ?>
                                        <div style="font-size:11.5px;color:var(--ink-muted);">No active schedules.</div>
                                    <?php else: ?>
                                        <?php foreach (array_slice($trainOccupancy, 0, 3) as $to): ?>
                                            <?php $pct = $to['total_seats'] > 0 ? min(100.0, max(0.0, round(($to['occ_seats'] / $to['total_seats']) * 100, 1))) : 0.0; ?>
                                            <div class="occ-bar-item">
                                                <div class="occ-bar-top">
                                                    <span class="mono"><?= esc($to['train_number']) ?></span>
                                                    <span><?= $pct ?>%</span>
                                                </div>
                                                <div class="occ-bar-track"><div class="occ-bar-fill" style="width:<?= $pct ?>%;"></div></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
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
                            <div class="panel-title" style="display:flex;align-items:center;gap:8px;">Recent Booking Activity
                                <span class="reorder-controls">
                                    <button type="button" class="reorder-btn" data-move="-1" aria-label="Move Recent Booking Activity up">&uarr;</button>
                                    <button type="button" class="reorder-btn" data-move="1" aria-label="Move Recent Booking Activity down">&darr;</button>
                                </span>
                                <span class="panel-grip" title="Drag section" aria-hidden="true">⋮⋮</span>
                            </div>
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
                            No bookings recorded yet. Run <code class="mono">php public/setup_crs_database.php</code> with <code class="mono">CRS_SEED_LARGE_DEMO=1</code> from PowerShell to load sample records.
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
                                                <div style="font-weight:600;color:var(--ink);"><?= esc($b['passenger_name'] ?? 'Passenger') ?></div>
                                                <div style="font-size:12px;color:var(--ink-muted);"><?= esc($b['passenger_email'] ?? '') ?></div>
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
    </main>
</div>

<script>
    // 1. Collapsible Side-Docked Customize & Theme Panel
    const sideDock = document.getElementById('sideDock');
    const dockToggle = document.getElementById('dockToggle');
    const themeBtns = document.querySelectorAll('[data-set-theme]');
    const sidebarPosBtns = document.querySelectorAll('[data-sidebar-pos]');

    dockToggle.addEventListener('click', (e) => {
        e.stopPropagation();
        sideDock.classList.toggle('open');
    });

    document.addEventListener('click', (e) => {
        if (!sideDock.contains(e.target)) {
            sideDock.classList.remove('open');
        }
    });

    function applyTheme(theme) {
        if (theme === 'light-dark') theme = 'snowy';
        if (theme === 'cream') theme = 'lofi';
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem('crs_m6_theme', theme);
        themeBtns.forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-set-theme') === theme);
        });
    }
    applyTheme(localStorage.getItem('crs_m6_theme') || 'light');
    themeBtns.forEach(btn => {
        btn.addEventListener('click', () => applyTheme(btn.getAttribute('data-set-theme')));
    });

    // Quick-open Theme & Layout dock from topbar
    const quickThemeBtn = document.getElementById('quickThemeBtn');
    if (quickThemeBtn) {
        quickThemeBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            sideDock.classList.toggle('open');
        });
    }

    // Background On/Off Toggle
    const toggleBgBtn = document.getElementById('toggleBgBtn');
    const toggleBgLabel = document.getElementById('toggleBgLabel');
    function applyBgDisabled(off) {
        document.documentElement.classList.toggle('bg-disabled', off);
        localStorage.setItem('crs_m6_bg_off', off ? '1' : '0');
        toggleBgBtn.classList.toggle('active', off);
        toggleBgLabel.textContent = off ? 'Background: Off' : 'Background: On';
    }
    applyBgDisabled(localStorage.getItem('crs_m6_bg_off') === '1');
    toggleBgBtn.addEventListener('click', () => {
        applyBgDisabled(!document.documentElement.classList.contains('bg-disabled'));
    });

    // 2. Dynamic Sidebar Placement (Left / Right) & Collapse State
    const sidebarCollapseBtn = document.getElementById('sidebarCollapseBtn');

    function applySidebarCollapsed(collapsed) {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        localStorage.setItem('crs_m6_sidebar_collapsed', collapsed ? '1' : '0');
    }
    applySidebarCollapsed(localStorage.getItem('crs_m6_sidebar_collapsed') === '1');
    sidebarCollapseBtn.addEventListener('click', () => {
        applySidebarCollapsed(!document.body.classList.contains('sidebar-collapsed'));
    });

    function applySidebarPos(pos) {
        document.body.classList.toggle('sidebar-right', pos === 'right');
        localStorage.setItem('crs_m6_sidebar_pos', pos);
        sidebarPosBtns.forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-sidebar-pos') === pos);
        });
    }
    applySidebarPos(localStorage.getItem('crs_m6_sidebar_pos') || 'left');
    sidebarPosBtns.forEach(btn => {
        btn.addEventListener('click', () => applySidebarPos(btn.getAttribute('data-sidebar-pos')));
    });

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

        function persistOrder() {
            const currentOrder = Array.from(container.querySelectorAll(`:scope > ${itemSelector}`))
                .map(el => el.getAttribute(attrName));
            localStorage.setItem(storageKey, JSON.stringify(currentOrder));
        }

        // Keyboard / touch-friendly button reordering
        container.addEventListener('click', (e) => {
            const btn = e.target.closest('.reorder-btn[data-move]');
            if (!btn || !editMode) return;
            const item = btn.closest(itemSelector);
            if (!item || item.parentElement !== container) return;
            const dir = parseInt(btn.getAttribute('data-move'), 10);
            if (dir < 0 && item.previousElementSibling) {
                container.insertBefore(item, item.previousElementSibling);
                persistOrder();
                btn.focus();
            } else if (dir > 0 && item.nextElementSibling) {
                container.insertBefore(item.nextElementSibling, item);
                persistOrder();
                btn.focus();
            }
        });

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
            persistOrder();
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
        toggleEditLayout.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        document.querySelectorAll('#sectionsStack > .dash-section, #kpiGrid > .panel, #analyticsGrid > .panel')
            .forEach(el => el.setAttribute('draggable', enabled ? 'true' : 'false'));
        if (enabled) {
            closeAllKpiPopovers();
        }
    }

    toggleEditLayout.addEventListener('click', () => {
        setDraggableState(!editMode);
    });

    resetLayoutBtn.addEventListener('click', () => {
        localStorage.removeItem('crs_m6_sec_order');
        localStorage.removeItem('crs_m6_kpi_order');
        localStorage.removeItem('crs_m6_ana_order');
        localStorage.removeItem('crs_m6_sidebar_pos');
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

    // 6. Smart Edge-Clamping & Accessible Click/Keyboard Popovers + Revenue Graph Tooltips
    function clampPopover(card) {
        const pop = card.querySelector('.kpi-popover');
        if (!pop) return;
        pop.classList.remove('align-right');
        const rect = card.getBoundingClientRect();
        if (rect.left + 400 > window.innerWidth) {
            pop.classList.add('align-right');
        }
    }

    function closeAllKpiPopovers(exceptCard = null) {
        document.querySelectorAll('.kpi-card').forEach(c => {
            if (c !== exceptCard) {
                c.classList.remove('pop-open');
                const btn = c.querySelector('.kpi-inspect-btn');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    document.querySelectorAll('.kpi-card').forEach(card => {
        card.addEventListener('mouseenter', () => clampPopover(card));

        const inspectBtn = card.querySelector('.kpi-inspect-btn');
        if (inspectBtn) {
            inspectBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (editMode) return;
                const willOpen = !card.classList.contains('pop-open');
                closeAllKpiPopovers(card);
                card.classList.toggle('pop-open', willOpen);
                inspectBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                if (willOpen) {
                    clampPopover(card);
                }
            });
        }
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.kpi-card')) {
            closeAllKpiPopovers();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const openCard = document.querySelector('.kpi-card.pop-open');
            if (openCard) {
                const btn = openCard.querySelector('.kpi-inspect-btn');
                closeAllKpiPopovers();
                if (btn) btn.focus();
            }
        }
    });

    const revHoverTip = document.getElementById('revHoverTip');
    function updateRevTip(grp) {
        if (!revHoverTip) return;
        const d = grp.getAttribute('data-day');
        const conf = grp.getAttribute('data-conf');
        const canc = grp.getAttribute('data-canc');
        const cnt = grp.getAttribute('data-cnt');
        revHoverTip.textContent = `${d}: +RM ${conf} | -RM ${canc} (${cnt})`;
    }
    document.querySelectorAll('.rev-bar-group').forEach(grp => {
        grp.addEventListener('mouseenter', () => updateRevTip(grp));
        grp.addEventListener('focus', () => updateRevTip(grp));
    });

    filterBookings();
</script>
</body>
</html>
