
<?php
$escape = static function ($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};

$fullName = $passenger['fullname'] ?? 'Passenger';
$initials = '';

foreach (preg_split('/\s+/', trim($fullName)) as $part) {
    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}

$memberSince = !empty($passenger['created_at'])
    ? date('d M Y', strtotime($passenger['created_at']))
    : 'Not available';

$totalBookings = (int) ($bookingStats['total_bookings'] ?? 0);
$upcomingBookings = (int) ($bookingStats['upcoming_bookings'] ?? 0);
$completedBookings = (int) ($bookingStats['completed_bookings'] ?? 0);
$cancelledBookings = (int) ($bookingStats['cancelled_bookings'] ?? 0);
$totalSpent = (float) ($bookingStats['total_spent'] ?? 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile | RailMY</title>
<link rel="stylesheet" href="assets/css/m5.css">

<style>
:root {
    --navy: #102d50;
    --navy-dark: #0b2039;
    --gold: #d8b56d;
    --bg: #f4f6f8;
    --border: #e3e8ee;
    --text: #263445;
    --muted: #778394;
}

* { box-sizing: border-box; }

body {
    margin: 0;
    background: var(--bg);
    color: var(--text);
    font-family: Arial, sans-serif;
    font-size: 13px;
}

.navbar {
    min-height: 56px;
    padding: 0 5%;
    background: var(--navy);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.logo {
    color: white;
    text-decoration: none;
    font-size: 21px;
    font-weight: bold;
}

.logo span { color: var(--gold); }

.nav-links {
    display: flex;
    gap: 22px;
    flex-wrap: wrap;
}

.nav-links a {
    color: white;
    text-decoration: none;
    font-size: 12px;
}

.nav-links a:hover,
.nav-links a.active { color: var(--gold); }

.page {
    width: 96%;
    max-width: 1450px;
    margin: 12px auto;
}

.page-heading {
    margin-bottom: 9px;
}

.page-heading h1 {
    color: var(--navy);
    font-size: 20px;
    margin: 0 0 4px;
}

.page-heading p {
    color: var(--muted);
    font-size: 12px;
    margin: 0;
}

.layout {
    display: grid;
    grid-template-columns: 205px minmax(0, 1fr);
    gap: 10px;
    align-items: start;
}

.sidebar,
.card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 6px;
    padding: 12px;
}

.identity {
    text-align: center;
    padding-bottom: 13px;
    border-bottom: 1px solid var(--border);
}

.avatar {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: var(--navy);
    color: var(--gold);
    display: grid;
    place-items: center;
    margin: 0 auto 8px;
    font-size: 21px;
    font-weight: bold;
}

.identity h2 {
    color: var(--navy);
    font-size: 15px;
    margin: 0 0 4px;
}

.identity p {
    color: var(--muted);
    font-size: 11px;
    margin: 4px 0;
}

.account-label {
    display: inline-block;
    margin-top: 6px;
    padding: 4px 9px;
    background: #edf3f8;
    color: var(--navy);
    border-radius: 20px;
    font-size: 10px;
}

.sidebar h3 {
    color: var(--navy);
    font-size: 14px;
    margin: 14px 0 7px;
}

.stat {
    display: flex;
    justify-content: space-between;
    padding: 7px 0;
    border-bottom: 1px solid #edf0f3;
    font-size: 11px;
}

.stat span { color: var(--muted); }
.stat strong { color: var(--navy); }

.spent {
    margin-top: 10px;
    padding: 10px;
    background: #f8f6f0;
    border-left: 3px solid var(--gold);
}

.spent span {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 4px;
}

.spent strong {
    color: var(--navy);
    font-size: 18px;
}

.history {
    display: block;
    margin-top: 10px;
    padding: 9px;
    background: var(--navy);
    color: white;
    text-align: center;
    text-decoration: none;
    border-radius: 4px;
    font-size: 11px;
}

.logout {
    display: block;
    margin-top: 13px;
    padding-top: 11px;
    border-top: 1px solid var(--border);
    color: #b13b45;
    text-decoration: none;
    font-size: 11px;
}

.main-content {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    align-items: start;
}

.card h2 {
    color: var(--navy);
    font-size: 15px;
    margin: 0 0 4px;
}

.card-description {
    color: var(--muted);
    font-size: 10px;
    margin: 0 0 13px;
    margin-bottom: 9px;
}

.field {
    margin-bottom: 7px;
}

.field label {
    display: block;
    color: #526174;
    font-size: 10px;
    font-weight: bold;
    margin-bottom: 5px;
}

.field input {
    width: 100%;
    padding: 7px 8px;
    border: 1px solid #dce2e9;
    border-radius: 4px;
    font-size: 11px;
    color: var(--text);
    background: white;
}

.field input:focus {
    outline: none;
    border-color: var(--navy);
}

.field input[readonly] {
    background: #f2f4f6;
    color: #697586;
    cursor: not-allowed;
}

.submit-button {
    width: 100%;
    padding: 9px;
    border: none;
    border-radius: 4px;
    background: var(--navy);
    color: white;
    font-size: 11px;
    cursor: pointer;
}

.submit-button:hover { background: var(--navy-dark); }

.setting-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 8px 0;
    border-bottom: 1px solid #edf0f3;
}

.setting-text strong {
    display: block;
    color: var(--text);
    font-size: 11px;
    margin-bottom: 3px;
}

.setting-text span {
    color: var(--muted);
    font-size: 10px;
}

.setting-row input[type="checkbox"] {
    width: 16px;
    height: 16px;
    accent-color: var(--navy);
    cursor: pointer;
    flex-shrink: 0;
}

.language-select {
    width: 100%;
    padding: 8px;
    border: 1px solid #dce2e9;
    border-radius: 4px;
    background: #f2f4f6;
    color: var(--text);
    font-size: 11px;
}

.settings-note {
    color: var(--muted);
    font-size: 9px;
    line-height: 1.5;
    margin-top: 12px;
}

.message {
    padding: 9px 12px;
    margin-bottom: 12px;
    border-radius: 4px;
    font-size: 11px;
}

.success {
    background: #eaf6ef;
    color: #247348;
    border: 1px solid #cce8d7;
}

.error {
    background: #fff0f0;
    color: #a52f38;
    border: 1px solid #f1cccc;
}

@media (max-width: 850px) {
    .layout {
        grid-template-columns: 200px minmax(0, 1fr);
    }

    .main-content {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {
    .navbar {
        padding: 12px 5%;
        align-items: flex-start;
        flex-direction: column;
    }

    .nav-links { gap: 12px; }

    .layout,
    .main-content {
        grid-template-columns: 1fr;
    }

    .page { width: 94%; }
}
</style>
</head>

<body>

<nav class="navbar">
    <a href="home.php" class="logo">Rail<span>MY</span></a>

    <div class="nav-links">
        <a href="home.php">Home</a>
        <a href="train-search.php">Search Trains</a>
        <a href="bookings.php">My Bookings</a>
        <a href="help-contact.php">Help</a>
        <a href="passenger-profile.php" class="active">My Profile</a>
    </div>
</nav>

<main class="page">

    <div class="page-heading">
        <h1>My Profile</h1>
        <p>Manage your personal information and account settings.</p>
    </div>

    <?php if (!empty($_SESSION['success'])): ?>
        <div class="message success">
            <?= $escape($_SESSION['success']) ?>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['error'])): ?>
        <div class="message error">
            <?= $escape($_SESSION['error']) ?>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="layout">

        <!-- Passenger Summary -->
        <aside class="sidebar">

            <div class="identity">
                <div class="avatar">
                    <?= $escape($initials ?: 'P') ?>
                </div>

                <h2><?= $escape($fullName) ?></h2>
                <p>Member since <?= $escape($memberSince) ?></p>
                <span class="account-label">Passenger Account</span>
            </div>

            <h3>Booking Statistics</h3>

            <div class="stat">
                <span>Total Bookings</span>
                <strong><?= $totalBookings ?></strong>
            </div>

            <div class="stat">
                <span>Upcoming</span>
                <strong><?= $upcomingBookings ?></strong>
            </div>

            <div class="stat">
                <span>Completed</span>
                <strong><?= $completedBookings ?></strong>
            </div>

            <div class="stat">
                <span>Cancelled</span>
                <strong><?= $cancelledBookings ?></strong>
            </div>

            <div class="spent">
                <span>Total Amount Spent</span>
                <strong>RM <?= number_format($totalSpent, 2) ?></strong>
            </div>

            <a href="bookings.php" class="history">
                View Booking History
            </a>

            <a href="logout.php" class="logout">Log Out</a>

        </aside>

        <section class="main-content">

            <!-- Profile Information -->
            <div class="card">
                <h2>Profile Information</h2>
                <p class="card-description">
                    View and update your personal details.
                </p>

                <form method="POST" action="passenger-profile.php">
                    <input type="hidden" name="csrf_token"
                           value="<?= $escape(csrf_token()) ?>">
                    <input type="hidden" name="action"
                           value="update_profile">

                    <div class="field">
                        <label for="fullname">Full Name</label>
                        <input type="text" id="fullname" name="fullname"
                               maxlength="100" required
                               value="<?= $escape($passenger['fullname'] ?? '') ?>">
                    </div>

                    <div class="field">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email"
                               maxlength="100" required
                               value="<?= $escape($passenger['email'] ?? '') ?>">
                    </div>

                    <div class="field">
                        <label for="phone">Phone Number</label>
                        <input type="text" id="phone" name="phone"
                               maxlength="20" required
                               value="<?= $escape($passenger['phone'] ?? '') ?>">
                    </div>

                    <div class="field">
                        <label for="passenger_id">Passenger ID</label>
                        <input type="text" id="passenger_id"
                               value="<?= $escape($passenger['id'] ?? '') ?>"
                               readonly>
                    </div>

                    <div class="field">
                        <label for="registration_date">Registration Date</label>
                        <input type="text" id="registration_date"
                               value="<?= $escape($memberSince) ?>"
                               readonly>
                    </div>

                    <button type="submit" class="submit-button">
                        Save Profile Changes
                    </button>
                </form>
            </div>

            <!-- Account Settings and Password -->
            <div>

                <div class="card">
                    <h2>Account Settings</h2>
                    <p class="card-description">
                        Manage your notifications and preferences.
                    </p>

                    <div class="setting-row">
                        <div class="setting-text">
                            <strong>E-ticket by Email</strong>
                            <span>Receive your e-ticket through email.</span>
                        </div>
                        <input type="checkbox" id="ticket_email">
                    </div>

                    <div class="setting-row">
                        <div class="setting-text">
                            <strong>Promotional Updates</strong>
                            <span>Receive news, offers and promotions.</span>
                        </div>
                        <input type="checkbox" id="promotions">
                    </div>

                    <div class="field" style="margin-top:13px;">
                        <label for="language">Language</label>
                        <select id="language" class="language-select" disabled>
                            <option selected>English</option>
                        </select>
                    </div>

                    <p class="settings-note">
                        Your notification preferences are saved in this browser.
                    </p>
                </div>

                <div class="card" style="margin-top:14px;">
                    <h2>Change Password</h2>
                    <p class="card-description">
                        Update your account password securely.
                    </p>

                    <form method="POST" action="passenger-profile.php">
                        <input type="hidden" name="csrf_token"
                               value="<?= $escape(csrf_token()) ?>">
                        <input type="hidden" name="action"
                               value="change_password">

                        <div class="field">
                            <label for="current_password">Current Password</label>
                            <input type="password" id="current_password"
                                   name="current_password" required
                                   autocomplete="current-password">
                        </div>

                        <div class="field">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password"
                                   name="new_password" minlength="8" required
                                   autocomplete="new-password">
                        </div>

                        <div class="field">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password"
                                   name="confirm_password" minlength="8" required
                                   autocomplete="new-password">
                        </div>

                        <button type="submit" class="submit-button">
                            Update Password
                        </button>
                    </form>
                </div>

            </div>

        </section>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const settings = [
        'ticket_email',
        'promotions'
    ];

    settings.forEach(function (settingId) {
        const checkbox = document.getElementById(settingId);
        const savedValue = localStorage.getItem('railmy_' + settingId);

        if (savedValue !== null) {
            checkbox.checked = savedValue === 'true';
        }

        checkbox.addEventListener('change', function () {
            localStorage.setItem(
                'railmy_' + settingId,
                checkbox.checked
            );
        });
    });
});
</script>

</body>
</html>
