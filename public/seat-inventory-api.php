<?php

require_once __DIR__ . '/../app/helpers/m7_admin_guard.php';
require_once __DIR__ . '/../app/config/database.php';

header('Content-Type: application/json; charset=utf-8');

function seat_reply(array $data, int $status = 200): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

function seat_id($value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);

    return $id !== false && $id > 0 ? $id : 0;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'inventory';
    $scheduleId = seat_id($_GET['schedule_id'] ?? null);

    if ($action === 'options') {
        if (!$scheduleId) {
            seat_reply([
                'success' => false,
                'message' => 'Choose a schedule.',
            ], 400);
        }

        $scheduleQuery = $pdo->prepare("
            SELECT train_id
            FROM schedules
            WHERE schedule_id = ?
              AND status IN ('scheduled', 'delayed')
        ");
        $scheduleQuery->execute([$scheduleId]);

        $trainId = (int) $scheduleQuery->fetchColumn();

        if (!$trainId) {
            seat_reply([
                'success' => false,
                'message' => 'Schedule is unavailable.',
            ], 404);
        }

        $stopsQuery = $pdo->prepare("
            SELECT
                route_stop.station_id,
                station.station_name,
                route_stop.stop_seq
            FROM v_schedule_stops route_stop
            INNER JOIN stations station
                ON station.station_id = route_stop.station_id
            WHERE route_stop.schedule_id = ?
            ORDER BY route_stop.stop_seq
        ");
        $stopsQuery->execute([$scheduleId]);
        $stops = $stopsQuery->fetchAll(PDO::FETCH_ASSOC);

        $classesQuery = $pdo->prepare("
            SELECT DISTINCT travel_class.class_name
            FROM travel_classes travel_class
            INNER JOIN classes class
                ON class.class_name = travel_class.class_name
            INNER JOIN train_classes train_class
                ON train_class.class_id = class.class_id
            WHERE train_class.train_id = ?
            ORDER BY travel_class.sort_order, travel_class.class_name
        ");
        $classesQuery->execute([$trainId]);

        $coachesQuery = $pdo->prepare("
            SELECT coach_id, coach_code, class_name
            FROM coaches
            WHERE train_id = ?
            ORDER BY coach_code
        ");
        $coachesQuery->execute([$trainId]);

        seat_reply([
            'success' => true,
            'stops' => $stops,
            'classes' => array_column(
                $classesQuery->fetchAll(PDO::FETCH_ASSOC),
                'class_name'
            ),
            'coaches' => $coachesQuery->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    if ($action !== 'inventory') {
        seat_reply([
            'success' => false,
            'message' => 'Invalid request.',
        ], 400);
    }

    $fromStationId = seat_id($_GET['from_station_id'] ?? null);
    $toStationId = seat_id($_GET['to_station_id'] ?? null);

    if (
        !$scheduleId
        || !$fromStationId
        || !$toStationId
        || $fromStationId === $toStationId
    ) {
        seat_reply([
            'success' => false,
            'message' => 'Choose a valid schedule segment.',
        ], 400);
    }

    $journeyQuery = $pdo->prepare("
        SELECT
            schedule.train_id,
            from_stop.stop_seq AS from_sequence,
            to_stop.stop_seq AS to_sequence
        FROM schedules schedule
        INNER JOIN v_schedule_stops from_stop
            ON from_stop.schedule_id = schedule.schedule_id
           AND from_stop.station_id = ?
        INNER JOIN v_schedule_stops to_stop
            ON to_stop.schedule_id = schedule.schedule_id
           AND to_stop.station_id = ?
        WHERE schedule.schedule_id = ?
          AND schedule.status IN ('scheduled', 'delayed')
          AND from_stop.stop_seq < to_stop.stop_seq
    ");
    $journeyQuery->execute([
        $fromStationId,
        $toStationId,
        $scheduleId,
    ]);

    $journey = $journeyQuery->fetch(PDO::FETCH_ASSOC);

    if (!$journey) {
        seat_reply([
            'success' => false,
            'message' => 'The selected stations are not a valid forward segment.',
        ], 400);
    }

    $inventorySql = "
        SELECT
            seat.seat_id,
            seat.seat_number,
            coach.coach_id,
            coach.coach_code,
            coach.class_name,
            coach.total_rows,
            CASE
                WHEN seat.status = 'unavailable' THEN 'unavailable'
                WHEN EXISTS (
                    SELECT 1
                    FROM seat_allocations allocation
                    WHERE allocation.schedule_id = ?
                      AND allocation.seat_id = seat.seat_id
                      AND allocation.from_seq < ?
                      AND allocation.to_seq > ?
                      AND allocation.allocation_status = 'confirmed'
                ) THEN 'occupied'
                WHEN EXISTS (
                    SELECT 1
                    FROM booking_seats booking_seat
                    INNER JOIN bookings booking
                        ON booking.booking_id = booking_seat.booking_id
                    WHERE booking.schedule_id = ?
                      AND booking.booking_status IN ('pending', 'confirmed')
                      AND booking_seat.seat_number = seat.seat_number
                      AND booking_seat.class_name = coach.class_name
                      AND (
                          booking_seat.coach_number = coach.coach_code
                          OR NOT EXISTS (
                              SELECT 1
                              FROM coaches other_coach
                              WHERE other_coach.train_id = coach.train_id
                                AND other_coach.coach_code = booking_seat.coach_number
                          )
                      )
                ) THEN 'occupied'
                WHEN EXISTS (
                    SELECT 1
                    FROM seat_allocations allocation
                    WHERE allocation.schedule_id = ?
                      AND allocation.seat_id = seat.seat_id
                      AND allocation.from_seq < ?
                      AND allocation.to_seq > ?
                      AND allocation.allocation_status = 'held'
                      AND allocation.hold_expires_at > NOW()
                ) THEN 'reserved'
                ELSE 'available'
            END AS seat_status
        FROM seats seat
        INNER JOIN coaches coach
            ON coach.coach_id = seat.coach_id
        WHERE coach.train_id = ?
        ORDER BY
            coach.coach_code,
            CAST(seat.seat_number AS UNSIGNED),
            seat.seat_number
    ";

    $inventoryQuery = $pdo->prepare($inventorySql);
    $inventoryQuery->execute([
        $scheduleId,
        $journey['to_sequence'],
        $journey['from_sequence'],
        $scheduleId,
        $scheduleId,
        $journey['to_sequence'],
        $journey['from_sequence'],
        $journey['train_id'],
    ]);

    $seats = $inventoryQuery->fetchAll(PDO::FETCH_ASSOC);

    $selectedClass = trim((string) ($_GET['class_name'] ?? ''));
    $selectedCoachId = seat_id($_GET['coach_id'] ?? null);

    if ($selectedClass !== '') {
        $seats = array_values(array_filter(
            $seats,
            static fn(array $seat): bool => $seat['class_name'] === $selectedClass
        ));
    }

    if ($selectedCoachId) {
        $seats = array_values(array_filter(
            $seats,
            static fn(array $seat): bool => (int) $seat['coach_id'] === $selectedCoachId
        ));
    }

    $coaches = [];

    foreach ($seats as $seat) {
        $coachId = (int) $seat['coach_id'];

        if (!isset($coaches[$coachId])) {
            $coaches[$coachId] = [
                'coach_id' => $coachId,
                'coach_code' => $seat['coach_code'],
                'class_name' => $seat['class_name'],
                'total_rows' => (int) $seat['total_rows'],
                'seat_count' => 0,
            ];
        }

        $coaches[$coachId]['seat_count']++;
    }

    $classesQuery = $pdo->prepare("
        SELECT DISTINCT travel_class.class_name
        FROM travel_classes travel_class
        INNER JOIN classes class
            ON class.class_name = travel_class.class_name
        INNER JOIN train_classes train_class
            ON train_class.class_id = class.class_id
        WHERE train_class.train_id = ?
        ORDER BY travel_class.sort_order, travel_class.class_name
    ");
    $classesQuery->execute([$journey['train_id']]);

    seat_reply([
        'success' => true,
        'seats' => $seats,
        'coaches' => array_values($coaches),
        'classes' => array_column(
            $classesQuery->fetchAll(PDO::FETCH_ASSOC),
            'class_name'
        ),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    seat_reply([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

$token = (string) ($_POST['csrf_token'] ?? '');

if (
    $token === ''
    || !hash_equals($_SESSION['csrf_token'], $token)
) {
    seat_reply([
        'success' => false,
        'message' => 'Session expired. Refresh and try again.',
    ], 403);
}

$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'update_status') {
        $seatId = seat_id($_POST['seat_id'] ?? null);
        $status = (string) ($_POST['status'] ?? '');

        if (
            !$seatId
            || !in_array($status, ['available', 'unavailable'], true)
        ) {
            seat_reply([
                'success' => false,
                'message' => 'Only Available or Unavailable can be set manually.',
            ], 400);
        }

        if ($status === 'unavailable') {
            $allocationQuery = $pdo->prepare("
                SELECT COUNT(*)
                FROM seat_allocations allocation
                INNER JOIN schedules schedule
                    ON schedule.schedule_id = allocation.schedule_id
                WHERE allocation.seat_id = ?
                  AND schedule.departure_datetime >= NOW()
                  AND (
                      allocation.allocation_status = 'confirmed'
                      OR (
                          allocation.allocation_status = 'held'
                          AND allocation.hold_expires_at > NOW()
                      )
                  )
            ");
            $allocationQuery->execute([$seatId]);

            if ((int) $allocationQuery->fetchColumn() > 0) {
                seat_reply([
                    'success' => false,
                    'message' => 'This seat has an active booking or hold.',
                ], 409);
            }

            $bookingQuery = $pdo->prepare("
                SELECT COUNT(*)
                FROM booking_seats booking_seat
                INNER JOIN bookings booking
                    ON booking.booking_id = booking_seat.booking_id
                INNER JOIN schedules schedule
                    ON schedule.schedule_id = booking.schedule_id
                INNER JOIN seats seat
                    ON seat.seat_id = ?
                INNER JOIN coaches coach
                    ON coach.coach_id = seat.coach_id
                WHERE booking.booking_status IN ('pending', 'confirmed')
                  AND schedule.departure_datetime >= NOW()
                  AND schedule.train_id = coach.train_id
                  AND booking_seat.seat_number = seat.seat_number
                  AND booking_seat.class_name = coach.class_name
                  AND (
                      booking_seat.coach_number = coach.coach_code
                      OR NOT EXISTS (
                          SELECT 1
                          FROM coaches other_coach
                          WHERE other_coach.train_id = coach.train_id
                            AND other_coach.coach_code = booking_seat.coach_number
                      )
                  )
            ");
            $bookingQuery->execute([$seatId]);

            if ((int) $bookingQuery->fetchColumn() > 0) {
                seat_reply([
                    'success' => false,
                    'message' => 'This seat belongs to an active booking.',
                ], 409);
            }
        }

        $updateQuery = $pdo->prepare("
            UPDATE seats
            SET status = ?
            WHERE seat_id = ?
        ");
        $updateQuery->execute([$status, $seatId]);

        seat_reply([
            'success' => true,
            'message' => 'Seat status updated.',
        ]);
    }

    if ($action === 'add_coach' || $action === 'edit_coach') {
        $trainId = seat_id($_POST['train_id'] ?? null);
        $coachCode = trim((string) ($_POST['coach_code'] ?? ''));
        $className = trim((string) ($_POST['class_name'] ?? ''));

        if (
            !$trainId
            || $coachCode === ''
            || strlen($coachCode) > 10
            || !preg_match('/^[A-Za-z0-9_-]+$/', $coachCode)
            || $className === ''
        ) {
            seat_reply([
                'success' => false,
                'message' => 'Enter a valid coach code and class.',
            ], 400);
        }

        $classQuery = $pdo->prepare("
            SELECT 1
            FROM travel_classes travel_class
            INNER JOIN classes class
                ON class.class_name = travel_class.class_name
            INNER JOIN train_classes train_class
                ON train_class.class_id = class.class_id
            WHERE train_class.train_id = ?
              AND travel_class.class_name = ?
            LIMIT 1
        ");
        $classQuery->execute([$trainId, $className]);

        if (!$classQuery->fetchColumn()) {
            seat_reply([
                'success' => false,
                'message' => 'That class is not configured for this train.',
            ], 400);
        }

        if ($action === 'edit_coach') {
            $coachId = seat_id($_POST['coach_id'] ?? null);

            if (!$coachId) {
                seat_reply([
                    'success' => false,
                    'message' => 'Choose a valid coach.',
                ], 400);
            }

            $duplicateCoachQuery = $pdo->prepare("
                SELECT 1
                FROM coaches
                WHERE train_id = ?
                  AND coach_code = ?
                  AND coach_id <> ?
                LIMIT 1
            ");
            $duplicateCoachQuery->execute([
                $trainId,
                $coachCode,
                $coachId,
            ]);

            if ($duplicateCoachQuery->fetchColumn()) {
                seat_reply([
                    'success' => false,
                    'message' => 'That coach code already exists for this train.',
                ], 409);
            }
        } else {
            $duplicateCoachQuery = $pdo->prepare("
                SELECT 1
                FROM coaches
                WHERE train_id = ?
                  AND coach_code = ?
                LIMIT 1
            ");
            $duplicateCoachQuery->execute([$trainId, $coachCode]);

            if ($duplicateCoachQuery->fetchColumn()) {
                seat_reply([
                    'success' => false,
                    'message' => 'That coach code already exists for this train.',
                ], 409);
            }
        }

        if ($action === 'add_coach') {
            $totalRows = seat_id($_POST['total_rows'] ?? 12);

            if (!$totalRows || $totalRows > 20) {
                seat_reply([
                    'success' => false,
                    'message' => 'Rows must be between 1 and 20.',
                ], 400);
            }

            $pdo->beginTransaction();

            $insertCoach = $pdo->prepare("
                INSERT INTO coaches (
                    train_id,
                    coach_code,
                    class_name,
                    total_rows
                ) VALUES (?, ?, ?, ?)
            ");
            $insertCoach->execute([
                $trainId,
                $coachCode,
                $className,
                $totalRows,
            ]);

            $coachId = (int) $pdo->lastInsertId();

            $insertSeat = $pdo->prepare("
                INSERT INTO seats (coach_id, seat_number)
                VALUES (?, ?)
            ");

            foreach (range(1, $totalRows) as $row) {
                foreach (['A', 'B', 'C', 'D'] as $letter) {
                    $insertSeat->execute([
                        $coachId,
                        $row . $letter,
                    ]);
                }
            }

            $pdo->commit();

            seat_reply([
                'success' => true,
                'message' => 'Coach and seats added.',
            ]);
        }

        $coachId = seat_id($_POST['coach_id'] ?? null);

        if (!$coachId) {
            seat_reply([
                'success' => false,
                'message' => 'Choose a valid coach.',
            ], 400);
        }

        $allocationCheck = $pdo->prepare("
            SELECT COUNT(*)
            FROM seat_allocations allocation
            INNER JOIN schedules schedule
                ON schedule.schedule_id = allocation.schedule_id
            INNER JOIN seats seat
                ON seat.seat_id = allocation.seat_id
            WHERE seat.coach_id = ?
              AND schedule.departure_datetime >= NOW()
              AND (
                  allocation.allocation_status = 'confirmed'
                  OR (
                      allocation.allocation_status = 'held'
                      AND allocation.hold_expires_at > NOW()
                  )
              )
        ");
        $allocationCheck->execute([$coachId]);

        if ((int) $allocationCheck->fetchColumn() > 0) {
            seat_reply([
                'success' => false,
                'message' => 'This coach has active seat allocations and cannot be edited yet.',
            ], 409);
        }

        $bookingCheck = $pdo->prepare("
            SELECT COUNT(*)
            FROM booking_seats booking_seat
            INNER JOIN bookings booking
                ON booking.booking_id = booking_seat.booking_id
            INNER JOIN schedules schedule
                ON schedule.schedule_id = booking.schedule_id
            INNER JOIN seats seat
                ON seat.seat_number = booking_seat.seat_number
            INNER JOIN coaches coach
                ON coach.coach_id = seat.coach_id
               AND coach.class_name = booking_seat.class_name
            WHERE coach.coach_id = ?
              AND booking.booking_status IN ('pending', 'confirmed')
              AND schedule.departure_datetime >= NOW()
              AND schedule.train_id = coach.train_id
              AND (
                  booking_seat.coach_number = coach.coach_code
                  OR NOT EXISTS (
                      SELECT 1
                      FROM coaches other_coach
                      WHERE other_coach.train_id = coach.train_id
                        AND other_coach.coach_code = booking_seat.coach_number
                  )
              )
        ");
        $bookingCheck->execute([$coachId]);

        if ((int) $bookingCheck->fetchColumn() > 0) {
            seat_reply([
                'success' => false,
                'message' => 'This coach has active bookings and cannot be edited yet.',
            ], 409);
        }

        $updateCoach = $pdo->prepare("
            UPDATE coaches
            SET coach_code = ?,
                class_name = ?
            WHERE coach_id = ?
              AND train_id = ?
        ");
        $updateCoach->execute([
            $coachCode,
            $className,
            $coachId,
            $trainId,
        ]);

        seat_reply([
            'success' => true,
            'message' => 'Coach updated.',
        ]);
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Seat inventory API: ' . $exception->getMessage());

    seat_reply([
        'success' => false,
        'message' => 'The seat inventory change could not be completed.',
    ], 500);
}

seat_reply([
    'success' => false,
    'message' => 'Invalid action.',
], 400);
