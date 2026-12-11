# Computerized Reservation & E-Ticketing System (CRS)

PHP + MySQL (XAMPP) train booking system. Group 7, BIC21203.

## Run it locally (XAMPP)

1. Copy this folder to `C:\xampp\htdocs\Computerized-Reservation-System`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Copy `app/config/database.example.php` to `app/config/database.php` and set your MySQL
   password (`''` if you never set one; the example uses `000000`).
4. Open **http://localhost/Computerized-Reservation-System/public/setup_crs_database.php**
   (works from localhost only). It creates the database, every table, the demo data and the demo accounts.
   Running it again is safe.
5. Open **http://localhost/Computerized-Reservation-System/public/** and log in.

| Role | Login page | Email | Password |
|------|-----------|-------|----------|
| Passenger | `login.php` | `demoPass@crs.com` | `demoPass123` |
| Passenger | `login.php` | `passenger@crs.com` | `pass123` |
| Admin | `admin-login.php` | `admin@crs.com` | `admin123` |

New passengers register at `register.php` (password stored with `password_hash`).
Remove the demo accounts and set `$showDemoAccount = false` in `public/login.php` before a real deployment.

## Manual database import (instead of step 4)

Import in this order in phpMyAdmin (database `computerized_reservation_system`):
`01_m7_create_tables.sql`, `02_m7_insert_data.sql`, `03_m2_seat_tables.sql`, `04_m2_demo_data.sql`,
`05_m2_seats_for_existing_trains.sql`, `03_m4_extra.sql`, `06_m1_demo_accounts.sql`, `enquiries.sql`.
Do **not** import `01_core_tables.sql` / `02_sample_data.sql` (older schema that clashes with M7's).

## Pages

Passenger: `login` → `home` → `train-search` → `seat-selection` → *(M3: passenger details + payment, not built yet)* →
`eticket` / `download-ticket`; also `booking-history`, `cancel-booking`, `passenger-profile`, `passenger-edit`,
`help-contact`, `register`, `logout`, and the public gate check `verify`.

Admin: `admin-login` → `admin-dashboard`, `admin-profile`, `trains`, `schedules`, `bookings` (create/edit pages
linked from those lists), `admin-logout`.

Shared look: passenger pages use `app/views/partials/passenger_nav.php` + `assets/css/passenger-nav.css`
(navy `#0b2249`, orange `#f5a623`).
