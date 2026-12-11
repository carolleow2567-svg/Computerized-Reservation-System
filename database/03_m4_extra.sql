USE computerized_reservation_system;

-- Add the QR verification token only when it is not already present.
SET @has_verification_token = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'bookings'
      AND COLUMN_NAME = 'verification_token'
);
SET @migration_sql = IF(
    @has_verification_token = 0,
    'ALTER TABLE bookings ADD COLUMN verification_token CHAR(64) NULL',
    'SET @migration_noop = 1'
);
PREPARE migration_stmt FROM @migration_sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;

-- A unique index permits multiple NULL values but prevents token collisions.
SET @has_verification_token_index = (
    SELECT COUNT(*)
    FROM (
        SELECT INDEX_NAME
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'bookings'
          AND NON_UNIQUE = 0
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'verification_token'
    ) AS token_indexes
);
SET @migration_sql = IF(
    @has_verification_token_index = 0,
    'ALTER TABLE bookings ADD UNIQUE INDEX uq_bookings_verification_token (verification_token)',
    'SET @migration_noop = 1'
);
PREPARE migration_stmt FROM @migration_sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;

-- Passenger cancellation requests. Safe to execute repeatedly.
CREATE TABLE IF NOT EXISTS cancellation_requests (
    request_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    user_id INT NOT NULL,
    reason VARCHAR(255) NULL,
    request_status ENUM('pending','approved','rejected','refunded')
        NOT NULL DEFAULT 'pending',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL,
    KEY idx_cancellation_booking (booking_id),
    KEY idx_cancellation_user (user_id),
    KEY idx_cancellation_status (request_status),
    CONSTRAINT fk_cancellation_requests_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id),
    CONSTRAINT fk_cancellation_requests_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
