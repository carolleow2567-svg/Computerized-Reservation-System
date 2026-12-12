<?php

require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();

$pdo = null;
$dbError = '';

try {
    $pdo = require __DIR__ . '/../app/config/database.php';
} catch (Throwable $exception) {
    error_log('CRS admin login database error: ' . $exception->getMessage());
    $dbError = 'Database connection is currently unavailable. Please try again later.';
}

if (is_admin()) {
    header('Location: admin-dashboard.php');
    exit;
}

$error = $dbError;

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

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || $password === ''
        ) {
            $error = 'Invalid administrator email or password.';
        } else {
            $ipHash = hash(
                'sha256',
                (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
            );
            $emailHash = hash('sha256', strtolower($email));

            try {
                $pdo->beginTransaction();

                $createAttempt = $pdo->prepare("
                    INSERT INTO admin_login_attempts (
                        ip_hash,
                        email_hash,
                        attempt_count,
                        window_started_at
                    ) VALUES (
                        :ip_hash,
                        :email_hash,
                        0,
                        NOW()
                    )
                    ON DUPLICATE KEY UPDATE
                        ip_hash = VALUES(ip_hash)
                ");
                $createAttempt->execute([
                    'ip_hash' => $ipHash,
                    'email_hash' => $emailHash,
                ]);

                $attemptQuery = $pdo->prepare("
                    SELECT
                        attempt_count,
                        window_started_at,
                        locked_until
                    FROM admin_login_attempts
                    WHERE ip_hash = :ip_hash
                      AND email_hash = :email_hash
                    FOR UPDATE
                ");
                $attemptQuery->execute([
                    'ip_hash' => $ipHash,
                    'email_hash' => $emailHash,
                ]);

                $attemptState = $attemptQuery->fetch(PDO::FETCH_ASSOC);
                $now = time();
                $windowStarted = strtotime($attemptState['window_started_at']);
                $lockedUntil = !empty($attemptState['locked_until'])
                    ? strtotime($attemptState['locked_until'])
                    : 0;

                if (
                    $lockedUntil <= $now
                    && (
                        !$windowStarted
                        || $windowStarted + 600 <= $now
                        || ($lockedUntil && $lockedUntil <= $now)
                    )
                ) {
                    $resetAttempt = $pdo->prepare("
                        UPDATE admin_login_attempts
                        SET
                            attempt_count = 0,
                            window_started_at = NOW(),
                            locked_until = NULL
                        WHERE ip_hash = :ip_hash
                          AND email_hash = :email_hash
                    ");
                    $resetAttempt->execute([
                        'ip_hash' => $ipHash,
                        'email_hash' => $emailHash,
                    ]);

                    $attemptState['attempt_count'] = 0;
                    $lockedUntil = 0;
                }

                if ($lockedUntil > $now) {
                    $pdo->commit();

                    $remaining = $lockedUntil - $now;
                    $error = 'Too many failed sign-in attempts. Try again in '
                        . $remaining
                        . ' seconds.';
                } else {
                    $adminQuery = $pdo->prepare("
                        SELECT user_id, full_name, email, password, role
                        FROM users
                        WHERE email = :email
                          AND role = 'admin'
                        LIMIT 1
                    ");
                    $adminQuery->execute(['email' => $email]);

                    $admin = $adminQuery->fetch(PDO::FETCH_ASSOC);

                    if ($admin && password_verify($password, $admin['password'])) {
                        $clearAttempts = $pdo->prepare("
                            DELETE FROM admin_login_attempts
                            WHERE ip_hash = :ip_hash
                              AND email_hash = :email_hash
                        ");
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

                    $failedAttempts = (int) $attemptState['attempt_count'] + 1;
                    $newLockTime = $failedAttempts >= 5
                        ? date('Y-m-d H:i:s', $now + 60)
                        : null;

                    $saveAttempt = $pdo->prepare("
                        UPDATE admin_login_attempts
                        SET
                            attempt_count = :attempt_count,
                            locked_until = :locked_until
                        WHERE ip_hash = :ip_hash
                          AND email_hash = :email_hash
                    ");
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

                error_log('CRS admin authentication: ' . $exception->getMessage());
                $error = 'Unable to verify your credentials right now. Please try again.';
            }
        }
    }
}

?>

<?php if (isset($_GET['error'])): ?>
    <div class="error-message" style="margin-bottom: 16px">
        Administrator access is required.
    </div>
<?php endif; ?>

<?php if (isset($_GET['logged_out'])): ?>
    <div class="success-message" style="margin-bottom: 16px">
        You have been signed out.
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="login-error" role="alert">
        <?= esc($error) ?>
    </div>
<?php endif; ?>

<div class="login-demo">
    <div>
        Local demo:
        <strong id="adminDemoEmail">admin@crs.com</strong>
        /
        <strong id="adminDemoPassword">admin123</strong>
    </div>
    <button
        type="button"
        class="login-demo-fill"
        id="adminDemoFill"
    >
        Fill demo details
    </button>
</div>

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
            placeholder="admin@crs.com"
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

    <button type="submit" class="btn-primary login-submit">
        Sign in
    </button>
</form>

<div class="login-links">
    <a href="setup_crs_database.php">Database setup</a>
    <a href="login.php">Passenger sign in</a>
</div>
</section>
</main>
<script>
document.getElementById('adminDemoFill').addEventListener('click', function () {
    document.getElementById('email').value =
        document.getElementById('adminDemoEmail').textContent.trim();
    document.getElementById('password').value =
        document.getElementById('adminDemoPassword').textContent.trim();
});
</script>
</body>
</html>