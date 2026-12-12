<?php
/**
 * CRS database setup.
 *
 * Run from PHP CLI only. This script creates the database and applies the
 * schema/demo SQL files. It deliberately does not guess MySQL passwords,
 * reset existing account credentials, or expose a web-accessible installer.
 *
 * Required environment variables:
 *   CRS_DB_USER
 *   CRS_DB_PASSWORD (may be an empty string for a local XAMPP root account)
 * Optional:
 *   CRS_DB_HOST (default: 127.0.0.1)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this setup script from PHP CLI, not through a browser.\n");
}

$host = getenv('CRS_DB_HOST');
$host = ($host === false || $host === '') ? '127.0.0.1' : $host;
$username = getenv('CRS_DB_USER');
$password = getenv('CRS_DB_PASSWORD');
$dbName = 'computerized_reservation_system';

if ($username === false || trim($username) === '' || $password === false) {
    fwrite(STDERR, "Missing database credentials. Set CRS_DB_USER and CRS_DB_PASSWORD first.\n");
    exit(1);
}

if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "Invalid database name. Use letters, numbers, and underscores only.\n");
    exit(1);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => true
        ]
    );

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("USE `{$dbName}`");

    $databaseDir = __DIR__ . '/../database/';

    $tableExists = static function (PDO $pdo, string $table): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $stmt->execute(['table' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    };

    $runSqlFile = static function (PDO $pdo, string $path): void {
        if (!is_file($path)) {
            throw new RuntimeException('Required SQL file is missing: ' . basename($path));
        }

        $sql = trim((string) file_get_contents($path));
        if ($sql === '') {
            throw new RuntimeException('SQL file is empty: ' . basename($path));
        }

        $pdo->exec($sql);
        echo 'Applied: ' . basename($path) . PHP_EOL;
    };

    $createdCoreSchema = false;
    if (!$tableExists($pdo, 'users')) {
        $runSqlFile($pdo, $databaseDir . '01_m7_create_tables.sql');
        $createdCoreSchema = true;
    }

    $requiredTables = [
        'users', 'stations', 'classes', 'trains', 'train_classes',
        'schedules', 'bookings', 'booking_passengers', 'booking_seats'
    ];
    foreach ($requiredTables as $table) {
        if (!$tableExists($pdo, $table)) {
            throw new RuntimeException(
                "The database has an incomplete core schema (missing {$table}). " .
                'Back up the database and repair/import the core schema before rerunning setup.'
            );
        }
    }

    // Seed the M7 sample records only when this script has just created the core schema.
    // Never replay explicit-ID sample inserts over an existing database.
    if ($createdCoreSchema) {
        $runSqlFile($pdo, $databaseDir . '02_m7_insert_data.sql');
    }

    foreach ([
        '03_m2_seat_tables.sql',
        '04_m2_demo_data.sql',
        '05_m2_seats_for_existing_trains.sql',
        '03_m4_extra.sql',
        '06_m1_demo_accounts.sql',
        'enquiries.sql',
        '07_m5_passenger_profile.sql',
        '08_m6_admin_login_attempts.sql'
    ] as $sqlFile) {
        $runSqlFile($pdo, $databaseDir . $sqlFile);
    }

    // Optional M6 dashboard dataset. Opt in explicitly; normal setup never creates
    // hundreds of synthetic records. The inserts are keyed and safe to repeat.
    if (getenv('CRS_SEED_LARGE_DEMO') === '1') {
        $firstNames = [
            'Aiman', 'Nurul', 'Farah', 'Hafiz', 'Siti', 'Daniel', 'Wei Ming', 'Priya', 'Arjun', 'Mei Ling',
            'Zulhilmi', 'Aisyah', 'Kavin', 'Jia Hui', 'Irfan', 'Nadia', 'Rohan', 'Xin Yi', 'Hakim', 'Balqis',
            'Adam', 'Sofea', 'Marcus', 'Hannah', 'Syafiq', 'Anis', 'Harith', 'Yuki', 'Dinesh', 'Alyssa'
        ];
        $lastNames = [
            'Rahman', 'Hidayah', 'Tan', 'Lee', 'Kumar', 'Ismail', 'Lim', 'Nair', 'Hassan', 'Chong',
            'Aziz', 'Wong', 'Subramaniam', 'Zainal', 'Ng', 'Sulaiman', 'Goh', 'Rashid', 'Kaur', 'Abdullah'
        ];

        $findUser = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
        $addUser = $pdo->prepare(
            "INSERT INTO users (full_name, email, password, phone_number, role, created_at)
             VALUES (:name, :email, :password, :phone, 'passenger', :created_at)"
        );
        $demoHash = password_hash('pass123', PASSWORD_DEFAULT);

        for ($i = 1; $i <= 120; $i++) {
            $email = sprintf('passenger%03d@crs.com', $i);
            $findUser->execute(['email' => $email]);
            if ($findUser->fetchColumn()) {
                continue;
            }

            $name = $firstNames[($i * 7) % count($firstNames)] . ' ' .
                    $lastNames[($i * 11) % count($lastNames)];
            $phone = sprintf('01%d-%07d', ($i % 9) + 1, 1000000 + ($i * 7919) % 8999999);
            $hoursAgo = (120 - $i) * 4 + ($i % 5);

            $addUser->execute([
                'name' => $name,
                'email' => $email,
                'password' => $demoHash,
                'phone' => $phone,
                'created_at' => date('Y-m-d H:i:s', time() - ($hoursAgo * 3600))
            ]);
        }

        $passengerIds = $pdo->query(
            "SELECT user_id FROM users WHERE role = 'passenger' ORDER BY user_id"
        )->fetchAll(PDO::FETCH_COLUMN);
        $schedules = $pdo->query(
            'SELECT schedule_id, train_id, base_fare FROM schedules ORDER BY schedule_id'
        )->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($passengerIds) && !empty($schedules)) {
            $findBooking = $pdo->prepare(
                'SELECT booking_id FROM bookings WHERE booking_reference = :reference LIMIT 1'
            );
            $addBooking = $pdo->prepare(
                'INSERT INTO bookings
                    (user_id, schedule_id, booking_reference, booking_date, total_amount, booking_status)
                 VALUES (:user_id, :schedule_id, :reference, :booking_date, :amount, :status)'
            );
            $statuses = [
                'confirmed', 'confirmed', 'confirmed', 'confirmed', 'confirmed',
                'confirmed', 'cancelled', 'cancelled', 'pending'
            ];

            for ($b = 1; $b <= 150; $b++) {
                $reference = sprintf('CRS-%04d', 2000 + $b);
                $findBooking->execute(['reference' => $reference]);
                if ($findBooking->fetchColumn()) {
                    continue;
                }

                $passengerId = $passengerIds[($b * 13) % count($passengerIds)];
                $schedule = $schedules[($b * 5) % count($schedules)];
                $dayOffset = (int) floor((150 - $b) / 11);
                $hourOffset = ($b * 3) % 24;
                $minuteOffset = ($b * 17) % 60;
                $bookingDate = date(
                    'Y-m-d H:i:s',
                    strtotime("-{$dayOffset} days -{$hourOffset} hours -{$minuteOffset} minutes")
                );
                $seatMultiplier = (($b % 3) + 1);
                $classFactor = ($b % 4 === 0) ? 1.40 : (($b % 3 === 0) ? 0.70 : 1.00);
                $amount = round(((float) $schedule['base_fare']) * $seatMultiplier * $classFactor, 2);
                if ($amount < 25) {
                    $amount = 45.00;
                }

                $addBooking->execute([
                    'user_id' => $passengerId,
                    'schedule_id' => $schedule['schedule_id'],
                    'reference' => $reference,
                    'booking_date' => $bookingDate,
                    'amount' => $amount,
                    'status' => $statuses[$b % count($statuses)]
                ]);
            }

            // Allocate seats only from coaches belonging to the booking's train.
            if ($tableExists($pdo, 'seats') && $tableExists($pdo, 'seat_allocations')) {
                $confirmedBookings = $pdo->query(
                    "SELECT b.booking_id, b.user_id, b.schedule_id, s.train_id
                     FROM bookings b
                     INNER JOIN schedules s ON s.schedule_id = b.schedule_id
                     WHERE b.booking_status = 'confirmed'
                     ORDER BY b.booking_id"
                )->fetchAll(PDO::FETCH_ASSOC);

                $findSeat = $pdo->prepare(
                    "SELECT se.seat_id
                     FROM seats se
                     INNER JOIN coaches co ON co.coach_id = se.coach_id
                     WHERE co.train_id = :train_id
                       AND se.status = 'available'
                       AND NOT EXISTS (
                           SELECT 1 FROM seat_allocations sa
                           WHERE sa.schedule_id = :schedule_id
                             AND sa.seat_id = se.seat_id
                             AND sa.allocation_status IN ('held', 'confirmed')
                       )
                       AND NOT EXISTS (
                           SELECT 1 FROM seat_allocations existing
                           WHERE existing.booking_id = :booking_id
                             AND existing.allocation_status IN ('held', 'confirmed')
                       )
                     ORDER BY se.seat_id
                     LIMIT 1"
                );
                $addAllocation = $pdo->prepare(
                    "INSERT INTO seat_allocations
                        (schedule_id, seat_id, user_id, booking_id, from_seq, to_seq, allocation_status)
                     VALUES (:schedule_id, :seat_id, :user_id, :booking_id, 1, 2, 'confirmed')"
                );

                foreach ($confirmedBookings as $booking) {
                    $findSeat->execute([
                        'train_id' => $booking['train_id'],
                        'schedule_id' => $booking['schedule_id'],
                        'booking_id' => $booking['booking_id']
                    ]);
                    $seatId = $findSeat->fetchColumn();
                    if ($seatId) {
                        $addAllocation->execute([
                            'schedule_id' => $booking['schedule_id'],
                            'seat_id' => $seatId,
                            'user_id' => $booking['user_id'],
                            'booking_id' => $booking['booking_id']
                        ]);
                    }
                }
            }
        }
        echo "Optional large demo dataset seeded (or already present)." . PHP_EOL;
    }

    $counts = [];
    foreach (['users', 'trains', 'schedules', 'bookings', 'cancellation_requests', 'enquiries', 'passenger_preferences', 'admin_login_attempts'] as $table) {
        $counts[$table] = $tableExists($pdo, $table)
            ? (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn()
            : 0;
    }

    echo PHP_EOL . "CRS database setup completed successfully." . PHP_EOL;
    foreach ($counts as $table => $count) {
        echo str_pad($table, 24) . $count . PHP_EOL;
    }
    echo PHP_EOL . "Existing account passwords were not changed." . PHP_EOL;

} catch (Throwable $e) {
    fwrite(STDERR, 'Setup failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
