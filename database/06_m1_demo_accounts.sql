-- Demo passenger accounts (passwords are stored as password_hash hashes).
-- Demo only: remove these accounts before any real deployment.
-- INSERT IGNORE preserves any existing account/password chosen by its owner.
INSERT IGNORE INTO users (full_name, email, password, phone_number, role) VALUES
('Demo Passenger',  'demoPass@crs.com',  '$2y$10$FrSqoOlNB0OGCKMYCBxmY.FV4afG/WsPO2F1NfuMSBULyhIoXVgmm', '012-3456789', 'passenger'),
('Other Passenger', 'otherPass@crs.com', '$2y$10$IJ1pEA4TzFYiY52Xx3TpQOLepSbPhB0DgJxoUaZ2kWIXHkMdZAuQG', '012-9876543', 'passenger');
