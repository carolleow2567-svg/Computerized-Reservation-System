<?php

class Booking
{
    private PDO $db;

    public function __construct(PDO $pdo)
    {
        $this->db = $pdo;
    }

    // Shared SELECT/JOIN part of the booking list queries.
    private function listSelect(): string
    {
        return "SELECT
                    b.booking_id,
                    b.booking_reference,
                    b.booking_date,
                    b.total_amount,
                    b.booking_status,
                    b.payment_status,
                    b.refund_amount,
                    b.refund_status,
                    b.cancellation_date,
                    b.cancellation_reason,

                    u.full_name AS account_holder,
                    u.email,
                    u.phone_number,

                    t.train_number,
                    t.train_name,

                    o.station_name AS origin_name,
                    d.station_name AS destination_name,

                    s.departure_datetime,
                    s.arrival_datetime,

                    (
                        SELECT GROUP_CONCAT(
                            bp.passenger_name
                            ORDER BY bp.passenger_id
                            SEPARATOR ', '
                        )
                        FROM booking_passengers bp
                        WHERE bp.booking_id = b.booking_id
                    ) AS passenger_details,

                    (
                        SELECT COUNT(*)
                        FROM booking_passengers bp
                        WHERE bp.booking_id = b.booking_id
                    ) AS passenger_count,

                    (
                        SELECT GROUP_CONCAT(
                            CONCAT(
                                bs.coach_number,
                                '-',
                                bs.seat_number
                            )
                            ORDER BY bs.seat_id
                            SEPARATOR ', '
                        )
                        FROM booking_seats bs
                        WHERE bs.booking_id = b.booking_id
                    ) AS seat_details

                FROM bookings b

                INNER JOIN users u
                    ON b.user_id = u.user_id

                INNER JOIN schedules s
                    ON b.schedule_id = s.schedule_id

                INNER JOIN trains t
                    ON s.train_id = t.train_id

                INNER JOIN stations o
                    ON s.origin_station_id = o.station_id

                INNER JOIN stations d
                    ON s.destination_station_id = d.station_id
                ";
    }

    // Retrieve all bookings with account, passenger, train,
    // seat, payment and refund information.
    public function getAll(): array
    {
        $sql = $this->listSelect() . " ORDER BY b.booking_date DESC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    // Filtered, paginated list. $filters keys: search, status, payment_status,
    // departure_date. Returns the same columns as getAll() (no contact PII).
    public function getPage(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->buildFilter($filters);

        $sql = $this->listSelect() . $where .
               " ORDER BY b.booking_date DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countFiltered(array $filters): int
    {
        [$where, $params] = $this->buildFilter($filters);

        $sql = "SELECT COUNT(*)
                FROM bookings b
                INNER JOIN users u ON b.user_id = u.user_id
                INNER JOIN schedules s ON b.schedule_id = s.schedule_id
                INNER JOIN trains t ON s.train_id = t.train_id" . $where;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    private function buildFilter(array $filters): array
    {
        $conditions = [];
        $params = [];

        if (($filters['search'] ?? '') !== '') {
            $conditions[] = "(b.booking_reference LIKE :s1
                OR u.full_name LIKE :s2
                OR u.email LIKE :s3
                OR t.train_number LIKE :s4
                OR EXISTS (
                    SELECT 1 FROM booking_passengers bp
                    WHERE bp.booking_id = b.booking_id
                    AND (bp.passenger_name LIKE :s5
                         OR bp.passenger_email LIKE :s6)
                ))";
            $like = '%' . addcslashes($filters['search'], '%_\\') . '%';

            foreach ([':s1', ':s2', ':s3', ':s4', ':s5', ':s6'] as $key) {
                $params[$key] = $like;
            }
        }

        if (($filters['status'] ?? '') !== '') {
            $conditions[] = "b.booking_status = :status";
            $params[':status'] = $filters['status'];
        }

        if (($filters['payment_status'] ?? '') !== '') {
            $conditions[] = "b.payment_status = :payment_status";
            $params[':payment_status'] = $filters['payment_status'];
        }

        if (($filters['departure_date'] ?? '') !== '') {
            $conditions[] = "DATE(s.departure_datetime) = :departure_date";
            $params[':departure_date'] = $filters['departure_date'];
        }

        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

        return [$where, $params];
    }

    // Retrieve complete booking information.
    public function getById(int $id): ?array
    {
        $sql = "SELECT
                    b.*,

                    u.full_name AS account_name,
                    u.email AS account_email,
                    u.phone_number AS account_phone,

                    t.train_number,
                    t.train_name,
                    t.train_type,

                    o.station_name AS origin_name,
                    d.station_name AS destination_name,

                    s.departure_datetime,
                    s.arrival_datetime,
                    s.status AS schedule_status

                FROM bookings b

                INNER JOIN users u
                    ON b.user_id = u.user_id

                INNER JOIN schedules s
                    ON b.schedule_id = s.schedule_id

                INNER JOIN trains t
                    ON s.train_id = t.train_id

                INNER JOIN stations o
                    ON s.origin_station_id = o.station_id

                INNER JOIN stations d
                    ON s.destination_station_id = d.station_id

                WHERE b.booking_id = :id";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);

        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            return null;
        }

        // Retrieve every passenger and their assigned seat.
        $passengerSql = "SELECT
                            bp.passenger_id,
                            bp.passenger_name,
                            bp.passenger_email,
                            bp.passenger_phone,
                            bp.passenger_ic,

                            bs.seat_id,
                            bs.coach_number,
                            bs.seat_number,
                            bs.class_name

                        FROM booking_passengers bp

                        LEFT JOIN booking_seats bs
                            ON bp.passenger_id = bs.passenger_id
                            AND bp.booking_id = bs.booking_id

                        WHERE bp.booking_id = :id

                        ORDER BY bp.passenger_id ASC";

        $stmt = $this->db->prepare($passengerSql);
        $stmt->execute(['id' => $id]);

        $booking['passengers'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Retrieve all seats.
        $seatSql = "SELECT
                        seat_id,
                        passenger_id,
                        coach_number,
                        seat_number,
                        class_name
                    FROM booking_seats
                    WHERE booking_id = :id
                    ORDER BY seat_id ASC";

        $stmt = $this->db->prepare($seatSql);
        $stmt->execute(['id' => $id]);

        $booking['seats'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $booking;
    }

    // Update booking status and cancellation information.
    // Confirming requires a paid booking; cancelling releases the seats.
    public function updateStatus(int $id, string $status, ?string $reason = null): bool
    {
        if (!in_array($status, ['confirmed', 'cancelled'], true)) {
            return false;
        }

        try {
            $this->db->beginTransaction();

            if ($status === 'cancelled') {

                $stmt = $this->db->prepare(
                    "UPDATE bookings
                     SET booking_status = 'cancelled',
                         cancellation_date = NOW(),
                         cancellation_reason = :reason
                     WHERE booking_id = :id
                     AND booking_status IN ('pending', 'confirmed')"
                );
                $stmt->execute(['reason' => $reason, 'id' => $id]);

                if ($stmt->rowCount() === 0) {
                    $this->db->rollBack();
                    return false;
                }

                // Release the seats held by this booking (M7 seat records).
                $stmt = $this->db->prepare(
                    "DELETE FROM booking_seats WHERE booking_id = :id"
                );
                $stmt->execute(['id' => $id]);

                // Release M2 seat allocations if that table exists.
                $this->releaseSeatAllocations($id);

                $this->db->commit();
                return true;
            }

            // Confirm: only pending + paid bookings.
            $stmt = $this->db->prepare(
                "UPDATE bookings
                 SET booking_status = 'confirmed'
                 WHERE booking_id = :id
                 AND booking_status = 'pending'
                 AND payment_status = 'paid'"
            );
            $stmt->execute(['id' => $id]);

            $changed = $stmt->rowCount() > 0;
            $this->db->commit();

            return $changed;

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    // Free M2 seat allocations linked to a booking. Skipped silently when
    // the M2 tables are not installed in this database.
    private function releaseSeatAllocations(int $bookingId): void
    {
        $check = $this->db->query("SHOW TABLES LIKE 'seat_allocations'");

        if (!$check || $check->fetchColumn() === false) {
            return;
        }

        $stmt = $this->db->prepare(
            "DELETE FROM seat_allocations WHERE booking_id = :id"
        );
        $stmt->execute(['id' => $bookingId]);
    }

    public function updatePaymentStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['paid', 'failed'], true)) {
            return false;
        }

        $sql = "UPDATE bookings
                SET payment_status = :status
                WHERE booking_id = :id
                AND booking_status != 'cancelled'
                AND payment_status IN ('unpaid', 'failed')";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'status' => $status,
            'id' => $id
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Update the refund status and amount for a booking.
     *
     * @param int $id The ID of the booking.
     * @param string $status The new refund status.
     * @param float $amount The refund amount.
     * @return bool True if the refund was updated, false otherwise.
     */
    public function updateRefund(int $id, string $status, float $amount): bool 
    {
        if (!in_array($status, ['pending', 'processed', 'rejected'], true)) {
        return false;
        }

        try {
            $this->db->beginTransaction();

            // Lock the booking while validating and updating its refund.
            $sql = "SELECT booking_status, payment_status, refund_status, refund_amount, total_amount
                    FROM bookings
                    WHERE booking_id = :id
                    FOR UPDATE";

            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id' => $id]);

            $booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$booking) {
                $this->db->rollBack();
                return false;
            }

            // Refunds are only available for cancelled, paid bookings.
            if (
                $booking['booking_status'] !== 'cancelled' ||
                $booking['payment_status'] !== 'paid'
            ) {
                $this->db->rollBack();
                return false;
            }

            $currentRefundStatus = $booking['refund_status'];

            // Start a new refund request.
            if ($status === 'pending') {
                if ($currentRefundStatus !== 'none') {
                    $this->db->rollBack();
                    return false;
                }

                if ($amount <= 0 || $amount > (float) $booking['total_amount']) {
                    $this->db->rollBack();
                    return false;
                }

            // Only pending refunds can be processed or rejected.
            } elseif ($currentRefundStatus !== 'pending') {
                $this->db->rollBack();
                return false;
            }
            else {
                $amount = (float) $booking['refund_amount'];
            }

            $sql = "UPDATE bookings
                SET refund_status = :status,
                    refund_amount = :amount,
                    payment_status = CASE
                        WHEN :status_for_payment = 'processed'
                        THEN 'refunded'
                        ELSE payment_status
                    END
                WHERE booking_id = :id";
            $stmt = $this->db->prepare($sql);

            $stmt->execute([
                'status' => $status,
                'amount' => $amount,
                'status_for_payment' => $status,
                'id' => $id
            ]);

            $this->db->commit();

            return true;

    } 
    catch (Throwable $e) {
        if ($this->db->inTransaction()) { $this->db->rollBack();}

        throw $e;}
    }
}