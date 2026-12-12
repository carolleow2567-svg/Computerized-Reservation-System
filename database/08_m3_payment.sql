  CREATE TABLE IF NOT EXISTS payments (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  method     VARCHAR(20)  NOT NULL,   -- card / bank / wallet
  provider   VARCHAR(50)  NOT NULL,   -- Card, Maybank2u, GrabPay, etc.
  amount     DECIMAL(8,2) NOT NULL,
  status     VARCHAR(20)  NOT NULL,   -- paid / failed
  reference  VARCHAR(30)  NOT NULL,   -- e.g. PAY261112093015123
  paid_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
