<?php

session_start();

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/controllers/AuthController.php';

// Demo account shown on the login page. Set to false for production.
$showDemoAccount = true;
$demoEmail = 'demoPass@crs.com';
$demoPassword = 'demoPass123';

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 60;

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Already signed in: send each role to its own landing page
// (avoids a redirect loop when an admin session visits this page).
if (!empty($_SESSION['user_id'])) {
    $target = ($_SESSION['role'] ?? '') === 'admin'
        ? 'admin-dashboard.php'
        : 'home.php';
    header('Location: ' . $target);
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$authController = new AuthController($pdo);

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Invalid form submission. Please try again.';
    } elseif ($lockedUntil > time()) {
        $error = 'Too many failed attempts. Please wait '
            . ($lockedUntil - time()) . ' seconds and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $user = $authController->login($email, $password);

        if ($user !== null) {
            session_regenerate_id(true);

            unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);

            $_SESSION['user_id'] = (int) $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['user_name'] = $user['full_name']; // key used by M2
            $_SESSION['role'] = $user['role'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: home.php');
            exit;
        }

        $attempts = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
        $_SESSION['login_attempts'] = $attempts;

        if ($attempts >= LOGIN_MAX_ATTEMPTS) {
            $_SESSION['login_attempts'] = 0;
            $_SESSION['login_locked_until'] = time() + LOGIN_LOCK_SECONDS;
        }

        $error = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Passenger Login - CRS</title>

    <link rel="stylesheet" href="assets/css/auth.css">
</head>

<body>

    <div class="login-layout">

        <!-- LEFT PANEL -->
        <section class="login-left">

            <h1>CRS<span>.</span></h1>

            <h2>Welcome to Computerized Reservation System</h2>

            <p>
                Your journey starts here.
                Log in to manage your train reservations
                and travel information.
            </p>

        </section>

        <!-- RIGHT PANEL -->
        <section class="login-right">

            <div class="login-card">

                <h2>Passenger Login</h2>

                <p>
                    Please enter your account details to continue.
                </p>

                <?php if ($error !== ''): ?>
                    <p class="login-error" role="alert">
                        <?= e($error) ?>
                    </p>
                <?php endif; ?>

                <?php if (isset($_GET['registered'])): ?>
                    <p class="login-success" role="status">Account created. You can now log in.</p>
                <?php endif; ?>

                <?php if ($showDemoAccount): ?>
                    <div class="demo-box">
                        <strong>Demo account</strong>
                        <span>Email: <code id="demoEmail"><?= e($demoEmail) ?></code></span>
                        <span>Password: <code id="demoPassword"><?= e($demoPassword) ?></code></span>
                        <button type="button" class="demo-fill" id="demoFill">
                            Fill demo details
                        </button>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php">

                    <input type="hidden" name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your email"
                        value="<?= e($email) ?>"
                        autocomplete="username"
                        required
                    >

                    <label for="password">Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button type="submit">Login</button>

                </form>

                <p class="auth-switch">New here? <a href="register.php">Create an account</a></p>

            </div>

        </section>

    </div>

    <?php if ($showDemoAccount): ?>
    <script>
        document.getElementById('demoFill').addEventListener('click', function () {
            document.getElementById('email').value =
                document.getElementById('demoEmail').textContent;
            document.getElementById('password').value =
                document.getElementById('demoPassword').textContent;
        });
    </script>
    <?php endif; ?>

</body>
</html>
