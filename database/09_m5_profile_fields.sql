USE computerized_reservation_system;

-- Add an optional home station to passenger accounts.
-- The checks make this migration safe to run more than once.

SET @has_home_station_id = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'home_station_id'
);

SET @add_home_station_id = IF(
    @has_home_station_id = 0,
    'ALTER TABLE users ADD COLUMN home_station_id INT NULL AFTER phone_number',
    'SELECT 1'
);

PREPARE profile_migration FROM @add_home_station_id;
EXECUTE profile_migration;
DEALLOCATE PREPARE profile_migration;

SET @has_home_station_key = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND CONSTRAINT_NAME = 'fk_users_home_station'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);

SET @add_home_station_key = IF(
    @has_home_station_key = 0,
    'ALTER TABLE users
        ADD CONSTRAINT fk_users_home_station
        FOREIGN KEY (home_station_id)
        REFERENCES stations (station_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL',
    'SELECT 1'
);

PREPARE profile_key_migration FROM @add_home_station_key;
EXECUTE profile_key_migration;
DEALLOCATE PREPARE profile_key_migration;
