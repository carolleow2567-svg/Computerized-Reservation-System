-- Demo passenger accounts for the login page demo box (bcrypt hashed).
--   demoPass@crs.com   / demoPass123
--   otherPass@crs.com  / otherPass123
-- The ON DUPLICATE KEY UPDATE makes re-importing repair rows that were
-- previously inserted with a plain-text password.
-- Demo only: remove before real deployment and set $showDemoAccount = false
-- in public/login.php.
INSERT INTO users (full_name, email, password, phone_number, role) VALUES
('Demo Passenger',  'demoPass@crs.com',  '$2y$10$FrSqoOlNB0OGCKMYCBxmY.FV4afG/WsPO2F1NfuMSBULyhIoXVgmm', '012-3456789', 'passenger'),
('Other Passenger', 'otherPass@crs.com', '$2y$10$IJ1pEA4TzFYiY52Xx3TpQOLepSbPhB0DgJxoUaZ2kWIXHkMdZAuQG', '012-9876543', 'passenger')
ON DUPLICATE KEY UPDATE password = VALUES(password), role = 'passenger';