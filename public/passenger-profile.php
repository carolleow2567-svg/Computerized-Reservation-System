<?php

$pdo = require __DIR__ . '/../app/config/database.php';

require_once __DIR__ . '/../app/helpers/m2_helpers.php';
require_once __DIR__ . '/../app/models/Passenger.php';

$passengerId = require_passenger($pdo);
$passengerModel = new Passenger($pdo);

$stations = $pdo->query("
    SELECT station_name
    FROM stations
    WHERE status = 'active'
    ORDER BY station_name
")->fetchAll(PDO::FETCH_COLUMN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = (string) ($_POST['action'] ?? '');
    $notice = [
        'type' => 'error',
        'message' => 'The requested action could not be completed.',
    ];

    if ($action === 'update_profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $homeStation = trim((string) ($_POST['home_station'] ?? ''));

        $_SESSION['profile_values'] = [
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'home_station' => $homeStation,
        ];

        $phoneClean = preg_replace('/[\s-]/', '', $phone);
        $nameLength = function_exists('mb_strlen')
            ? mb_strlen($fullName, 'UTF-8')
            : strlen($fullName);

        if ($nameLength < 3 || $nameLength > 100) {
            $notice['message'] = 'Enter your full name (3-100 characters).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $notice['message'] = 'Enter a valid email address.';
        } elseif (!preg_match('/^(?:\+?60|0)1[0-9]{8,9}$/', $phoneClean)) {
            $notice['message'] = 'Enter a valid Malaysian phone number.';
        } elseif (!in_array($homeStation, $stations, true)) {
            $notice['message'] = 'Choose a valid home station.';
        } else {
            try {
                $passengerModel->updateProfile(
                    $passengerId,
                    $fullName,
                    $email,
                    $phoneClean,
                    $homeStation
                );

                $_SESSION['full_name'] = $fullName;
                $_SESSION['user_name'] = $fullName;
                unset($_SESSION['profile_values']);

                $notice = [
                    'type' => 'success',
                    'message' => 'Profile updated successfully.',
                ];
            } catch (PDOException $exception) {
                error_log('Passenger profile update: ' . $exception->getMessage());

                $notice['message'] = $exception->getCode() === '23000'
                    ? 'This email address is already in use.'
                    : 'Unable to update your profile. Please try again.';
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $notice['message'] = 'Complete all password fields.';
        } elseif (strlen($newPassword) < 8 || !preg_match('/\d/', $newPassword)) {
            $notice['message'] = 'Use at least 8 characters and include a number.';
        } elseif ($newPassword !== $confirmPassword) {
            $notice['message'] = 'The new password and confirmation do not match.';
        } else {
            try {
                if ($passengerModel->changePassword(
                    $passengerId,
                    $currentPassword,
                    $newPassword
                )) {
                    session_regenerate_id(true);
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    $notice = [
                        'type' => 'success',
                        'message' => 'Password changed successfully.',
                    ];
                } else {
                    $notice['message'] = 'Your current password is incorrect.';
                }
            } catch (PDOException $exception) {
                error_log('Passenger password update: ' . $exception->getMessage());
                $notice['message'] = 'Unable to change your password. Please try again.';
            }
        }
    } elseif ($action === 'save_preferences') {
        $language = (string) ($_POST['language'] ?? 'English');

        if (!in_array($language, ['English', 'Bahasa Malaysia'], true)) {
            $notice['message'] = 'Choose a supported language.';
        } else {
            try {
                $passengerModel->updatePreferences($passengerId, [
                    'email_ticket' => isset($_POST['email_ticket']) ? 1 : 0,
                    'sms_alerts' => isset($_POST['sms_alerts']) ? 1 : 0,
                    'promotions' => isset($_POST['promotions']) ? 1 : 0,
                    'language' => $language,
                ]);

                $notice = [
                    'type' => 'success',
                    'message' => 'Account settings saved.',
                ];
            } catch (PDOException $exception) {
                error_log('Passenger preferences update: ' . $exception->getMessage());
                $notice['message'] = 'Unable to save account settings. Please try again.';
            }
        }
    }

    $_SESSION['profile_notice'] = $notice;

    header('Location: passenger-profile.php');
    exit;
}

$passenger = $passengerModel->findById($passengerId);

if (!$passenger) {
    http_response_code(404);
    exit('Passenger profile not found.');
}

$profileValues = $_SESSION['profile_values'] ?? [];
unset($_SESSION['profile_values']);

$profileForm = [
    'full_name' => $profileValues['full_name'] ?? $passenger['fullname'],
    'email' => $profileValues['email'] ?? $passenger['email'],
    'phone' => $profileValues['phone'] ?? $passenger['phone'],
    'home_station' => $profileValues['home_station'] ?? ($passenger['home_station'] ?? ''),
];

$bookingStatsQuery = $pdo->prepare("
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
        ON s.schedule_id = b.schedule_id
    WHERE b.user_id = :user_id
");
$bookingStatsQuery->execute(['user_id' => $passengerId]);

$bookingStats = $bookingStatsQuery->fetch(PDO::FETCH_ASSOC) ?: [];
$preferences = $passengerModel->getPreferences($passengerId);

$memberSince = !empty($passenger['created_at'])
    ? date('M Y', strtotime($passenger['created_at']))
    : 'Not available';

$fullNameParts = preg_split('/\s+/', trim($passenger['fullname']));
$firstInitial = $fullNameParts[0][0] ?? 'P';
$lastInitial = $fullNameParts[count($fullNameParts) - 1][0] ?? '';
$avatarInitials = strtoupper($firstInitial . $lastInitial);

$identityNumber = strtoupper((string) ($passenger['ic_number'] ?? ''));
$identityDigits = preg_replace('/[^A-Z0-9]/', '', $identityNumber);

if (preg_match('/^\d{12}$/', $identityDigits)) {
    $maskedIdentity = substr($identityDigits, 0, 6)
        . '-'
        . substr($identityDigits, 6, 2)
        . '-••••';
} elseif ($identityDigits !== '') {
    $maskedIdentity = substr($identityDigits, 0, 2)
        . str_repeat('•', max(2, strlen($identityDigits) - 4))
        . substr($identityDigits, -2);
} else {
    $maskedIdentity = 'Not provided';
}

$profileNotice = $_SESSION['profile_notice'] ?? null;
unset($_SESSION['profile_notice']);

$navActive = 'profile';
$pageTitle = 'Passenger Profile';

require __DIR__ . '/../app/views/passengers/profile.php';
