-- =====================================================
-- M2 TEST DATA (for testing only). Safe to run more than once.
-- Run AFTER 03_m2_seat_tables.sql. Contains:
--   demo passengers, demo ETS trains/schedules/seats, and at the end
--   test coaches + seats for every train/class listed in M7's train_classes.
-- Final seat inventory belongs to M8.
-- =====================================================
USE computerized_reservation_system;

-- Demo passengers for testing. Log in with m2demo@example.com / Demo@1234 (M1's login page)
INSERT IGNORE INTO users (full_name, email, password, role) VALUES
    ('M2 Demo Passenger', 'm2demo@example.com',  '$2y$10$5PiTcj3ySPmMsf5HXILir.SxKjs6e9yN8xMNGxu3vTYYT6B6RBMvm', 'passenger'),
    ('M2 Other Passenger','m2other@example.com', '$2y$10$5PiTcj3ySPmMsf5HXILir.SxKjs6e9yN8xMNGxu3vTYYT6B6RBMvm', 'passenger');

-- Make sure the demo passengers use a real password hash (test password: Demo@1234),
-- also when they were created earlier with the old dummy value.
UPDATE users SET password = '$2y$10$5PiTcj3ySPmMsf5HXILir.SxKjs6e9yN8xMNGxu3vTYYT6B6RBMvm'
 WHERE email IN ('m2demo@example.com', 'm2other@example.com')
   AND password = 'DEV_ONLY_NOT_A_HASH';

INSERT IGNORE INTO stations (station_code, station_name, city) VALUES
    ('BTW','Butterworth','Butterworth'), ('TPG','Taiping','Taiping'), ('IPH','Ipoh','Ipoh'),
    ('KLS','Kuala Lumpur','Kuala Lumpur'), ('SBN','Seremban','Seremban'), ('GMS','Gemas','Gemas');

INSERT IGNORE INTO trains (train_number, train_name, train_type) VALUES
    ('ETS 9','ETS Platinum','ETS'), ('ETS 23','ETS Gold','ETS'), ('ETS 31','ETS Gold','ETS'),
    ('ETS 10','ETS Platinum','ETS'), ('ETS 24','ETS Gold','ETS');

-- Schedules for the next 3 days (skips ones that already exist)
INSERT INTO schedules (train_id, origin_station_id, destination_station_id, departure_datetime, arrival_datetime, base_fare, status)
SELECT t.train_id, o.station_id, d.station_id,
       TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL n.k DAY), tr.dep),
       DATE_ADD(TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL n.k DAY), tr.dep), INTERVAL 345 MINUTE),
       56.40, 'scheduled'
  FROM (SELECT 'ETS 9' no, 'BTW' oc, 'GMS' dc, '07:30:00' dep
        UNION ALL SELECT 'ETS 23','BTW','GMS','09:05:00'
        UNION ALL SELECT 'ETS 31','BTW','GMS','12:20:00'
        UNION ALL SELECT 'ETS 10','GMS','BTW','15:40:00'
        UNION ALL SELECT 'ETS 24','GMS','BTW','18:10:00') tr
  JOIN (SELECT 1 k UNION ALL SELECT 2 UNION ALL SELECT 3) n
  JOIN trains   t ON t.train_number = tr.no
  JOIN stations o ON o.station_code = tr.oc
  JOIN stations d ON d.station_code = tr.dc
 WHERE NOT EXISTS (SELECT 1 FROM schedules s
                    WHERE s.train_id = t.train_id
                      AND s.departure_datetime = TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL n.k DAY), tr.dep));

-- Intermediate stops for the demo schedules (S = Butterworth -> Gemas, N = Gemas -> Butterworth)
INSERT INTO schedule_stops (schedule_id, station_id, stop_seq, arrival_datetime, departure_datetime, fare_from_origin)
SELECT s.schedule_id, st.station_id, x.seq,
       IF(x.seq = 1, NULL, DATE_ADD(s.departure_datetime, INTERVAL x.mins MINUTE)),
       IF(x.seq = 6, NULL, DATE_ADD(s.departure_datetime, INTERVAL x.mins + 2 MINUTE)),
       x.fare
  FROM schedules s
  JOIN trains   t  ON t.train_id = s.train_id
  JOIN stations so ON so.station_id = s.origin_station_id
  JOIN (SELECT 'S' dr,'BTW' code,1 seq,0 mins, 0.00 fare UNION ALL SELECT 'S','TPG',2,55, 8.64
        UNION ALL SELECT 'S','IPH',3,110,18.96 UNION ALL SELECT 'S','KLS',4,230,39.36
        UNION ALL SELECT 'S','SBN',5,290,47.40 UNION ALL SELECT 'S','GMS',6,345,56.40
        UNION ALL SELECT 'N','GMS',1,0, 0.00 UNION ALL SELECT 'N','SBN',2,55, 9.00
        UNION ALL SELECT 'N','KLS',3,115,17.04 UNION ALL SELECT 'N','IPH',4,235,37.44
        UNION ALL SELECT 'N','TPG',5,290,47.76 UNION ALL SELECT 'N','BTW',6,345,56.40) x
       ON x.dr = IF(so.station_code = 'BTW', 'S', 'N')
  JOIN stations st ON st.station_code = x.code
 WHERE t.train_number IN ('ETS 9','ETS 23','ETS 31','ETS 10','ETS 24')
   AND NOT EXISTS (SELECT 1 FROM schedule_stops z WHERE z.schedule_id = s.schedule_id);

-- Give the demo trains the classes configured in the CRS class table.
INSERT IGNORE INTO train_classes (train_id, class_id)
SELECT t.train_id, cl.class_id
FROM trains t
CROSS JOIN classes cl
WHERE t.train_number IN ('ETS 9', 'ETS 23', 'ETS 31', 'ETS 10', 'ETS 24');

INSERT IGNORE INTO coaches (
    train_id,
    coach_code,
    class_name,
    total_rows
)
SELECT
    tc.train_id,
    CONCAT(cl.class_label, '1'),
    cl.class_name,
    12
FROM train_classes tc
INNER JOIN classes cl
    ON cl.class_id = tc.class_id
INNER JOIN trains t
    ON t.train_id = tc.train_id
WHERE t.train_number IN ('ETS 9', 'ETS 23', 'ETS 31', 'ETS 10', 'ETS 24');

-- Seats 1A..ND for every coach
INSERT IGNORE INTO seats (coach_id, seat_number)
SELECT c.coach_id, CONCAT(r.n, l.letter)
  FROM coaches c
  JOIN (SELECT 1 n UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5
        UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12) r
       ON r.n <= c.total_rows
  JOIN (SELECT 'A' letter UNION ALL SELECT 'B' UNION ALL SELECT 'C' UNION ALL SELECT 'D') l;

-- Mark seats unavailable in the second configured travel class on ETS 9.
UPDATE seats se
  JOIN coaches co ON co.coach_id = se.coach_id
  JOIN trains  t  ON t.train_id = co.train_id
   SET se.status = 'unavailable'
 WHERE t.train_number = 'ETS 9'
  AND co.coach_code = (
      SELECT CONCAT(class_label, '1')
      FROM classes
      ORDER BY class_id
      LIMIT 1 OFFSET 1
  )
  AND se.seat_number IN ('1A', '1B');

-- Sample confirmed seats on tomorrow's ETS 9 (to test segment overlap), booked by the "other" passenger:
--   2A,3A-3D : Butterworth(1) -> Ipoh(3)       2B : Ipoh(3) -> Gemas(6)
INSERT INTO seat_allocations (schedule_id, seat_id, user_id, from_seq, to_seq, allocation_status)
SELECT s.schedule_id, se.seat_id, u.user_id,
       IF(se.seat_number = '2B', 3, 1), IF(se.seat_number = '2B', 6, 3), 'confirmed'
  FROM schedules s
  JOIN trains  t  ON t.train_id = s.train_id AND t.train_number = 'ETS 9'
  JOIN coaches co
    ON co.train_id = t.train_id
   AND co.coach_code = (
       SELECT CONCAT(class_label, '1')
       FROM classes
       ORDER BY class_id
       LIMIT 1 OFFSET 1
   )
  JOIN seats   se ON se.coach_id = co.coach_id AND se.seat_number IN ('2A','2B','3A','3B','3C','3D')
  JOIN users   u  ON u.email = 'm2other@example.com'
 WHERE DATE(s.departure_datetime) = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
   AND NOT EXISTS (SELECT 1 FROM seat_allocations a WHERE a.schedule_id = s.schedule_id AND a.seat_id = se.seat_id);

-- =====================================================
-- Align with M7's train_classes (classes a train offers)
-- =====================================================
-- 1) M2's demo ETS trains: offer the classes their coaches have
INSERT IGNORE INTO train_classes (train_id, class_id)
SELECT DISTINCT co.train_id, cl.class_id
  FROM coaches co
  JOIN trains  t  ON t.train_id = co.train_id
  JOIN classes cl ON cl.class_name = co.class_name
 WHERE t.train_number IN ('ETS 9','ETS 10','ETS 23','ETS 24','ETS 31');

-- 2) Every class a train offers (train_classes) gets a test coach if it has none
--    (coach code = class letter + 1, e.g. P1, G1, S1). M8 owns the real inventory.
INSERT IGNORE INTO coaches (train_id, coach_code, class_name, total_rows)
SELECT tc.train_id, CONCAT(cl.class_label, '1'), cl.class_name, 12
  FROM train_classes tc
  JOIN classes cl ON cl.class_id = tc.class_id
 WHERE NOT EXISTS (SELECT 1 FROM coaches co
                    WHERE co.train_id = tc.train_id AND co.class_name = cl.class_name);

-- 3) Make every test coach 12 rows (48 seats) like the design demo, then (re)generate seats
UPDATE coaches SET total_rows = 12 WHERE total_rows < 12;

INSERT IGNORE INTO seats (coach_id, seat_number)
SELECT c.coach_id, CONCAT(r.n, l.letter)
  FROM coaches c
  JOIN (SELECT 1 n UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5
        UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12) r
       ON r.n <= c.total_rows
  JOIN (SELECT 'A' letter UNION ALL SELECT 'B' UNION ALL SELECT 'C' UNION ALL SELECT 'D') l;

-- Backfill the physical inventory seat reference for existing bookings when the match is unambiguous.
UPDATE booking_seats bs
  JOIN bookings  b  ON b.booking_id  = bs.booking_id
  JOIN schedules sc ON sc.schedule_id = b.schedule_id
  JOIN coaches   co ON co.train_id = sc.train_id AND co.class_name = bs.class_name
  JOIN seats     se ON se.coach_id = co.coach_id AND se.seat_number = bs.seat_number
   SET bs.inventory_seat_id = se.seat_id
 WHERE bs.inventory_seat_id IS NULL
   AND (SELECT COUNT(*) FROM coaches c3
         WHERE c3.train_id = sc.train_id AND c3.class_name = bs.class_name) = 1;
