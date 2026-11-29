<?php
// public/admin-dashboard.php - Fully Dynamic Admin Dashboard (M6)
session_start();
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';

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

    // 6. Total Revenue (Confirmed bookings)
    $totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE booking_status = 'confirmed'")->fetchColumn();

    // 7. Active Trains count
    $activeTrains = (int)$pdo->query("SELECT COUNT(*) FROM trains WHERE status = 'active'")->fetchColumn();

    // 8. Seat Occupancy Rate calculation
    $totalSeats = 0;
    $occupiedSeats = 0;
    $seatOccupancy = 0.0;

    $tableCheck = $pdo->query("SHOW TABLES LIKE 'seats'")->fetch();
    if ($tableCheck) {
        $totalSeats = (int)$pdo->query("SELECT COUNT(*) FROM seats")->fetchColumn();
        $allocCheck = $pdo->query("SHOW TABLES LIKE 'seat_allocations'")->fetch();
        if ($allocCheck) {
            $occupiedSeats = (int)$pdo->query("SELECT COUNT(*) FROM seat_allocations WHERE allocation_status = 'confirmed'")->fetchColumn();
        } else {
            $occupiedSeats = (int)$pdo->query("SELECT COUNT(*) FROM seats WHERE status = 'unavailable'")->fetchColumn();
        }
        $seatOccupancy = $totalSeats > 0 ? round(($occupiedSeats / $totalSeats) * 100, 1) : 0.0;
    }

    // 9. Recent Booking Activity
    $recentStmt = $pdo->query("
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
        ORDER BY b.booking_date DESC
        LIMIT 20
    ");
    $recentBookings = $recentStmt->fetchAll();

    $confirmedPct = $totalBookings > 0 ? round(($confirmedBookings / $totalBookings) * 100, 1) : 0;
    $cancelledPct = $totalBookings > 0 ? round(($cancelledBookings / $totalBookings) * 100, 1) : 0;
    $pendingPct   = $totalBookings > 0 ? round(($pendingBookings / $totalBookings) * 100, 1) : 0;

} catch (PDOException $e) {
    die("Database query error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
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
            document.documentElement.setAttribute('data-theme', saved);
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        /* Theme 1: Light (#ededed) */
        :root, [data-theme="light"] {
            --bg: #ededed;
            --surface: #ffffff;
            --surface-alt: #f4f4f5;
            --ink: #111827;
            --ink-soft: #4b5563;
            --ink-muted: #71717a;
            --border: #d4d4d8;
            --row-border: #e4e4e7;
            --grid-dot: #c8c8cd;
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

        /* Theme 2: Cream (#FDFBD4) */
        [data-theme="cream"] {
            --bg: #FDFBD4;
            --surface: #FFFDF0;
            --surface-alt: #F6F2C2;
            --ink: #2C2214;
            --ink-soft: #5E4E37;
            --ink-muted: #8C7B62;
            --border: #E0D8A6;
            --row-border: #ECE5BA;
            --grid-dot: #D5CC92;
            --accent: #B45309;
            --accent-hover: #92400E;
            --accent-soft: #FEF3C7;
            --accent-text: #92400E;
            --danger: #B91C1C;
            --danger-soft: #FEE2E2;
            --danger-text: #991B1B;
            --warn: #D97706;
            --warn-soft: #FEF3C7;
            --warn-text: #92400E;
            --brand-bg: #2C2214;
            --brand-ink: #FFFDF0;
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

        /* Theme 4: Midnight Black */
        [data-theme="midnight"] {
            --bg: #030508;
            --surface: #0b0f17;
            --surface-alt: #121824;
            --ink: #f8fafc;
            --ink-soft: #94a3b8;
            --ink-muted: #64748b;
            --border: #1e293b;
            --row-border: #151e2e;
            --grid-dot: #162032;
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
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background-color: var(--bg);
            color: var(--ink);
            min-height: 100vh;
            overflow-x: hidden;
            position: relative;
            transition: background-color 0.25s ease, color 0.25s ease;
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

        [data-theme="snowy"] .bg-grid {
            opacity: 0;
        }

        [data-theme="snowy"] .panel,
        [data-theme="snowy"] .sidebar,
        [data-theme="snowy"] .side-dock,
        [data-theme="snowy"] .clock-pill {
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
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
            margin-left: var(--sidebar-w);
            margin-right: 0;
            padding: 28px 34px 48px;
            max-width: 1440px;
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

        /* Collapsible Side-Docked Customize & Theme Panel (Hides to the side) */
        .side-dock {
            position: fixed;
            right: 0;
            top: 50%;
            transform: translateY(-50%) translateX(calc(100% - 30px));
            z-index: 60;
            display: flex;
            align-items: stretch;
            background: var(--surface);
            border: 1px solid var(--border);
            border-right: none;
            border-radius: 10px 0 0 10px;
            box-shadow: -8px 12px 30px rgba(0, 0, 0, 0.16);
            transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.25s ease, border-color 0.25s ease;
        }

        body.sidebar-right .side-dock {
            right: auto;
            left: 0;
            border-right: 1px solid var(--border);
            border-left: none;
            border-radius: 0 10px 10px 0;
            flex-direction: row-reverse;
            transform: translateY(-50%) translateX(calc(-100% + 30px));
            box-shadow: 8px 12px 30px rgba(0, 0, 0, 0.16);
        }

        .side-dock.open {
            transform: translateY(-50%) translateX(0) !important;
        }

        .dock-handle {
            width: 30px;
            border: none;
            background: transparent;
            color: var(--ink);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            cursor: pointer;
            padding: 10px 0;
            border-right: 1px solid var(--border);
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        body.sidebar-right .dock-handle {
            border-right: none;
            border-left: 1px solid var(--border);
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
            padding: 16px;
            width: 224px;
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
            font-family: 'JetBrains Mono', monospace;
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
            align-items: flex-end;
            gap: 16px;
            margin-bottom: 22px;
        }

        .topbar h1 {
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--ink);
        }

        .topbar p {
            font-size: 13.5px;
            color: var(--ink-soft);
            margin-top: 3px;
        }

        .topbar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .clock-pill {
            font-family: 'JetBrains Mono', monospace;
            font-size: 12px;
            color: var(--ink-soft);
            background: var(--surface);
            border: 1px solid var(--border);
            padding: 8px 12px;
            border-radius: 8px;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            background: var(--accent);
            color: #ffffff;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: background-color 0.15s ease;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
        }

        /* Dynamic Reorderable Sections & Panels */
        .sections-stack {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .dash-section {
            position: relative;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }

        .section-drag-bar {
            display: none;
            align-items: center;
            justify-content: space-between;
            padding: 5px 10px;
            margin-bottom: 8px;
            border-radius: 8px;
            background: var(--surface);
            border: 1px dashed var(--accent);
            font-size: 11.5px;
            font-weight: 600;
            color: var(--accent-text);
            cursor: grab;
        }

        body.edit-layout .section-drag-bar {
            display: flex;
        }

        body.edit-layout .panel[draggable="true"] {
            cursor: grab;
            border-style: dashed;
        }

        .panel-grip {
            display: none;
            color: var(--ink-muted);
            font-size: 13px;
            letter-spacing: -1px;
            cursor: grab;
            user-select: none;
        }

        body.edit-layout .panel-grip {
            display: inline-block;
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
            gap: 16px;
        }

        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            transition: background-color 0.25s ease, border-color 0.2s ease, transform 0.2s ease;
        }

        .panel:hover {
            transform: translateY(-1px);
        }

        .kpi-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .kpi-label {
            font-size: 12.5px;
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
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.03em;
            font-variant-numeric: tabular-nums;
            color: var(--ink);
            line-height: 1.15;
        }

        .kpi-sub {
            font-size: 12px;
            color: var(--ink-muted);
            margin-top: 6px;
        }

        /* Analytics Split Row */
        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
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
            gap: 12px;
            padding: 18px 20px;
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
            padding: 12px 20px;
            font-size: 11.5px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--ink-soft);
            background: var(--surface-alt);
            border-bottom: 1px solid var(--border);
        }

        td {
            padding: 14px 20px;
            font-size: 13.5px;
            border-bottom: 1px solid var(--row-border);
            vertical-align: middle;
        }

        tbody tr:hover td {
            background: var(--surface-alt);
        }

        .mono {
            font-family: 'JetBrains Mono', monospace;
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
<div class="snowy-bg" aria-hidden="true"></div>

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
                Light
            </button>
            <button type="button" class="dock-btn" data-set-theme="cream">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><line x1="6" y1="2" x2="6" y2="4"/><line x1="10" y1="2" x2="10" y2="4"/><line x1="14" y1="2" x2="14" y2="4"/></svg>
                Cream
            </button>
            <button type="button" class="dock-btn" data-set-theme="snowy">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="2" y1="12" x2="22" y2="12"/><line x1="12" y1="2" x2="12" y2="22"/><path d="m20 16-4-4 4-4M4 8l4 4-4 4M16 4l-4 4-4-4M8 20l4-4 4 4"/></svg>
                Dark Snowy
            </button>
            <button type="button" class="dock-btn" data-set-theme="midnight">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                Midnight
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
            <div class="admin-user">
                <div class="admin-avatar" title="<?= esc($_SESSION['full_name'] ?? 'Administrator') ?>">
                    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="50" cy="27.5" r="19" fill="var(--ink)" />
                        <path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" fill="var(--ink)" />
                    </svg>
                </div>
                <div class="admin-meta">
                    <div class="name"><?= esc($_SESSION['full_name'] ?? 'Administrator') ?></div>
                    <div class="email"><?= esc($_SESSION['email'] ?? 'admin@crs.com') ?></div>
                </div>
            </div>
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
                <div class="clock-pill" id="liveClock"><?= date('Y-m-d H:i:s') ?></div>
                <a href="train-create.php" class="btn-primary">+ Add Train</a>
            </div>
        </header>

        <!-- Reorderable Sections Container -->
        <div id="sectionsStack" class="sections-stack">

            <!-- Section 1: KPI Cards -->
            <section class="dash-section" data-section-id="sec-kpis">
                <div class="section-drag-bar">
                    <span>⋮⋮ Key Statistics Section</span>
                    <span>Drag to reorder section</span>
                </div>
                <div id="kpiGrid" class="kpi-grid">
                    <div class="panel" data-kpi-id="kpi-passengers">
                        <div class="kpi-top">
                            <span class="kpi-label">Total Passengers</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot dark"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($totalPassengers) ?></div>
                        <div class="kpi-sub">Registered passenger accounts</div>
                    </div>

                    <div class="panel" data-kpi-id="kpi-bookings">
                        <div class="kpi-top">
                            <span class="kpi-label">Total Bookings</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($totalBookings) ?></div>
                        <div class="kpi-sub">All recorded reservations</div>
                    </div>

                    <div class="panel" data-kpi-id="kpi-confirmed">
                        <div class="kpi-top">
                            <span class="kpi-label">Confirmed Bookings</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot green"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($confirmedBookings) ?></div>
                        <div class="kpi-sub"><?= $confirmedPct ?>% confirmation rate</div>
                    </div>

                    <div class="panel" data-kpi-id="kpi-cancelled">
                        <div class="kpi-top">
                            <span class="kpi-label">Cancelled Bookings</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot red"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= number_format($cancelledBookings) ?></div>
                        <div class="kpi-sub"><?= $cancelledPct ?>% cancellation rate</div>
                    </div>

                    <div class="panel" data-kpi-id="kpi-revenue">
                        <div class="kpi-top">
                            <span class="kpi-label">Total Revenue</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot green"></span>
                            </div>
                        </div>
                        <div class="kpi-val">RM <?= number_format($totalRevenue, 2) ?></div>
                        <div class="kpi-sub">From confirmed bookings</div>
                    </div>

                    <div class="panel" data-kpi-id="kpi-occupancy">
                        <div class="kpi-top">
                            <span class="kpi-label">Seat Occupancy</span>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="panel-grip" title="Drag card">⋮⋮</span>
                                <span class="kpi-dot amber"></span>
                            </div>
                        </div>
                        <div class="kpi-val"><?= $seatOccupancy ?>%</div>
                        <div class="kpi-sub"><?= $occupiedSeats ?> of <?= $totalSeats ?> seats occupied</div>
                    </div>
                </div>
            </section>

            <!-- Section 2: Analytics Row -->
            <section class="dash-section" data-section-id="sec-analytics">
                <div class="section-drag-bar">
                    <span>⋮⋮ Analytics & Utilization Section</span>
                    <span>Drag to reorder section</span>
                </div>
                <div id="analyticsGrid" class="analytics-grid">
                    <div class="panel" data-ana-id="ana-status">
                        <div class="panel-head-row">
                            <div>
                                <div class="panel-title">Booking Status Distribution</div>
                                <div class="panel-sub">Real-time breakdown across <?= number_format($totalBookings) ?> reservations</div>
                            </div>
                            <span class="panel-grip" title="Drag panel">⋮⋮</span>
                        </div>

                        <div class="segmented-bar">
                            <div class="seg-confirmed" style="width: <?= $confirmedPct ?>%"></div>
                            <div class="seg-pending" style="width: <?= $pendingPct ?>%"></div>
                            <div class="seg-cancelled" style="width: <?= $cancelledPct ?>%"></div>
                        </div>

                        <div class="legend-row">
                            <div class="legend-item">
                                <div class="l-head"><span class="kpi-dot green"></span> Confirmed</div>
                                <div class="l-val"><?= number_format($confirmedBookings) ?> <span style="font-size:12px;font-weight:500;color:var(--ink-muted)">(<?= $confirmedPct ?>%)</span></div>
                            </div>
                            <div class="legend-item">
                                <div class="l-head"><span class="kpi-dot amber"></span> Pending</div>
                                <div class="l-val"><?= number_format($pendingBookings) ?> <span style="font-size:12px;font-weight:500;color:var(--ink-muted)">(<?= $pendingPct ?>%)</span></div>
                            </div>
                            <div class="legend-item">
                                <div class="l-head"><span class="kpi-dot red"></span> Cancelled</div>
                                <div class="l-val"><?= number_format($cancelledBookings) ?> <span style="font-size:12px;font-weight:500;color:var(--ink-muted)">(<?= $cancelledPct ?>%)</span></div>
                            </div>
                        </div>
                    </div>

                    <div class="panel" data-ana-id="ana-fleet">
                        <div class="panel-head-row">
                            <div>
                                <div class="panel-title">Fleet & Seat Utilization</div>
                                <div class="panel-sub"><?= $activeTrains ?> active train(s) currently scheduled</div>
                            </div>
                            <span class="panel-grip" title="Drag panel">⋮⋮</span>
                        </div>

                        <?php
                        $radius = 38;
                        $circumference = 2 * M_PI * $radius;
                        $offset = $circumference * (1 - ($seatOccupancy / 100));
                        ?>
                        <div class="gauge-wrap">
                            <svg class="gauge-svg" viewBox="0 0 96 96">
                                <circle class="gauge-bg" cx="48" cy="48" r="<?= $radius ?>" />
                                <circle class="gauge-fill" cx="48" cy="48" r="<?= $radius ?>"
                                        stroke-dasharray="<?= round($circumference, 2) ?>"
                                        stroke-dashoffset="<?= round($offset, 2) ?>" />
                            </svg>
                            <div class="gauge-info">
                                <div class="g-big"><?= $seatOccupancy ?>%</div>
                                <div class="g-meta"><?= number_format($occupiedSeats) ?> occupied seats<br><?= number_format(max(0, $totalSeats - $occupiedSeats)) ?> seats available</div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Section 3: Recent Booking Activity -->
            <section class="dash-section" data-section-id="sec-bookings">
                <div class="section-drag-bar">
                    <span>⋮⋮ Recent Booking Activity Section</span>
                    <span>Drag to reorder section</span>
                </div>
                <div class="panel table-panel">
                    <div class="table-toolbar">
                        <div>
                            <div class="panel-title">Recent Booking Activity</div>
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

    // 5. Interactive Table Search & Status Filter
    const searchInput = document.getElementById('bookingSearch');
    const filterButtons = document.querySelectorAll('.filter-pill');
    const tableRows = document.querySelectorAll('#bookingsTable tbody tr');
    const noMatchRow = document.getElementById('noMatchRow');
    let activeStatus = 'all';

    function filterBookings() {
        const query = (searchInput?.value || '').trim().toLowerCase();
        let visibleCount = 0;

        tableRows.forEach(row => {
            const status = row.getAttribute('data-status');
            const text = row.textContent.toLowerCase();
            const matchesStatus = activeStatus === 'all' || status === activeStatus;
            const matchesQuery = !query || text.includes(query);

            if (matchesStatus && matchesQuery) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (noMatchRow) {
            noMatchRow.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', filterBookings);
    }

    filterButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            filterButtons.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            activeStatus = btn.getAttribute('data-status');
            filterBookings();
        });
    });
</script>
</body>
</html>
