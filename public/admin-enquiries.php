<?php
// public/admin-enquiries.php - Dedicated Passenger Enquiries & Quick-Reply Console (M6 + M5)
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';

// Strict Role-Based Access Control: Admin only (starts hardened session internally)
require_admin();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$adminId   = (int)$_SESSION['user_id'];
$adminName = (string)($_SESSION['full_name'] ?? 'Administrator');
$flashMsg  = '';
$errorMsg  = '';

$enquiriesEnabled = false;
$repliesEnabled   = false;
$counts           = ['all' => 0, 'pending' => 0, 'in_progress' => 0, 'resolved' => 0];
$enquiries        = [];
$selectedEnquiry  = null;
$selectedReplies  = [];

try {
    $enquiriesEnabled = (bool)$pdo->query("SHOW TABLES LIKE 'enquiries'")->fetch();

    if ($enquiriesEnabled) {
        $repliesEnabled = (bool)$pdo->query("SHOW TABLES LIKE 'enquiry_replies'")->fetch();
        if (!$repliesEnabled) {
            try {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS enquiry_replies (
                        reply_id INT NOT NULL AUTO_INCREMENT,
                        enquiry_id INT NOT NULL,
                        admin_id INT NULL,
                        admin_name VARCHAR(100) NOT NULL DEFAULT 'Administrator',
                        reply_text TEXT NOT NULL,
                        status_after ENUM('pending','in_progress','resolved') NOT NULL DEFAULT 'resolved',
                        replied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (reply_id),
                        KEY idx_enquiry_replies_enq (enquiry_id),
                        CONSTRAINT fk_enquiry_replies_enquiry
                            FOREIGN KEY (enquiry_id) REFERENCES enquiries(enquiry_id)
                            ON DELETE CASCADE ON UPDATE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
                $repliesEnabled = true;
            } catch (Throwable $e) {
                error_log('CRS M6 Enquiry Replies Table Check: ' . $e->getMessage());
                $repliesEnabled = false;
            }
        }
    }

    // Handle POST reply / status update
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            $errorMsg = 'Session validation failed. Please refresh and try again.';
        } elseif (!$enquiriesEnabled) {
            $errorMsg = 'The enquiries table is not initialized yet.';
        } else {
            $enquiryId = (int)($_POST['enquiry_id'] ?? 0);
            $newStatus = (string)($_POST['status'] ?? 'resolved');
            $replyText = trim((string)($_POST['reply_text'] ?? ''));
            $filterKeep = (string)($_POST['filter_status'] ?? 'all');
            if (!in_array($filterKeep, ['all', 'pending', 'in_progress', 'resolved'], true)) {
                $filterKeep = 'all';
            }

            if ($enquiryId <= 0 || !in_array($newStatus, ['pending', 'in_progress', 'resolved'], true)) {
                $errorMsg = 'Invalid enquiry update parameters.';
            } else {
                $chkStmt = $pdo->prepare("SELECT enquiry_id FROM enquiries WHERE enquiry_id = :id LIMIT 1");
                $chkStmt->execute(['id' => $enquiryId]);
                if (!$chkStmt->fetch()) {
                    $errorMsg = 'Selected enquiry could not be found.';
                } else {
                    $pdo->beginTransaction();
                    $upd = $pdo->prepare("UPDATE enquiries SET status = :status WHERE enquiry_id = :id");
                    $upd->execute(['status' => $newStatus, 'id' => $enquiryId]);

                    if ($replyText !== '' && $repliesEnabled) {
                        $insReply = $pdo->prepare("
                            INSERT INTO enquiry_replies (enquiry_id, admin_id, admin_name, reply_text, status_after)
                            VALUES (:enquiry_id, :admin_id, :admin_name, :reply_text, :status_after)
                        ");
                        $insReply->execute([
                            'enquiry_id'   => $enquiryId,
                            'admin_id'     => $adminId > 0 ? $adminId : null,
                            'admin_name'   => $adminName,
                            'reply_text'   => $replyText,
                            'status_after' => $newStatus
                        ]);
                    }
                    $pdo->commit();

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: admin-enquiries.php?status=' . urlencode($filterKeep) . '&id=' . $enquiryId . '&saved=1');
                    exit();
                }
            }
        }
    }

    if (isset($_GET['saved'])) {
        $flashMsg = 'Enquiry response & status saved.';
    }

    $activeStatus = (string)($_GET['status'] ?? 'all');
    if (!in_array($activeStatus, ['all', 'pending', 'in_progress', 'resolved'], true)) {
        $activeStatus = 'all';
    }

    if ($enquiriesEnabled) {
        $cntRows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM enquiries GROUP BY status")->fetchAll();
        foreach ($cntRows as $cr) {
            $k = (string)($cr['status'] ?? '');
            if (isset($counts[$k])) {
                $counts[$k] = (int)$cr['cnt'];
                $counts['all'] += (int)$cr['cnt'];
            }
        }

        $sql = "
            SELECT e.enquiry_id, e.user_id, e.fullname, e.email, e.subject, e.message, e.status, e.submitted_at,
                   u.full_name AS registered_name
            FROM enquiries e
            LEFT JOIN users u ON e.user_id = u.user_id
        ";
        if ($activeStatus !== 'all') {
            $sql .= " WHERE e.status = :st ";
        }
        $sql .= " ORDER BY FIELD(e.status, 'pending', 'in_progress', 'resolved'), e.submitted_at DESC, e.enquiry_id DESC LIMIT 150";

        $listStmt = $pdo->prepare($sql);
        if ($activeStatus !== 'all') {
            $listStmt->execute(['st' => $activeStatus]);
        } else {
            $listStmt->execute();
        }
        $enquiries = $listStmt->fetchAll();

        $requestedId = (int)($_GET['id'] ?? 0);
        if ($requestedId > 0) {
            foreach ($enquiries as $row) {
                if ((int)$row['enquiry_id'] === $requestedId) {
                    $selectedEnquiry = $row;
                    break;
                }
            }
            if (!$selectedEnquiry) {
                $oneStmt = $pdo->prepare("
                    SELECT e.enquiry_id, e.user_id, e.fullname, e.email, e.subject, e.message, e.status, e.submitted_at,
                           u.full_name AS registered_name
                    FROM enquiries e
                    LEFT JOIN users u ON e.user_id = u.user_id
                    WHERE e.enquiry_id = :id LIMIT 1
                ");
                $oneStmt->execute(['id' => $requestedId]);
                $selectedEnquiry = $oneStmt->fetch() ?: null;
            }
        }
        if (!$selectedEnquiry && !empty($enquiries)) {
            $selectedEnquiry = $enquiries[0];
        }

        if ($selectedEnquiry && $repliesEnabled) {
            $repStmt = $pdo->prepare("
                SELECT reply_id, admin_name, reply_text, status_after, replied_at
                FROM enquiry_replies
                WHERE enquiry_id = :id
                ORDER BY replied_at DESC, reply_id DESC
            ");
            $repStmt->execute(['id' => (int)$selectedEnquiry['enquiry_id']]);
            $selectedReplies = $repStmt->fetchAll();
        }
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('CRS M6 Enquiries Console Error: ' . $e->getMessage());
    $errorMsg = 'Unable to load enquiries right now. Please try again later.';
}

function enq_status_label(string $status): string
{
    return ucwords(str_replace('_', ' ', strtolower($status)));
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Passenger Enquiries | CRS Admin</title>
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
        /* Theme 1: Hypnotic White */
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

        /* Theme 2: Chill Lofi */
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

        /* Theme 3: Dark Snowy */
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

        /* Theme 4: Cyberpunk */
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

        /* Theme 5: Festive Black */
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

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background-color: var(--bg);
            color: var(--ink);
            min-height: 100vh;
            overflow-x: hidden;
            position: relative;
            transition: background-color 0.25s ease, color 0.25s ease;
        }

        h1, h2, h3, .brand-mark {
            font-family: 'Space Grotesk', sans-serif;
        }

        .mono { font-family: 'IBM Plex Mono', monospace; }

        /* Background Layers */
        .bg-grid, .hypnotic-bg, .lofi-bg, .snowy-bg, .cyberpunk-bg, .festive-bg {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
            transition: opacity 0.4s ease;
        }
        .hypnotic-bg, .lofi-bg, .snowy-bg, .cyberpunk-bg, .festive-bg { opacity: 0; }
        .hypnotic-bg::before {
            content: ""; position: absolute; inset: -24px;
            background: url('assets/images/white.gif') center center / cover no-repeat;
            filter: blur(5px); transform: scale(1.05);
        }
        .hypnotic-bg::after { content: ""; position: absolute; inset: 0; background: rgba(240, 240, 243, 0.50); }
        .lofi-bg::before {
            content: ""; position: absolute; inset: -24px;
            background: url('assets/images/Chill%20lofi%20Background.gif') center center / cover no-repeat, url('../Chill%20lofi%20Background.gif') center center / cover no-repeat;
            filter: blur(5px); transform: scale(1.05);
        }
        .lofi-bg::after {
            content: ""; position: absolute; inset: 0;
            background: linear-gradient(180deg, rgba(24, 14, 10, 0.48) 0%, rgba(28, 16, 12, 0.36) 50%, rgba(18, 10, 8, 0.60) 100%);
        }
        .snowy-bg::before {
            content: ""; position: absolute; inset: -24px;
            background: url('assets/images/m6-snowy-train.gif') center center / cover no-repeat;
            filter: blur(6px); transform: scale(1.05);
        }
        .snowy-bg::after {
            content: ""; position: absolute; inset: 0;
            background: linear-gradient(180deg, rgba(8, 13, 22, 0.50) 0%, rgba(8, 13, 22, 0.40) 50%, rgba(8, 13, 22, 0.62) 100%);
        }
        .cyberpunk-bg::before {
            content: ""; position: absolute; inset: -24px;
            background: url('assets/images/cyberpunk%20background.gif') center center / cover no-repeat, url('../cyberpunk%20background.gif') center center / cover no-repeat;
            filter: blur(4px); transform: scale(1.05);
        }
        .cyberpunk-bg::after {
            content: ""; position: absolute; inset: 0;
            background: linear-gradient(180deg, rgba(11, 4, 24, 0.46) 0%, rgba(16, 6, 34, 0.32) 50%, rgba(8, 3, 18, 0.58) 100%);
        }
        .festive-bg::before {
            content: ""; position: absolute; inset: -24px;
            background: url('assets/images/black.gif') center center / cover no-repeat;
            filter: blur(4px); transform: scale(1.05);
        }
        .festive-bg::after { content: ""; position: absolute; inset: 0; background: rgba(3, 5, 8, 0.30); }

        [data-theme="light"] .hypnotic-bg,
        [data-theme="lofi"] .lofi-bg,
        [data-theme="snowy"] .snowy-bg,
        [data-theme="cyberpunk"] .cyberpunk-bg,
        [data-theme="midnight"] .festive-bg { opacity: 1; }
        [data-theme="light"] .bg-grid,
        [data-theme="lofi"] .bg-grid,
        [data-theme="snowy"] .bg-grid,
        [data-theme="cyberpunk"] .bg-grid,
        [data-theme="midnight"] .bg-grid { opacity: 0; }

        [data-theme="light"] .panel,
        [data-theme="light"] .sidebar,
        [data-theme="light"] .dock-handle,
        [data-theme="light"] .dock-body,
        [data-theme="lofi"] .panel,
        [data-theme="lofi"] .sidebar,
        [data-theme="lofi"] .dock-handle,
        [data-theme="lofi"] .dock-body,
        [data-theme="snowy"] .panel,
        [data-theme="snowy"] .sidebar,
        [data-theme="snowy"] .dock-handle,
        [data-theme="snowy"] .dock-body,
        [data-theme="cyberpunk"] .panel,
        [data-theme="cyberpunk"] .sidebar,
        [data-theme="cyberpunk"] .dock-handle,
        [data-theme="cyberpunk"] .dock-body,
        [data-theme="midnight"] .panel,
        [data-theme="midnight"] .sidebar,
        [data-theme="midnight"] .dock-handle,
        [data-theme="midnight"] .dock-body {
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }

        html.bg-disabled .hypnotic-bg,
        html.bg-disabled .lofi-bg,
        html.bg-disabled .snowy-bg,
        html.bg-disabled .cyberpunk-bg,
        html.bg-disabled .festive-bg,
        html.bg-disabled .bg-grid { display: none !important; }

        /* App Shell & Sidebar */
        .app-shell { display: flex; min-height: 100vh; position: relative; z-index: 5; }
        .sidebar {
            width: var(--sidebar-w);
            background: var(--surface);
            border-right: 1px solid var(--border);
            position: fixed; top: 0; bottom: 0; left: 0;
            display: flex; flex-direction: column; justify-content: space-between;
            padding: 20px 14px; z-index: 20;
            transition: width 0.25s cubic-bezier(0.22, 1, 0.36, 1), padding 0.25s ease, background-color 0.25s ease, border-color 0.25s ease, left 0.25s ease, right 0.25s ease;
        }
        .main {
            flex: 1;
            min-width: 0;
            margin-left: var(--sidebar-w);
            padding: 20px 26px 32px;
            transition: margin-left 0.25s ease, margin-right 0.25s ease;
        }
        body.sidebar-right .sidebar { left: auto; right: 0; border-right: none; border-left: 1px solid var(--border); }
        body.sidebar-right .main { margin-left: 0; margin-right: var(--sidebar-w); }
        body.sidebar-collapsed .sidebar { width: 70px; padding: 18px 10px; }
        body.sidebar-collapsed .main { margin-left: 70px; }
        body.sidebar-collapsed.sidebar-right .main { margin-left: 0; margin-right: 70px; }
        body.sidebar-collapsed .brand-text,
        body.sidebar-collapsed .nav-label,
        body.sidebar-collapsed .nav-group-label,
        body.sidebar-collapsed .tag,
        body.sidebar-collapsed .admin-meta,
        body.sidebar-collapsed .logout-label { display: none; }
        body.sidebar-collapsed .brand { justify-content: center; flex-direction: column; gap: 8px; }
        body.sidebar-collapsed .nav-link,
        body.sidebar-collapsed .admin-user { justify-content: center; padding: 10px 8px; }
        body.sidebar-collapsed .sidebar-collapse-btn svg { transform: rotate(180deg); }

        .brand {
            display: flex; align-items: center; justify-content: space-between;
            gap: 10px; padding: 2px 6px 16px; border-bottom: 1px solid var(--border); margin-bottom: 14px;
        }
        .brand-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .brand-mark {
            width: 34px; height: 34px; border-radius: 9px;
            background: var(--brand-bg); color: var(--brand-ink);
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 13px; flex-shrink: 0;
        }
        .brand-text h2 { font-size: 14px; font-weight: 700; color: var(--ink); line-height: 1.2; }
        .brand-text span { font-size: 11px; color: var(--ink-muted); }
        .sidebar-collapse-btn {
            width: 26px; height: 26px; border-radius: 7px;
            border: 1px solid var(--border); background: var(--surface-alt); color: var(--ink-soft);
            display: flex; align-items: center; justify-content: center; cursor: pointer; flex-shrink: 0;
        }
        .sidebar-collapse-btn:hover { color: var(--ink); border-color: var(--ink-muted); }
        .sidebar-collapse-btn svg { width: 14px; height: 14px; transition: transform 0.25s ease; }

        .nav-group-label {
            font-size: 10.5px; font-weight: 600; text-transform: uppercase;
            letter-spacing: 0.06em; color: var(--ink-muted); padding: 10px 10px 5px;
        }
        .nav-link {
            display: flex; align-items: center; justify-content: space-between;
            padding: 8px 10px; border-radius: 8px; color: var(--ink-soft);
            text-decoration: none; font-size: 13px; font-weight: 500; margin-bottom: 2px;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .nav-link-left { display: flex; align-items: center; gap: 10px; }
        .nav-link svg { width: 15px; height: 15px; flex-shrink: 0; }
        .nav-link:hover { background: var(--surface-alt); color: var(--ink); }
        .nav-link.active { background: var(--accent-soft); color: var(--accent-text); font-weight: 600; }
        .tag {
            font-family: 'IBM Plex Mono', monospace; font-size: 10px; padding: 2px 6px;
            border-radius: 4px; background: var(--surface-alt); color: var(--ink-soft); border: 1px solid var(--border);
        }

        .sidebar-footer { border-top: 1px solid var(--border); padding-top: 12px; }
        .admin-user { display: flex; align-items: center; gap: 10px; padding: 6px 8px 10px; text-decoration: none; border-radius: 8px; }
        .admin-user:hover { background: var(--surface-alt); }
        .admin-avatar {
            width: 32px; height: 32px; border-radius: 50%; background: var(--surface-alt);
            border: 1px solid var(--border); display: flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .admin-avatar svg { width: 17px; height: 17px; }
        .admin-meta { min-width: 0; }
        .admin-meta .name { font-size: 13px; font-weight: 600; color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .admin-meta .email { font-size: 11px; color: var(--ink-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .btn-logout {
            display: flex; width: 100%; align-items: center; justify-content: center; gap: 6px;
            padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border);
            background: var(--surface-alt); color: var(--ink-soft); text-decoration: none;
            font-size: 12.5px; font-weight: 600;
        }
        .btn-logout:hover { background: var(--danger-soft); border-color: rgba(220, 38, 38, 0.35); color: var(--danger-text); }

        /* Stationary Side-Dock Customizer */
        .side-dock {
            position: fixed; top: 50%; right: 0; transform: translateY(-50%);
            z-index: 60; width: 40px; height: 42px; overflow: visible;
        }
        .dock-handle {
            position: absolute; right: 0; top: 0; width: 40px; height: 42px;
            background: var(--surface); border: 1px solid var(--border); border-right: none;
            border-radius: 10px 0 0 10px; display: flex; align-items: center; justify-content: center;
            cursor: pointer; color: var(--ink-soft); box-shadow: -4px 4px 14px rgba(0, 0, 0, 0.12);
        }
        .dock-handle svg { width: 17px; height: 17px; }
        .dock-body {
            position: absolute; right: 46px; top: 50%;
            transform: translateY(-50%) translateX(14px) scale(0.96);
            opacity: 0; pointer-events: none; width: 222px;
            background: var(--surface); border: 1px solid var(--border); border-radius: 14px;
            padding: 13px; box-shadow: -12px 18px 40px rgba(0, 0, 0, 0.24);
            transition: opacity 0.22s ease, transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .side-dock.open .dock-body { opacity: 1; pointer-events: auto; transform: translateY(-50%) translateX(0) scale(1); }
        .dock-section-title {
            font-size: 10.5px; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.08em; color: var(--ink-muted); margin-bottom: 7px;
        }
        .theme-list { display: flex; flex-direction: column; gap: 4px; }
        .dock-btn {
            display: flex; align-items: center; gap: 9px; width: 100%; padding: 7px 9px;
            border: 1px solid transparent; border-radius: 8px; background: transparent;
            color: var(--ink-soft); font-family: inherit; font-size: 12.5px; font-weight: 500;
            cursor: pointer; text-align: left;
        }
        .dock-btn svg { width: 14px; height: 14px; flex-shrink: 0; }
        .dock-btn:hover { background: var(--surface-alt); color: var(--ink); }
        .dock-btn.active { background: var(--accent-soft); color: var(--accent-text); border-color: rgba(16, 185, 129, 0.25); font-weight: 600; }
        .dock-divider { height: 1px; background: var(--border); margin: 10px 0; }
        .dock-split { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }

        /* Topbar & Filter Strip */
        .topbar {
            display: flex; justify-content: space-between; align-items: flex-end;
            gap: 14px; flex-wrap: wrap; margin-bottom: 16px;
        }
        .topbar h1 { font-size: 23px; font-weight: 700; letter-spacing: -0.025em; color: var(--ink); }
        .topbar p { font-size: 13px; color: var(--ink-soft); margin-top: 2px; }
        .topbar-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .quick-pill {
            padding: 7px 12px; border-radius: 8px; background: var(--surface);
            border: 1px solid var(--border); font-size: 12px; font-weight: 600;
            color: var(--ink-soft); text-decoration: none; cursor: pointer;
        }
        .quick-pill:hover { border-color: var(--accent); color: var(--accent-text); }

        .alert {
            padding: 10px 14px; border-radius: 10px; font-size: 13px; margin-bottom: 14px;
            border: 1px solid var(--border); background: var(--accent-soft); color: var(--accent-text);
        }
        .alert.error { background: var(--danger-soft); color: var(--danger-text); }

        .panel {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 14px; padding: 16px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }

        /* Toolbar Filter Tabs */
        .inbox-toolbar {
            display: flex; align-items: center; justify-content: space-between;
            gap: 12px; flex-wrap: wrap; margin-bottom: 14px;
        }
        .tab-pills { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .tab-pill {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 6px 12px; border-radius: 8px; border: 1px solid var(--border);
            background: var(--surface); color: var(--ink-soft);
            text-decoration: none; font-size: 12.5px; font-weight: 600;
        }
        .tab-pill:hover { color: var(--ink); border-color: var(--ink-muted); }
        .tab-pill.active {
            background: var(--brand-bg); color: var(--brand-ink); border-color: var(--brand-bg);
        }
        .search-input {
            padding: 7px 12px; border-radius: 8px; border: 1px solid var(--border);
            background: var(--surface); color: var(--ink); font-family: inherit;
            font-size: 13px; min-width: 240px; outline: none;
        }
        .search-input:focus { border-color: var(--accent); }

        /* Split Helpdesk Layout */
        .inbox-grid {
            display: grid;
            grid-template-columns: minmax(300px, 380px) minmax(0, 1fr);
            gap: 14px;
            align-items: start;
        }

        .queue-list {
            display: flex; flex-direction: column; gap: 8px;
            max-height: calc(100vh - 230px); overflow-y: auto; padding-right: 4px;
        }
        .queue-item {
            display: block; text-decoration: none; color: inherit;
            padding: 12px 13px; border-radius: 10px;
            background: var(--surface-alt); border: 1px solid var(--border);
            transition: border-color 0.15s ease, transform 0.15s ease, background-color 0.15s ease;
        }
        .queue-item:hover { border-color: var(--accent); transform: translateY(-1px); }
        .queue-item.selected {
            border-color: var(--accent);
            box-shadow: 0 0 0 2px var(--accent-soft);
            background: var(--surface);
        }
        .queue-top {
            display: flex; align-items: center; justify-content: space-between;
            gap: 8px; margin-bottom: 5px;
        }
        .queue-subject { font-size: 13.5px; font-weight: 700; color: var(--ink); }
        .queue-meta {
            display: flex; align-items: center; justify-content: space-between;
            gap: 8px; font-size: 11.5px; color: var(--ink-muted); margin-bottom: 5px;
        }
        .queue-preview {
            font-size: 12.5px; color: var(--ink-soft); line-height: 1.4;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        }

        .status-badge {
            display: inline-block; padding: 3px 9px; border-radius: 999px;
            font-size: 11px; font-weight: 600; text-transform: capitalize;
        }
        .status-pending { background: var(--warn-soft); color: var(--warn-text); }
        .status-in_progress { background: rgba(59, 130, 246, 0.16); color: #60a5fa; }
        .status-resolved { background: var(--accent-soft); color: var(--accent-text); }
        [data-theme="light"] .status-in_progress { color: #1d4ed8; }

        /* Right Response Workspace */
        .detail-head {
            display: flex; align-items: flex-start; justify-content: space-between;
            gap: 12px; flex-wrap: wrap; padding-bottom: 14px; border-bottom: 1px solid var(--border);
            margin-bottom: 14px;
        }
        .detail-head h2 { font-size: 19px; font-weight: 700; color: var(--ink); margin-bottom: 4px; }
        .sender-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 12.5px; color: var(--ink-soft); }
        .sender-row a { color: var(--accent-text); text-decoration: none; font-weight: 600; }
        .sender-row a:hover { text-decoration: underline; }

        .msg-bubble {
            padding: 14px 16px; border-radius: 10px;
            background: var(--surface-alt); border: 1px solid var(--border);
            font-size: 13.5px; line-height: 1.6; color: var(--ink); margin-bottom: 16px;
            white-space: pre-wrap;
        }

        .quick-section-label {
            font-size: 11px; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.06em; color: var(--ink-muted); margin-bottom: 8px;
        }
        .quick-chips {
            display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 14px;
        }
        .quick-chip {
            padding: 6px 11px; border-radius: 8px; border: 1px solid var(--border);
            background: var(--surface-alt); color: var(--ink-soft);
            font-family: inherit; font-size: 12px; font-weight: 600; cursor: pointer;
            transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
        }
        .quick-chip:hover { border-color: var(--accent); background: var(--accent-soft); color: var(--accent-text); }
        .quick-chip.recommended { border-color: var(--accent); color: var(--accent-text); }

        .reply-textarea {
            width: 100%; min-height: 135px; padding: 12px 13px; border-radius: 10px;
            border: 1px solid var(--border); background: var(--surface-alt); color: var(--ink);
            font-family: inherit; font-size: 13.5px; line-height: 1.5; resize: vertical;
            outline: none; margin-bottom: 12px;
        }
        .reply-textarea:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); }

        .compose-actions {
            display: flex; align-items: center; justify-content: space-between;
            gap: 10px; flex-wrap: wrap;
        }
        .compose-left { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .status-select {
            padding: 8px 11px; border-radius: 8px; border: 1px solid var(--border);
            background: var(--surface-alt); color: var(--ink); font-family: inherit; font-size: 13px;
        }
        .btn-primary {
            padding: 9px 16px; border-radius: 8px; border: none;
            background: var(--brand-bg); color: var(--brand-ink);
            font-family: inherit; font-size: 13px; font-weight: 600; cursor: pointer;
        }
        .btn-primary:hover { opacity: 0.92; }
        .btn-secondary {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border);
            background: var(--surface-alt); color: var(--ink); text-decoration: none;
            font-family: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
        }
        .btn-secondary:hover { border-color: var(--accent); color: var(--accent-text); }

        .history-list {
            margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--border);
            display: flex; flex-direction: column; gap: 8px;
        }
        .history-item {
            padding: 10px 12px; border-radius: 9px;
            background: var(--surface-alt); border: 1px solid var(--border); font-size: 12.5px;
        }
        .history-head {
            display: flex; align-items: center; justify-content: space-between;
            gap: 8px; margin-bottom: 4px; font-size: 11.5px; color: var(--ink-muted);
        }

        .empty-state { padding: 36px 18px; text-align: center; color: var(--ink-soft); font-size: 13.5px; }

        .app-shell button:focus-visible,
        .app-shell a:focus-visible,
        .app-shell input:focus-visible,
        .app-shell select:focus-visible,
        .app-shell textarea:focus-visible {
            outline: 2px solid var(--accent); outline-offset: 2px;
        }

        @media (max-width: 1024px) {
            .inbox-grid { grid-template-columns: 1fr; }
            .queue-list { max-height: 300px; }
        }
        @media (max-width: 768px) {
            .sidebar { position: static; width: 100%; border-right: none; border-left: none !important; border-bottom: 1px solid var(--border); }
            .app-shell { flex-direction: column; }
            .main, body.sidebar-right .main, body.sidebar-collapsed .main { margin-left: 0; margin-right: 0; padding: 18px; }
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

<!-- Stationary Side-Docked Theme & Layout Customizer -->
<aside id="sideDock" class="side-dock" aria-label="Customize Appearance">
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
            <button type="button" class="dock-btn active" data-sidebar-pos="left">Left</button>
            <button type="button" class="dock-btn" data-sidebar-pos="right">Right</button>
        </div>
        <div class="dock-divider"></div>
        <button type="button" id="toggleBgBtn" class="dock-btn">
            <span id="toggleBgLabel">Background: On</span>
        </button>
    </div>
</aside>

<div class="app-shell">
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
                <a href="admin-dashboard.php" class="nav-link" title="Dashboard">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        <span class="nav-label">Dashboard</span>
                    </span>
                </a>
                <a href="admin-enquiries.php" class="nav-link active" title="Passenger Enquiries (M5)">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <span class="nav-label">Enquiries</span>
                    </span>
                    <span class="tag">M5<?= $counts['pending'] > 0 ? ' · ' . $counts['pending'] : '' ?></span>
                </a>
                <a href="admin-profile.php" class="nav-link" title="Admin Profile & Customizer">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span class="nav-label">Admin Profile</span>
                    </span>
                </a>

                <div class="nav-group-label">Administration</div>
                <a href="trains.php" class="nav-link"><span class="nav-link-left"><span class="nav-label">Manage Trains</span></span><span class="tag">M7</span></a>
                <a href="schedules.php" class="nav-link"><span class="nav-link-left"><span class="nav-label">Schedules</span></span><span class="tag">M7</span></a>
                <a href="bookings.php" class="nav-link"><span class="nav-link-left"><span class="nav-label">Manage Bookings</span></span><span class="tag">M7</span></a>
                <a href="seat-selection.php" class="nav-link"><span class="nav-link-left"><span class="nav-label">Seat Inventory</span></span><span class="tag">M8</span></a>
            </nav>
        </div>

        <div class="sidebar-footer">
            <a href="admin-profile.php" class="admin-user">
                <div class="admin-avatar">
                    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="50" cy="27.5" r="19" fill="var(--ink)" />
                        <path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" fill="var(--ink)" />
                    </svg>
                </div>
                <div class="admin-meta">
                    <div class="name"><?= esc($adminName) ?></div>
                    <div class="email"><?= esc($_SESSION['email'] ?? 'admin@crs.com') ?></div>
                </div>
            </a>
            <a href="admin-logout.php" class="btn-logout">
                <span class="logout-label">Sign Out</span>
            </a>
        </div>
    </aside>

    <main class="main">
        <header class="topbar">
            <div>
                <h1>Passenger Enquiries Inbox</h1>
                <p>Review Help &amp; Contact submissions and resolve them with 1-click quick replies.</p>
            </div>
            <div class="topbar-actions">
                <a href="admin-dashboard.php" class="quick-pill">&larr; Back to Dashboard</a>
                <button type="button" id="quickThemeBtn" class="quick-pill">Themes</button>
            </div>
        </header>

        <?php if ($flashMsg !== ''): ?>
            <div class="alert" role="status"><?= esc($flashMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
            <div class="alert error" role="alert"><?= esc($errorMsg) ?></div>
        <?php endif; ?>

        <?php if (!$enquiriesEnabled): ?>
            <div class="panel empty-state">
                The <code class="mono">enquiries</code> table is not initialized yet. Run <code class="mono">php public/setup_crs_database.php</code> or import <code class="mono">database/enquiries.sql</code>.
            </div>
        <?php else: ?>
            <div class="inbox-toolbar">
                <div class="tab-pills">
                    <a href="admin-enquiries.php?status=all" class="tab-pill <?= $activeStatus === 'all' ? 'active' : '' ?>">
                        All <span class="mono">(<?= $counts['all'] ?>)</span>
                    </a>
                    <a href="admin-enquiries.php?status=pending" class="tab-pill <?= $activeStatus === 'pending' ? 'active' : '' ?>">
                        Pending <span class="mono">(<?= $counts['pending'] ?>)</span>
                    </a>
                    <a href="admin-enquiries.php?status=in_progress" class="tab-pill <?= $activeStatus === 'in_progress' ? 'active' : '' ?>">
                        In Progress <span class="mono">(<?= $counts['in_progress'] ?>)</span>
                    </a>
                    <a href="admin-enquiries.php?status=resolved" class="tab-pill <?= $activeStatus === 'resolved' ? 'active' : '' ?>">
                        Resolved <span class="mono">(<?= $counts['resolved'] ?>)</span>
                    </a>
                </div>

                <input type="search" id="queueSearch" class="search-input" placeholder="Filter queue by name, email, subject...">
            </div>

            <div class="inbox-grid">
                <!-- Left Pane: Enquiry Queue -->
                <div class="panel" style="padding:12px;">
                    <?php if (empty($enquiries)): ?>
                        <div class="empty-state">No enquiries in this status filter.</div>
                    <?php else: ?>
                        <div class="queue-list" id="queueList">
                            <?php foreach ($enquiries as $row): ?>
                                <?php
                                $eid = (int)$row['enquiry_id'];
                                $st = strtolower((string)$row['status']);
                                $isSel = $selectedEnquiry && (int)$selectedEnquiry['enquiry_id'] === $eid;
                                ?>
                                <a href="admin-enquiries.php?status=<?= urlencode($activeStatus) ?>&id=<?= $eid ?>"
                                   class="queue-item <?= $isSel ? 'selected' : '' ?>"
                                   data-search="<?= esc(strtolower($row['fullname'] . ' ' . $row['email'] . ' ' . $row['subject'] . ' ' . $row['message'])) ?>">
                                    <div class="queue-top">
                                        <span class="queue-subject"><?= esc($row['subject']) ?></span>
                                        <span class="status-badge status-<?= esc($st) ?>"><?= esc(enq_status_label($st)) ?></span>
                                    </div>
                                    <div class="queue-meta">
                                        <span><?= esc($row['fullname']) ?></span>
                                        <span class="mono">#<?= $eid ?> · <?= date('M d, H:i', strtotime($row['submitted_at'])) ?></span>
                                    </div>
                                    <div class="queue-preview"><?= esc($row['message']) ?></div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Right Pane: Full Detail + Quick-Reply Composer -->
                <div class="panel">
                    <?php if (!$selectedEnquiry): ?>
                        <div class="empty-state">
                            Select an enquiry from the queue (or submit one on Help &amp; Contact) to view details and reply.
                        </div>
                    <?php else: ?>
                        <?php
                        $selId      = (int)$selectedEnquiry['enquiry_id'];
                        $selStatus  = strtolower((string)$selectedEnquiry['status']);
                        $selSubject = (string)$selectedEnquiry['subject'];
                        $selName    = (string)$selectedEnquiry['fullname'];
                        $selEmail   = (string)$selectedEnquiry['email'];
                        $firstName  = trim(explode(' ', $selName)[0] ?? '') ?: 'Passenger';

                        $templates = [
                            [
                                'key'    => 'Booking Enquiry',
                                'label'  => 'Booking & Schedules Info',
                                'status' => 'resolved',
                                'text'   => "Hi {$firstName},\n\nThank you for contacting CRS Support regarding your booking enquiry. You can check live train schedules and seat availability under Train Search at any time. If you need us to review a specific reservation, please reply with your booking reference.\n\nBest regards,\nCRS Support Team"
                            ],
                            [
                                'key'    => 'Ticket Enquiry',
                                'label'  => 'E-Ticket & Verification',
                                'status' => 'resolved',
                                'text'   => "Hi {$firstName},\n\nYour e-ticket is available under My Bookings -> View / Download E-Ticket once a reservation is confirmed. You can also check ticket validity anytime on the Verify Ticket page using your booking reference.\n\nBest regards,\nCRS Support Team"
                            ],
                            [
                                'key'    => 'Cancellation',
                                'label'  => 'Cancellation Instructions',
                                'status' => 'in_progress',
                                'text'   => "Hi {$firstName},\n\nWe have received your cancellation request. You can submit a cancellation directly under My Bookings -> Cancel Booking, and our team is currently reviewing your reservation details. We will confirm once processed.\n\nBest regards,\nCRS Support Team"
                            ],
                            [
                                'key'    => 'Account Problem',
                                'label'  => 'Account & Password Help',
                                'status' => 'resolved',
                                'text'   => "Hi {$firstName},\n\nThank you for reaching out about your account. Please make sure you are signing in with your registered email address ({$selEmail}). Once signed in, you can update your profile or change your password under Passenger Profile -> Edit Profile.\n\nBest regards,\nCRS Support Team"
                            ],
                            [
                                'key'    => 'Other',
                                'label'  => 'Acknowledge & Investigating',
                                'status' => 'in_progress',
                                'text'   => "Hi {$firstName},\n\nThank you for contacting CRS Support regarding \"{$selSubject}\". We are currently reviewing your message and will follow up shortly.\n\nBest regards,\nCRS Support Team"
                            ],
                            [
                                'key'    => 'Resolved',
                                'label'  => 'Mark Resolved & Close',
                                'status' => 'resolved',
                                'text'   => "Hi {$firstName},\n\nYour enquiry (#{$selId} - {$selSubject}) has been reviewed and resolved. Please submit a new message via Help & Contact if you need anything else.\n\nBest regards,\nCRS Support Team"
                            ]
                        ];
                        ?>
                        <div class="detail-head">
                            <div>
                                <h2>#<?= $selId ?> &middot; <?= esc($selSubject) ?></h2>
                                <div class="sender-row">
                                    <strong><?= esc($selName) ?></strong>
                                    <span>&bull;</span>
                                    <a href="mailto:<?= esc($selEmail) ?>"><?= esc($selEmail) ?></a>
                                    <?php if (!empty($selectedEnquiry['user_id'])): ?>
                                        <span class="tag">Passenger ID #<?= (int)$selectedEnquiry['user_id'] ?></span>
                                    <?php else: ?>
                                        <span class="tag">Guest</span>
                                    <?php endif; ?>
                                    <span class="mono" style="font-size:11.5px;color:var(--ink-muted);">
                                        <?= date('M d, Y H:i', strtotime($selectedEnquiry['submitted_at'])) ?>
                                    </span>
                                </div>
                            </div>
                            <span class="status-badge status-<?= esc($selStatus) ?>"><?= esc(enq_status_label($selStatus)) ?></span>
                        </div>

                        <div class="quick-section-label">Passenger Message</div>
                        <div class="msg-bubble"><?= esc($selectedEnquiry['message']) ?></div>

                        <div class="quick-section-label">1-Click Quick Replies</div>
                        <div class="quick-chips">
                            <?php foreach ($templates as $tpl): ?>
                                <?php $isMatch = strcasecmp($tpl['key'], $selSubject) === 0; ?>
                                <button type="button"
                                        class="quick-chip <?= $isMatch ? 'recommended' : '' ?>"
                                        data-reply-text="<?= esc($tpl['text']) ?>"
                                        data-reply-status="<?= esc($tpl['status']) ?>">
                                    <?= $isMatch ? '★ ' : '' ?><?= esc($tpl['label']) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <form method="post" action="admin-enquiries.php?status=<?= urlencode($activeStatus) ?>&id=<?= $selId ?>">
                            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="enquiry_id" value="<?= $selId ?>">
                            <input type="hidden" name="filter_status" value="<?= esc($activeStatus) ?>">

                            <div class="quick-section-label">Response Note / Reply</div>
                            <textarea id="replyTextarea" name="reply_text" class="reply-textarea" placeholder="Click a quick reply above or write a custom response..."></textarea>

                            <div class="compose-actions">
                                <div class="compose-left">
                                    <select id="replyStatusSelect" name="status" class="status-select" aria-label="Update enquiry status">
                                        <option value="pending" <?= $selStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                                        <option value="in_progress" <?= $selStatus === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                        <option value="resolved" <?= $selStatus === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                    </select>
                                    <button type="submit" class="btn-primary">Save Reply &amp; Status</button>
                                </div>

                                <div class="compose-left">
                                    <button type="button" id="copyReplyBtn" class="btn-secondary">Copy Reply</button>
                                    <a id="mailtoReplyBtn"
                                       href="mailto:<?= esc($selEmail) ?>?subject=<?= rawurlencode('Re: ' . $selSubject . ' (Enquiry #' . $selId . ')') ?>"
                                       class="btn-secondary">
                                        Send via Email &nearr;
                                    </a>
                                </div>
                            </div>
                        </form>

                        <?php if ($repliesEnabled): ?>
                            <div class="history-list">
                                <div class="quick-section-label">Saved Response History (<?= count($selectedReplies) ?>)</div>
                                <?php if (empty($selectedReplies)): ?>
                                    <div style="font-size:12.5px;color:var(--ink-muted);">No saved admin responses yet for this enquiry.</div>
                                <?php else: ?>
                                    <?php foreach ($selectedReplies as $rep): ?>
                                        <div class="history-item">
                                            <div class="history-head">
                                                <span><strong><?= esc($rep['admin_name']) ?></strong> &middot; set status to <strong><?= esc(enq_status_label((string)$rep['status_after'])) ?></strong></span>
                                                <span class="mono"><?= date('M d, Y H:i', strtotime($rep['replied_at'])) ?></span>
                                            </div>
                                            <div style="white-space:pre-wrap;line-height:1.5;color:var(--ink);"><?= esc($rep['reply_text']) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>

<script>
    // 1. Side-Docked Themes & Layout Sync
    const sideDock = document.getElementById('sideDock');
    const dockToggle = document.getElementById('dockToggle');
    const quickThemeBtn = document.getElementById('quickThemeBtn');
    const themeBtns = document.querySelectorAll('[data-set-theme]');
    const sidebarPosBtns = document.querySelectorAll('[data-sidebar-pos]');
    const sidebarCollapseBtn = document.getElementById('sidebarCollapseBtn');

    dockToggle.addEventListener('click', (e) => { e.stopPropagation(); sideDock.classList.toggle('open'); });
    if (quickThemeBtn) quickThemeBtn.addEventListener('click', (e) => { e.stopPropagation(); sideDock.classList.toggle('open'); });
    document.addEventListener('click', (e) => { if (!sideDock.contains(e.target)) sideDock.classList.remove('open'); });

    function applyTheme(theme) {
        if (theme === 'light-dark') theme = 'snowy';
        if (theme === 'cream') theme = 'lofi';
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem('crs_m6_theme', theme);
        themeBtns.forEach(btn => btn.classList.toggle('active', btn.getAttribute('data-set-theme') === theme));
    }
    applyTheme(localStorage.getItem('crs_m6_theme') || 'light');
    themeBtns.forEach(btn => btn.addEventListener('click', () => applyTheme(btn.getAttribute('data-set-theme'))));

    function applySidebarCollapsed(collapsed) {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        localStorage.setItem('crs_m6_sidebar_collapsed', collapsed ? '1' : '0');
    }
    applySidebarCollapsed(localStorage.getItem('crs_m6_sidebar_collapsed') === '1');
    sidebarCollapseBtn.addEventListener('click', () => applySidebarCollapsed(!document.body.classList.contains('sidebar-collapsed')));

    function applySidebarPos(pos) {
        document.body.classList.toggle('sidebar-right', pos === 'right');
        localStorage.setItem('crs_m6_sidebar_pos', pos);
        sidebarPosBtns.forEach(btn => btn.classList.toggle('active', btn.getAttribute('data-sidebar-pos') === pos));
    }
    applySidebarPos(localStorage.getItem('crs_m6_sidebar_pos') || 'left');
    sidebarPosBtns.forEach(btn => btn.addEventListener('click', () => applySidebarPos(btn.getAttribute('data-sidebar-pos'))));

    const toggleBgBtn = document.getElementById('toggleBgBtn');
    const toggleBgLabel = document.getElementById('toggleBgLabel');
    function applyBgDisabled(off) {
        document.documentElement.classList.toggle('bg-disabled', off);
        localStorage.setItem('crs_m6_bg_off', off ? '1' : '0');
        toggleBgBtn.classList.toggle('active', off);
        toggleBgLabel.textContent = off ? 'Background: Off' : 'Background: On';
    }
    applyBgDisabled(localStorage.getItem('crs_m6_bg_off') === '1');
    toggleBgBtn.addEventListener('click', () => applyBgDisabled(!document.documentElement.classList.contains('bg-disabled')));

    // 2. Client-Side Queue Search Filter
    const queueSearch = document.getElementById('queueSearch');
    const queueItems = Array.from(document.querySelectorAll('#queueList .queue-item'));
    if (queueSearch) {
        queueSearch.addEventListener('input', () => {
            const q = queueSearch.value.trim().toLowerCase();
            queueItems.forEach(item => {
                const hay = item.getAttribute('data-search') || '';
                item.style.display = (!q || hay.includes(q)) ? 'block' : 'none';
            });
        });
    }

    // 3. Quick Replies + Dynamic mailto + Copy
    const replyTextarea = document.getElementById('replyTextarea');
    const replyStatusSelect = document.getElementById('replyStatusSelect');
    const copyReplyBtn = document.getElementById('copyReplyBtn');
    const mailtoReplyBtn = document.getElementById('mailtoReplyBtn');

    function syncMailto() {
        if (!mailtoReplyBtn || !replyTextarea) return;
        const base = mailtoReplyBtn.getAttribute('href').split('&body=')[0];
        const body = replyTextarea.value.trim();
        mailtoReplyBtn.setAttribute('href', body ? `${base}&body=${encodeURIComponent(body)}` : base);
    }

    document.querySelectorAll('.quick-chip').forEach(chip => {
        chip.addEventListener('click', () => {
            if (replyTextarea) {
                replyTextarea.value = chip.getAttribute('data-reply-text') || '';
                replyTextarea.focus();
            }
            const recStatus = chip.getAttribute('data-reply-status');
            if (replyStatusSelect && recStatus) {
                replyStatusSelect.value = recStatus;
            }
            syncMailto();
        });
    });

    if (replyTextarea) {
        replyTextarea.addEventListener('input', syncMailto);
    }

    if (copyReplyBtn && replyTextarea) {
        copyReplyBtn.addEventListener('click', async () => {
            const txt = replyTextarea.value.trim();
            if (!txt) return;
            try {
                await navigator.clipboard.writeText(txt);
                copyReplyBtn.textContent = 'Copied!';
                setTimeout(() => { copyReplyBtn.textContent = 'Copy Reply'; }, 1500);
            } catch (err) {
                replyTextarea.select();
            }
        });
    }
</script>
</body>
</html>
