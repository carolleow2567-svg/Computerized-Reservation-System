<?php
// public/admin-profile.php - Admin Profile & Identity Customizer (M6)
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';

// Strict Role-Based Access Control + Hardened Session
require_admin();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$adminId = (int)$_SESSION['user_id'];
$successMsg = '';
$errorMsg = '';

// Handle POST Actions (Profile Update & Password Change)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errorMsg = 'Session validation failed. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        try {
            if ($action === 'update_profile') {
                $fullName = trim($_POST['full_name'] ?? '');
                $email    = trim($_POST['email'] ?? '');
                $phone    = trim($_POST['phone_number'] ?? '');

                if ($fullName === '' || $email === '') {
                    $errorMsg = 'Full name and email address are required.';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errorMsg = 'Please enter a valid email address.';
                } else {
                    $dupStmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :email AND user_id != :uid LIMIT 1");
                    $dupStmt->execute(['email' => $email, 'uid' => $adminId]);
                    if ($dupStmt->fetch()) {
                        $errorMsg = 'That email address is already associated with another account.';
                    } else {
                        $updStmt = $pdo->prepare("UPDATE users SET full_name = :full_name, email = :email, phone_number = :phone WHERE user_id = :uid AND role = 'admin'");
                        $updStmt->execute([
                            'full_name' => $fullName,
                            'email'     => $email,
                            'phone'     => $phone,
                            'uid'       => $adminId
                        ]);

                        $_SESSION['full_name'] = $fullName;
                        $_SESSION['email']     = $email;
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $successMsg = 'Administrator account details updated in the database.';
                    }
                }
            } elseif ($action === 'change_password') {
                $currentPwd = (string)($_POST['current_password'] ?? '');
                $newPwd     = (string)($_POST['new_password'] ?? '');
                $confirmPwd = (string)($_POST['confirm_password'] ?? '');

                $hasUpper   = (bool)preg_match('/[A-Z]/', $newPwd);
                $hasLower   = (bool)preg_match('/[a-z]/', $newPwd);
                $hasDigit   = (bool)preg_match('/[0-9]/', $newPwd);
                $hasSpecial = (bool)preg_match('/[^A-Za-z0-9]/', $newPwd);

                if ($currentPwd === '' || $newPwd === '' || $confirmPwd === '') {
                    $errorMsg = 'All password fields are required.';
                } elseif (strlen($newPwd) < 12 || !$hasUpper || !$hasLower || !$hasDigit || !$hasSpecial) {
                    $errorMsg = 'New password must be at least 12 characters and include uppercase, lowercase, a number, and a special character.';
                } elseif ($newPwd !== $confirmPwd) {
                    $errorMsg = 'New password and confirmation do not match.';
                } else {
                    $pwdStmt = $pdo->prepare("SELECT password FROM users WHERE user_id = :uid AND role = 'admin' LIMIT 1");
                    $pwdStmt->execute(['uid' => $adminId]);
                    $row = $pwdStmt->fetch();

                    if (!$row || !password_verify($currentPwd, $row['password'])) {
                        $errorMsg = 'Current password is incorrect.';
                    } else {
                        $newHash = password_hash($newPwd, PASSWORD_DEFAULT);
                        $updPwd = $pdo->prepare("UPDATE users SET password = :hash WHERE user_id = :uid AND role = 'admin'");
                        $updPwd->execute(['hash' => $newHash, 'uid' => $adminId]);
                        session_regenerate_id(true);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $successMsg = 'Administrator password updated securely.';
                    }
                }
            }
        } catch (PDOException $e) {
            error_log('CRS M6 Profile Update Error: ' . $e->getMessage());
            $errorMsg = 'Unable to update your profile right now. Please try again later.';
        }
    }
}

// Fetch latest Admin record from DB
try {
    $stmt = $pdo->prepare("SELECT user_id, full_name, email, phone_number, role, created_at FROM users WHERE user_id = :uid AND role = 'admin' LIMIT 1");
    $stmt->execute(['uid' => $adminId]);
    $adminUser = $stmt->fetch();
} catch (PDOException $e) {
    error_log('CRS M6 Profile Load Error: ' . $e->getMessage());
    die('Unable to load administrator profile right now.');
}

if (!$adminUser) {
    session_destroy();
    header('Location: admin-login.php?error=unauthorized');
    exit();
}

$initials = '';
$parts = preg_split('/\s+/', trim($adminUser['full_name']));
foreach (array_slice($parts, 0, 2) as $p) {
    if ($p !== '') {
        $initials .= strtoupper($p[0]);
    }
}
if ($initials === '') {
    $initials = 'AD';
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile Studio | CRS</title>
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

        /* Theme 5: Cyberpunk */
        [data-theme="cyberpunk"] {
            --bg: #090414;
            --surface: rgba(18, 10, 36, 0.80);
            --surface-alt: rgba(31, 16, 58, 0.86);
            --ink: #f8f5ff;
            --ink-soft: #d4b8ff;
            --ink-muted: #9b7fd1;
            --border: rgba(255, 42, 133, 0.30);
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

        /* Theme 3: Dark Snowy */
        [data-theme="snowy"] {
            --bg: #0c131d;
            --surface: rgba(13, 21, 34, 0.78);
            --surface-alt: rgba(23, 35, 54, 0.82);
            --ink: #eef4fb;
            --ink-soft: #b2c5da;
            --ink-muted: #7b94b0;
            --border: rgba(148, 179, 212, 0.22);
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

        /* Theme 4: Festive Black */
        [data-theme="midnight"] {
            --bg: #030508;
            --surface: rgba(11, 15, 23, 0.84);
            --surface-alt: rgba(18, 24, 36, 0.88);
            --ink: #f8fafc;
            --ink-soft: #94a3b8;
            --ink-muted: #64748b;
            --border: #1e293b;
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

        h1, h2, h3, .brand-mark, .id-name {
            font-family: 'Space Grotesk', sans-serif;
        }

        .mono {
            font-family: 'IBM Plex Mono', monospace;
        }

        /* Background Layers */
        .bg-grid, .hypnotic-bg, .lofi-bg, .snowy-bg, .cyberpunk-bg, .festive-bg {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
            transition: opacity 0.4s ease;
        }

        .bg-grid {
            background-image: radial-gradient(var(--grid-dot) 1px, transparent 1px);
            background-size: 24px 24px;
        }

        .hypnotic-bg, .lofi-bg, .snowy-bg, .cyberpunk-bg, .festive-bg { opacity: 0; }

        .hypnotic-bg::before {
            content: "";
            position: absolute;
            inset: -24px;
            background: url('assets/images/white.gif') center center / cover no-repeat;
            filter: blur(5px);
            transform: scale(1.05);
        }
        .hypnotic-bg::after { content: ""; position: absolute; inset: 0; background: rgba(240, 240, 243, 0.50); }

        .lofi-bg::before {
            content: "";
            position: absolute;
            inset: -24px;
            background: url('assets/images/Chill%20lofi%20Background.gif') center center / cover no-repeat, url('../Chill%20lofi%20Background.gif') center center / cover no-repeat;
            filter: blur(5px);
            transform: scale(1.05);
        }
        .lofi-bg::after {
            content: ""; position: absolute; inset: 0;
            background: linear-gradient(180deg, rgba(24, 14, 10, 0.48) 0%, rgba(28, 16, 12, 0.36) 50%, rgba(18, 10, 8, 0.60) 100%);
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
            content: ""; position: absolute; inset: 0;
            background: linear-gradient(180deg, rgba(8, 13, 22, 0.50) 0%, rgba(8, 13, 22, 0.40) 50%, rgba(8, 13, 22, 0.62) 100%);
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
            content: ""; position: absolute; inset: 0;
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
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }

        html.bg-disabled .hypnotic-bg,
        html.bg-disabled .lofi-bg,
        html.bg-disabled .snowy-bg,
        html.bg-disabled .cyberpunk-bg,
        html.bg-disabled .festive-bg,
        html.bg-disabled .bg-grid { display: none !important; }

        /* Shell & Sidebar */
        .app-shell { display: flex; min-height: 100vh; position: relative; z-index: 5; }

        .sidebar {
            width: var(--sidebar-w);
            background: var(--surface);
            border-right: 1px solid var(--border);
            position: fixed;
            top: 0; bottom: 0; left: 0;
            display: flex; flex-direction: column; justify-content: space-between;
            padding: 20px 14px;
            z-index: 20;
            transition: width 0.25s cubic-bezier(0.22, 1, 0.36, 1), padding 0.25s ease, background-color 0.25s ease, border-color 0.25s ease, left 0.25s ease, right 0.25s ease;
        }

        .main {
            flex: 1;
            width: 100%;
            min-width: 0;
            margin-left: var(--sidebar-w);
            padding: 18px 26px 32px;
            transition: margin 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        body.sidebar-right .sidebar { left: auto; right: 0; border-right: none; border-left: 1px solid var(--border); }
        body.sidebar-right .main { margin-left: 0; margin-right: var(--sidebar-w); }
        body.sidebar-collapsed .sidebar { width: 72px; padding: 20px 10px; }
        body.sidebar-collapsed .main { margin-left: 72px; }
        body.sidebar-right.sidebar-collapsed .main { margin-left: 0; margin-right: 72px; }

        body.sidebar-collapsed .brand { justify-content: center; padding: 6px 0 16px; }
        body.sidebar-collapsed .brand-mark,
        body.sidebar-collapsed .brand-text,
        body.sidebar-collapsed .nav-group-label,
        body.sidebar-collapsed .nav-label,
        body.sidebar-collapsed .tag,
        body.sidebar-collapsed .admin-meta,
        body.sidebar-collapsed .logout-label { display: none; }
        body.sidebar-collapsed .nav-link { justify-content: center; padding: 10px 0; }
        body.sidebar-collapsed .admin-user { justify-content: center; padding: 6px 0 12px; }
        body.sidebar-collapsed .btn-logout { padding: 9px 0; }
        body.sidebar-collapsed .sidebar-collapse-btn svg { transform: rotate(180deg); }
        body.sidebar-right .sidebar-collapse-btn svg { transform: rotate(180deg); }
        body.sidebar-right.sidebar-collapsed .sidebar-collapse-btn svg { transform: rotate(0deg); }

        .brand {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 8px 6px 18px; border-bottom: 1px solid var(--border); margin-bottom: 16px;
        }
        .brand-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .brand-mark {
            width: 34px; height: 34px; border-radius: 9px;
            background: var(--brand-bg); color: var(--brand-ink);
            display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 13px;
        }
        .brand-text h2 { font-size: 14px; font-weight: 700; color: var(--ink); line-height: 1.2; }
        .brand-text span { font-size: 11.5px; color: var(--ink-muted); }

        .sidebar-collapse-btn {
            width: 28px; height: 28px; border-radius: 7px; border: 1px solid var(--border);
            background: var(--surface-alt); color: var(--ink-soft);
            display: inline-flex; align-items: center; justify-content: center; cursor: pointer; flex-shrink: 0;
        }
        .sidebar-collapse-btn:hover { color: var(--ink); border-color: var(--accent); }
        .sidebar-collapse-btn svg { width: 14px; height: 14px; transition: transform 0.25s ease; }

        .nav-group-label {
            font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em;
            color: var(--ink-muted); padding: 12px 10px 6px;
        }
        .nav-link {
            display: flex; align-items: center; justify-content: space-between;
            padding: 9px 11px; border-radius: 8px; color: var(--ink-soft);
            text-decoration: none; font-size: 13.5px; font-weight: 500; margin-bottom: 2px;
        }
        .nav-link-left { display: flex; align-items: center; gap: 10px; }
        .nav-link svg { width: 16px; height: 16px; flex-shrink: 0; }
        .nav-link:hover { background: var(--surface-alt); color: var(--ink); }
        .nav-link.active { background: var(--accent-soft); color: var(--accent-text); font-weight: 600; }
        .tag {
            font-family: 'IBM Plex Mono', monospace; font-size: 10px; padding: 2px 6px;
            border-radius: 4px; background: var(--surface-alt); color: var(--ink-soft); border: 1px solid var(--border);
        }

        .sidebar-footer { border-top: 1px solid var(--border); padding-top: 14px; }
        .admin-user { display: flex; align-items: center; gap: 10px; padding: 6px 8px 12px; text-decoration: none; }
        .admin-avatar {
            width: 34px; height: 34px; border-radius: 50%; background: var(--surface-alt);
            border: 2px solid var(--border); display: flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .admin-avatar svg { width: 18px; height: 18px; }
        .admin-meta { min-width: 0; }
        .admin-meta .name { font-size: 13px; font-weight: 600; color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .admin-meta .email { font-size: 11.5px; color: var(--ink-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .btn-logout {
            display: flex; align-items: center; justify-content: center; gap: 6px;
            width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border);
            background: var(--surface-alt); color: var(--danger); font-size: 13px; font-weight: 600; text-decoration: none;
        }
        .btn-logout:hover { background: var(--danger-soft); border-color: var(--danger); }

        /* Stationary Handle + Seamless Drawer */
        .dock-handle {
            position: fixed; right: 0; top: 50%; transform: translateY(-50%); z-index: 70;
            width: 30px; height: 44px; border: 1px solid var(--border); border-right: none;
            border-radius: 10px 0 0 10px; background: var(--surface); color: var(--ink);
            display: flex; align-items: center; justify-content: center; cursor: pointer;
            box-shadow: -4px 6px 18px rgba(0, 0, 0, 0.14);
        }
        body.sidebar-right .dock-handle {
            right: auto; left: 0; border-right: 1px solid var(--border); border-left: none;
            border-radius: 0 10px 10px 0; box-shadow: 4px 6px 18px rgba(0, 0, 0, 0.14);
        }
        .dock-handle:hover, .side-dock.open .dock-handle { background: var(--surface-alt); color: var(--accent); }
        .dock-handle svg { width: 14px; height: 14px; }

        .dock-body {
            position: fixed; right: 30px; top: 50%; z-index: 65; padding: 16px; width: 224px;
            background: var(--surface); border: 1px solid var(--border); border-right: none;
            border-radius: 12px 0 0 12px; box-shadow: -10px 14px 32px rgba(0, 0, 0, 0.18);
            transform-origin: right center; transform: translateY(-50%) translateX(16px) scaleX(0.92);
            opacity: 0; pointer-events: none;
            transition: opacity 0.22s ease, transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
        }
        body.sidebar-right .dock-body {
            right: auto; left: 30px; border-right: 1px solid var(--border); border-left: none;
            border-radius: 0 12px 12px 0; box-shadow: 10px 14px 32px rgba(0, 0, 0, 0.18);
            transform-origin: left center; transform: translateY(-50%) translateX(-16px) scaleX(0.92);
        }
        .side-dock.open .dock-body { opacity: 1; transform: translateY(-50%) translateX(0) scaleX(1); pointer-events: auto; }
        .dock-section-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: var(--ink-muted); margin-bottom: 8px; }
        .dock-divider { height: 1px; background: var(--border); margin: 12px 0; }
        .theme-list { display: flex; flex-direction: column; gap: 6px; }
        .dock-btn {
            display: flex; align-items: center; gap: 9px; width: 100%; padding: 8px 10px;
            border: 1px solid var(--border); border-radius: 8px; background: var(--surface-alt);
            color: var(--ink-soft); font-family: inherit; font-size: 12.5px; font-weight: 500; cursor: pointer;
        }
        .dock-btn svg { width: 15px; height: 15px; flex-shrink: 0; }
        .dock-btn:hover { color: var(--ink); border-color: var(--accent); }
        .dock-btn.active { background: var(--accent); color: #ffffff; border-color: var(--accent); font-weight: 600; }
        .dock-split { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
        .dock-split .dock-btn { justify-content: center; padding: 7px 6px; font-size: 12px; }

        /* Topbar */
        .topbar {
            display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center;
            gap: 12px; margin-bottom: 16px;
        }
        .topbar h1 { font-size: 22px; font-weight: 700; letter-spacing: -0.02em; }
        .topbar p { font-size: 13px; color: var(--ink-soft); margin-top: 2px; }
        .topbar-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .quick-pill {
            display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px; border-radius: 7px;
            background: var(--surface); border: 1px solid var(--border); color: var(--ink-soft);
            text-decoration: none; font-family: inherit; font-size: 12px; font-weight: 600; cursor: pointer;
        }
        .quick-pill:hover { border-color: var(--accent); color: var(--ink); background: var(--surface-alt); }

        /* Alerts */
        .alert {
            padding: 11px 14px; border-radius: 10px; font-size: 13px; font-weight: 500;
            margin-bottom: 16px; border: 1px solid transparent;
        }
        .alert-success { background: var(--accent-soft); color: var(--accent-text); border-color: var(--accent); }
        .alert-danger { background: var(--danger-soft); color: var(--danger-text); border-color: var(--danger); }

        /* Profile Studio Grid */
        .studio-grid {
            display: grid;
            grid-template-columns: 360px minmax(0, 1fr);
            gap: 16px;
            align-items: start;
        }

        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        }

        /* 3D Interactive Admin ID Card */
        .id-card-stage {
            perspective: 1000px;
            margin-bottom: 16px;
        }

        .id-card {
            position: relative;
            border-radius: 16px;
            border: 1px solid var(--border);
            background: var(--surface);
            overflow: hidden;
            box-shadow: 0 18px 36px -18px rgba(0, 0, 0, 0.25);
            transform-style: preserve-3d;
            transition: transform 0.18s ease-out;
        }

        .id-banner {
            height: 88px;
            position: relative;
            background: var(--surface-alt);
            border-bottom: 1px solid var(--border);
            overflow: hidden;
        }

        .id-banner.pat-stripes {
            background-image: repeating-linear-gradient(
                -45deg,
                var(--accent-soft),
                var(--accent-soft) 10px,
                transparent 10px,
                transparent 20px
            );
        }

        .id-banner.pat-grid {
            background-image: linear-gradient(var(--border) 1px, transparent 1px),
                              linear-gradient(90deg, var(--border) 1px, transparent 1px);
            background-size: 16px 16px;
        }

        .id-banner.pat-glow {
            background: radial-gradient(circle at 80% 20%, var(--accent-soft), transparent 65%),
                        radial-gradient(circle at 20% 90%, var(--accent-soft), transparent 55%),
                        var(--surface-alt);
        }

        .id-callsign-badge {
            position: absolute;
            top: 12px;
            right: 14px;
            font-family: 'IBM Plex Mono', monospace;
            font-size: 11px;
            font-weight: 600;
            padding: 4px 9px;
            border-radius: 6px;
            background: var(--surface);
            color: var(--ink);
            border: 1px solid var(--border);
        }

        .id-body {
            padding: 0 20px 20px;
            margin-top: -38px;
            position: relative;
            z-index: 2;
        }

        .id-avatar-ring {
            width: 76px;
            height: 76px;
            border-radius: 50%;
            background: var(--surface);
            border: 3px solid var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.14);
            margin-bottom: 12px;
            position: relative;
        }

        .id-avatar-ring svg {
            width: 38px;
            height: 38px;
        }

        .id-initials-text {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 24px;
            font-weight: 700;
            color: var(--ink);
        }

        .status-dot-live {
            position: absolute;
            bottom: 2px;
            right: 2px;
            width: 15px;
            height: 15px;
            border-radius: 50%;
            border: 2.5px solid var(--surface);
            background: #10b981;
        }

        .id-name {
            font-size: 20px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--ink);
        }

        .id-title-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-top: 4px;
            margin-bottom: 10px;
        }

        .id-role-pill {
            font-size: 12px;
            font-weight: 600;
            padding: 3px 9px;
            border-radius: 999px;
            background: var(--accent-soft);
            color: var(--accent-text);
        }

        .id-status-pill {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 11px;
            color: var(--ink-soft);
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .id-bio {
            font-size: 13px;
            line-height: 1.5;
            color: var(--ink-soft);
            margin-bottom: 14px;
            padding: 10px 12px;
            border-radius: 9px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
        }

        .id-meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            padding-top: 12px;
            border-top: 1px solid var(--border);
            font-size: 12px;
        }

        .id-meta-label {
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--ink-muted);
            margin-bottom: 2px;
        }

        .id-meta-val {
            font-weight: 600;
            color: var(--ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Right Column Tabs & Panels */
        .studio-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 14px;
        }

        .tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 14px;
            border-radius: 9px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--ink-soft);
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .tab-btn:hover { color: var(--ink); border-color: var(--accent); }
        .tab-btn.active { background: var(--ink); color: var(--surface); border-color: var(--ink); }

        .tab-pane { display: none; }
        .tab-pane.active { display: block; }

        .section-head {
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border);
        }
        .section-head h2 { font-size: 17px; font-weight: 700; color: var(--ink); }
        .section-head p { font-size: 12.5px; color: var(--ink-soft); margin-top: 3px; }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .field { margin-bottom: 14px; }
        .field.full { grid-column: 1 / -1; }
        .field label {
            display: block; font-size: 12.5px; font-weight: 600; color: var(--ink); margin-bottom: 6px;
        }
        .field input,
        .field select,
        .field textarea {
            width: 100%; padding: 10px 12px; font-size: 13.5px; font-family: inherit;
            color: var(--ink); background: var(--surface-alt); border: 1px solid var(--border);
            border-radius: 9px; outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .field textarea { resize: vertical; min-height: 76px; }
        .field input:focus,
        .field select:focus,
        .field textarea:focus {
            background: var(--surface);
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
        }

        /* Picker Grids */
        .picker-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .icon-pick-btn {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--ink);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .icon-pick-btn:hover { border-color: var(--accent); }
        .icon-pick-btn.active { background: var(--accent-soft); border-color: var(--accent); color: var(--accent-text); }
        .icon-pick-btn svg { width: 22px; height: 22px; }

        .ring-swatch-btn {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 2px solid var(--border);
            cursor: pointer;
            transition: transform 0.15s ease, border-color 0.15s ease;
        }
        .ring-swatch-btn:hover { transform: scale(1.1); }
        .ring-swatch-btn.active { border-color: var(--ink); transform: scale(1.12); box-shadow: 0 0 0 2px var(--surface), 0 0 0 4px var(--accent); }

        .chip-btn {
            padding: 7px 12px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--ink-soft);
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .chip-btn:hover { color: var(--ink); border-color: var(--accent); }
        .chip-btn.active { background: var(--accent); color: #ffffff; border-color: var(--accent); }

        .btn-save {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 10px 18px;
            border: none;
            border-radius: 9px;
            background: var(--accent);
            color: #ffffff;
            font-family: inherit;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .btn-save:hover { background: var(--accent-hover); }

        /* Password Strength Bar */
        .strength-track {
            height: 6px;
            border-radius: 999px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            overflow: hidden;
            margin-top: 6px;
        }
        .strength-bar {
            height: 100%;
            width: 0%;
            background: var(--danger);
            transition: width 0.25s ease, background-color 0.25s ease;
        }

        /* Session Telemetry Card */
        .telemetry-box {
            margin-top: 18px;
            padding: 14px;
            border-radius: 10px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            font-size: 12.5px;
        }

        @media (max-width: 1060px) {
            .studio-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 768px) {
            .sidebar { position: static; width: 100%; border-right: none; border-left: none !important; border-bottom: 1px solid var(--border); }
            .app-shell { flex-direction: column; }
            .main, body.sidebar-right .main, body.sidebar-collapsed .main { margin-left: 0; margin-right: 0; padding: 18px; }
            .form-grid { grid-template-columns: 1fr; }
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

<!-- Stationary Side-Dock Handle + Seamless Drawer -->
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

        <button type="button" id="toggleBgBtn" class="dock-btn">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
            <span id="toggleBgLabel">Background: On</span>
        </button>
    </div>
</aside>

<div class="app-shell">
    <!-- Sidebar -->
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
                <a href="admin-profile.php" class="nav-link active" title="Admin Profile & Customizer">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span class="nav-label">Admin Profile</span>
                    </span>
                </a>
                <a href="admin-enquiries.php" class="nav-link" title="Passenger Enquiries & Quick Replies (M5)">
                    <span class="nav-link-left">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <span class="nav-label">Enquiries</span>
                    </span>
                    <span class="tag">M5</span>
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
            </nav>
        </div>

        <div class="sidebar-footer">
            <a href="admin-profile.php" class="admin-user">
                <div class="admin-avatar" id="sidebarAvatarBox">
                    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="50" cy="27.5" r="19" fill="var(--ink)" />
                        <path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" fill="var(--ink)" />
                    </svg>
                </div>
                <div class="admin-meta">
                    <div class="name"><?= esc($adminUser['full_name']) ?></div>
                    <div class="email" id="sidebarCustomRole"><?= esc($adminUser['email']) ?></div>
                </div>
            </a>
            <a href="admin-logout.php" class="btn-logout" title="Sign Out">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span class="logout-label">Sign Out</span>
            </a>
        </div>
    </aside>

    <!-- Main Studio Content -->
    <main class="main">
        <header class="topbar">
            <div>
                <h1>Admin Profile Studio</h1>
                <p>Customize your administrator identity, security credentials, and workspace defaults.</p>
            </div>
            <div class="topbar-actions">
                <a href="admin-dashboard.php" class="quick-pill">&larr; Back to Dashboard</a>
                <button type="button" id="quickThemeBtn" class="quick-pill">Themes</button>
            </div>
        </header>

        <?php if ($successMsg !== ''): ?>
            <div class="alert alert-success"><?= esc($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger"><?= esc($errorMsg) ?></div>
        <?php endif; ?>

        <div class="studio-grid">
            <!-- Left Column: Live 3D Interactive Admin ID Card -->
            <div>
                <div class="id-card-stage">
                    <div id="liveIdCard" class="id-card">
                        <div id="previewBanner" class="id-banner pat-glow">
                            <span id="previewCallsign" class="id-callsign-badge">ADM-006</span>
                        </div>
                        <div class="id-body">
                            <div id="previewAvatarRing" class="id-avatar-ring">
                                <div id="previewAvatarSlot"></div>
                                <span id="previewStatusDot" class="status-dot-live"></span>
                            </div>

                            <div class="id-name" id="previewName"><?= esc($adminUser['full_name']) ?></div>
                            <div class="id-title-row">
                                <span class="id-role-pill" id="previewTitle">System Administrator</span>
                                <span class="id-status-pill" id="previewStatusText">ONLINE</span>
                            </div>

                            <div class="id-bio" id="previewBio">
                                Overseeing rail operations, route access, and system telemetry.
                            </div>

                            <div class="id-meta-grid">
                                <div>
                                    <div class="id-meta-label">Email</div>
                                    <div class="id-meta-val" title="<?= esc($adminUser['email']) ?>"><?= esc($adminUser['email']) ?></div>
                                </div>
                                <div>
                                    <div class="id-meta-label">Phone</div>
                                    <div class="id-meta-val"><?= esc($adminUser['phone_number'] ?: 'Not set') ?></div>
                                </div>
                                <div>
                                    <div class="id-meta-label">Clearance</div>
                                    <div class="id-meta-val mono"><?= strtoupper(esc($adminUser['role'])) ?></div>
                                </div>
                                <div>
                                    <div class="id-meta-label">Member Since</div>
                                    <div class="id-meta-val mono"><?= date('M Y', strtotime($adminUser['created_at'])) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Live Session Security Summary -->
                <div class="panel">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                        <strong style="font-size:13.5px;">Active Session Telemetry</strong>
                        <span class="tag" style="color:var(--accent-text);background:var(--accent-soft);border-color:var(--accent);">VERIFIED</span>
                    </div>
                    <div class="telemetry-box" style="margin-top:0;">
                        <div>
                            <div class="id-meta-label">Session ID</div>
                            <div class="mono" style="font-size:12px;"><?= substr(session_id(), 0, 12) ?>••••</div>
                        </div>
                        <div>
                            <div class="id-meta-label">CSRF Guard</div>
                            <div class="mono" style="font-size:12px;">Active (SHA-256)</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Multi-Tab Customizer Studio -->
            <div>
                <div class="studio-tabs" role="tablist">
                    <button type="button" class="tab-btn active" data-tab="tab-identity">Identity &amp; Avatar</button>
                    <button type="button" class="tab-btn" data-tab="tab-account">Account Details</button>
                    <button type="button" class="tab-btn" data-tab="tab-security">Security &amp; Password</button>
                    <button type="button" class="tab-btn" data-tab="tab-workspace">Workspace Defaults</button>
                </div>

                <!-- Tab 1: Identity & Avatar Customizer -->
                <section id="tab-identity" class="panel tab-pane active">
                    <div class="section-head">
                        <h2>Identity &amp; Badge Customizer</h2>
                        <p>Personalize your avatar emblem, ring color, banner style, title, and live duty status.</p>
                    </div>

                    <div class="field">
                        <label>Avatar Icon Style</label>
                        <div class="picker-grid" id="avatarPicker">
                            <button type="button" class="icon-pick-btn active" data-avatar="user" title="Classic User">
                                <svg viewBox="0 0 100 100"><circle cx="50" cy="27.5" r="19" fill="currentColor"/><path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" fill="currentColor"/></svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="shield" title="Security Shield">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="train" title="Rail Emblem">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="3" width="16" height="14" rx="3"/><path d="M4 11h16M8 17l-2 4M16 17l2 4M8 15h.01M16 15h.01"/></svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="terminal" title="Ops Terminal">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="initials" title="Initials Monogram">
                                <span style="font-family:'Space Grotesk',sans-serif;font-weight:700;font-size:15px;"><?= esc($initials) ?></span>
                            </button>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label>Avatar Ring Accent</label>
                            <div class="picker-grid" id="ringPicker">
                                <button type="button" class="ring-swatch-btn active" data-ring="var(--accent)" style="background:var(--accent);" title="Theme Accent"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#10b981" style="background:#10b981;" title="Emerald"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#f59e0b" style="background:#f59e0b;" title="Amber Gold"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#3b82f6" style="background:#3b82f6;" title="Cobalt"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#f43f5e" style="background:#f43f5e;" title="Crimson"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="var(--ink)" style="background:var(--ink);" title="Monochrome"></button>
                            </div>
                        </div>

                        <div class="field">
                            <label>Card Banner Pattern</label>
                            <div class="picker-grid" id="bannerPicker">
                                <button type="button" class="chip-btn active" data-banner="pat-glow">Glow</button>
                                <button type="button" class="chip-btn" data-banner="pat-stripes">Stripes</button>
                                <button type="button" class="chip-btn" data-banner="pat-grid">Grid</button>
                                <button type="button" class="chip-btn" data-banner="">Clean</button>
                            </div>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="customTitleInput">Display Title</label>
                            <input id="customTitleInput" type="text" maxlength="40" placeholder="System Administrator">
                        </div>

                        <div class="field">
                            <label for="customCallsignInput">Staff Callsign / ID</label>
                            <input id="customCallsignInput" type="text" maxlength="16" placeholder="ADM-006">
                        </div>
                    </div>

                    <div class="field">
                        <label>Live Duty Status</label>
                        <div class="picker-grid" id="statusPicker">
                            <button type="button" class="chip-btn active" data-status-text="ONLINE" data-status-color="#10b981">Online</button>
                            <button type="button" class="chip-btn" data-status-text="ON DUTY" data-status-color="#3b82f6">On Duty</button>
                            <button type="button" class="chip-btn" data-status-text="DISPATCH" data-status-color="#f59e0b">Dispatching</button>
                            <button type="button" class="chip-btn" data-status-text="DND" data-status-color="#f43f5e">Do Not Disturb</button>
                        </div>
                    </div>

                    <div class="field">
                        <label for="customBioInput">Shift Notes / Bio</label>
                        <textarea id="customBioInput" maxlength="180" placeholder="Overseeing rail operations, route access, and system telemetry."></textarea>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
                        <span id="identitySaveHint" class="mono" style="font-size:12px;color:var(--accent-text);">Changes save automatically</span>
                        <button type="button" id="resetIdentityBtn" class="chip-btn">Reset Identity</button>
                    </div>
                </section>

                <!-- Tab 2: Database Account Details -->
                <section id="tab-account" class="panel tab-pane">
                    <div class="section-head">
                        <h2>Account Details (Database)</h2>
                        <p>Update your administrator record stored in the shared `users` table.</p>
                    </div>

                    <form method="POST" action="admin-profile.php">
                        <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="form-grid">
                            <div class="field full">
                                <label for="full_name">Full Name</label>
                                <input id="full_name" type="text" name="full_name" value="<?= esc($adminUser['full_name']) ?>" required>
                            </div>

                            <div class="field">
                                <label for="email">Email Address</label>
                                <input id="email" type="email" name="email" value="<?= esc($adminUser['email']) ?>" required>
                            </div>

                            <div class="field">
                                <label for="phone_number">Phone Number</label>
                                <input id="phone_number" type="text" name="phone_number" value="<?= esc($adminUser['phone_number'] ?? '') ?>" placeholder="012-3456789">
                            </div>
                        </div>

                        <button type="submit" class="btn-save">Save Account Changes</button>
                    </form>
                </section>

                <!-- Tab 3: Security & Password Change -->
                <section id="tab-security" class="panel tab-pane">
                    <div class="section-head">
                        <h2>Security &amp; Password Update</h2>
                        <p>Verify your current password before setting a new hashed credential.</p>
                    </div>

                    <form method="POST" action="admin-profile.php">
                        <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="change_password">

                        <div class="field">
                            <label for="current_password">Current Password</label>
                            <input id="current_password" type="password" name="current_password" placeholder="Enter current password" required>
                        </div>

                        <div class="form-grid">
                            <div class="field">
                                <label for="new_password">New Password (min 12 chars)</label>
                                <input id="new_password" type="password" name="new_password" placeholder="At least 12 characters" minlength="12" required>
                                <div class="strength-track"><div id="pwdStrengthBar" class="strength-bar"></div></div>
                                <div id="pwdStrengthText" class="mono" style="font-size:11px;color:var(--ink-muted);margin-top:4px;">Strength: —</div>
                                <div style="font-size:11.5px;color:var(--ink-soft);margin-top:6px;">
                                    Must be 12+ characters with uppercase, lowercase, number, and special character.
                                </div>
                            </div>

                            <div class="field">
                                <label for="confirm_password">Confirm New Password</label>
                                <input id="confirm_password" type="password" name="confirm_password" placeholder="Re-enter new password" minlength="12" required>
                            </div>
                        </div>

                        <button type="submit" class="btn-save">Update Password</button>
                    </form>
                </section>

                <!-- Tab 4: Workspace Defaults -->
                <section id="tab-workspace" class="panel tab-pane">
                    <div class="section-head">
                        <h2>Workspace &amp; Dashboard Preferences</h2>
                        <p>Configure defaults shared across your Admin Login, Profile, and Dashboard.</p>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label>Default Theme</label>
                            <div class="picker-grid">
                                <button type="button" class="chip-btn" data-set-theme="light">Hypnotic White</button>
                                <button type="button" class="chip-btn" data-set-theme="lofi">Chill Lofi</button>
                                <button type="button" class="chip-btn" data-set-theme="snowy">Dark Snowy</button>
                                <button type="button" class="chip-btn" data-set-theme="cyberpunk">Cyberpunk</button>
                                <button type="button" class="chip-btn" data-set-theme="midnight">Festive Black</button>
                            </div>
                        </div>

                        <div class="field">
                            <label>Background GIF / Effects</label>
                            <div class="picker-grid">
                                <button type="button" id="wsBgOn" class="chip-btn">On</button>
                                <button type="button" id="wsBgOff" class="chip-btn">Off</button>
                            </div>
                        </div>

                        <div class="field">
                            <label>Sidebar Side</label>
                            <div class="picker-grid">
                                <button type="button" class="chip-btn" data-sidebar-pos="left">Left</button>
                                <button type="button" class="chip-btn" data-sidebar-pos="right">Right</button>
                            </div>
                        </div>

                        <div class="field">
                            <label>Default Recent Bookings Shown</label>
                            <div class="picker-grid" id="defaultRowsPicker">
                                <button type="button" class="chip-btn" data-rows="5">5 rows</button>
                                <button type="button" class="chip-btn" data-rows="10">10 rows</button>
                                <button type="button" class="chip-btn" data-rows="15">15 rows</button>
                            </div>
                        </div>
                    </div>

                    <div style="padding-top:12px;border-top:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
                        <span class="mono" style="font-size:12px;color:var(--ink-soft);">Synced across all M6 pages</span>
                        <button type="button" id="resetAllPrefsBtn" class="chip-btn">Reset All Preferences</button>
                    </div>
                </section>
            </div>
        </div>
    </main>
</div>

<script>
    // 1. Side Dock & Theme / Sidebar Sync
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

    // Background On/Off Sync
    const toggleBgBtn = document.getElementById('toggleBgBtn');
    const toggleBgLabel = document.getElementById('toggleBgLabel');
    const wsBgOn = document.getElementById('wsBgOn');
    const wsBgOff = document.getElementById('wsBgOff');

    function applyBgDisabled(off) {
        document.documentElement.classList.toggle('bg-disabled', off);
        localStorage.setItem('crs_m6_bg_off', off ? '1' : '0');
        toggleBgBtn.classList.toggle('active', off);
        toggleBgLabel.textContent = off ? 'Background: Off' : 'Background: On';
        if (wsBgOn) wsBgOn.classList.toggle('active', !off);
        if (wsBgOff) wsBgOff.classList.toggle('active', off);
    }
    applyBgDisabled(localStorage.getItem('crs_m6_bg_off') === '1');
    toggleBgBtn.addEventListener('click', () => applyBgDisabled(!document.documentElement.classList.contains('bg-disabled')));
    if (wsBgOn) wsBgOn.addEventListener('click', () => applyBgDisabled(false));
    if (wsBgOff) wsBgOff.addEventListener('click', () => applyBgDisabled(true));

    // 2. Studio Tabs
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabPanes = document.querySelectorAll('.tab-pane');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            tabBtns.forEach(b => b.classList.remove('active'));
            tabPanes.forEach(p => p.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById(btn.getAttribute('data-tab')).classList.add('active');
        });
    });

    // 3. Live 3D Admin ID Card Tilt
    const liveIdCard = document.getElementById('liveIdCard');
    liveIdCard.addEventListener('mousemove', (e) => {
        const rect = liveIdCard.getBoundingClientRect();
        const x = (e.clientX - rect.left) / rect.width - 0.5;
        const y = (e.clientY - rect.top) / rect.height - 0.5;
        liveIdCard.style.transform = `rotateY(${x * 8}deg) rotateX(${-y * 8}deg)`;
    });
    liveIdCard.addEventListener('mouseleave', () => {
        liveIdCard.style.transform = 'rotateY(0deg) rotateX(0deg)';
    });

    // 4. Identity & Avatar Customizer
    const avatarSvgs = {
        user: '<svg viewBox="0 0 100 100"><circle cx="50" cy="27.5" r="19" fill="var(--ink)"/><path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" fill="var(--ink)"/></svg>',
        shield: '<svg viewBox="0 0 24 24" fill="none" stroke="var(--ink)" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>',
        train: '<svg viewBox="0 0 24 24" fill="none" stroke="var(--ink)" stroke-width="2"><rect x="4" y="3" width="16" height="14" rx="3"/><path d="M4 11h16M8 17l-2 4M16 17l2 4M8 15h.01M16 15h.01"/></svg>',
        terminal: '<svg viewBox="0 0 24 24" fill="none" stroke="var(--ink)" stroke-width="2"><polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>',
        initials: '<span class="id-initials-text"><?= esc($initials) ?></span>'
    };

    const defaultPrefs = {
        avatar: 'user',
        ringColor: 'var(--accent)',
        banner: 'pat-glow',
        title: 'System Administrator',
        callsign: 'ADM-006',
        statusText: 'ONLINE',
        statusColor: '#10b981',
        bio: 'Overseeing rail operations, route access, and system telemetry.'
    };

    let prefs = Object.assign({}, defaultPrefs, JSON.parse(localStorage.getItem('crs_m6_profile_prefs') || '{}'));

    const previewAvatarSlot = document.getElementById('previewAvatarSlot');
    const previewAvatarRing = document.getElementById('previewAvatarRing');
    const previewBanner = document.getElementById('previewBanner');
    const previewTitle = document.getElementById('previewTitle');
    const previewCallsign = document.getElementById('previewCallsign');
    const previewStatusDot = document.getElementById('previewStatusDot');
    const previewStatusText = document.getElementById('previewStatusText');
    const previewBio = document.getElementById('previewBio');
    const sidebarAvatarBox = document.getElementById('sidebarAvatarBox');
    const sidebarCustomRole = document.getElementById('sidebarCustomRole');

    const customTitleInput = document.getElementById('customTitleInput');
    const customCallsignInput = document.getElementById('customCallsignInput');
    const customBioInput = document.getElementById('customBioInput');

    function renderProfilePrefs() {
        previewAvatarSlot.innerHTML = avatarSvgs[prefs.avatar] || avatarSvgs.user;
        previewAvatarRing.style.borderColor = prefs.ringColor;
        if (sidebarAvatarBox) sidebarAvatarBox.style.borderColor = prefs.ringColor;

        previewBanner.className = 'id-banner ' + (prefs.banner || '');
        previewTitle.textContent = prefs.title || 'System Administrator';
        if (sidebarCustomRole) sidebarCustomRole.textContent = prefs.title || '<?= esc($adminUser['email']) ?>';

        previewCallsign.textContent = prefs.callsign || 'ADM-006';
        previewStatusDot.style.background = prefs.statusColor;
        previewStatusText.textContent = prefs.statusText;
        previewBio.textContent = prefs.bio || defaultPrefs.bio;

        customTitleInput.value = prefs.title;
        customCallsignInput.value = prefs.callsign;
        customBioInput.value = prefs.bio;

        document.querySelectorAll('#avatarPicker .icon-pick-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-avatar') === prefs.avatar));
        document.querySelectorAll('#ringPicker .ring-swatch-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-ring') === prefs.ringColor));
        document.querySelectorAll('#bannerPicker .chip-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-banner') === prefs.banner));
        document.querySelectorAll('#statusPicker .chip-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-status-text') === prefs.statusText));

        localStorage.setItem('crs_m6_profile_prefs', JSON.stringify(prefs));
    }

    document.querySelectorAll('#avatarPicker .icon-pick-btn').forEach(btn => {
        btn.addEventListener('click', () => { prefs.avatar = btn.getAttribute('data-avatar'); renderProfilePrefs(); });
    });
    document.querySelectorAll('#ringPicker .ring-swatch-btn').forEach(btn => {
        btn.addEventListener('click', () => { prefs.ringColor = btn.getAttribute('data-ring'); renderProfilePrefs(); });
    });
    document.querySelectorAll('#bannerPicker .chip-btn').forEach(btn => {
        btn.addEventListener('click', () => { prefs.banner = btn.getAttribute('data-banner'); renderProfilePrefs(); });
    });
    document.querySelectorAll('#statusPicker .chip-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            prefs.statusText = btn.getAttribute('data-status-text');
            prefs.statusColor = btn.getAttribute('data-status-color');
            renderProfilePrefs();
        });
    });

    customTitleInput.addEventListener('input', () => { prefs.title = customTitleInput.value; renderProfilePrefs(); });
    customCallsignInput.addEventListener('input', () => { prefs.callsign = customCallsignInput.value; renderProfilePrefs(); });
    customBioInput.addEventListener('input', () => { prefs.bio = customBioInput.value; renderProfilePrefs(); });

    document.getElementById('resetIdentityBtn').addEventListener('click', () => {
        prefs = Object.assign({}, defaultPrefs);
        renderProfilePrefs();
    });

    renderProfilePrefs();

    // 5. Password Strength Meter
    const newPwdInput = document.getElementById('new_password');
    const pwdBar = document.getElementById('pwdStrengthBar');
    const pwdText = document.getElementById('pwdStrengthText');
    if (newPwdInput) {
        newPwdInput.addEventListener('input', () => {
            const val = newPwdInput.value;
            let score = 0;
            if (val.length >= 12) score++;
            if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
            if (/[0-9]/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;

            const widths = ['0%', '25%', '50%', '75%', '100%'];
            const colors = ['var(--danger)', 'var(--danger)', 'var(--warn)', 'var(--accent)', '#10b981'];
            const labels = ['—', 'Weak (needs 12+ chars & mixed types)', 'Fair', 'Almost there', 'Strong (Meets Policy)'];

            pwdBar.style.width = widths[score];
            pwdBar.style.backgroundColor = colors[score];
            pwdText.textContent = 'Strength: ' + labels[score];
        });
    }

    // 6. Workspace Default Rows Preference
    const rowsBtns = document.querySelectorAll('#defaultRowsPicker .chip-btn');
    function applyDefaultRows(n) {
        localStorage.setItem('crs_m6_default_rows', String(n));
        rowsBtns.forEach(b => b.classList.toggle('active', b.getAttribute('data-rows') === String(n)));
    }
    applyDefaultRows(localStorage.getItem('crs_m6_default_rows') || '5');
    rowsBtns.forEach(btn => btn.addEventListener('click', () => applyDefaultRows(btn.getAttribute('data-rows'))));

    document.getElementById('resetAllPrefsBtn').addEventListener('click', () => {
        ['crs_m6_theme', 'crs_m6_bg_off', 'crs_m6_sidebar_pos', 'crs_m6_sidebar_collapsed',
         'crs_m6_default_rows', 'crs_m6_profile_prefs', 'crs_m6_sec_order', 'crs_m6_kpi_order', 'crs_m6_ana_order']
            .forEach(k => localStorage.removeItem(k));
        location.reload();
    });
</script>
</body>
</html>
