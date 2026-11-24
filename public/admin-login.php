<?php
// public/admin-login.php - High-End Luxury Dark Glassmorphism Admin Login (M6)
session_start();
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';

// Redirect if already logged in as admin
if (is_admin()) {
    header("Location: admin-dashboard.php");
    exit();
}

$error = "";

// CSRF Token Generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Session validation failed. Please refresh and try again.";
    } else {
        $emailOrUsername = trim($_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? '');

        if (empty($emailOrUsername) || empty($password)) {
            $error = "Please provide both admin identifier and password.";
        } else {
            // Prepared statement to prevent SQL injection
            $stmt = $pdo->prepare("SELECT user_id, full_name, email, password, role FROM users WHERE email = :email OR full_name = :full_name LIMIT 1");
            $stmt->execute([
                'email' => $emailOrUsername,
                'full_name' => $emailOrUsername
            ]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                if ($user['role'] === 'admin') {
                    // Regenerate session ID against session fixation attacks
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];

                    header("Location: admin-dashboard.php");
                    exit();
                } else {
                    $error = "Access Restricted: This account does not possess administrator clearance.";
                }
            } else {
                $error = "Invalid administrator credentials supplied.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRS Command Portal | Admin Authentication</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-accent: #6366f1;
            --primary-glow: rgba(99, 102, 241, 0.45);
            --bg-dark: #090d16;
            --card-bg: rgba(18, 24, 38, 0.75);
            --border-glass: rgba(255, 255, 255, 0.08);
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        body {
            background-color: var(--bg-dark);
            background-image: 
                radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.22) 0px, transparent 50%),
                radial-gradient(at 100% 100%, rgba(14, 165, 233, 0.18) 0px, transparent 50%),
                radial-gradient(at 50% 50%, rgba(244, 63, 94, 0.08) 0px, transparent 60%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow-x: hidden;
            color: #f1f5f9;
        }
        .login-wrapper {
            width: 100%;
            max-width: 440px;
            padding: 20px;
            position: relative;
            z-index: 10;
        }
        .glass-card {
            background: var(--card-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--border-glass);
            border-radius: 24px;
            padding: 2.75rem 2.25rem;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.7), 0 0 40px rgba(99, 102, 241, 0.15);
        }
        .brand-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(99, 102, 241, 0.15);
            border: 1px solid rgba(99, 102, 241, 0.3);
            color: #a5b4fc;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .form-control {
            background: rgba(15, 23, 42, 0.6);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: #f8fafc;
            border-radius: 12px;
            padding: 0.75rem 1rem 0.75rem 2.75rem;
            font-size: 0.95rem;
            transition: all 0.25s ease;
        }
        .form-control:focus {
            background: rgba(15, 23, 42, 0.85);
            border-color: #6366f1;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.25);
            color: #ffffff;
        }
        .input-icon-wrapper {
            position: relative;
        }
        .input-icon-wrapper i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #64748b;
            font-size: 1.1rem;
            pointer-events: none;
            transition: color 0.2s;
        }
        .form-control:focus + i, .form-control:not(:placeholder-shown) + i {
            color: #818cf8;
        }
        .btn-luxury {
            background: linear-gradient(135deg, #4f46e5 0%, #6366f1 50%, #06b6d4 100%);
            border: none;
            color: #ffffff;
            font-weight: 600;
            padding: 0.85rem;
            border-radius: 12px;
            box-shadow: 0 10px 25px -5px rgba(79, 70, 229, 0.5);
            transition: all 0.25s ease;
            letter-spacing: 0.3px;
        }
        .btn-luxury:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px -5px rgba(79, 70, 229, 0.65);
            color: #ffffff;
        }
        .quick-hint {
            background: rgba(255, 255, 255, 0.03);
            border: 1px dashed rgba(255, 255, 255, 0.12);
            border-radius: 12px;
            padding: 12px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.8rem;
            color: #94a3b8;
        }
    </style>
</head>
<body>

<div class="login-wrapper">
    <div class="glass-card">
        <div class="text-center mb-4">
            <div class="brand-badge mb-3">
                <i class="bi bi-shield-lock-fill text-indigo-400"></i> CRS CORE • M6 AUTH
            </div>
            <h2 class="fw-bold tracking-tight text-white mb-1">Command Portal</h2>
            <p class="text-secondary small mb-0">Authorized Administrator Access Only</p>
        </div>

        <?php if (isset($_GET['error']) && $_GET['error'] === 'unauthorized'): ?>
            <div class="alert alert-warning py-2 small border-0 bg-warning-subtle text-warning-emphasis rounded-3 mb-3 d-flex align-items-center">
                <i class="bi bi-shield-slash-fill me-2 fs-5"></i> Unauthorized access. Please authenticate.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['logged_out'])): ?>
            <div class="alert alert-info py-2 small border-0 bg-info-subtle text-info-emphasis rounded-3 mb-3 d-flex align-items-center">
                <i class="bi bi-check-circle-fill me-2 fs-5"></i> Session terminated securely.
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2 small border-0 bg-danger-subtle text-danger-emphasis rounded-3 mb-3 d-flex align-items-center">
                <i class="bi bi-exclamation-octagon-fill me-2 fs-5"></i> <?= esc($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="admin-login.php">
            <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">

            <div class="mb-3">
                <label class="form-label text-slate-300 small fw-semibold">Admin Email / Username</label>
                <div class="input-icon-wrapper">
                    <input type="text" name="email" class="form-control" placeholder="admin@crs.com" required autofocus>
                    <i class="bi bi-person-badge"></i>
                </div>
            </div>

            <div class="mb-4">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="form-label text-slate-300 small fw-semibold mb-0">Password</label>
                    <span class="text-xs text-muted">Argon2 / BCRYPT</span>
                </div>
                <div class="input-icon-wrapper">
                    <input type="password" name="password" class="form-control" placeholder="••••••••••••" required>
                    <i class="bi bi-key-fill"></i>
                </div>
            </div>

            <button type="submit" class="btn btn-luxury w-100 mb-3">
                <i class="bi bi-box-arrow-in-right me-1"></i> Authenticate & Enter
            </button>
        </form>

        <div class="quick-hint mt-3">
            <div class="d-flex justify-content-between align-items-center">
                <span>Demo User:</span>
                <span class="text-white">admin@crs.com</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-1">
                <span>Password:</span>
                <span class="text-white">admin123</span>
            </div>
            <div class="text-center mt-2 pt-2 border-top border-secondary border-opacity-25">
                <a href="setup_crs_database.php" class="text-info text-decoration-none small">
                    <i class="bi bi-database-gear me-1"></i> First time? Click to initialize DB
                </a>
            </div>
        </div>
    </div>
</div>

</body>
</html>