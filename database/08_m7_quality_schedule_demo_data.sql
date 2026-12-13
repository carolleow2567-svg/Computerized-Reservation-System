-- ==========================================================
-- M7 QUALITY TRAIN-SCHEDULE DEMO DATA
-- Safe to run repeatedly. Creates 56 future schedules (14 days x 4 services)
-- with realistic stop sequences, journey times and cumulative fares.
-- Requires: M7 stations/trains plus M2 schedule_stops and coach/seat tables.
-- ==========================================================
USE computerized_reservation_system;

-- Four services on two established rail corridors:
-- Northbound: Kuala Lumpur -> Ipoh -> Taiping -> Butterworth ->
--             Sungai Petani -> Alor Setar -> Padang Besar.
-- Southbound: reverse of the northern corridor.
-- Southern:   Kuala Lumpur -> Seremban -> Gemas -> Johor Bahru.
-- These are illustrative project timetable records, not an official timetable.

INSERT INTO schedules
    (train_id, origin_station_id, destination_station_id,
     departure_datetime, arrival_datetime, base_fare, status)
SELECT
    tr.train_id,
    origin_station.station_id,
    destination_station.station_id,
    TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL days.day_offset DAY), services.departure_time),
    DATE_ADD(
        TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL days.day_offset DAY), services.departure_time),
        INTERVAL services.duration_minutes MINUTE
    ),
    services.final_fare,
    'scheduled'
FROM (
    SELECT 'TR1001' AS train_number, '06:50:00' AS departure_time, 'KLS' AS origin_code, 'PG' AS destination_code, 305 AS duration_minutes, 58.00 AS final_fare
    UNION ALL SELECT 'TR1002', '07:20:00', 'PG', 'KLS', '305', '58.00'
    UNION ALL SELECT 'TR1003', '08:10:00', 'KLS', 'JB', '280', '52.00'
    UNION ALL SELECT 'TR1004', '15:30:00', 'JB', 'KLS', '280', '52.00'
) services
CROSS JOIN (
    SELECT 1 AS day_offset UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
    UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
    UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12
    UNION ALL SELECT 13 UNION ALL SELECT 14
) days
JOIN trains tr ON tr.train_number = services.train_number AND tr.status = 'active'
JOIN stations origin_station ON origin_station.station_code = services.origin_code
JOIN stations destination_station ON destination_station.station_code = services.destination_code
WHERE NOT EXISTS (
    SELECT 1
    FROM schedules existing
    WHERE existing.train_id = tr.train_id
      AND existing.departure_datetime =
          TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL days.day_offset DAY), services.departure_time)
);

-- Define cumulative stop times and fares for the northern corridor.
INSERT INTO schedule_stops
    (schedule_id, station_id, stop_seq, arrival_datetime, departure_datetime, fare_from_origin)
SELECT
    s.schedule_id,
    st.station_id,
    route.stop_seq,
    CASE WHEN route.stop_seq = 1 THEN NULL
         ELSE DATE_ADD(s.departure_datetime, INTERVAL route.minutes_after_start MINUTE) END,
    CASE WHEN route.stop_seq = route.last_stop THEN NULL
         ELSE DATE_ADD(s.departure_datetime, INTERVAL (route.minutes_after_start + 3) MINUTE) END,
    route.fare_from_origin
FROM schedules s
JOIN trains t ON t.train_id = s.train_id
JOIN (
    SELECT 'TR1001' train_number, '06:50:00' departure_time, 'KLS' station_code, 1 stop_seq, 0 minutes_after_start, 0.00 fare_from_origin, 7 last_stop
    UNION ALL SELECT 'TR1001','06:50:00','IPH',2,120,18.00,7
    UNION ALL SELECT 'TR1001','06:50:00','TPG',3,165,26.00,7
    UNION ALL SELECT 'TR1001','06:50:00','BTW',4,205,34.00,7
    UNION ALL SELECT 'TR1001','06:50:00','SP',5,245,43.00,7
    UNION ALL SELECT 'TR1001','06:50:00','CRSAL',6,275,50.00,7
    UNION ALL SELECT 'TR1001','06:50:00','PG',7,305,58.00,7

    UNION ALL SELECT 'TR1002','07:20:00','PG',1,0,0.00,7
    UNION ALL SELECT 'TR1002','07:20:00','CRSAL',2,30,8.00,7
    UNION ALL SELECT 'TR1002','07:20:00','SP',3,60,15.00,7
    UNION ALL SELECT 'TR1002','07:20:00','BTW',4,100,24.00,7
    UNION ALL SELECT 'TR1002','07:20:00','TPG',5,140,32.00,7
    UNION ALL SELECT 'TR1002','07:20:00','IPH',6,185,40.00,7
    UNION ALL SELECT 'TR1002','07:20:00','KLS',7,305,58.00,7

    UNION ALL SELECT 'TR1003','08:10:00','KLS',1,0,0.00,4
    UNION ALL SELECT 'TR1003','08:10:00','SBN',2,70,12.00,4
    UNION ALL SELECT 'TR1003','08:10:00','GMS',3,165,30.00,4
    UNION ALL SELECT 'TR1003','08:10:00','JB',4,280,52.00,4

    UNION ALL SELECT 'TR1004','15:30:00','JB',1,0,0.00,4
    UNION ALL SELECT 'TR1004','15:30:00','GMS',2,115,22.00,4
    UNION ALL SELECT 'TR1004','15:30:00','SBN',3,210,40.00,4
    UNION ALL SELECT 'TR1004','15:30:00','KLS',4,280,52.00,4
) route
    ON route.train_number = t.train_number
   AND TIME(s.departure_datetime) = route.departure_time
JOIN stations st ON st.station_code = route.station_code
WHERE DATE(s.departure_datetime) BETWEEN DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                                     AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
  AND s.status IN ('scheduled','delayed')
  AND NOT EXISTS (
      SELECT 1 FROM schedule_stops existing_stop
      WHERE existing_stop.schedule_id = s.schedule_id
  );
