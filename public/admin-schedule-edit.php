<?php

require_once __DIR__ . '/../app/helpers/m7_admin_guard.php';

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/controllers/ScheduleController.php';

$controller = new ScheduleController($pdo);

// Generate CSRF token if not already set
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: admin-schedules.php');
    exit;
}

$schedule = $controller->show($id);

if (!$schedule) {
    header('Location: admin-schedules.php');
    exit;
}

// Cancelled or completed schedules are final and cannot be edited.
if (in_array($schedule['status'], ['cancelled', 'completed'], true)) {
    $_SESSION['error'] = 'Cancelled or completed schedules cannot be edited.';
    header('Location: admin-schedules.php');
    exit;
}

// With pending/confirmed bookings, train, route and times are locked.
$locked = $controller->hasConfirmedBookings($id);

$trains = $controller->getActiveTrains();
$stations = $controller->getActiveStations();
$errors = [];


function datetimeLocal($value): string
{
    return date('Y-m-d\TH:i', strtotime($value));
}

$data = [
    'train_id' => $schedule['train_id'],
    'origin_station_id' => $schedule['origin_station_id'],
    'destination_station_id' => $schedule['destination_station_id'],
    'departure_datetime' => datetimeLocal($schedule['departure_datetime']),
    'arrival_datetime' => datetimeLocal($schedule['arrival_datetime']),
    'base_fare' => $schedule['base_fare'],
    'status' => $schedule['status']
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    $data = [
        'train_id' => $_POST['train_id'] ?? '',
        'origin_station_id' => $_POST['origin_station_id'] ?? '',
        'destination_station_id' => $_POST['destination_station_id'] ?? '',
        'departure_datetime' => $_POST['departure_datetime'] ?? '',
        'arrival_datetime' => $_POST['arrival_datetime'] ?? '',
        'base_fare' => $_POST['base_fare'] ?? '',
        'status' => $_POST['status'] ?? ''
    ];

    if ($locked) {
        $data['train_id'] = $schedule['train_id'];
        $data['origin_station_id'] = $schedule['origin_station_id'];
        $data['destination_station_id'] = $schedule['destination_station_id'];
        $data['departure_datetime'] = datetimeLocal($schedule['departure_datetime']);
        $data['arrival_datetime'] = datetimeLocal($schedule['arrival_datetime']);
    }

    $trainId = filter_var($data['train_id'], FILTER_VALIDATE_INT);
    $originId = filter_var($data['origin_station_id'], FILTER_VALIDATE_INT);
    $destinationId = filter_var($data['destination_station_id'], FILTER_VALIDATE_INT);

    if (!$trainId || !$controller->isActiveTrain($trainId)) {
        $errors[] = 'Invalid active train.';
    }

    if (!$originId || !$controller->isActiveStation($originId)) {
        $errors[] = 'Invalid origin station.';
    }

    if (!$destinationId || !$controller->isActiveStation($destinationId)) {
        $errors[] = 'Invalid destination station.';
    }

    if ($originId && $destinationId && $originId === $destinationId) {
        $errors[] = 'Origin and destination must be different.';
    }

    if (empty($data['departure_datetime']) || empty($data['arrival_datetime'])) {
        $errors[] = 'Departure and arrival dates are required.';
    } else {
        try {
            $departure = new DateTime($data['departure_datetime']);
            $arrival = new DateTime($data['arrival_datetime']);

            if ($arrival <= $departure) {
                $errors[] = 'Arrival must be later than departure.';
            }
        } catch (Exception $e) {
            $errors[] = 'Invalid date or time.';
        }
    }

    if (!is_numeric($data['base_fare']) || (float)$data['base_fare'] < 0) {
        $errors[] = 'Fare must be a valid non-negative amount.';
    }

    // Cancelling goes through admin-schedule-cancel.php (booking checks);
    // completing is not an admin edit action.
    if (!in_array($data['status'], ['scheduled', 'delayed'], true)) {
        $errors[] = 'Invalid schedule status. Use the Cancel action to cancel a schedule.';
    }

    if (empty($errors)) {
        try {
            $data['departure_datetime'] = $departure->format('Y-m-d H:i:s');
            $data['arrival_datetime'] = $arrival->format('Y-m-d H:i:s');
            $data['base_fare'] = number_format((float)$data['base_fare'], 2, '.', '');

            $controller->update($id, $data);

            $_SESSION['success'] = 'Schedule updated successfully.';
            header('Location: admin-schedules.php');
            exit;

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = 'Unable to update schedule.';
        }
    }
}

require_once __DIR__ . '/../app/views/schedules/edit.php';