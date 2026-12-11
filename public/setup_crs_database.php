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
 *   CRS_DB_NAME (default: computerized_reservation_system)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this setup script from PHP CLI, not through a browser.\n");
}

$host = getenv('CRS_DB_HOST');
$host = ($host === false || $host === '') ? '127.0.0.1' : $host;
$username = getenv('CRS_DB_USER');
$password = getenv('CRS_DB_PASSWORD');
$dbName = getenv('CRS_DB_NAME');
$dbName = ($dbName === false || $dbName === '') ? 'computerized_reservation_system' : $dbName;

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
        'enquiries.sql'
    ] as $sqlFile) {
        $runSqlFile($pdo, $databaseDir . $sqlFile);
    }

    $counts = [];
    foreach (['users', 'trains', 'schedules', 'bookings', 'cancellation_requests', 'enquiries'] as $table) {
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
