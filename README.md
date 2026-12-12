# Computerized Reservation & E-Ticketing System (CRS)

PHP + MySQL (XAMPP) train booking system. Group 7, BIC21203.

## Run it locally (XAMPP)

1. Copy this folder to `C:\xampp\htdocs\Computerized-Reservation-System`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open PowerShell in the project folder and set the MySQL credentials used by the setup command:

   ```powershell
   $env:CRS_DB_HOST = "127.0.0.1"
   $env:CRS_DB_USER = "root"
   $env:CRS_DB_PASSWORD = "" # use your actual local MySQL password; empty only if root has no password
   & "C:\xampp\php\php.exe" .\public\setup_crs_database.php
   ```

   The setup script runs in CLI only. It does not guess passwords or expose an installer page.
   To generate the optional M6 test dataset (120 demo passengers and 150 demo bookings), set
   `$env:CRS_SEED_LARGE_DEMO = "1"` before running the command. Omit it for the normal setup.
4. Copy `app/config/database.example.php` to `app/config/database.php` and enter the same local MySQL username/password in the ignored `database.php` file.
5. Open **http://localhost/Computerized-Reservation-System/public/** and log in.

## Demo accounts

These are for local coursework demonstrations only. Do not use them in a real deployment.

| Role | Login page | Email | Password |
|------|-----------|-------|----------|
| Passenger | `login.php` | `demoPass@crs.com` | `demoPass123` |
| Passenger | `login.php` | `passenger@crs.com` | `pass123` |
| Admin | `admin-login.php` | `admin@crs.com` | `admin123` |

New passengers register at `register.php`; passwords are stored with `password_hash`.
Remove demo accounts and disable demo-account display before any real deployment.

## Manual database import (instead of the setup command)

Create database `computerized_reservation_system` in phpMyAdmin, then import in this order:

1. `01_m7_create_tables.sql`
2. `02_m7_insert_data.sql`
3. `03_m2_seat_tables.sql`
4. `04_m2_demo_data.sql`
5. `05_m2_seats_for_existing_trains.sql`
6. `03_m4_extra.sql`
7. `06_m1_demo_accounts.sql`
8. `enquiries.sql`
9. `07_m5_passenger_profile.sql`
10. `08_m6_admin_login_attempts.sql`

Do **not** import `01_core_tables.sql` / `02_sample_data.sql`; they are older schemas that conflict with M7.

The M4 migration is repeat-safe on MySQL and MariaDB. Back up an existing database before applying schema changes.

## Pages

Passenger: `login` → `home` → `train-search` → `seat-selection` → *(M3: passenger details + payment, not built yet)* → `eticket` / `download-ticket`; also `booking-history`, `cancel-booking`, `passenger-profile`, `passenger-edit`, `help-contact`, `register`, `logout`, and the public gate check `verify`.

Admin: `admin-login.php` → `admin-dashboard.php`, `admin-profile.php`, `admin-trains.php`, `admin-schedules.php`, `admin-bookings.php`, `admin-seat-inventory.php`; supporting pages are `admin-train-create.php`, `admin-train-edit.php`, `admin-train-deactivate.php`, `admin-schedule-create.php`, `admin-schedule-edit.php`, `admin-schedule-cancel.php`, and `admin-booking-edit.php`; logout: `admin-logout.php`.

Shared look: passenger pages use `app/views/partials/passenger_nav.php` + `assets/css/passenger-nav.css` (navy `#0B2A5B`, gold `#F4A21D`, Figtree).

The passenger profile stores the account holder's IC/passport number in `users.ic_number` and masks it on screen. Home station and notification/language preferences are stored separately from booking passenger records. The Help & Contact form continues to store submissions in `enquiries`; there is no separate administrator Enquiries module.
