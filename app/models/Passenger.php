<?php

class Passenger
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Find one passenger account without mixing it with booking-passenger data.
     */
    public function findById(int $id): array|false
    {
        $sql = "
            SELECT
                user_id AS id,
                full_name AS fullname,
                email,
                phone_number AS phone,
                ic_number,
                home_station,
                role,
                created_at
            FROM users
            WHERE user_id = :id
              AND role = 'passenger'
            LIMIT 1
        ";

        $statement = $this->pdo->prepare($sql);
        $statement->execute(['id' => $id]);

        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Update only editable account-profile fields.
     */
    public function updateProfile(
        int $id,
        string $fullName,
        string $email,
        string $phone,
        ?string $homeStation = null
    ): bool {
        if ($homeStation === null) {
            $statement = $this->pdo->prepare("
                UPDATE users
                SET
                    full_name = :full_name,
                    email = :email,
                    phone_number = :phone
                WHERE user_id = :id
                  AND role = 'passenger'
            ");

            return $statement->execute([
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'id' => $id,
            ]);
        }

        $statement = $this->pdo->prepare("
            UPDATE users
            SET
                full_name = :full_name,
                email = :email,
                phone_number = :phone,
                home_station = :home_station
            WHERE user_id = :id
              AND role = 'passenger'
        ");

        return $statement->execute([
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'home_station' => $homeStation,
            'id' => $id,
        ]);
    }

    /**
     * Return saved account preferences or the prototype defaults.
     */
    public function getPreferences(int $id): array
    {
        $statement = $this->pdo->prepare("
            SELECT email_ticket, sms_alerts, promotions, language
            FROM passenger_preferences
            WHERE user_id = :id
            LIMIT 1
        ");
        $statement->execute(['id' => $id]);

        $preferences = $statement->fetch(PDO::FETCH_ASSOC);

        return $preferences ?: [
            'email_ticket' => 1,
            'sms_alerts' => 0,
            'promotions' => 1,
            'language' => 'English',
        ];
    }

    /**
     * Save notification and language preferences for the signed-in passenger.
     */
    public function updatePreferences(int $id, array $preferences): bool
    {
        $statement = $this->pdo->prepare("
            INSERT INTO passenger_preferences (
                user_id,
                email_ticket,
                sms_alerts,
                promotions,
                language
            ) VALUES (
                :user_id,
                :email_ticket,
                :sms_alerts,
                :promotions,
                :language
            )
            ON DUPLICATE KEY UPDATE
                email_ticket = VALUES(email_ticket),
                sms_alerts = VALUES(sms_alerts),
                promotions = VALUES(promotions),
                language = VALUES(language)
        ");

        return $statement->execute([
            'user_id' => $id,
            'email_ticket' => (int) $preferences['email_ticket'],
            'sms_alerts' => (int) $preferences['sms_alerts'],
            'promotions' => (int) $preferences['promotions'],
            'language' => $preferences['language'],
        ]);
    }

    /**
     * Verify the current password before replacing its stored hash.
     */
    public function changePassword(
        int $id,
        string $currentPassword,
        string $newPassword
    ): bool {
        $statement = $this->pdo->prepare("
            SELECT password
            FROM users
            WHERE user_id = :id
              AND role = 'passenger'
            LIMIT 1
        ");
        $statement->execute(['id' => $id]);

        $storedHash = $statement->fetchColumn();

        if (!$storedHash || !password_verify($currentPassword, $storedHash)) {
            return false;
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $update = $this->pdo->prepare("
            UPDATE users
            SET password = :password
            WHERE user_id = :id
              AND role = 'passenger'
        ");

        return $update->execute([
            'password' => $newHash,
            'id' => $id,
        ]);
    }
}
