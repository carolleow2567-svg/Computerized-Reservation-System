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

if (!isset($_SESSION['admin_login_attempts'])) {
    $_SESSION['admin_login_attempts'] = [
        'count' => 0,
        'window_started' => time(),
        'locked_until' => 0,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $now = time();
    $attempts = &$_SESSION['admin_login_attempts'];

    if ($token === '' || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Session validation failed. Please refresh and try again.';
    } elseif ($attempts['locked_until'] > $now) {
        $remaining = $attempts['locked_until'] - $now;
        $error = 'Too many failed sign-in attempts. Try again in '
            . $remaining
            . ' seconds.';
    } elseif (!$pdo instanceof PDO) {
        $error = 'Database connection is unavailable. Please try again later.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Invalid administrator email or password.';
        } else {
            try {
                $statement = $pdo->prepare("
                    SELECT user_id, full_name, email, password, role
                    FROM users
                    WHERE email = :email
                      AND role = 'admin'
                    LIMIT 1
                ");
                $statement->execute(['email' => $email]);

                $admin = $statement->fetch(PDO::FETCH_ASSOC);

                if ($admin && password_verify($password, $admin['password'])) {
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int) $admin['user_id'];
                    $_SESSION['full_name'] = $admin['full_name'];
                    $_SESSION['email'] = $admin['email'];
                    $_SESSION['role'] = 'admin';
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    $_SESSION['admin_login_attempts'] = [
                        'count' => 0,
                        'window_started' => $now,
                        'locked_until' => 0,
                    ];

                    header('Location: admin-dashboard.php');
                    exit;
                }

                if ($attempts['window_started'] + 600 < $now) {
                    $attempts = [
                        'count' => 0,
                        'window_started' => $now,
                        'locked_until' => 0,
                    ];
                }

                $attempts['count']++;

                if ($attempts['count'] >= 5) {
                    $attempts['locked_until'] = $now + 60;
                    $error = 'Too many failed sign-in attempts. Try again in 60 seconds.';
                } else {
                    $error = 'Invalid administrator email or password.';
                }
            } catch (PDOException $exception) {
                error_log('CRS admin authentication query: ' . $exception->getMessage());
                $error = 'Unable to verify your credentials right now. Please try again.';
            }
        }
    }
}

<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Administrator Sign In | RailMY CRS</title>
<style>
@import url('https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap');
:root {
    --teal:#0F766E;
    --teal2:#0B5E58;
    --ink:#1B2430;
    --mut:#55616F;
    --line:#D9DFE6;
    --bad:#A62A20;
    --badbg:#FBE3E0;
    --ok:#0F6B3F;
    --okbg:#DCF2E5
}
* {
    box-sizing:border-box
}
.btn-primary {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:100%;
    min-height:44px;
    padding:0 18px;
    border:1px solid var(--teal);
    border-radius:6px;
    background:var(--teal);
    color:#fff;
    font:inherit;
    font-weight:600;
    cursor:pointer
}
.btn-primary:hover {
    background:var(--teal2)
}
.error-message,.success-message {
    padding:10px 12px;
    border-radius:6px;
    font-weight:500
}
.error-message {
    background:var(--badbg);
    color:var(--bad)
}
.success-message {
    background:var(--okbg);
    color:var(--ok)
}
body  {
    min-height:97vh;
    display:grid;
    place-items:center;
    padding:24px;
    background:linear-gradient(180deg,rgba(22,31,44,.70),rgba(22,31,44,.84)),url('assets/images/train2.jpg') center/cover no-repeat
}
a {
    color:var(--teal);
    text-decoration:none
}
a:hover {
    text-decoration:underline
}
.login-wrap {
    width:min(100%,440px)
}
.login-brand {
    display:flex;
    align-items:center;
    gap:12px;
    margin-bottom:18px;
    color:#fff;
    text-shadow:0 1px 3px rgba(0,0,0,.3)
}
.login-mark {
    width:42px;
    height:42px;
    display:grid;
    place-items:center;
    border-radius:9px;
    background:var(--teal);
    color:#fff;
    font-size:22px
}
.login-card {
    padding:28px;
    background:rgba(255,255,255,.96);
    border:1px solid var(--line);
    border-radius:10px;
    box-shadow:0 14px 40px rgba(16,24,40,.28);
    backdrop-filter:blur(8px)
}
.login-card h1 {
    font-size:24px;
    margin-bottom:5px
}
.login-intro {
    color:var(--mut);
    margin-bottom:18px
}
.login-field {
    margin-bottom:16px
}
.login-field label {
    display:block;
    margin-bottom:6px;
    font-weight:600
}
.login-field input {
    display:block;
    width:100%;
    min-height:44px;
    padding:0 12px;
    border:1px solid #8c98a6;
    border-radius:6px;
    font:inherit;
    background:#fff
}
.login-field input:focus {
    outline:3px solid #a8dad5;
    border-color:var(--teal)
}
.login-submit {
    width:100%
}
.login-demo {
    margin:0 0 18px;
    padding:12px;
    background:#f5f7fa;
    border:1px solid var(--line);
    border-radius:7px;
    color:var(--mut);
    font-size:12px
}
.login-demo-fill {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-height:34px;
    margin-top:9px;
    padding:0 12px;
    border:1px solid var(--teal);
    border-radius:6px;
    background:var(--teal);
    color:#fff;
    font:inherit;
    font-size:12px;
    font-weight:600;
    cursor:pointer
}
.login-demo-fill:hover {
    background:var(--teal2)
}
.login-links {
    display:flex;
    justify-content:space-between;
    gap:10px;
    margin-top:18px;
    font-size:13px
}
.login-error {
    margin-bottom:16px;
    padding:11px 13px;
    border-radius:6px;
    background:var(--badbg);
    color:var(--bad)
}
@media (max-width: 480px)  {
    body {
        padding:16px;
    }
    .login-card {
        padding:22px 18px;
    }
    .login-links {
        flex-direction:column;
    }
}
/* Match the M7 admin pages typography. */
body {
    font-family:'IBM Plex Sans',system-ui,-apple-system,"Segoe UI",sans-serif;
}
</style>
</head>
<body>
<main class="login-wrap">
    <div class="login-brand">
        <div class="login-mark" aria-hidden="true">🚆</div>
        <div><strong>RailMY CRS</strong>
            <div class="mut">Administrator portal</div>
        </div>
    </div>
    <section class="login-card">
        <h1>Administrator Sign In</h1>
        <p class="login-intro">Manage trains, schedules, bookings and seat inventory.</p>
<?php if(isset($_GET['error'])&&$_GET['error']==='unauthorized'):?>
    <div class="error-message" style="margin-bottom:16px">Administrator access is required.</div>
<?php endif;?>
<?php if(isset($_GET['logged_out'])):?>
    <div class="success-message" style="margin-bottom:16px">You have been signed out.</div>
<?php endif;?>
<?php if($error!==''):?>
    <div class="login-error" role="alert"><?=esc($error)?></div>
<?php endif;?>
<div class="login-demo">
    <div>Local demo: <strong id="adminDemoEmail">admin@crs.com</strong> / <strong id="adminDemoPassword">admin123</strong></div>
    <button type="button" class="login-demo-fill" id="adminDemoFill">Fill demo details</button>
</div>
<form method="post" action="admin-login.php">
    <input type="hidden" name="csrf_token" value="<?=esc($_SESSION['csrf_token'])?>">
    <div class="login-field">
        <label for="email">Email or Full Name</label>
    <input id="email" type="text" name="email" placeholder="admin@crs.com" autocomplete="username" required autofocus>
    </div>
    <div class="login-field">
        <label for="password">Password</label>
        <input id="password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
    </div>
    <button type="submit" class="btn-primary login-submit">Sign In</button>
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