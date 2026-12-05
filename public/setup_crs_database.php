<?php
// public/setup_crs_database.php - One-click setup & large realistic dataset seeder (M6)
$host = "localhost";
$user = "root";
$passwords = ['', '000000', 'root'];

$pdo = null;
foreach ($passwords as $pwd) {
    try {
        $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pwd, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        break;
    } catch (PDOException $e) {}
}

if (!$pdo) {
    die("Cannot connect to MySQL server. Ensure XAMPP MySQL is running.");
}

try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `computerized_reservation_system` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `computerized_reservation_system`");

    // 1. Run core tables only if not yet created
    $hasUsers = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
    if (!$hasUsers) {
        $coreSql = file_get_contents(__DIR__ . '/../database/01_core_tables.sql');
        $pdo->exec($coreSql);
    }

    // 2. Run initial sample stations/trains/schedules if empty
    $stationCount = (int)$pdo->query("SELECT COUNT(*) FROM stations")->fetchColumn();
    if ($stationCount === 0 && file_exists(__DIR__ . '/../database/02_sample_data.sql')) {
        $pdo->exec(file_get_contents(__DIR__ . '/../database/02_sample_data.sql'));
    }

    // 3. Run M2/M8 seat tables & demo data (idempotent)
    foreach (['03_m2_seat_tables.sql', '04_m2_demo_data.sql', '05_m2_seats_for_existing_trains.sql'] as $sqlFile) {
        $path = __DIR__ . '/../database/' . $sqlFile;
        if (file_exists($path)) {
            $pdo->exec(file_get_contents($path));
        }
    }

    // 4. Ensure default Admin (admin@crs.com / admin123) and Passenger (passenger@crs.com / pass123)
    $checkUser = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $insertUser = $pdo->prepare("INSERT INTO users (full_name, email, password, phone_number, role, created_at) VALUES (?, ?, ?, ?, ?, ?)");

    $checkUser->execute(['admin@crs.com']);
    if (!$checkUser->fetch()) {
        $insertUser->execute([
            'System Administrator',
            'admin@crs.com',
            password_hash('admin123', PASSWORD_DEFAULT),
            '012-3456789',
            'admin',
            date('Y-m-d H:i:s', strtotime('-30 days'))
        ]);
    }

    $checkUser->execute(['passenger@crs.com']);
    if (!$checkUser->fetch()) {
        $insertUser->execute([
            'John Passenger',
            'passenger@crs.com',
            password_hash('pass123', PASSWORD_DEFAULT),
            '017-9876543',
            'passenger',
            date('Y-m-d H:i:s', strtotime('-28 days'))
        ]);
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
    $passHashDefault = password_hash('pass123', PASSWORD_DEFAULT);

    if ($existingPassCount < 115) {
        $targetPassengers = 120;
        for ($i = 1; $i <= $targetPassengers; $i++) {
            $email = sprintf('passenger%03d@crs.com', $i);
            $checkUser->execute([$email]);
            if ($checkUser->fetch()) {
                continue;
            }
            $fn = $firstNames[($i * 7) % count($firstNames)];
            $ln = $lastNames[($i * 11) % count($lastNames)];
            $fullName = $fn . ' ' . $ln;
            $phone = sprintf('01%d-%07d', ($i % 9) + 1, 1000000 + ($i * 7919) % 8999999);
            $hoursAgo = ($targetPassengers - $i) * 4 + ($i % 5);
            $createdAt = date('Y-m-d H:i:s', time() - ($hoursAgo * 3600));
            $insertUser->execute([$fullName, $email, $passHashDefault, $phone, 'passenger', $createdAt]);
        }
    }

    // 6. Large Dataset Generator (~150 Bookings across the last 14 days)
    $passengerIds = $pdo->query("SELECT user_id FROM users WHERE role = 'passenger'")->fetchAll(PDO::FETCH_COLUMN);
    $schedules = $pdo->query("SELECT schedule_id, train_id, base_fare FROM schedules")->fetchAll();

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

            // Spread bookings naturally across the last 14 days
            $dayOffset = (int)floor(($totalToSeed - $b) / 11); // ~11 bookings per day
            $hourOffset = ($b * 3) % 24;
            $minOffset = ($b * 17) % 60;
            $bookingDate = date('Y-m-d H:i:s', strtotime("-{$dayOffset} days -{$hourOffset} hours -{$minOffset} minutes"));

            // Realistic ticket multiplier (1 to 3 seats + class multiplier)
            $seatMultiplier = (($b % 3) + 1);
            $classFactor = ($b % 4 === 0) ? 1.40 : (($b % 3 === 0) ? 0.70 : 1.00);
            $amount = round(((float)$sch['base_fare']) * $seatMultiplier * $classFactor, 2);
            if ($amount < 25) {
                $amount = 45.00;
            }

            $insertBooking->execute([$uid, $sch['schedule_id'], $ref, $bookingDate, $amount, $status]);
        }
    }

    // 7. Seed realistic confirmed seat_allocations so Seat Occupancy diagrams look rich
    $allocCount = (int)$pdo->query("SELECT COUNT(*) FROM seat_allocations")->fetchColumn();
    if ($allocCount < 90 && !empty($passengerIds)) {
        $allSeats = $pdo->query("
            SELECT se.seat_id, co.train_id
            FROM seats se
            JOIN coaches co ON co.coach_id = se.coach_id
            WHERE se.status = 'available'
            ORDER BY se.seat_id ASC
        ")->fetchAll();

        $schedByTrain = [];
        foreach ($schedules as $s) {
            $schedByTrain[$s['train_id']][] = $s['schedule_id'];
        }

        $confirmedBookings = $pdo->query("SELECT booking_id, user_id, schedule_id FROM bookings WHERE booking_status = 'confirmed' LIMIT 120")->fetchAll();
        $insertAlloc = $pdo->prepare("
            INSERT INTO seat_allocations (schedule_id, seat_id, user_id, booking_id, from_seq, to_seq, allocation_status)
            VALUES (?, ?, ?, ?, 1, 2, 'confirmed')
        ");

        $seatIdx = 0;
        $totalSeatsAvail = count($allSeats);
        if ($totalSeatsAvail > 0) {
            $limit = min(count($confirmedBookings), (int)floor($totalSeatsAvail * 0.45));
            for ($k = 0; $k < $limit; $k++) {
                $bk = $confirmedBookings[$k];
                $seat = $allSeats[$seatIdx % $totalSeatsAvail];
                $seatIdx += 2; // Spread across coaches/trains

                // Check if already allocated on that schedule
                $chk = $pdo->prepare("SELECT allocation_id FROM seat_allocations WHERE schedule_id = ? AND seat_id = ? LIMIT 1");
                $chk->execute([$bk['schedule_id'], $seat['seat_id']]);
                if (!$chk->fetch()) {
                    $insertAlloc->execute([$bk['schedule_id'], $seat['seat_id'], $bk['user_id'], $bk['booking_id']]);
                }
            }
        }
    }

    // Fetch live totals for summary display
    $stats = [
        'passengers'  => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'passenger'")->fetchColumn(),
        'trains'      => (int)$pdo->query("SELECT COUNT(*) FROM trains")->fetchColumn(),
        'schedules'   => (int)$pdo->query("SELECT COUNT(*) FROM schedules")->fetchColumn(),
        'seats'       => (int)$pdo->query("SELECT COUNT(*) FROM seats")->fetchColumn(),
        'bookings'    => (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(),
        'allocations' => (int)$pdo->query("SELECT COUNT(*) FROM seat_allocations WHERE allocation_status = 'confirmed'")->fetchColumn(),
    ];

    echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>CRS Database Setup</title>";
    echo "<link href='https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=IBM+Plex+Mono:wght@500&family=Space+Grotesk:wght@600;700&display=swap' rel='stylesheet'>";
    echo "<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#ededed;font-family:'DM Sans',sans-serif;color:#111827;padding:20px;}";
    echo ".box{max-width:540px;width:100%;background:#fff;border:1px solid #d4d4d8;border-radius:16px;padding:30px;box-shadow:0 20px 40px -20px rgba(0,0,0,.15);}";
    echo "h1{font-family:'Space Grotesk',sans-serif;font-size:22px;margin:0 0 6px;} p{color:#4b5563;font-size:13.5px;margin:0 0 18px;}";
    echo ".grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:18px;}";
    echo ".stat{background:#f4f4f5;border:1px solid #e4e4e7;border-radius:10px;padding:12px;}";
    echo ".stat span{display:block;font-size:11px;color:#71717a;font-weight:600;text-transform:uppercase;}";
    echo ".stat strong{font-family:'Space Grotesk',sans-serif;font-size:20px;color:#059669;}";
    echo ".creds{background:#f4f4f5;border:1px solid #d4d4d8;border-radius:10px;padding:12px 14px;font-family:'IBM Plex Mono',monospace;font-size:12px;margin-bottom:18px;}";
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
    echo "<div class='creds'>Admin Login: <strong>admin@crs.com</strong> &nbsp;|&nbsp; Pass: <strong>admin123</strong><br>Passenger: <strong>passenger@crs.com</strong> &nbsp;|&nbsp; Pass: <strong>pass123</strong></div>";
    echo "<a href='admin-login.php' class='btn'>Open Admin Portal &rarr;</a>";
    echo "</div></body></html>";

} catch (Exception $e) {
    die("<h3 style='color:#dc2626;font-family:sans-serif;'>Setup Failed:</h3><pre>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</pre>");
}
