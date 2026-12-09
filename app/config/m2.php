<?php
// ---- M2 (Train Search & Seat Selection) settings ----
const MAX_PASSENGERS   = 6;    // passengers per booking
const MAX_ADVANCE_DAYS = 60;   // how far ahead tickets can be booked
const HOLD_MINUTES     = 10;   // how long selected seats are held

// Links to other members' pages (use the real file names in public/)
const URL_LOGIN   = 'login.php';               // M1 (change if the login page has another name)
const URL_HOME    = 'home.php';                // M1
const URL_HISTORY = 'booking-history.php';     // M4 (exists once M4 is merged into main)
const URL_HELP    = 'help-contact.php';        // M5
const URL_PROFILE = 'passenger-profile.php';   // M5
const URL_NEXT    = 'passenger-details.php';   // M3 (next step after seat selection; not built yet)

// Auto-login for solo testing. MUST stay false: when true, visitors who are not logged in
// are signed in as a demo passenger, which skips the login page.
const DEV_LOGIN = false;
const DEV_EMAIL = 'm2demo@example.com';