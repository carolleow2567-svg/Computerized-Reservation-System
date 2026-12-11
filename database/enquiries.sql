-- Idempotent enquiries table definition. No personal/sample enquiry records are inserted.
USE computerized_reservation_system;

CREATE TABLE IF NOT EXISTS enquiries (
    enquiry_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NULL,
    fullname VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    subject VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('pending','in_progress','resolved') NOT NULL DEFAULT 'pending',
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (enquiry_id),
    KEY idx_enquiries_user (user_id),
    CONSTRAINT fk_enquiries_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
