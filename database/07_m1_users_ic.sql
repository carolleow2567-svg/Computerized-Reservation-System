-- Registration page collects an IC / passport number (used to match tickets at boarding).
-- Idempotent on MariaDB (XAMPP). Run after 01_m7_create_tables.sql.
ALTER TABLE users ADD COLUMN IF NOT EXISTS ic_passport VARCHAR(20) NULL AFTER phone_number;
