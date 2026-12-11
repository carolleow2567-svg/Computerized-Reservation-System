<?php

class PassengerBooking
{
    private PDO $db;

    public function __construct(PDO $pdo)
    {
        $this->db = $pdo;
    }

    // Retrieve all bookings of ONE passenger, with optional filters.
    // user_id always comes from the session, never from the URL.
    public function getByUser(int $userId, array $filters = []): array
    {
        $sql = "SELECT b.booking_id,
                       b.booking_reference,
                       b.booking_date,
                       b.total_amount,
                       b.booking_status,
                       s.departure_datetime,
                       s.arrival_datetime,
                       t.train_number,
                       t.train_name,
                       o.station_name AS origin_name,
                       d.station_name AS destination_name,
                       (SELECT cr.request_status
                          FROM cancellation_requests cr
                         WHERE cr.booking_id = b.booking_id
                         ORDER BY cr.request_id DESC
                         LIMIT 1) AS cancel_status
                FROM bookings b
                INNER JOIN schedules s ON b.schedule_id = s.schedule_id
                INNER JOIN trains t ON s.train_id = t.train_id
                INNER JOIN stations o ON s.origin_station_id = o.station_id
                INNER JOIN stations d ON s.destination_station_id = d.station_id
                WHERE b.user_id = :uid";

        $params = ['uid' => $userId];

        if (!empty($filters['keyword'])) {
            $sql .= " AND (b.booking_reference LIKE :kw1
                        OR t.train_number LIKE :kw2
                        OR t.train_name LIKE :kw3
                        OR o.station_name LIKE :kw4
                        OR d.station_name LIKE :kw5)";
            $like = '%' . $filters['keyword'] . '%';
            $params['kw1'] = $like;
            $params['kw2'] = $like;
            $params['kw3'] = $like;
            $params['kw4'] = $like;
            $params['kw5'] = $like;
        }

        if (!empty($filters['status'])) {
            $sql .= " AND b.booking_status = :status";
            $params['status'] = $filters['status'];
        }

        if ($filters['period'] === 'upcoming') {
            $sql .= " AND s.departure_datetime >= NOW()";
        } elseif ($filters['period'] === 'past') {
            $sql .= " AND s.departure_datetime < NOW()";
        }

        $sql .= " ORDER BY s.departure_datetime DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    // Retrieve ONE ticket. Ownership is enforced in the SQL itself:
    // the booking must belong to the logged-in user.
    public function getTicketForUser(int $bookingId, int $userId): ?array
    {
        $sql = "SELECT b.booking_id,
                       b.booking_reference,
                       b.booking_date,
                       b.total_amount,
                       b.booking_status,
                       b.verification_token,
                       s.departure_datetime,
                       s.arrival_datetime,
                       t.train_number,
                       t.train_name,
                       t.train_type,
                       o.station_name AS origin_name,
                       d.station_name AS destination_name,
                       u.full_name AS account_name,
                        (SELECT cr.request_status
                            FROM cancellation_requests cr
                            WHERE cr.booking_id = b.booking_id
                            ORDER BY cr.request_id DESC
                            LIMIT 1) AS cancel_status
                FROM bookings b
                INNER JOIN schedules s ON b.schedule_id = s.schedule_id
                INNER JOIN trains t ON s.train_id = t.train_id
                INNER JOIN stations o ON s.origin_station_id = o.station_id
                INNER JOIN stations d ON s.destination_station_id = d.station_id
                INNER JOIN users u ON b.user_id = u.user_id
                WHERE b.booking_id = :bid
                  AND b.user_id = :uid";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['bid' => $bookingId, 'uid' => $userId]);

        $ticket = $stmt->fetch();

        return $ticket ?: null;
    }

    // Passengers and seats of a booking.
    public function getPassengers(int $bookingId): array
    {
        // Seats live in booking_seats (M7/M8 schema), one row per passenger.
        $sql = "SELECT bp.passenger_name,
                       CONCAT_WS('-', bs.coach_number, bs.seat_number) AS seat_number
                FROM booking_passengers bp
                LEFT JOIN booking_seats bs
                       ON bs.passenger_id = bp.passenger_id
                      AND bs.booking_id = bp.booking_id
                WHERE bp.booking_id = :bid
                ORDER BY bp.passenger_id";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['bid' => $bookingId]);

        return $stmt->fetchAll();
    }

    // Create the verification token once (used inside the QR code).
    // It is random, so it contains no personal information.
    public function ensureToken(int $bookingId, int $userId): string
    {
        $token = bin2hex(random_bytes(32));

        $sql = "UPDATE bookings
                SET verification_token = :token
                WHERE booking_id = :bid
                  AND user_id = :uid
                  AND verification_token IS NULL";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['token' => $token, 'bid' => $bookingId, 'uid' => $userId]);

        $stmt = $this->db->prepare(
            "SELECT verification_token FROM bookings
             WHERE booking_id = :bid AND user_id = :uid"
        );
        $stmt->execute(['bid' => $bookingId, 'uid' => $userId]);

        return (string)$stmt->fetchColumn();
    }

    // Create a cancellation request after re-checking everything on the server.
    // Lock the booking row so concurrent requests cannot both pass the active-request check.
    // Returns an error message, or null on success.
    public function requestCancellation(int $bookingId, int $userId, string $reason): ?string
    {
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                "SELECT b.booking_status, s.departure_datetime
                 FROM bookings b
                 INNER JOIN schedules s ON b.schedule_id = s.schedule_id
                 WHERE b.booking_id = :bid AND b.user_id = :uid
                 FOR UPDATE"
            );
            $stmt->execute(['bid' => $bookingId, 'uid' => $userId]);
            $row = $stmt->fetch();

            if (!$row) {
                $this->db->rollBack();
                return 'Booking not found.';
            }
            if ($row['booking_status'] !== 'confirmed') {
                $this->db->rollBack();
                return 'Only confirmed bookings can be cancelled.';
            }
            if (strtotime($row['departure_datetime']) <= time() + 48 * 3600) {
                $this->db->rollBack();
                return 'Cancellation is closed: the train departs in less than 48 hours.';
            }

            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM cancellation_requests
                 WHERE booking_id = :bid AND request_status IN ('pending', 'approved', 'refunded')"
            );
            $stmt->execute(['bid' => $bookingId]);
            if ((int)$stmt->fetchColumn() > 0) {
                $this->db->rollBack();
                return 'A cancellation request already exists for this booking.';
            }

            $stmt = $this->db->prepare(
                "INSERT INTO cancellation_requests (booking_id, user_id, reason)
                 VALUES (:bid, :uid, :reason)"
            );
            $stmt->execute(['bid' => $bookingId, 'uid' => $userId, 'reason' => $reason]);

            $this->db->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

        // Used by the gate verification page. Looks up by random token only.
    public function getByToken(string $token): ?array
    {
        $sql = "SELECT b.booking_reference,
                       b.booking_status,
                       s.departure_datetime,
                       s.arrival_datetime,
                       t.train_number,
                       o.station_name AS origin_name,
                       d.station_name AS destination_name,
                       (SELECT cr.request_status
                          FROM cancellation_requests cr
                         WHERE cr.booking_id = b.booking_id
                         ORDER BY cr.request_id DESC
                         LIMIT 1) AS cancel_status
                FROM bookings b
                INNER JOIN schedules s ON b.schedule_id = s.schedule_id
                INNER JOIN trains t ON s.train_id = t.train_id
                INNER JOIN stations o ON s.origin_station_id = o.station_id
                INNER JOIN stations d ON s.destination_station_id = d.station_id
                WHERE b.verification_token = :token";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['token' => $token]);

        $row = $stmt->fetch();

        return $row ?: null;
    }
}