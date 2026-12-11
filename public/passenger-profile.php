
<?php
$pdo = require __DIR__ . '/../app/config/database.php';

require_once __DIR__ . '/../app/helpers/m2_helpers.php';
require_once __DIR__ . '/../app/models/Passenger.php';

$passengerModel = new Passenger($pdo);
$passengerId = require_passenger($pdo);

// Handle profile and password forms on this same page.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if ($fullname === '' || $email === '' || $phone === '') {
            $_SESSION['error'] = 'Please complete all profile fields.';
        } elseif (
            strlen($fullname) > 100 ||
            strlen($email) > 100 ||
            strlen($phone) > 20
        ) {
            $_SESSION['error'] = 'One or more fields exceed the allowed length.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = 'Please enter a valid email address.';
        } else {
            try {
                $passengerModel->updateProfile(
                    $passengerId,
                    $fullname,
                    $email,
                    $phone
                );

                $_SESSION['success'] = 'Profile updated successfully.';
                header('Location: passenger-profile.php?updated=1');
                exit();
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $_SESSION['error'] = 'This email address is already in use.';
                } else {
                    $_SESSION['error'] = 'Unable to update your profile. Please try again.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (
            $currentPassword === '' ||
            $newPassword === '' ||
            $confirmPassword === ''
        ) {
            $_SESSION['error'] = 'Please complete all password fields.';
        } elseif (strlen($newPassword) < 8) {
            $_SESSION['error'] = 'Your new password must contain at least 8 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $_SESSION['error'] = 'The new password and confirmation do not match.';
        } elseif (
            $passengerModel->changePassword(
                $passengerId,
                $currentPassword,
                $newPassword
            )
        ) {
            session_regenerate_id(true);
            $_SESSION['success'] = 'Password changed successfully.';
            header('Location: passenger-profile.php');
            exit();
        } else {
            $_SESSION['error'] = 'Your current password is incorrect.';
        }
    } else {
        $_SESSION['error'] = 'Invalid form submission.';
    }

    header('Location: passenger-profile.php');
    exit();
}

// Retrieve passenger details.
$passenger = $passengerModel->findById($passengerId);

if (!$passenger) {
    http_response_code(404);
    exit('Passenger profile not found.');
}

// Retrieve booking statistics.
$statsQuery = $pdo->prepare("
    SELECT
        COUNT(b.booking_id) AS total_bookings,

        COALESCE(SUM(
            CASE
                WHEN s.departure_datetime > NOW()
                AND b.booking_status = 'confirmed'
                AND s.status <> 'cancelled'
                THEN 1 ELSE 0
            END
        ), 0) AS upcoming_bookings,

        COALESCE(SUM(
            CASE
                WHEN b.booking_status = 'confirmed'
                AND s.status = 'completed'
                THEN 1 ELSE 0
            END
        ), 0) AS completed_bookings,

        COALESCE(SUM(
            CASE
                WHEN b.booking_status = 'cancelled'
                THEN 1 ELSE 0
            END
        ), 0) AS cancelled_bookings,

        COALESCE(SUM(
            CASE
                WHEN b.booking_status = 'confirmed'
                THEN b.total_amount ELSE 0
            END
        ), 0) AS total_spent

    FROM bookings b
    LEFT JOIN schedules s
        ON b.schedule_id = s.schedule_id
    WHERE b.user_id = :user_id
");

$statsQuery->execute(['user_id' => $passengerId]);
$bookingStats = $statsQuery->fetch();

require __DIR__ . '/../app/views/passengers/profile.php';
