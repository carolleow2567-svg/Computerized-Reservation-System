USE computerized_reservation_system;

SET @schema_name = DATABASE();

SET @sql = IF(
    (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = @schema_name
          AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'ic_number'
    ) = 0,
    'ALTER TABLE users ADD COLUMN ic_number VARCHAR(30) NULL AFTER phone_number',
    'SET @migration_noop = 1'
);
PREPARE migration_statement FROM @sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @sql = IF(
    (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = @schema_name
          AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'home_station'
    ) = 0,
    'ALTER TABLE users ADD COLUMN home_station VARCHAR(100) NULL AFTER ic_number',
    'SET @migration_noop = 1'
);
PREPARE migration_statement FROM @sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @sql = IF(
    (
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = @schema_name
          AND TABLE_NAME = 'users'
          AND INDEX_NAME = 'users_ic_number_unique'
    ) = 0,
    'ALTER TABLE users ADD UNIQUE KEY users_ic_number_unique (ic_number)',
    'SET @migration_noop = 1'
);
PREPARE migration_statement FROM @sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

CREATE TABLE IF NOT EXISTS passenger_preferences (
    user_id INT NOT NULL,
    email_ticket TINYINT(1) NOT NULL DEFAULT 1,
    sms_alerts TINYINT(1) NOT NULL DEFAULT 0,
    promotions TINYINT(1) NOT NULL DEFAULT 1,
    language VARCHAR(20) NOT NULL DEFAULT 'English',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_passenger_preferences_user
        FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
