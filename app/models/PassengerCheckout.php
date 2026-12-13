<?php

require_once __DIR__ . '/SeatModel.php';

/**
 * Creates and confirms passenger bookings after a simulated payment result.
 * Card/account credentials are deliberately never accepted by this model.
 */
class PassengerCheckout
{
    private PDO $db;
    private SeatModel $seats;

    public function __construct(PDO $pdo)
    {
        $this->db = $pdo;
        $this->seats = new SeatModel($pdo);
    }

    public function summary(int $userId, array $draft, array $passengers, ?int $bookingId = null): array
    {
        $seatIds = $this->validatedSeatIds($draft);
        $count = (int) ($draft['passengers'] ?? 0);

        if ($count < 1 || count($seatIds) !== $count || count($passengers) !== $count) {
            throw new RuntimeException('Your passenger or seat details are incomplete. Please return to Passenger Details.');
        }

        $segment = $this->seats->segment(
            (int) $draft['schedule_id'],
            (int) $draft['from_station_id'],
            (int) $draft['to_station_id']
        );
        $fare = $this->seats->fareFor(
            (int) $draft['schedule_id'],
            (int) $draft['from_station_id'],
            (int) $draft['to_station_id'],
            (string) $draft['class']
        );

        if (!$segment || $fare === null || (float) $fare <= 0) {
            throw new RuntimeException('The selected journey is no longer available. Please search for a train again.');
        }

        $allocations = $this->findHeldAllocations($userId, $draft, $seatIds, $bookingId, false);
        if (count($allocations) !== $count) {
            throw new RuntimeException('Your seat hold has expired or is no longer valid. Please select your seats again.');
        }

        $seatRows = $this->findSeatRows((int) $draft['schedule_id'], $seatIds, (string) $draft['class']);
        if (count($seatRows) !== $count) {
            throw new RuntimeException('One or more selected seats are no longer available for this train.');
        }

        $stations = $this->db->prepare(
            'SELECT station_id, station_name FROM stations WHERE station_id IN (:from_id, :to_id)'
        );
        $stations->execute([
            'from_id' => (int) $draft['from_station_id'],
            'to_id' => (int) $draft['to_station_id'],
        ]);
        $stationNames = [];
        foreach ($stations->fetchAll(PDO::FETCH_ASSOC) as $station) {
            $stationNames[(int) $station['station_id']] = $station['station_name'];
        }

        return [
            'segment' => $segment,
            'fare' => (float) $fare,
            'total' => (float) $fare * $count,
            'passenger_count' => $count,
            'seat_ids' => $seatIds,
            'seat_rows' => $seatRows,
            'seat_labels' => array_map(
                static fn(array $seat): string => $seat['coach_code'] . '-' . $seat['seat_number'],
                $seatRows
            ),
            'stations' => $stationNames,
            'hold_expiry' => $allocations[0]['hold_expires_at'] ?? null,
        ];
    }

    public function process(
        int $userId,
        array $draft,
        array $passengers,
        ?int $bookingId,
        string $paymentMethod,
        string $outcome
    ): array {
        if (!in_array($paymentMethod, ['card', 'online_banking', 'ewallet'], true)) {
            throw new RuntimeException('Choose a valid payment method.');
        }
        if (!in_array($outcome, ['success', 'fail'], true)) {
            throw new RuntimeException('Choose a valid demo payment outcome.');
        }

        $summary = $this->summary($userId, $draft, $passengers, $bookingId);
        $this->db->beginTransaction();

        try {
            $existing = null;
            if ($bookingId !== null) {
                $stmt = $this->db->prepare(
                    'SELECT booking_id, booking_reference, booking_status, payment_status
                     FROM bookings
                     WHERE booking_id = :booking_id AND user_id = :user_id
                     FOR UPDATE'
                );
                $stmt->execute(['booking_id' => $bookingId, 'user_id' => $userId]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$existing) {
                    throw new RuntimeException('The pending booking could not be found. Please restart your booking.');
                }
                if ($existing['booking_status'] === 'confirmed' && $existing['payment_status'] === 'paid') {
                    $this->db->commit();
                    return [
                        'status' => 'paid',
                        'booking_id' => (int) $existing['booking_id'],
                        'booking_reference' => $existing['booking_reference'],
                    ];
                }
                if ($existing['booking_status'] !== 'pending' || !in_array($existing['payment_status'], ['unpaid', 'failed'], true)) {
                    throw new RuntimeException('This booking can no longer be paid. Please contact support if you need help.');
                }

                $passengerRows = $this->db->prepare(
                    'SELECT passenger_id FROM booking_passengers
                     WHERE booking_id = :booking_id ORDER BY passenger_id'
                );
                $passengerRows->execute(['booking_id' => $bookingId]);
                $storedPassengerIds = array_map('intval', $passengerRows->fetchAll(PDO::FETCH_COLUMN));
                if (count($storedPassengerIds) !== count($passengers)) {
                    throw new RuntimeException('Passenger records do not match this booking. Please contact support.');
                }

                $passengerUpdate = $this->db->prepare(
                    'UPDATE booking_passengers
                     SET passenger_name = :name, passenger_email = :email,
                         passenger_phone = :phone, passenger_ic = :ic
                     WHERE passenger_id = :passenger_id AND booking_id = :booking_id'
                );
                foreach ($passengers as $index => $passenger) {
                    $passengerUpdate->execute([
                        'name' => trim((string) $passenger['name']),
                        'email' => trim((string) $passenger['email']),
                        'phone' => trim((string) $passenger['phone']),
                        'ic' => trim((string) $passenger['ic']),
                        'passenger_id' => $storedPassengerIds[$index],
                        'booking_id' => $bookingId,
                    ]);
                }

                $amountUpdate = $this->db->prepare(
                    "UPDATE bookings SET total_amount = :total
                     WHERE booking_id = :booking_id AND user_id = :user_id
                       AND booking_status = 'pending'"
                );
                $amountUpdate->execute([
                    'total' => $summary['total'],
                    'booking_id' => $bookingId,
                    'user_id' => $userId,
                ]);
            }

            $allocations = $this->findHeldAllocations($userId, $draft, $summary['seat_ids'], $bookingId, true);
            if (count($allocations) !== $summary['passenger_count']) {
                throw new RuntimeException('Your seat hold has expired. Please select your seats again.');
            }

            if ($existing) {
                $bookingId = (int) $existing['booking_id'];
                $bookingReference = (string) $existing['booking_reference'];
            } else {
                $classQuery = $this->db->prepare(
                    "
                        SELECT class_id
                        FROM classes
                        WHERE class_name = :class_name
                        LIMIT 1
                    "
                );
                $classQuery->execute([
                    'class_name' => (string) $draft['class'],
                ]);

                $classId = $classQuery->fetchColumn();

                if (!$classId) {
                    throw new RuntimeException(
                        'The selected travel class is no longer available. Please select your seats again.'
                    );
                }

                $bookingReference = $this->newBookingReference();
                $stmt = $this->db->prepare(
                    "INSERT INTO bookings
                        (user_id, schedule_id, booking_reference, total_amount, booking_status, payment_status)
                     VALUES
                        (:user_id, :schedule_id, :reference, :total, 'pending', 'unpaid')"
                );
                $stmt->execute([
                    'user_id' => $userId,
                    'schedule_id' => (int) $draft['schedule_id'],
                    'reference' => $bookingReference,
                    'total' => $summary['total'],
                ]);
                $bookingId = (int) $this->db->lastInsertId();

                $passengerInsert = $this->db->prepare(
                    'INSERT INTO booking_passengers
                        (booking_id, passenger_name, passenger_email, passenger_phone, passenger_ic)
                     VALUES
                        (:booking_id, :name, :email, :phone, :ic)'
                );
                $seatInsert = $this->db->prepare(
                    'INSERT INTO booking_seats
                        (booking_id, passenger_id, class_id, inventory_seat_id, coach_number, seat_number, class_name)
                     VALUES
                        (:booking_id, :passenger_id, :class_id, :inventory_seat_id, :coach, :seat, :class_name)'
                );

                foreach ($passengers as $index => $passenger) {
                    $passengerInsert->execute([
                        'booking_id' => $bookingId,
                        'name' => trim((string) $passenger['name']),
                        'email' => trim((string) $passenger['email']),
                        'phone' => trim((string) $passenger['phone']),
                        'ic' => trim((string) $passenger['ic']),
                    ]);
                    $passengerId = (int) $this->db->lastInsertId();
                    $seat = $summary['seat_rows'][$index];

                    $seatInsert->execute([
                        'booking_id' => $bookingId,
                        'passenger_id' => $passengerId,
                        'class_id' => (int) $classId,
                        'inventory_seat_id' => (int) $seat['seat_id'],
                        'coach' => $seat['coach_code'],
                        'seat' => $seat['seat_number'],
                        'class_name' => (string) $draft['class'],
                    ]);
                }

                $allocationIds = array_column($allocations, 'allocation_id');
                $marks = implode(',', array_fill(0, count($allocationIds), '?'));
                $link = $this->db->prepare(
                    "UPDATE seat_allocations
                     SET booking_id = ?
                     WHERE allocation_id IN ($marks)
                       AND booking_id IS NULL
                       AND allocation_status = 'held'"
                );
                $link->execute([$bookingId, ...$allocationIds]);

                if ($link->rowCount() !== count($allocationIds)) {
                    throw new RuntimeException('Your seat hold changed while the booking was being created. Please try again.');
                }
            }

            if ($outcome === 'success') {
                $stmt = $this->db->prepare(
                    "UPDATE bookings
                     SET payment_status = 'paid', booking_status = 'confirmed'
                     WHERE booking_id = :booking_id
                       AND user_id = :user_id
                       AND booking_status = 'pending'
                       AND payment_status IN ('unpaid', 'failed')"
                );
                $stmt->execute(['booking_id' => $bookingId, 'user_id' => $userId]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('The booking could not be confirmed. Please try again.');
                }

                $stmt = $this->db->prepare(
                    "UPDATE seat_allocations
                     SET allocation_status = 'confirmed', hold_expires_at = NULL
                     WHERE booking_id = :booking_id
                       AND allocation_status = 'held'"
                );
                $stmt->execute(['booking_id' => $bookingId]);
                if ($stmt->rowCount() !== $summary['passenger_count']) {
                    throw new RuntimeException('The selected seats could not be confirmed. Please contact support before retrying.');
                }
            } else {
                $stmt = $this->db->prepare(
                    "UPDATE bookings
                     SET payment_status = 'failed'
                     WHERE booking_id = :booking_id
                       AND user_id = :user_id
                       AND booking_status = 'pending'
                       AND payment_status IN ('unpaid', 'failed')"
                );
                $stmt->execute(['booking_id' => $bookingId, 'user_id' => $userId]);
            }

            $this->db->commit();

            return [
                'status' => $outcome === 'success' ? 'paid' : 'failed',
                'booking_id' => $bookingId,
                'booking_reference' => $bookingReference,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function validatedSeatIds(array $draft): array
    {
        $raw = $draft['seat_ids'] ?? null;
        if (!is_array($raw) || !$raw) {
            throw new RuntimeException('Your seat selection is missing. Please choose your seats again.');
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $raw),
            static fn(int $id): bool => $id > 0
        )));
        if (count($ids) !== count($raw)) {
            throw new RuntimeException('Your seat selection is invalid. Please choose your seats again.');
        }
        return $ids;
    }

    private function findHeldAllocations(
        int $userId,
        array $draft,
        array $seatIds,
        ?int $bookingId,
        bool $lock
    ): array {
        $marks = implode(',', array_fill(0, count($seatIds), '?'));
        $sql = "SELECT allocation_id, seat_id, hold_expires_at
                FROM seat_allocations
                WHERE schedule_id = ?
                  AND user_id = ?
                  AND allocation_status = 'held'
                  AND hold_expires_at > NOW()
                  AND from_seq = ?
                  AND to_seq = ?
                  AND seat_id IN ($marks)";
        $params = [
            (int) $draft['schedule_id'],
            $userId,
            (int) $draft['from_seq'],
            (int) $draft['to_seq'],
            ...$seatIds,
        ];

        if ($bookingId === null) {
            $sql .= ' AND booking_id IS NULL';
        } else {
            $sql .= ' AND booking_id = ?';
            $params[] = $bookingId;
        }
        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $found = array_map('intval', array_column($rows, 'seat_id'));
        sort($found);
        $expected = $seatIds;
        sort($expected);
        if ($found !== $expected) {
            return [];
        }
        return $rows;
    }

    private function findSeatRows(int $scheduleId, array $seatIds, string $className): array
    {
        $marks = implode(',', array_fill(0, count($seatIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT s.seat_id, s.seat_number, c.coach_code
             FROM seats s
             INNER JOIN coaches c ON c.coach_id = s.coach_id
             INNER JOIN schedules sc ON sc.train_id = c.train_id
             WHERE sc.schedule_id = ?
               AND c.class_name = ?
               AND s.seat_id IN ($marks)
             ORDER BY FIELD(s.seat_id, " . implode(',', array_map('intval', $seatIds)) . ')'
        );
        $stmt->execute([$scheduleId, $className, ...$seatIds]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function newBookingReference(): string
    {
        return 'CRS' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
    }
}
