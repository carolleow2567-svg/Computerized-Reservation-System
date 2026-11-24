<?php
// public/setup_crs_database.php - One-click setup for CRS database with demo data for M6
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

    // Execute core tables
    $coreSql = file_get_contents(__DIR__ . '/../database/01_core_tables.sql');
    $pdo->exec($coreSql);

    // Execute sample data
    $sampleSql = file_get_contents(__DIR__ . '/../database/02_sample_data.sql');
    $pdo->exec($sampleSql);

    // Execute seats tables if exists
    $seatSqlFile = __DIR__ . '/../database/03_m2_seat_tables.sql';
    if (file_exists($seatSqlFile)) {
        $seatSql = file_get_contents($seatSqlFile);
        $pdo->exec($seatSql);
    }

    // Seed default admin: admin / admin123
    $adminEmail = 'admin@crs.com';
    $checkAdmin = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $checkAdmin->execute([$adminEmail]);
    if (!$checkAdmin->fetch()) {
        $adminHash = password_hash('admin123', PASSWORD_DEFAULT);
        $insertAdmin = $pdo->prepare("INSERT INTO users (full_name, email, password, phone_number, role) VALUES ('System Administrator', ?, ?, '012-3456789', 'admin')");
        $insertAdmin->execute([$adminEmail, $adminHash]);
    }

    // Seed default passenger: passenger@crs.com / pass123
    $passEmail = 'passenger@crs.com';
    $checkPass = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $checkPass->execute([$passEmail]);
    if (!$checkPass->fetch()) {
        $passHash = password_hash('pass123', PASSWORD_DEFAULT);
        $insertPass = $pdo->prepare("INSERT INTO users (full_name, email, password, phone_number, role) VALUES ('John Passenger', ?, ?, '017-9876543', 'passenger')");
        $insertPass->execute([$passEmail, $passHash]);
    }

    // Seed extra bookings for rich dashboard demo charts
    $bookingCount = $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    if ($bookingCount < 4) {
        $pdo->exec("INSERT INTO bookings (user_id, schedule_id, booking_reference, booking_date, total_amount, booking_status) VALUES
            (1, 1, 'CRS-BK-1001', NOW() - INTERVAL 1 HOUR, 70.00, 'confirmed'),
            (1, 2, 'CRS-BK-1002', NOW() - INTERVAL 3 HOUR, 90.00, 'confirmed'),
            (1, 3, 'CRS-BK-1003', NOW() - INTERVAL 6 HOUR, 50.00, 'cancelled'),
            (1, 4, 'CRS-BK-1004', NOW() - INTERVAL 12 HOUR, 125.00, 'confirmed'),
            (1, 5, 'CRS-BK-1005', NOW() - INTERVAL 1 DAY, 180.00, 'confirmed'),
            (1, 1, 'CRS-BK-1006', NOW() - INTERVAL 2 DAY, 105.00, 'confirmed'),
            (1, 2, 'CRS-BK-1007', NOW() - INTERVAL 3 DAY, 45.00, 'cancelled')
        ");
    }

    echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Database Setup</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='bg-dark text-white p-5 text-center'>";
    echo "<div class='container' style='max-width: 600px;'><div class='card bg-secondary text-white p-4 shadow-lg border-0 rounded-4'>";
    echo "<h2 class='text-success mb-3'>🎉 CRS Database & Demo Ready!</h2>";
    echo "<p>Database `computerized_reservation_system` initialized with tables and sample records.</p>";
    echo "<div class='alert alert-dark text-start'><p class='mb-1'><strong>Admin Email:</strong> <code>admin@crs.com</code></p><p class='mb-0'><strong>Password:</strong> <code>admin123</code></p></div>";
    echo "<a href='admin-login.php' class='btn btn-primary btn-lg mt-2'>Open Admin Portal &rarr;</a>";
    echo "</div></div></body></html>";

} catch (Exception $e) {
    die("<h3 style='color:red;'>Setup Failed:</h3> " . htmlspecialchars($e->getMessage()));
}
