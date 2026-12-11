<?php
// public/admin-login.php - Admin Authentication Portal (M6)
require_once __DIR__ . '/../app/helpers/auth.php';
start_secure_session();

$dbError = "";
$pdo = null;
try {
    require_once __DIR__ . '/../app/config/database.php';
} catch (Throwable $e) {
    error_log('CRS M6 Admin Login DB Error: ' . $e->getMessage());
    $dbError = "Database connection is currently unavailable. Contact your administrator.";
}

if (is_admin()) {
    header("Location: admin-dashboard.php");
    exit();
}

$error = $dbError;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Rate-limiting state (per session)
if (!isset($_SESSION['admin_login_attempts'])) {
    $_SESSION['admin_login_attempts'] = ['count' => 0, 'first_at' => 0, 'lock_until' => 0];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $now = time();
    $attempts = &$_SESSION['admin_login_attempts'];

    // Reset sliding window after 10 minutes
    if ($attempts['first_at'] > 0 && ($now - $attempts['first_at']) > 600 && $attempts['lock_until'] <= $now) {
        $attempts = ['count' => 0, 'first_at' => 0, 'lock_until' => 0];
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Session validation failed. Please refresh and try again.";
    } elseif ($attempts['lock_until'] > $now) {
        $waitSec = $attempts['lock_until'] - $now;
        $error = "Too many failed sign-in attempts. Please wait {$waitSec} seconds before trying again.";
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            $error = "Please enter both email address and password.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid administrator email address.";
        } elseif (!$pdo instanceof PDO) {
            $error = "Database connection unavailable.";
        } else {
            try {
                // Strict email-only lookup (unique constraint)
                $stmt = $pdo->prepare("SELECT user_id, full_name, email, password, role FROM users WHERE email = :email LIMIT 1");
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    if ($user['role'] === 'admin') {
                        // Reset throttling state, regenerate session ID, and rotate CSRF token
                        $_SESSION['admin_login_attempts'] = ['count' => 0, 'first_at' => 0, 'lock_until' => 0];
                        unset($_SESSION['admin_login_locked_until']);
                        session_regenerate_id(true);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['role'] = $user['role'];

                        header("Location: admin-dashboard.php");
                        exit();
                    } else {
                        $error = "Access denied. Administrator clearance required.";
                    }
                } else {
                    if ($attempts['first_at'] === 0) {
                        $attempts['first_at'] = $now;
                    }
                    $attempts['count']++;

                    // Progressive delay on repeated failures (200ms - 800ms) + 60s lockout at 5 attempts
                    if ($attempts['count'] >= 5) {
                        $attempts['lock_until'] = $now + 60;
                        $error = "Too many failed sign-in attempts. Locked for 60 seconds.";
                    } else {
                        if ($attempts['count'] >= 2) {
                            usleep(min(800000, $attempts['count'] * 200000));
                        }
                        $error = "Invalid administrator email or password.";
                    }
                }
            } catch (PDOException $e) {
                error_log('CRS M6 Admin Auth Query Error: ' . $e->getMessage());
                $error = "Unable to verify credentials right now. Please try again later.";
            }
        }
    }
}

$skipIntro = !empty($error) || isset($_GET['error']) || isset($_GET['logged_out']);
if ($error === '' && ($_GET['error'] ?? '') === 'unauthorized') {
    $error = "Administrator sign-in is required to access that page.";
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Sign In | CRS</title>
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
            --grid-dot: transparent;
            --accent: #059669;
            --accent-hover: #047857;
            --accent-soft: #dcfce7;
            --btn-bg: #111827;
            --btn-ink: #ffffff;
            --icon-fill: #111827;
            --cursor-fill: rgba(17, 24, 39, 0.08);
            --cursor-stroke: rgba(5, 150, 105, 0.30);
            --ring-border: rgba(17, 24, 39, 0.14);
            --spotlight: rgba(5, 150, 105, 0.08);
            --shadow: 0 20px 40px -20px rgba(0, 0, 0, 0.18), 0 1px 3px rgba(0, 0, 0, 0.06);
            --danger-bg: #fef2f2;
            --danger-ink: #b91c1c;
            --danger-border: #fecaca;
            --warn-bg: #fffbeb;
            --warn-ink: #b45309;
            --warn-border: #fde68a;
            --info-bg: #ecfdf5;
            --info-ink: #047857;
            --info-border: #a7f3d0;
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
            --grid-dot: transparent;
            --accent: #fb923c;
            --accent-hover: #ea580c;
            --accent-soft: rgba(251, 146, 60, 0.18);
            --btn-bg: #fb923c;
            --btn-ink: #1b120e;
            --icon-fill: #fef3e2;
            --cursor-fill: rgba(254, 243, 226, 0.10);
            --cursor-stroke: rgba(251, 146, 60, 0.45);
            --ring-border: rgba(254, 243, 226, 0.22);
            --spotlight: rgba(251, 146, 60, 0.14);
            --shadow: 0 24px 52px -16px rgba(10, 5, 3, 0.78);
            --danger-bg: rgba(244, 63, 94, 0.18);
            --danger-ink: #fda4af;
            --danger-border: rgba(244, 63, 94, 0.35);
            --warn-bg: rgba(251, 191, 36, 0.18);
            --warn-ink: #fde68a;
            --warn-border: rgba(251, 191, 36, 0.35);
            --info-bg: rgba(251, 146, 60, 0.18);
            --info-ink: #fed7aa;
            --info-border: rgba(251, 146, 60, 0.35);
        }

        /* Theme 5: Cyberpunk (Blurred Synthwave Grid GIF) */
        [data-theme="cyberpunk"] {
            --bg: #090414;
            --surface: rgba(18, 10, 36, 0.80);
            --surface-alt: rgba(31, 16, 58, 0.86);
            --ink: #f8f5ff;
            --ink-soft: #d4b8ff;
            --ink-muted: #9b7fd1;
            --border: rgba(255, 42, 133, 0.32);
            --grid-dot: transparent;
            --accent: #22d3ee;
            --accent-hover: #06b6d4;
            --accent-soft: rgba(34, 211, 238, 0.18);
            --btn-bg: #ff2a85;
            --btn-ink: #ffffff;
            --icon-fill: #22d3ee;
            --cursor-fill: rgba(34, 211, 238, 0.10);
            --cursor-stroke: rgba(255, 42, 133, 0.50);
            --ring-border: rgba(34, 211, 238, 0.28);
            --spotlight: rgba(255, 42, 133, 0.15);
            --shadow: 0 24px 52px -16px rgba(9, 4, 20, 0.88);
            --danger-bg: rgba(255, 42, 133, 0.18);
            --danger-ink: #ff8ec2;
            --danger-border: rgba(255, 42, 133, 0.38);
            --warn-bg: rgba(250, 204, 21, 0.16);
            --warn-ink: #fde047;
            --warn-border: rgba(250, 204, 21, 0.35);
            --info-bg: rgba(34, 211, 238, 0.16);
            --info-ink: #67e8f9;
            --info-border: rgba(34, 211, 238, 0.35);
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
            --grid-dot: transparent;
            --accent: #f59e0b;
            --accent-hover: #d97706;
            --accent-soft: rgba(245, 158, 11, 0.18);
            --btn-bg: #f59e0b;
            --btn-ink: #0c131d;
            --icon-fill: #eef4fb;
            --cursor-fill: rgba(238, 244, 251, 0.12);
            --cursor-stroke: rgba(251, 191, 36, 0.45);
            --ring-border: rgba(238, 244, 251, 0.22);
            --spotlight: rgba(245, 158, 11, 0.12);
            --shadow: 0 24px 52px -16px rgba(0, 0, 0, 0.75);
            --danger-bg: rgba(239, 68, 68, 0.18);
            --danger-ink: #fca5a5;
            --danger-border: rgba(239, 68, 68, 0.35);
            --warn-bg: rgba(245, 158, 11, 0.18);
            --warn-ink: #fcd34d;
            --warn-border: rgba(245, 158, 11, 0.35);
            --info-bg: rgba(56, 189, 248, 0.18);
            --info-ink: #bae6fd;
            --info-border: rgba(56, 189, 248, 0.35);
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
            --grid-dot: transparent;
            --accent: #3b82f6;
            --accent-hover: #2563eb;
            --accent-soft: rgba(59, 130, 246, 0.14);
            --btn-bg: #3b82f6;
            --btn-ink: #ffffff;
            --icon-fill: #f8fafc;
            --cursor-fill: rgba(248, 250, 252, 0.06);
            --cursor-stroke: rgba(59, 130, 246, 0.38);
            --ring-border: rgba(148, 163, 184, 0.14);
            --spotlight: rgba(59, 130, 246, 0.11);
            --shadow: 0 24px 52px -16px rgba(0, 0, 0, 0.85);
            --danger-bg: rgba(239, 68, 68, 0.14);
            --danger-ink: #fca5a5;
            --danger-border: rgba(239, 68, 68, 0.32);
            --warn-bg: rgba(245, 158, 11, 0.14);
            --warn-ink: #fcd34d;
            --warn-border: rgba(245, 158, 11, 0.32);
            --info-bg: rgba(59, 130, 246, 0.14);
            --info-ink: #93c5fd;
            --info-border: rgba(59, 130, 246, 0.32);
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
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
            transition: background-color 0.25s ease, color 0.25s ease;
        }

        h1, h2, h3 {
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

        /* Blurred GIF Snowy Background */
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
            background: linear-gradient(180deg, rgba(8, 13, 22, 0.44) 0%, rgba(8, 13, 22, 0.34) 50%, rgba(8, 13, 22, 0.56) 100%);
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
            background: rgba(240, 240, 243, 0.48);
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
            background: linear-gradient(180deg, rgba(24, 14, 10, 0.45) 0%, rgba(28, 16, 12, 0.35) 50%, rgba(18, 10, 8, 0.58) 100%);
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
            background: linear-gradient(180deg, rgba(11, 4, 24, 0.44) 0%, rgba(16, 6, 34, 0.30) 50%, rgba(8, 3, 18, 0.56) 100%);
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
            background: rgba(3, 5, 8, 0.25);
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

        [data-theme="light"] .card,
        [data-theme="light"] .dock-handle,
        [data-theme="light"] .dock-body,
        [data-theme="lofi"] .card,
        [data-theme="lofi"] .dock-handle,
        [data-theme="lofi"] .dock-body,
        [data-theme="snowy"] .card,
        [data-theme="snowy"] .dock-handle,
        [data-theme="snowy"] .dock-body,
        [data-theme="cyberpunk"] .card,
        [data-theme="cyberpunk"] .dock-handle,
        [data-theme="cyberpunk"] .dock-body,
        [data-theme="midnight"] .card,
        [data-theme="midnight"] .dock-handle,
        [data-theme="midnight"] .dock-body {
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }

        /* Background Off Mode */
        html.bg-disabled .hypnotic-bg,
        html.bg-disabled .lofi-bg,
        html.bg-disabled .snowy-bg,
        html.bg-disabled .cyberpunk-bg,
        html.bg-disabled .festive-bg,
        html.bg-disabled .bg-grid,
        html.bg-disabled .cursor-spotlight,
        html.bg-disabled .cursor-bg-icon,
        html.bg-disabled .cursor-bg-ring {
            display: none !important;
        }

        .dock-divider {
            height: 1px;
            background: var(--border);
            margin: 10px 0;
        }

        /* Small Cursor-Following User Icon (Login Only) */
        .cursor-spotlight {
            position: fixed;
            inset: 0;
            z-index: 1;
            pointer-events: none;
            background: radial-gradient(
                220px circle at var(--mx, 50%) var(--my, 50%),
                var(--spotlight),
                transparent 72%
            );
        }

        .cursor-bg-ring {
            position: fixed;
            top: 0;
            left: 0;
            width: 104px;
            height: 104px;
            z-index: 1;
            pointer-events: none;
            border-radius: 50%;
            border: 1px dashed var(--ring-border);
            will-change: transform;
            opacity: 0;
            transition: opacity 0.35s ease;
        }

        .cursor-bg-icon {
            position: fixed;
            top: 0;
            left: 0;
            width: 72px;
            height: 72px;
            z-index: 1;
            pointer-events: none;
            will-change: transform;
            opacity: 0;
            transition: opacity 0.35s ease;
        }

        body.cursor-active .cursor-bg-icon,
        body.cursor-active .cursor-bg-ring {
            opacity: 1;
        }

        .cursor-bg-icon svg {
            width: 100%;
            height: 100%;
            overflow: visible;
        }

        /* Stationary Handle + Seamless Slide-Out Drawer */
        .dock-handle {
            position: fixed;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            z-index: 65;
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
            box-shadow: -4px 6px 18px rgba(0, 0, 0, 0.12);
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.25s ease;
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
            z-index: 60;
            padding: 14px 16px;
            width: 198px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-right: none;
            border-radius: 12px 0 0 12px;
            box-shadow: -10px 14px 32px rgba(0, 0, 0, 0.16);
            transform-origin: right center;
            transform: translateY(-50%) translateX(16px) scaleX(0.92);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.22s ease, transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.25s ease, border-color 0.25s ease;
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

        .dock-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--ink-muted);
            margin-bottom: 10px;
        }

        .theme-list {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .theme-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: var(--surface-alt);
            color: var(--ink-soft);
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .theme-btn svg {
            width: 15px;
            height: 15px;
            flex-shrink: 0;
        }

        .theme-btn:hover {
            color: var(--ink);
            border-color: var(--accent);
        }

        .theme-btn.active {
            background: var(--accent);
            color: #ffffff;
            border-color: var(--accent);
            font-weight: 600;
        }

        /* Center Ball -> User Icon Morph Stage */
        .morph-stage {
            position: fixed;
            inset: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 30;
            pointer-events: none;
            transition: opacity 0.45s ease, transform 0.6s cubic-bezier(0.22, 1, 0.36, 1);
        }

        body.portal-ready .morph-stage {
            opacity: 0;
            transform: translateY(-100px) scale(0.5);
        }

        .morph-box {
            position: relative;
            width: 120px;
            height: 120px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .morph-pulse-ring {
            position: absolute;
            inset: 8px;
            border-radius: 50%;
            border: 1.5px solid var(--accent);
            opacity: 0.4;
            animation: pulseRing 1.9s cubic-bezier(0.22, 1, 0.36, 1) infinite;
        }

        .morph-svg {
            width: 96px;
            height: 96px;
            overflow: visible;
        }

        .morph-svg.is-gooey .morph-group {
            filter: url(#ball-user-goo);
        }

        .morph-head {
            transform-origin: 50px 50px;
            transition: transform 0.85s cubic-bezier(0.34, 1.45, 0.64, 1);
        }

        .morph-shoulders {
            transform-origin: 50px 50px;
            transition: transform 0.85s cubic-bezier(0.34, 1.45, 0.64, 1), opacity 0.35s ease;
        }

        .morph-stage.state-ball .morph-head {
            transform: translate(0px, 22.5px) scale(1.42);
        }

        .morph-stage.state-ball .morph-shoulders {
            transform: translate(0px, -22px) scale(0.3, 0.32);
            opacity: 0;
        }

        .morph-stage.state-user .morph-head {
            transform: translate(0px, 0px) scale(1);
        }

        .morph-stage.state-user .morph-shoulders {
            transform: translate(0px, 0px) scale(1);
            opacity: 1;
        }

        .morph-label {
            margin-top: 14px;
            font-family: 'IBM Plex Mono', monospace;
            font-size: 11.5px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--ink-soft);
        }

        @keyframes pulseRing {
            0% { transform: scale(0.85); opacity: 0.7; }
            100% { transform: scale(1.45); opacity: 0; }
        }

        /* Login Card */
        .login-container {
            width: 100%;
            max-width: 400px;
            padding: 20px;
            position: relative;
            z-index: 10;
            opacity: 0;
            transform: translateY(18px) scale(0.98);
            transition: opacity 0.55s cubic-bezier(0.22, 1, 0.36, 1), transform 0.55s cubic-bezier(0.22, 1, 0.36, 1);
            pointer-events: none;
        }

        body.portal-ready .login-container {
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 34px 30px 26px;
            box-shadow: var(--shadow);
            transition: background-color 0.25s ease, border-color 0.25s ease;
        }

        .card-header {
            text-align: center;
            margin-bottom: 24px;
        }

        .avatar-trigger {
            width: 56px;
            height: 56px;
            margin: 0 auto 14px;
            border-radius: 50%;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
        }

        .avatar-trigger:hover {
            transform: scale(1.06);
            border-color: var(--accent);
            background: var(--accent-soft);
        }

        .avatar-trigger svg {
            width: 28px;
            height: 28px;
        }

        .card-header h1 {
            font-size: 21px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--ink);
            margin-bottom: 4px;
        }

        .card-header p {
            font-size: 13px;
            color: var(--ink-soft);
        }

        .alert {
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 16px;
            border: 1px solid transparent;
        }

        .alert-danger {
            background: var(--danger-bg);
            color: var(--danger-ink);
            border-color: var(--danger-border);
        }

        .alert-warn {
            background: var(--warn-bg);
            color: var(--warn-ink);
            border-color: var(--warn-border);
        }

        .alert-info {
            background: var(--info-bg);
            color: var(--info-ink);
            border-color: var(--info-border);
        }

        .field {
            margin-bottom: 15px;
        }

        .field label {
            display: block;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--ink);
            margin-bottom: 6px;
        }

        .field input {
            width: 100%;
            padding: 11px 13px;
            font-size: 14px;
            font-family: inherit;
            color: var(--ink);
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 9px;
            outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }

        .field input::placeholder {
            color: var(--ink-muted);
        }

        .field input:focus {
            background: var(--surface);
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
        }

        .btn-submit {
            width: 100%;
            margin-top: 6px;
            padding: 11px 16px;
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            color: var(--btn-ink);
            background: var(--btn-bg);
            border: none;
            border-radius: 9px;
            cursor: pointer;
            transition: background-color 0.15s ease, transform 0.12s ease;
        }

        .btn-submit:hover {
            background: var(--accent);
            color: #ffffff;
        }

        .btn-submit:active {
            transform: scale(0.99);
        }

        .demo-creds {
            margin-top: 14px;
            padding: 10px 12px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 8px;
            font-family: 'IBM Plex Mono', monospace;
            font-size: 11.5px;
            color: var(--ink-soft);
            display: flex;
            justify-content: space-between;
        }

        .demo-creds strong {
            color: var(--ink);
        }

        .card-footer {
            margin-top: 18px;
            padding-top: 14px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
        }

        .card-footer a,
        .card-footer button {
            background: none;
            border: none;
            padding: 0;
            font-family: inherit;
            font-size: 12px;
            font-weight: 500;
            color: var(--accent);
            text-decoration: none;
            cursor: pointer;
        }

        .card-footer a:hover,
        .card-footer button:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body class="<?= $skipIntro ? 'portal-ready' : '' ?>">

<div class="bg-grid"></div>
<div class="hypnotic-bg" aria-hidden="true"></div>
<div class="lofi-bg" aria-hidden="true"></div>
<div class="snowy-bg" aria-hidden="true"></div>
<div class="cyberpunk-bg" aria-hidden="true"></div>
<div class="festive-bg" aria-hidden="true"></div>
<div class="cursor-spotlight" id="cursorSpotlight"></div>

<!-- Small Cursor-Following User Icon (Login Only) -->
<div class="cursor-bg-ring" id="cursorBgRing" aria-hidden="true"></div>
<div class="cursor-bg-icon" id="cursorBgIcon" aria-hidden="true">
    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
        <g fill="var(--cursor-fill)" stroke="var(--cursor-stroke)" stroke-width="1.5">
            <circle cx="50" cy="27.5" r="19" />
            <path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" />
        </g>
    </svg>
</div>

<!-- Collapsible Side-Docked Theme Panel -->
<aside id="sideDock" class="side-dock" aria-label="Theme Options">
    <button type="button" id="dockToggle" class="dock-handle" title="Toggle Theme Panel">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/>
            <circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/>
            <circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/>
            <circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/>
            <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>
        </svg>
    </button>
    <div class="dock-body">
        <div class="dock-title">Appearance</div>
        <div class="theme-list">
            <button type="button" class="theme-btn" data-set-theme="light">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                Hypnotic White
            </button>
            <button type="button" class="theme-btn" data-set-theme="lofi">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><line x1="6" y1="2" x2="6" y2="4"/><line x1="10" y1="2" x2="10" y2="4"/><line x1="14" y1="2" x2="14" y2="4"/></svg>
                Chill Lofi
            </button>
            <button type="button" class="theme-btn" data-set-theme="snowy">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="2" y1="12" x2="22" y2="12"/><line x1="12" y1="2" x2="12" y2="22"/><path d="m20 16-4-4 4-4M4 8l4 4-4 4M16 4l-4 4-4-4M8 20l4-4 4 4"/></svg>
                Dark Snowy
            </button>
            <button type="button" class="theme-btn" data-set-theme="cyberpunk">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                Cyberpunk
            </button>
            <button type="button" class="theme-btn" data-set-theme="midnight">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                Festive Black
            </button>
        </div>
        <div class="dock-divider"></div>
        <button type="button" id="toggleBgBtn" class="theme-btn">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
            <span id="toggleBgLabel">Background: On</span>
        </button>
    </div>
</aside>

<!-- Center Screen Ball -> User Icon Morph Stage -->
<div id="morphStage" class="morph-stage state-ball" aria-hidden="true">
    <div class="morph-box">
        <div class="morph-pulse-ring"></div>
        <svg id="morphSvg" class="morph-svg is-gooey" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <filter id="ball-user-goo">
                    <feGaussianBlur in="SourceGraphic" stdDeviation="3.2" result="blur" />
                    <feColorMatrix in="blur" mode="matrix" values="
                        1 0 0 0 0
                        0 1 0 0 0
                        0 0 1 0 0
                        0 0 0 20 -8" result="goo" />
                    <feComposite in="SourceGraphic" in2="goo" operator="atop"/>
                </filter>
            </defs>
            <g class="morph-group" fill="var(--icon-fill)">
                <circle class="morph-head" cx="50" cy="27.5" r="19" />
                <path class="morph-shoulders" d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" />
            </g>
        </svg>
    </div>
    <div id="morphLabel" class="morph-label">Admin Portal</div>
</div>

<!-- Login Card -->
<div class="login-container">
    <div class="card">
        <div class="card-header">
            <div id="replayAvatarBtn" class="avatar-trigger" title="Replay ball-to-user icon transition">
                <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="50" cy="27.5" r="19" fill="var(--icon-fill)" />
                    <path d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z" fill="var(--icon-fill)" />
                </svg>
            </div>
            <h1>Administrator Sign In</h1>
            <p>Computerized Railway Reservation System</p>
        </div>

        <?php if (isset($_GET['error']) && $_GET['error'] === 'unauthorized'): ?>
            <div class="alert alert-warn">Please sign in with an administrator account to continue.</div>
        <?php endif; ?>

        <?php if (isset($_GET['logged_out'])): ?>
            <div class="alert alert-info">You have been signed out.</div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?= esc($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="admin-login.php">
            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">

            <div class="field">
                <label for="email">Administrator Email</label>
                <input id="email" type="email" name="email" placeholder="admin@crs.local" required autofocus>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" placeholder="Enter your password" required>
            </div>

            <button type="submit" class="btn-submit">Sign In</button>
        </form>

        <div class="card-footer" style="justify-content:center;">
            <button type="button" id="replayIntroBtn">Replay Icon Morph</button>
        </div>
    </div>
</div>

<script>
    // 1. Side-Docked Theme Panel & 4-Theme Manager
    const sideDock = document.getElementById('sideDock');
    const dockToggle = document.getElementById('dockToggle');
    const themeBtns = document.querySelectorAll('[data-set-theme]');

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

    // 2. Center Ball-to-User-Icon Morph Sequence
    const morphStage = document.getElementById('morphStage');
    const morphSvg = document.getElementById('morphSvg');
    const morphLabel = document.getElementById('morphLabel');
    const replayAvatarBtn = document.getElementById('replayAvatarBtn');
    const replayIntroBtn = document.getElementById('replayIntroBtn');

    let timers = [];

    function playMorph() {
        timers.forEach(clearTimeout);
        timers = [];

        document.body.classList.remove('portal-ready');
        morphStage.classList.remove('state-user');
        morphStage.classList.add('state-ball');
        morphSvg.classList.add('is-gooey');
        morphLabel.textContent = 'Admin Portal';

        timers.push(setTimeout(() => {
            morphStage.classList.remove('state-ball');
            morphStage.classList.add('state-user');
            morphLabel.textContent = 'Admin Identity';
        }, 480));

        timers.push(setTimeout(() => {
            morphSvg.classList.remove('is-gooey');
        }, 1150));

        timers.push(setTimeout(() => {
            document.body.classList.add('portal-ready');
        }, 1650));
    }

    <?php if (!$skipIntro): ?>
        window.addEventListener('DOMContentLoaded', playMorph);
    <?php endif; ?>

    replayAvatarBtn.addEventListener('click', playMorph);
    replayIntroBtn.addEventListener('click', playMorph);

    // 3. Small Dynamic Cursor-Following Background User Icon (Login Only)
    const spotlight = document.getElementById('cursorSpotlight');
    const bgIcon = document.getElementById('cursorBgIcon');
    const bgRing = document.getElementById('cursorBgRing');

    let targetX = window.innerWidth / 2;
    let targetY = window.innerHeight / 2;
    let currentX = targetX;
    let currentY = targetY;
    let ringX = targetX;
    let ringY = targetY;
    let cursorMoved = false;

    window.addEventListener('mousemove', (e) => {
        targetX = e.clientX;
        targetY = e.clientY;
        if (!cursorMoved) {
            cursorMoved = true;
            document.body.classList.add('cursor-active');
        }
        spotlight.style.setProperty('--mx', `${targetX}px`);
        spotlight.style.setProperty('--my', `${targetY}px`);
    });

    document.addEventListener('mouseleave', () => {
        document.body.classList.remove('cursor-active');
        cursorMoved = false;
    });

    function animateCursorBackground() {
        const dx = targetX - currentX;
        const dy = targetY - currentY;

        currentX += dx * 0.14;
        currentY += dy * 0.14;
        ringX += (targetX - ringX) * 0.08;
        ringY += (targetY - ringY) * 0.08;

        const tilt = Math.max(-10, Math.min(10, dx * 0.2));
        const speed = Math.min(0.12, Math.hypot(dx, dy) * 0.0012);

        bgIcon.style.transform = `translate3d(${currentX - 36}px, ${currentY - 36}px, 0) rotate(${tilt}deg) scale(${1 + speed})`;
        bgRing.style.transform = `translate3d(${ringX - 52}px, ${ringY - 52}px, 0)`;

        requestAnimationFrame(animateCursorBackground);
    }

    requestAnimationFrame(animateCursorBackground);
</script>
</body>
</html>
