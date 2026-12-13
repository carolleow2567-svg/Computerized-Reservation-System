<?php

session_start();

require_once __DIR__ . '/../app/config/database.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . (($_SESSION['role'] ?? '') === 'admin' ? 'admin-dashboard.php' : 'home.php'));
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$old = ['full_name' => '', 'email' => '', 'phone_number' => '', 'ic_passport' => ''];

// users.ic_passport comes from database/07_m1_users_ic.sql; keep working if it is not imported yet.
$hasIcColumn = (bool) $pdo->query("SHOW COLUMNS FROM users LIKE 'ic_passport'")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    $old['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $old['email'] = trim((string) ($_POST['email'] ?? ''));
    $old['phone_number'] = trim((string) ($_POST['phone_number'] ?? ''));
    $old['ic_passport'] = trim((string) ($_POST['ic_passport'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    $phoneClean = preg_replace('/[\s-]/', '', $old['phone_number']);
    $icClean = strtoupper(preg_replace('/[\s-]/', '', $old['ic_passport']));

    if (mb_strlen($old['full_name']) < 3 || mb_strlen($old['full_name']) > 100) {
        $errors[] = 'Enter your full name (3-100 characters).';
    }

    if (
        !filter_var($old['email'], FILTER_VALIDATE_EMAIL) ||
        strlen($old['email']) > 100
    ) {
        $errors[] = 'Enter a valid email address.';
    }

    if (!preg_match('/^(?:\+?60|0)1[0-9]{8,9}$/', $phoneClean)) {
        $errors[] = 'Enter a valid Malaysian phone number.';
    }

    if (!preg_match('/^[A-Z0-9]{6,20}$/', $icClean)) {
        $errors[] = 'Enter a valid IC or passport number.';
    }

    if (
        strlen($password) < 8 ||
        !preg_match('/[A-Za-z]/', $password) ||
        !preg_match('/[0-9]/', $password)
    ) {
        $errors[] = 'Password must be at least 8 characters with a letter and a number.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($_POST['terms'])) {
        $errors[] = 'You must agree to the Terms & Conditions and Privacy Notice.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $old['email']]);

        if ($stmt->fetchColumn()) {
            $errors[] = 'This email is already registered.';
        }
    }

    if (!$errors) {
        try {
            // Store only the bcrypt hash, never the plain password.
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $params = [
                'name' => $old['full_name'],
                'email' => $old['email'],
                'password' => $hash,
                'phone' => $phoneClean,
            ];
            if ($hasIcColumn) {
                $params['ic'] = $icClean;
            }
            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, email, password, phone_number, '
                . ($hasIcColumn ? 'ic_passport, ' : '') . "role)
                 VALUES (:name, :email, :password, :phone, " . ($hasIcColumn ? ':ic, ' : '') . "'passenger')"
            );
            $stmt->execute($params);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: login.php?registered=1');
            exit;

        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $errors[] = $ex->getCode() === '23000'
                ? 'This email is already registered.'
                : 'Registration failed. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - RailMY CRS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;600;700;800&display=swap">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>

<body>

    <div class="login-layout">

        <section class="login-left">
            <h1>CRS<span>.</span></h1>
            <h2>Create your passenger account</h2>
            <p>Register once to search trains, book seats and manage your e-tickets.</p>
        </section>

        <section class="login-right">
            <div class="login-card">

                <h2>Create account</h2>
                <p class="auth-lead">Fields marked <span class="req">*</span> are required.</p>

                <?php foreach ($errors as $error): ?>
                    <p class="login-error" role="alert"><?= e($error) ?></p>
                <?php endforeach; ?>

                <form method="POST" action="register.php">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="auth-field">
                        <label for="full_name">Full name (as on IC / passport) <span class="req">*</span></label>
                        <input type="text" id="full_name" name="full_name" maxlength="100"
                               value="<?= e($old['full_name']) ?>" autocomplete="name" required>
                    </div>

                    <div class="auth-field">
                        <label for="email">Email address <span class="req">*</span></label>
                        <input type="email" id="email" name="email" maxlength="100"
                               value="<?= e($old['email']) ?>" autocomplete="email" required>
                    </div>

                    <div class="auth-field">
                        <label for="phone_number">Phone number <span class="req">*</span></label>
                        <input type="tel" id="phone_number" name="phone_number" placeholder="+60 12-345 6789"
                               value="<?= e($old['phone_number']) ?>" autocomplete="tel" required>
                    </div>

                    <div class="auth-field">
                        <label for="ic_passport">IC or passport number <span class="req">*</span></label>
                        <input type="text" id="ic_passport" name="ic_passport" maxlength="20"
                               placeholder="990101-14-5566 or A12345678"
                               value="<?= e($old['ic_passport']) ?>" autocomplete="off" required>
                        <p class="auth-hint">Used only to match your tickets at boarding. Shown masked after registration.</p>
                    </div>

                    <div class="auth-field">
                        <label for="password">Password <span class="req">*</span></label>
                        <div class="pw-wrap">
                            <input type="password" id="password" name="password" minlength="8"
                                   autocomplete="new-password" required>
                            <button type="button" class="pw-toggle" data-target="password" aria-pressed="false">Show</button>
                        </div>
                        <div class="pw-meter" id="pwMeter" data-level="0" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                        <p class="pw-strength" id="pwStrength" aria-live="polite">Strength: Enter a password</p>
                    </div>

                    <div class="auth-field">
                        <label for="confirm_password">Confirm password <span class="req">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" minlength="8"
                               autocomplete="new-password" required>
                    </div>

                    <label class="auth-check terms">
                        <input type="checkbox" name="terms" value="1" required>
                        <span>I agree to the <a href="help-contact.php">Terms &amp; Conditions</a> and Privacy Notice. <span class="req">*</span></span>
                    </label>

                    <button type="submit" class="btn-auth">Create account</button>
                </form>

                <p class="auth-switch">Already have an account? <a class="strong" href="login.php">Back to sign in</a></p>

            </div>
        </section>

    </div>

    <script src="assets/js/auth.js"></script>
</body>
</html>
