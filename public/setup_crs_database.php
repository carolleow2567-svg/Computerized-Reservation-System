<?php
// Setup must only run from the local machine: it connects as root and
// creates default admin/passenger accounts with known passwords.
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Setup can only be run from localhost.');
}
// public/setup_crs_database.php - Self-contained, idempotent CRS setup & 150+ dataset seeder (M6)
$host = "localhost";
$user = "root";
$passwords = ['', '000000', 'root'];

$pdo = null;

// 1. Try connecting via the team's local app/config/database.php if it exists
$dbConfigPath = __DIR__ . '/../app/config/database.php';
if (file_exists($dbConfigPath)) {
    try {
        $loaded = require $dbConfigPath;
        if ($loaded instanceof PDO) {
            $pdo = $loaded;
        }
    } catch (Throwable $e) {
        $pdo = null;
    }
}

// 2. Fallback: auto-detect MySQL connection without requiring DB to exist yet
if (!$pdo) {
    foreach (['localhost', '127.0.0.1'] as $tryHost) {
        foreach ($passwords as $pwd) {
            try {
                $pdo = new PDO(
                    "mysql:host=$tryHost;charset=utf8mb4",
                    $user,
                    $pwd,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                break 2;
            } catch (PDOException $e) {
            }
        }
    }
}

if (!$pdo) {
    die("Cannot connect to MySQL server. Ensure XAMPP MySQL is running and check app/config/database.php.");
}

$warnings = [];

function runSqlFileIfExists(PDO $pdo, string $filePath, array &$warnings): bool
{
    if (!is_file($filePath)) {
        return false;
    }
    $sql = trim((string)file_get_contents($filePath));
    if ($sql === '') {
        return false;
    }
    try {
        $pdo->exec($sql);
        return true;
    } catch (Throwable $e) {
        $warnings[] = basename($filePath) . ': ' . $e->getMessage();
        return false;
    }
}

try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `computerized_reservation_system` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("USE `computerized_reservation_system`");

    // Ensure the administrator login rate-limit table exists on both fresh and existing databases.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin_login_attempts (
            attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ip_hash CHAR(64) NOT NULL,
            email_hash CHAR(64) NOT NULL,
            attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
            window_started_at DATETIME NOT NULL,
            locked_until DATETIME NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (attempt_id),
            UNIQUE KEY uq_admin_login_attempts_ip_email (ip_hash, email_hash),
            KEY idx_admin_login_attempts_locked_until (locked_until)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    // 1. Run core tables only if 'users' table does not exist yet
    $hasUsers = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
    if (!$hasUsers) {
        $dbDir = __DIR__ . '/../database/';
        $ranCore = runSqlFileIfExists($pdo, $dbDir . '01_m7_create_tables.sql', $warnings)
                || runSqlFileIfExists($pdo, $dbDir . '01_core_tables.sql', $warnings);

        // Built-in fallback if SQL files are missing/moved
        if (!$ranCore) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS users (
                    user_id INT AUTO_INCREMENT PRIMARY KEY,
                    full_name VARCHAR(100) NOT NULL,
                    email VARCHAR(100) NOT NULL UNIQUE,
                    password VARCHAR(255) NOT NULL,
                    phone_number VARCHAR(20),
                    role ENUM('passenger', 'admin') NOT NULL DEFAULT 'passenger',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
                CREATE TABLE IF NOT EXISTS trains (
                    train_id INT AUTO_INCREMENT PRIMARY KEY,
                    train_number VARCHAR(20) NOT NULL UNIQUE,
                    train_name VARCHAR(100) NOT NULL,
                    train_type VARCHAR(50) NOT NULL,
                    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                );
                CREATE TABLE IF NOT EXISTS stations (
                    station_id INT AUTO_INCREMENT PRIMARY KEY,
                    station_code VARCHAR(20) NOT NULL UNIQUE,
                    station_name VARCHAR(100) NOT NULL,
                    city VARCHAR(100) NOT NULL,
                    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active'
                );
                CREATE TABLE IF NOT EXISTS schedules (
                    schedule_id INT AUTO_INCREMENT PRIMARY KEY,
                    train_id INT NOT NULL,
                    origin_station_id INT NOT NULL,
                    destination_station_id INT NOT NULL,
                    departure_datetime DATETIME NOT NULL,
                    arrival_datetime DATETIME NOT NULL,
                    base_fare DECIMAL(10,2) NOT NULL,
                    status ENUM('scheduled', 'delayed', 'cancelled', 'completed') NOT NULL DEFAULT 'scheduled',
                    CONSTRAINT fk_schedules_train FOREIGN KEY (train_id) REFERENCES trains(train_id),
                    CONSTRAINT fk_schedules_origin FOREIGN KEY (origin_station_id) REFERENCES stations(station_id),
                    CONSTRAINT fk_schedules_destination FOREIGN KEY (destination_station_id) REFERENCES stations(station_id)
                );
                CREATE TABLE IF NOT EXISTS bookings (
                    booking_id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    schedule_id INT NOT NULL,
                    booking_reference VARCHAR(20) NOT NULL UNIQUE,
                    booking_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    booking_status ENUM('pending', 'confirmed', 'cancelled') NOT NULL DEFAULT 'pending',
                    CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(user_id),
                    CONSTRAINT fk_bookings_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(schedule_id)
                );
            ");
        }
    }

    // 2. IMMEDIATELY Upsert Demo Admin (admin@crs.com / admin123) & Passenger (passenger@crs.com / pass123)
    $checkUserByEmail = $pdo->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
    $insertUser = $pdo->prepare("INSERT INTO users (full_name, email, password, phone_number, role, created_at) VALUES (?, ?, ?, ?, ?, ?)");
    $updateCreds = $pdo->prepare("UPDATE users SET full_name = ?, password = ?, role = ? WHERE user_id = ?");

    $adminHash = password_hash('admin123', PASSWORD_DEFAULT);
    $checkUserByEmail->execute(['admin@crs.com']);
    $existingAdmin = $checkUserByEmail->fetch(PDO::FETCH_ASSOC);
    if ($existingAdmin) {
        $updateCreds->execute(['System Administrator', $adminHash, 'admin', $existingAdmin['user_id']]);
    } else {
        $insertUser->execute([
            'System Administrator',
            'admin@crs.com',
            $adminHash,
            '012-3456789',
            'admin',
            date('Y-m-d H:i:s', strtotime('-30 days'))
        ]);
    }

    $passHash = password_hash('pass123', PASSWORD_DEFAULT);
    $checkUserByEmail->execute(['passenger@crs.com']);
    $existingPass = $checkUserByEmail->fetch(PDO::FETCH_ASSOC);
    if ($existingPass) {
        $updateCreds->execute(['John Passenger', $passHash, 'passenger', $existingPass['user_id']]);
    } else {
        $insertUser->execute([
            'John Passenger',
            'passenger@crs.com',
            $passHash,
            '017-9876543',
            'passenger',
            date('Y-m-d H:i:s', strtotime('-28 days'))
        ]);
    }

    // 3. Seed stations/trains/schedules if stations table is empty
    $stationCount = (int)$pdo->query("SELECT COUNT(*) FROM stations")->fetchColumn();
    if ($stationCount === 0) {
        $dbDir = __DIR__ . '/../database/';
        $ranSeed = runSqlFileIfExists($pdo, $dbDir . '02_m7_insert_data.sql', $warnings)
                || runSqlFileIfExists($pdo, $dbDir . '02_sample_data.sql', $warnings);

        if (!$ranSeed) {
            $pdo->exec("
                INSERT IGNORE INTO stations (station_code, station_name, city, status) VALUES
                ('KL', 'Kuala Lumpur Sentral', 'Kuala Lumpur', 'active'),
                ('JB', 'Johor Bahru Sentral', 'Johor Bahru', 'active'),
                ('IP', 'Ipoh Railway Station', 'Ipoh', 'active'),
                ('PG', 'Padang Besar Station', 'Padang Besar', 'active'),
                ('SP', 'Sungai Petani Station', 'Sungai Petani', 'active'),
                ('BP', 'Batu Pahat Station', 'Batu Pahat', 'active');
                INSERT IGNORE INTO trains (train_number, train_name, train_type, status) VALUES
                ('TR1001', 'Southern Express', 'ETS', 'active'),
                ('TR1002', 'Northern Star', 'ETS', 'active'),
                ('TR1003', 'Coastal Runner', 'Intercity', 'active'),
                ('TR1004', 'Metro Link', 'Intercity', 'active'),
                ('TR1005', 'Highland Express', 'ETS', 'active');
            ");
        }
    }

    // Ensure at least one schedule exists if schedules table is empty
    $scheduleCount = (int)$pdo->query("SELECT COUNT(*) FROM schedules")->fetchColumn();
    if ($scheduleCount === 0) {
        $trainIds = $pdo->query("SELECT train_id FROM trains ORDER BY train_id ASC LIMIT 5")->fetchAll(PDO::FETCH_COLUMN);
        $stationIds = $pdo->query("SELECT station_id FROM stations ORDER BY station_id ASC LIMIT 6")->fetchAll(PDO::FETCH_COLUMN);
        if (count($trainIds) >= 2 && count($stationIds) >= 2) {
            $insSch = $pdo->prepare("INSERT INTO schedules (train_id, origin_station_id, destination_station_id, departure_datetime, arrival_datetime, base_fare, status) VALUES (?, ?, ?, ?, ?, ?, 'scheduled')");
            foreach ($trainIds as $idx => $tid) {
                $o = $stationIds[$idx % count($stationIds)];
                $d = $stationIds[($idx + 1) % count($stationIds)];
                $dep = date('Y-m-d H:i:s', strtotime('+' . ($idx + 1) . ' days 08:00:00'));
                $arr = date('Y-m-d H:i:s', strtotime('+' . ($idx + 1) . ' days 11:30:00'));
                $insSch->execute([$tid, $o, $d, $dep, $arr, 35 + ($idx * 10)]);
            }
        }
    }

    // 4. Run M2/M8 seat tables & demo data safely
    foreach (['03_m2_seat_tables.sql', '04_m2_demo_data.sql', '05_m2_seats_for_existing_trains.sql', '08_m7_quality_schedule_demo_data.sql', '03_m4_extra.sql', '07_m1_users_ic.sql', '06_m1_demo_accounts.sql', 'enquiries.sql'] as $sqlFile) {
        runSqlFileIfExists($pdo, __DIR__ . '/../database/' . $sqlFile, $warnings);
    }

    // 5. Large Dataset Generator (~120 Passengers)
    $firstNames = [
        'Aiman', 'Nurul', 'Farah', 'Hafiz', 'Siti', 'Daniel', 'Wei Ming', 'Priya', 'Arjun', 'Mei Ling',
        'Zulhilmi', 'Aisyah', 'Kavin', 'Jia Hui', 'Irfan', 'Nadia', 'Rohan', 'Xin Yi', 'Hakim', 'Balqis',
        'Adam', 'Sofea', 'Marcus', 'Hannah', 'Syafiq', 'Anis', 'Harith', 'Yuki', 'Dinesh', 'Alyssa'
    ];
    $lastNames = [
        'Rahman', 'Hidayah', 'Tan', 'Lee', 'Kumar', 'Ismail', 'Lim', 'Nair', 'Hassan', 'Chong',
        'Aziz', 'Wong', 'Subramaniam', 'Zainal', 'Ng', 'Sulaiman', 'Goh', 'Rashid', 'Kaur', 'Abdullah'
    ];

    $existingPassCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'passenger'")->fetchColumn();
    if ($existingPassCount < 115) {
        $targetPassengers = 120;
        for ($i = 1; $i <= $targetPassengers; $i++) {
            $email = sprintf('passenger%03d@crs.com', $i);
            $checkUserByEmail->execute([$email]);
            if ($checkUserByEmail->fetch()) {
                continue;
            }
            $fn = $firstNames[($i * 7) % count($firstNames)];
            $ln = $lastNames[($i * 11) % count($lastNames)];
            $fullName = $fn . ' ' . $ln;
            $phone = sprintf('01%d-%07d', ($i % 9) + 1, 1000000 + ($i * 7919) % 8999999);
            $hoursAgo = ($targetPassengers - $i) * 4 + ($i % 5);
            $createdAt = date('Y-m-d H:i:s', time() - ($hoursAgo * 3600));
            $insertUser->execute([$fullName, $email, $passHash, $phone, 'passenger', $createdAt]);
        }
    }

    // 6. Large Dataset Generator (~150 Bookings across the last 14 days)
    $passengerIds = $pdo->query("SELECT user_id FROM users WHERE role = 'passenger'")->fetchAll(PDO::FETCH_COLUMN);
    $schedules = $pdo->query("SELECT schedule_id, train_id, base_fare FROM schedules")->fetchAll(PDO::FETCH_ASSOC);

    $existingBookingCount = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    if ($existingBookingCount < 140 && !empty($passengerIds) && !empty($schedules)) {
        $checkRef = $pdo->prepare("SELECT booking_id FROM bookings WHERE booking_reference = ?");
        $insertBooking = $pdo->prepare("
            INSERT INTO bookings (user_id, schedule_id, booking_reference, booking_date, total_amount, booking_status)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $statuses = [
            'confirmed', 'confirmed', 'confirmed', 'confirmed', 'confirmed', 'confirmed',
            'cancelled', 'cancelled',
            'pending'
        ];

        $totalToSeed = 150;
        for ($b = 1; $b <= $totalToSeed; $b++) {
            $ref = sprintf('CRS-%04d', 2000 + $b);
            $checkRef->execute([$ref]);
            if ($checkRef->fetch()) {
                continue;
            }

            $uid = $passengerIds[($b * 13) % count($passengerIds)];
            $sch = $schedules[($b * 5) % count($schedules)];
            $status = $statuses[$b % count($statuses)];

            $dayOffset = (int)floor(($totalToSeed - $b) / 11);
            $hourOffset = ($b * 3) % 24;
            $minOffset = ($b * 17) % 60;
            $bookingDate = date('Y-m-d H:i:s', strtotime("-{$dayOffset} days -{$hourOffset} hours -{$minOffset} minutes"));

            $seatMultiplier = (($b % 3) + 1);
            $classFactor = ($b % 4 === 0) ? 1.40 : (($b % 3 === 0) ? 0.70 : 1.00);
            $amount = round(((float)$sch['base_fare']) * $seatMultiplier * $classFactor, 2);
            if ($amount < 25) {
                $amount = 45.00;
            }

            $insertBooking->execute([$uid, $sch['schedule_id'], $ref, $bookingDate, $amount, $status]);
        }
    }

    // 7. Seed realistic confirmed seat_allocations if seat tables exist
    $hasSeats = $pdo->query("SHOW TABLES LIKE 'seats'")->fetch();
    $hasAlloc = $pdo->query("SHOW TABLES LIKE 'seat_allocations'")->fetch();
    if ($hasSeats && $hasAlloc) {
        try {
            $allocCount = (int)$pdo->query("SELECT COUNT(*) FROM seat_allocations")->fetchColumn();
            if ($allocCount < 90 && !empty($passengerIds)) {
                $allSeats = $pdo->query("
                    SELECT se.seat_id, co.train_id
                    FROM seats se
                    JOIN coaches co ON co.coach_id = se.coach_id
                    WHERE se.status = 'available'
                    ORDER BY se.seat_id ASC
                ")->fetchAll(PDO::FETCH_ASSOC);

                $confirmedBookings = $pdo->query("SELECT booking_id, user_id, schedule_id FROM bookings WHERE booking_status = 'confirmed' LIMIT 120")->fetchAll(PDO::FETCH_ASSOC);
                $insertAlloc = $pdo->prepare("
                    INSERT INTO seat_allocations (schedule_id, seat_id, user_id, booking_id, from_seq, to_seq, allocation_status)
                    VALUES (?, ?, ?, ?, 1, 2, 'confirmed')
                ");
                $chkAlloc = $pdo->prepare("SELECT allocation_id FROM seat_allocations WHERE schedule_id = ? AND seat_id = ? LIMIT 1");

                $seatIdx = 0;
                $totalSeatsAvail = count($allSeats);
                if ($totalSeatsAvail > 0) {
                    $limit = min(count($confirmedBookings), (int)floor($totalSeatsAvail * 0.45));
                    for ($k = 0; $k < $limit; $k++) {
                        $bk = $confirmedBookings[$k];
                        $seat = $allSeats[$seatIdx % $totalSeatsAvail];
                        $seatIdx += 2;

                        $chkAlloc->execute([$bk['schedule_id'], $seat['seat_id']]);
                        if (!$chkAlloc->fetch()) {
                            $insertAlloc->execute([$bk['schedule_id'], $seat['seat_id'], $bk['user_id'], $bk['booking_id']]);
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            $warnings[] = 'Seat allocation seed: ' . $e->getMessage();
        }
    }

    // Verify demo credentials directly against DB
    $verifyAdminStmt = $pdo->prepare("SELECT password, role FROM users WHERE email = 'admin@crs.com' LIMIT 1");
    $verifyAdminStmt->execute();
    $adminCheckRow = $verifyAdminStmt->fetch(PDO::FETCH_ASSOC);
    $adminVerified = $adminCheckRow && $adminCheckRow['role'] === 'admin' && password_verify('admin123', $adminCheckRow['password']);

    $verifyPassStmt = $pdo->prepare("SELECT password, role FROM users WHERE email = 'passenger@crs.com' LIMIT 1");
    $verifyPassStmt->execute();
    $passCheckRow = $verifyPassStmt->fetch(PDO::FETCH_ASSOC);
    $passVerified = $passCheckRow && $passCheckRow['role'] === 'passenger' && password_verify('pass123', $passCheckRow['password']);

    $stats = [
        'passengers'  => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'passenger'")->fetchColumn(),
        'trains'      => (int)$pdo->query("SELECT COUNT(*) FROM trains")->fetchColumn(),
        'schedules'   => (int)$pdo->query("SELECT COUNT(*) FROM schedules")->fetchColumn(),
        'seats'       => $hasSeats ? (int)$pdo->query("SELECT COUNT(*) FROM seats")->fetchColumn() : 0,
        'bookings'    => (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(),
        'allocations' => $hasAlloc ? (int)$pdo->query("SELECT COUNT(*) FROM seat_allocations WHERE allocation_status = 'confirmed'")->fetchColumn() : 0,
    ];

    echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>CRS Database Setup</title>";
    echo "<link href='https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=IBM+Plex+Mono:wght@500&family=Space+Grotesk:wght@600;700&display=swap' rel='stylesheet'>";
    echo "<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#ededed;font-family:'DM Sans',sans-serif;color:#111827;padding:20px;}";
    echo ".box{max-width:560px;width:100%;background:#fff;border:1px solid #d4d4d8;border-radius:16px;padding:30px;box-shadow:0 20px 40px -20px rgba(0,0,0,.15);}";
    echo "h1{font-family:'Space Grotesk',sans-serif;font-size:22px;margin:0 0 6px;} p{color:#4b5563;font-size:13.5px;margin:0 0 18px;}";
    echo ".grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:18px;}";
    echo ".stat{background:#f4f4f5;border:1px solid #e4e4e7;border-radius:10px;padding:12px;}";
    echo ".stat span{display:block;font-size:11px;color:#71717a;font-weight:600;text-transform:uppercase;}";
    echo ".stat strong{font-family:'Space Grotesk',sans-serif;font-size:20px;color:#059669;}";
    echo ".creds{background:#f4f4f5;border:1px solid #d4d4d8;border-radius:10px;padding:12px 14px;font-family:'IBM Plex Mono',monospace;font-size:12px;margin-bottom:16px;line-height:1.7;}";
    echo ".ok{color:#047857;font-weight:700;} .warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:8px;padding:10px 12px;font-size:12px;margin-bottom:16px;}";
    echo ".btn{display:inline-block;padding:11px 18px;border-radius:9px;background:#111827;color:#fff;text-decoration:none;font-weight:600;font-size:13.5px;} .btn:hover{background:#059669;}</style></head><body>";
    echo "<div class='box'><h1>CRS Database &amp; Dataset Ready</h1><p>Initialized core tables and seeded 100+ passengers, bookings, and seat allocations.</p>";
    echo "<div class='grid'>";
    echo "<div class='stat'><span>Passengers</span><strong>{$stats['passengers']}</strong></div>";
    echo "<div class='stat'><span>Bookings</span><strong>{$stats['bookings']}</strong></div>";
    echo "<div class='stat'><span>Trains</span><strong>{$stats['trains']}</strong></div>";
    echo "<div class='stat'><span>Schedules</span><strong>{$stats['schedules']}</strong></div>";
    echo "<div class='stat'><span>Total Seats</span><strong>{$stats['seats']}</strong></div>";
    echo "<div class='stat'><span>Allocated</span><strong>{$stats['allocations']}</strong></div>";
    echo "</div>";
    echo "<div class='creds'>Admin Login: <strong>admin@crs.com</strong> &nbsp;|&nbsp; Pass: <strong>admin123</strong> <span class='ok'>[" . ($adminVerified ? 'VERIFIED' : 'CHECK') . "]</span><br>";
    echo "Passenger: <strong>passenger@crs.com</strong> &nbsp;|&nbsp; Pass: <strong>pass123</strong> <span class='ok'>[" . ($passVerified ? 'VERIFIED' : 'CHECK') . "]</span></div>";
    if (!empty($warnings)) {
        echo "<div class='warn'><strong>Notes:</strong><br>" . htmlspecialchars(implode("\n", $warnings), ENT_QUOTES, 'UTF-8') . "</div>";
    }
    echo "<a href='admin-login.php' class='btn'>Open Admin Portal &rarr;</a>";
    echo "</div></body></html>";

} catch (Exception $e) {
    die("<h3 style='color:#dc2626;font-family:sans-serif;'>Setup Failed:</h3><pre>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</pre>");
}
