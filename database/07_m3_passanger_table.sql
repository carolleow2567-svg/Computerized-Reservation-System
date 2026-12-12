
CREATE TABLE IF NOT EXISTS bookings (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  schedule_id INT NOT NULL,
  email       VARCHAR(100) NOT NULL,
  phone       VARCHAR(20)  NOT NULL,
  base_fare   DECIMAL(8,2) NOT NULL,
  discount    DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  booking_fee DECIMAL(8,2) NOT NULL,
  sst         DECIMAL(8,2) NOT NULL,
  total       DECIMAL(8,2) NOT NULL,
  status      VARCHAR(20)  NOT NULL DEFAULT 'confirmed',
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS passengers (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  booking_id  INT NOT NULL,
  seat_id     INT NOT NULL,
  full_name   VARCHAR(100) NOT NULL,
  ic_passport VARCHAR(20)  NOT NULL,
  age         INT NOT NULL,
  gender      VARCHAR(10)  NOT NULL
);

CREATE TABLE IF NOT EXISTS booking_seats (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  seat_id    INT NOT NULL,
  price      DECIMAL(8,2) NOT NULL
);
