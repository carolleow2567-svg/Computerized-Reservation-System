<?php

class Passenger
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Retrieve the authenticated passenger's account information.
     */
    public function findById(int $id): array|false
    {
        $sql = "
            SELECT
                u.user_id AS id,
                u.full_name AS fullname,
                u.email,
                u.phone_number AS phone,
                u.home_station_id,
                u.role,
                u.created_at,
                s.station_name AS home_station
            FROM users u
            LEFT JOIN stations s
                ON s.station_id = u.home_station_id
            WHERE u.user_id = :id
              AND u.role = 'passenger'
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Update the passenger's editable profile fields.
     */
    public function updateProfile(
        int $id,
        string $fullname,
        string $email,
        string $phone,
        ?int $homeStationId = null
    ): bool {
        $parameters = [
            'fullname' => $fullname,
            'email' => $email,
            'phone' => $phone,
            'id' => $id,
        ];

        $homeStationUpdate = '';

        if ($homeStationId !== null) {
            $homeStationUpdate = ', home_station_id = :home_station_id';
            $parameters['home_station_id'] = $homeStationId > 0
                ? $homeStationId
                : null;
        }

        $sql = "
            UPDATE users
            SET
                full_name = :fullname,
                email = :email,
                phone_number = :phone
                {$homeStationUpdate}
            WHERE user_id = :id
              AND role = 'passenger'
        ";

        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute($parameters);
    }

    /**
     * Verify the current password before replacing its stored hash.
     */
    public function changePassword(
        int $id,
        string $currentPassword,
        string $newPassword
    ): bool {
        $stmt = $this->pdo->prepare(
            "
                SELECT password
                FROM users
                WHERE user_id = :id
                  AND role = 'passenger'
                LIMIT 1
            "
        );
        $stmt->execute(['id' => $id]);

        $storedHash = $stmt->fetchColumn();

        if (!$storedHash || !password_verify($currentPassword, $storedHash)) {
            return false;
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $update = $this->pdo->prepare(
            "
                UPDATE users
                SET password = :password
                WHERE user_id = :id
                  AND role = 'passenger'
            "
        );

        return $update->execute([
            'password' => $newHash,
            'id' => $id,
        ]);
    }
}
