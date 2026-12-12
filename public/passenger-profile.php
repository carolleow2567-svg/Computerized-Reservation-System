<?php

$pdo = require __DIR__ . '/../app/config/database.php';

require_once __DIR__ . '/../app/helpers/m2_helpers.php';
require_once __DIR__ . '/../app/models/Passenger.php';

$passengerModel = new Passenger($pdo);
$passengerId = require_passenger($pdo);

$length = static function (string $value): int {
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
};

$stations = $pdo->query(
    "
        SELECT station_id, station_name
        FROM stations
        WHERE status = 'active'
        ORDER BY station_name
    "
)->fetchAll(PDO::FETCH_ASSOC);

$activeStationIds = array_map(
    'intval',
    array_column($stations, 'station_id')
);

// Process profile and password changes with CSRF protection.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $fullname = trim((string) ($_POST['fullname'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $homeStationValue = trim((string) ($_POST['home_station_id'] ?? ''));

        $homeStationId = null;

        if ($homeStationValue !== '') {
            $validatedStationId = filter_var(
                $homeStationValue,
                FILTER_VALIDATE_INT
            );

            if (
                $validatedStationId === false
                || !in_array($validatedStationId, $activeStationIds, true)
            ) {
                $_SESSION['error'] = 'Please select a valid home station.';
            } else {
                $homeStationId = (int) $validatedStationId;
            }
        }

        if (!isset($_SESSION['error'])) {
            if ($length($fullname) < 3 || $length($fullname) > 100) {
                $_SESSION['error'] = 'Enter your full name using 3 to 100 characters.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $length($email) > 100) {
                $_SESSION['error'] = 'Please enter a valid email address.';
            } elseif (
                $phone === ''
                || $length($phone) > 20
                || !preg_match('/^\+?[0-9][0-9 \-]{7,14}$/', $phone)
            ) {
                $_SESSION['error'] = 'Please enter a valid phone number.';
            } else {
                try {
                    $passengerModel->updateProfile(
                        $passengerId,
                        $fullname,
                        $email,
                        $phone,
                        $homeStationId
                    );

                    $_SESSION['full_name'] = $fullname;
                    $_SESSION['user_name'] = $fullname;
                    $_SESSION['success'] = 'Profile updated successfully.';

                    header('Location: passenger-profile.php');
                    exit;
                } catch (PDOException $e) {
                    $_SESSION['error'] = $e->getCode() === '23000'
                        ? 'This email address is already in use.'
                        : 'Unable to update your profile. Please try again.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (
            $currentPassword === ''
            || $newPassword === ''
            || $confirmPassword === ''
        ) {
            $_SESSION['error'] = 'Please complete all password fields.';
        } elseif (
            $length($newPassword) < 8
            || !preg_match('/\d/', $newPassword)
        ) {
            $_SESSION['error'] = 'Use at least 8 characters, including a number.';
        } elseif ($newPassword !== $confirmPassword) {
            $_SESSION['error'] = 'The new password and confirmation do not match.';
        } else {
            try {
                if (
                    $passengerModel->changePassword(
                        $passengerId,
                        $currentPassword,
                        $newPassword
                    )
                ) {
                    session_regenerate_id(true);
                    $_SESSION['success'] = 'Password changed successfully.';

                    header('Location: passenger-profile.php');
                    exit;
                }

                $_SESSION['error'] = 'Your current password is incorrect.';
            } catch (PDOException $e) {
                $_SESSION['error'] = 'Unable to change your password. Please try again.';
            }
        }
    } else {
        $_SESSION['error'] = 'Invalid form submission.';
    }

    header('Location: passenger-profile.php');
    exit;
}

$passenger = $passengerModel->findById($passengerId);

if (!$passenger) {
    http_response_code(404);
    exit('Passenger profile not found.');
}

// Calculate statistics from the passenger's real CRS bookings.
$statsQuery = $pdo->prepare(
    "
        SELECT
            COUNT(b.booking_id) AS total_bookings,
            COALESCE(
                SUM(
                    CASE
                        WHEN s.departure_datetime > NOW()
                         AND b.booking_status = 'confirmed'
                         AND s.status <> 'cancelled'
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS upcoming_bookings,
            COALESCE(
                SUM(
                    CASE
                        WHEN b.booking_status = 'confirmed'
                         AND s.status = 'completed'
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS completed_bookings,
            COALESCE(
                SUM(
                    CASE
                        WHEN b.booking_status = 'cancelled'
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS cancelled_bookings,
            COALESCE(
                SUM(
                    CASE
                        WHEN b.booking_status = 'confirmed'
                        THEN b.total_amount
                        ELSE 0
                    END
                ),
                0
            ) AS total_spent
        FROM bookings b
        LEFT JOIN schedules s
            ON s.schedule_id = b.schedule_id
        WHERE b.user_id = :user_id
    "
);

$statsQuery->execute(['user_id' => $passengerId]);
$bookingStats = $statsQuery->fetch(PDO::FETCH_ASSOC) ?: [];

require __DIR__ . '/../app/views/passengers/profile.php';
