<?php

/**
 * Data for the passenger home page: stations, next trip and popular destinations.
 */
class PassengerDashboard
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function activeStations(): array
    {
        return $this->pdo->query(
            "SELECT station_id, station_code, station_name, city
             FROM stations WHERE status = 'active' ORDER BY station_name"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** The passenger's saved home station (M5 profile), or null. */
    public function homeStationId(int $userId): ?int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT home_station_id FROM users WHERE user_id = :id');
            $stmt->execute(['id' => $userId]);
            $id = $stmt->fetchColumn();
            return $id ? (int) $id : null;
        } catch (PDOException $e) {
            return null; // profile migration not imported yet
        }
    }

    /** Station with the most scheduled departures: used when no home station is saved. */
    public function busiestOriginId(): ?int
    {
        $id = $this->pdo->query(
            "SELECT origin_station_id FROM schedules WHERE status <> 'cancelled'
             GROUP BY origin_station_id ORDER BY COUNT(*) DESC, origin_station_id LIMIT 1"
        )->fetchColumn();
        return $id ? (int) $id : null;
    }

    /** Soonest confirmed, paid-for trip that has not departed yet. */
    public function nextTrip(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT b.booking_id, b.booking_reference, b.booking_status,
                    s.departure_datetime, s.arrival_datetime,
                    o.station_name AS origin, d.station_name AS destination,
                    t.train_number, t.train_type,
                    (SELECT CONCAT(bs.class_name, ' · Coach ', bs.coach_number, ' · ', bs.seat_number)
                       FROM booking_seats bs WHERE bs.booking_id = b.booking_id
                       ORDER BY bs.seat_id LIMIT 1) AS seat_info
             FROM bookings b
             JOIN schedules s ON s.schedule_id = b.schedule_id
             JOIN stations o ON o.station_id = s.origin_station_id
             JOIN stations d ON d.station_id = s.destination_station_id
             JOIN trains t ON t.train_id = s.train_id
             WHERE b.user_id = :uid
               AND b.booking_status = 'confirmed'
               AND s.status <> 'cancelled'
               AND s.departure_datetime >= NOW()
             ORDER BY s.departure_datetime ASC
             LIMIT 1"
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Most-served destinations from a station, with the lowest fare and shortest journey. */
    public function popularDestinations(int $originId, int $limit = 4): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.station_id, d.station_code, d.station_name, d.city,
                    MIN(s.base_fare) AS from_fare,
                    MIN(TIMESTAMPDIFF(MINUTE, s.departure_datetime, s.arrival_datetime)) AS minutes,
                    COUNT(*) AS trips
             FROM schedules s
             JOIN stations d ON d.station_id = s.destination_station_id
             WHERE s.origin_station_id = :origin AND s.status <> 'cancelled' AND d.status = 'active'
             GROUP BY d.station_id, d.station_code, d.station_name, d.city
             ORDER BY trips DESC, d.station_name
             LIMIT " . (int) $limit
        );
        $stmt->execute(['origin' => $originId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Next date (Y-m-d) with a bookable departure on this route, or today. */
    public function nextDepartureDate(int $from, int $to): string
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATE(MIN(departure_datetime)) FROM schedules
             WHERE origin_station_id = :f AND destination_station_id = :t
               AND status <> 'cancelled' AND departure_datetime >= NOW()"
        );
        $stmt->execute(['f' => $from, 't' => $to]);
        return (string) ($stmt->fetchColumn() ?: date('Y-m-d'));
    }
}
