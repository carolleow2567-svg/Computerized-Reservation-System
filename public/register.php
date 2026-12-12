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
$old = [
    'full_name' => '',
    'email' => '',
    'phone_number' => '',
    'ic_number' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    $old['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $old['email'] = trim((string) ($_POST['email'] ?? ''));
    $old['phone_number'] = trim((string) ($_POST['phone_number'] ?? ''));
    $old['ic_number'] = strtoupper(trim((string) ($_POST['ic_number'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    $phoneClean = preg_replace('/[\s-]/', '', $old['phone_number']);
    $icNumber = preg_replace('/[\s-]/', '', $old['ic_number']);
    $isNric = preg_match('/^\d{12}$/', $icNumber) === 1;
    $isPassport = preg_match('/^[A-Z0-9]{6,9}$/', $icNumber) === 1
        && preg_match('/[A-Z]/', $icNumber) === 1;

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

    if (!$isNric && !$isPassport) {
        $errors[] = 'Enter a valid NRIC (123456-12-1234) or passport number (6-9 letters/digits).';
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

    if (!$errors) {
        $stmt = $pdo->prepare(
            'SELECT email, ic_number
             FROM users
             WHERE email = :email OR ic_number = :ic_number
             LIMIT 1'
        );
        $stmt->execute([
            'email' => $old['email'],
            'ic_number' => $icNumber,
        ]);

        $existingAccount = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existingAccount) {
            $errors[] = $existingAccount['email'] === $old['email']
                ? 'This email is already registered.'
                : 'This IC or passport number is already registered.';
        }
    }

    if (!$errors) {
        try {
            // Store only the bcrypt hash, never the plain password.
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "INSERT INTO users (
                    full_name,
                    email,
                    password,
                    phone_number,
                    ic_number,
                    role
                 ) VALUES (
                    :name,
                    :email,
                    :password,
                    :phone,
                    :ic_number,
                    'passenger'
                 )"
            );
            $stmt->execute([
                'name' => $old['full_name'],
                'email' => $old['email'],
                'password' => $hash,
                'phone' => $phoneClean,
                'ic_number' => $icNumber,
            ]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: login.php?registered=1');
            exit;

        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $errors[] = $ex->getCode() === '23000'
                ? 'This email or IC/passport number is already registered.'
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
    <title>Create Account - CRS</title>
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

                <h2>Register</h2>
                <p>Fill in your details to get started.</p>

                <?php foreach ($errors as $error): ?>
                    <p class="login-error" role="alert"><?= e($error) ?></p>
                <?php endforeach; ?>

                <form method="POST" action="register.php">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" maxlength="100"
                           value="<?= e($old['full_name']) ?>" autocomplete="name" required>

                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" maxlength="100"
                           value="<?= e($old['email']) ?>" autocomplete="email" required>

                    <label for="phone_number">Phone Number</label>
                    <input type="tel" id="phone_number" name="phone_number" placeholder="e.g. 012-3456789"
                           value="<?= e($old['phone_number']) ?>" autocomplete="tel" required>

                    <label for="ic_number">IC or Passport Number</label>
                    <input type="text" id="ic_number" name="ic_number" maxlength="30"
                           placeholder="990101-14-5566 or A12345678"
                           value="<?= e($old['ic_number']) ?>" autocomplete="off" required>
                    <small>Used to identify passengers at boarding. Your number is masked in your profile.</small>

                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" minlength="8"
                           autocomplete="new-password" required>

                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" minlength="8"
                           autocomplete="new-password" required>

                    <button type="submit">Create Account</button>

                </form>

                <p class="auth-switch">Already have an account? <a href="login.php">Log in</a></p>

            </div>
        </section>

    </div>

</body>
</html>
