<?php

require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();

$pdo = null;
$error = '';
$successMessage = '';

try {
    $pdo = require __DIR__ . '/../app/config/database.php';
} catch (Throwable $exception) {
    error_log('CRS administrator login database error: ' . $exception->getMessage());
    $error = 'Database connection is currently unavailable. Please try again later.';
}

if (is_admin()) {
    header('Location: admin-dashboard.php');
    exit;
}

if (($_GET['error'] ?? '') === 'unauthorized' && $error === '') {
    $error = 'Administrator sign-in is required to access that page.';
}

if (isset($_GET['logged_out'])) {
    $successMessage = 'You have been signed out.';
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if ($token === '' || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Session validation failed. Please refresh and try again.';
    } elseif (!$pdo instanceof PDO) {
        $error = 'Database connection is unavailable. Please try again later.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Invalid administrator email or password.';
        } else {
            $ipHash = hash(
                'sha256',
                (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
            );
            $emailHash = hash('sha256', strtolower($email));

            try {
                $pdo->beginTransaction();

                $createAttempt = $pdo->prepare(
                    "
                        INSERT INTO admin_login_attempts (
                            ip_hash,
                            email_hash,
                            attempt_count,
                            window_started_at
                        )
                        VALUES (
                            :ip_hash,
                            :email_hash,
                            0,
                            NOW()
                        )
                        ON DUPLICATE KEY UPDATE
                            ip_hash = VALUES(ip_hash)
                    "
                );

                $createAttempt->execute([
                    'ip_hash' => $ipHash,
                    'email_hash' => $emailHash,
                ]);

                $attemptQuery = $pdo->prepare(
                    "
                        SELECT
                            attempt_count,
                            window_started_at,
                            locked_until
                        FROM admin_login_attempts
                        WHERE ip_hash = :ip_hash
                          AND email_hash = :email_hash
                        FOR UPDATE
                    "
                );

                $attemptQuery->execute([
                    'ip_hash' => $ipHash,
                    'email_hash' => $emailHash,
                ]);

                $attemptState = $attemptQuery->fetch(PDO::FETCH_ASSOC);
                $now = time();

                $windowStartedAt = strtotime(
                    $attemptState['window_started_at'] ?? ''
                ) ?: 0;

                $lockedUntil = !empty($attemptState['locked_until'])
                    ? (strtotime($attemptState['locked_until']) ?: 0)
                    : 0;

                $windowExpired = $windowStartedAt === 0
                    || $windowStartedAt + 600 <= $now;

                $lockExpired = $lockedUntil > 0 && $lockedUntil <= $now;

                if ($lockedUntil <= $now && ($windowExpired || $lockExpired)) {
                    $resetAttempts = $pdo->prepare(
                        "
                            UPDATE admin_login_attempts
                            SET
                                attempt_count = 0,
                                window_started_at = NOW(),
                                locked_until = NULL
                            WHERE ip_hash = :ip_hash
                              AND email_hash = :email_hash
                        "
                    );

                    $resetAttempts->execute([
                        'ip_hash' => $ipHash,
                        'email_hash' => $emailHash,
                    ]);

                    $attemptState['attempt_count'] = 0;
                    $lockedUntil = 0;
                }

                if ($lockedUntil > $now) {
                    $pdo->commit();

                    $remainingSeconds = $lockedUntil - $now;
                    $error = 'Too many failed sign-in attempts. Try again in '
                        . $remainingSeconds
                        . ' seconds.';
                } else {
                    $adminQuery = $pdo->prepare(
                        "
                            SELECT
                                user_id,
                                full_name,
                                email,
                                password,
                                role
                            FROM users
                            WHERE email = :email
                              AND role = 'admin'
                            LIMIT 1
                        "
                    );

                    $adminQuery->execute(['email' => $email]);
                    $admin = $adminQuery->fetch(PDO::FETCH_ASSOC);

                    if ($admin && password_verify($password, $admin['password'])) {
                        $clearAttempts = $pdo->prepare(
                            "
                                DELETE FROM admin_login_attempts
                                WHERE ip_hash = :ip_hash
                                  AND email_hash = :email_hash
                            "
                        );

                        $clearAttempts->execute([
                            'ip_hash' => $ipHash,
                            'email_hash' => $emailHash,
                        ]);

                        $pdo->commit();

                        session_regenerate_id(true);

                        $_SESSION['user_id'] = (int) $admin['user_id'];
                        $_SESSION['full_name'] = $admin['full_name'];
                        $_SESSION['email'] = $admin['email'];
                        $_SESSION['role'] = 'admin';
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        header('Location: admin-dashboard.php');
                        exit;
                    }

                    $failedAttempts = (int) ($attemptState['attempt_count'] ?? 0) + 1;
                    $newLockTime = $failedAttempts >= 5
                        ? date('Y-m-d H:i:s', $now + 60)
                        : null;

                    $saveAttempt = $pdo->prepare(
                        "
                            UPDATE admin_login_attempts
                            SET
                                attempt_count = :attempt_count,
                                locked_until = :locked_until
                            WHERE ip_hash = :ip_hash
                              AND email_hash = :email_hash
                        "
                    );

                    $saveAttempt->execute([
                        'attempt_count' => $failedAttempts,
                        'locked_until' => $newLockTime,
                        'ip_hash' => $ipHash,
                        'email_hash' => $emailHash,
                    ]);

                    $pdo->commit();

                    $error = $failedAttempts >= 5
                        ? 'Too many failed sign-in attempts. Try again in 60 seconds.'
                        : 'Invalid administrator email or password.';
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('CRS administrator authentication error: ' . $exception->getMessage());
                $error = 'Unable to verify your credentials right now. Please try again.';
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
    <title>Administrator Sign In | RailMY CRS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link
        rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap"
    >

    <style>
        :root {
            --teal: #0F766E;
            --teal-hover: #0B5E58;
            --ink: #1B2430;
            --muted: #55616F;
            --line: #D9DFE6;
            --error: #A62A20;
            --error-bg: #FBE3E0;
            --success: #0F6B3F;
            --success-bg: #DCF2E5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            display: grid;
            min-height: 100vh;
            place-items: center;
            margin: 0;
            padding: 24px;
            background:
                linear-gradient(
                    180deg,
                    rgba(22, 31, 44, .70),
                    rgba(22, 31, 44, .84)
                ),
                url('assets/images/train2.jpg') center / cover no-repeat;
            color: var(--ink);
            font-family: 'IBM Plex Sans', system-ui, sans-serif;
        }

        a {
            color: var(--teal);
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        .login-wrap {
            width: min(100%, 440px);
        }

        .login-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
            color: #fff;
            text-shadow: 0 1px 3px rgba(0, 0, 0, .3);
        }

        .login-mark {
            display: grid;
            place-items: center;
            width: 42px;
            height: 42px;
            border-radius: 9px;
            background: var(--teal);
            color: #fff;
            font-size: 22px;
        }

        .login-card {
            padding: 28px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: rgba(255, 255, 255, .96);
            box-shadow: 0 14px 40px rgba(16, 24, 40, .28);
            backdrop-filter: blur(8px);
        }

        .login-card h1 {
            margin: 0 0 5px;
            font-size: 24px;
        }

        .login-intro {
            margin: 0 0 18px;
            color: var(--muted);
        }

        .login-message {
            margin-bottom: 16px;
            padding: 11px 13px;
            border-radius: 6px;
            font-weight: 500;
        }

        .login-message.error {
            background: var(--error-bg);
            color: var(--error);
        }

        .login-message.success {
            background: var(--success-bg);
            color: var(--success);
        }

        .login-field {
            margin-bottom: 16px;
        }

        .login-field label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .login-field input {
            display: block;
            width: 100%;
            min-height: 44px;
            padding: 0 12px;
            border: 1px solid #8C98A6;
            border-radius: 6px;
            background: #fff;
            font: inherit;
        }

        .login-field input:focus {
            outline: 3px solid #A8DAD5;
            border-color: var(--teal);
        }

        .login-submit {
            width: 100%;
            min-height: 44px;
            padding: 0 18px;
            border: 1px solid var(--teal);
            border-radius: 6px;
            background: var(--teal);
            color: #fff;
            cursor: pointer;
            font: inherit;
            font-weight: 600;
        }

        .login-submit:hover {
            background: var(--teal-hover);
        }

        .demo-creds {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 16px;
            padding: 11px 12px;
            border: 1px solid var(--line);
            border-radius: 6px;
            background: #F5F8FA;
            color: var(--muted);
            font-size: 13px;
        }

        .demo-creds strong {
            color: var(--ink);
        }

        .demo-creds button {
            padding: 4px 8px;
            border: 0;
            background: transparent;
            color: var(--teal);
            cursor: pointer;
            font: inherit;
            font-weight: 600;
        }

        .login-links {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-top: 18px;
            font-size: 13px;
        }

        .login-links a:first-child {
            margin-right: auto;
        }

        @media (max-width: 480px) {
            body {
                padding: 16px;
            }

            .login-card {
                padding: 22px 18px;
            }
        }
    </style>
</head>
<body>
    <main class="login-wrap">
        <div class="login-brand">
            <div class="login-mark" aria-hidden="true">🚆</div>
            <div>
                <strong>RailMY CRS</strong>
                <div>Administrator portal</div>
            </div>
        </div>

        <section class="login-card">
            <h1>Administrator Sign In</h1>
            <p class="login-intro">
                Manage trains, schedules, bookings and seat inventory.
            </p>

            <?php if ($successMessage !== ''): ?>
                <div class="login-message success" role="status">
                    <?= esc($successMessage) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="login-message error" role="alert">
                    <?= esc($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="admin-login.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= esc($_SESSION['csrf_token']) ?>"
                >

                <div class="login-field">
                    <label for="email">Administrator email</label>
                    <input
                        id="email"
                        type="email"
                        name="email"
                        placeholder="admin@example.com"
                        autocomplete="username"
                        required
                        autofocus
                    >
                </div>

                <div class="login-field">
                    <label for="password">Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="login-submit">
                    Sign in
                </button>
            </form>

            <div class="demo-creds">
                <span>Demo: <strong>admin@crs.com</strong> / <strong>admin123</strong></span>
                <button type="button" id="fillDemoBtn">Fill</button>
            </div>

            <div class="login-links">
                <a href="setup_crs_database.php">Initialize Database</a>
                <a href="login.php">Passenger sign in</a>
            </div>
        </section>
    </main>
    <script>
        const fillDemoBtn = document.getElementById('fillDemoBtn');
        if (fillDemoBtn) {
            fillDemoBtn.addEventListener('click', () => {
                document.getElementById('email').value = 'admin@crs.com';
                document.getElementById('password').value = 'admin123';
            });
        }
    </script>
</body>
</html>
