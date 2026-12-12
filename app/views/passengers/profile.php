<?php
$escape = static function ($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
    <title>Passenger Profile | RailMY</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="assets/css/passenger-nav.css">
    <link rel="stylesheet" href="assets/css/m5-profile.css">
</head>
<body>
<?php $navActive = 'profile'; require __DIR__ . '/../partials/passenger_nav.php'; ?>

<main class="m5-profile-page">
    <header class="m5-profile-heading">
        <h1>My Profile</h1>
        <p>Manage your personal information and account security.</p>
    </header>

    <?php if (!empty($_SESSION['success'])): ?>
        <div class="m5-profile-message success" role="status">
            <?= $escape($_SESSION['success']) ?>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['error'])): ?>
        <div class="m5-profile-message error" role="alert">
            <?= $escape($_SESSION['error']) ?>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="m5-profile-layout">
        <aside class="m5-profile-sidebar">
            <section class="m5-profile-card m5-profile-identity">
                <div class="m5-profile-avatar"><?= $escape($initials ?: 'P') ?></div>
                <h2><?= $escape($fullName) ?></h2>
                <p>Member since <?= $escape($memberSince) ?></p>
                <span class="m5-profile-pill">Passenger Account</span>
            </section>

            <section class="m5-profile-card">
                <h2>Booking Statistics</h2>
                <div class="m5-profile-stat"><span>Total bookings</span><strong><?= $totalBookings ?></strong></div>
                <div class="m5-profile-stat"><span>Upcoming</span><strong><?= $upcomingBookings ?></strong></div>
                <div class="m5-profile-stat"><span>Completed</span><strong><?= $completedBookings ?></strong></div>
                <div class="m5-profile-stat"><span>Cancelled</span><strong><?= $cancelledBookings ?></strong></div>
                <div class="m5-profile-spent">
                    <span>Total amount spent</span>
                    <strong>RM <?= number_format($totalSpent, 2) ?></strong>
                </div>
                <a class="m5-profile-history" href="booking-history.php">View Booking History</a>
            </section>
        </aside>

        <div class="m5-profile-main">
            <section class="m5-profile-card">
                <div class="m5-profile-card-heading">
                    <div>
                        <h2>Profile Information</h2>
                        <p>Update the contact details associated with your passenger account.</p>
                    </div>
                    <a class="m5-profile-secondary-link" href="passenger-edit.php">Open profile editor</a>
                </div>

                <form method="POST" action="passenger-profile.php" class="m5-profile-form">
                    <input type="hidden" name="csrf_token" value="<?= $escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="m5-profile-fields">
                        <div class="m5-profile-field">
                            <label for="fullname">Full Name</label>
                            <input type="text" id="fullname" name="fullname" maxlength="100" required value="<?= $escape($passenger['fullname'] ?? '') ?>">
                        </div>
                        <div class="m5-profile-field">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" maxlength="100" required value="<?= $escape($passenger['email'] ?? '') ?>">
                        </div>
                        <div class="m5-profile-field">
                            <label for="phone">Phone Number</label>
                            <input type="text" id="phone" name="phone" maxlength="20" value="<?= $escape($passenger['phone'] ?? '') ?>">
                        </div>
                        <div class="m5-profile-field">
                            <label for="passenger_id">Passenger ID</label>
                            <input type="text" id="passenger_id" value="<?= $escape($passenger['id'] ?? '') ?>" readonly>
                        </div>
                        <div class="m5-profile-field">
                            <label for="registration_date">Registration Date</label>
                            <input type="text" id="registration_date" value="<?= $escape($memberSince) ?>" readonly>
                        </div>
                    </div>

                    <div class="m5-profile-actions">
                        <button type="submit" class="m5-profile-primary">Save Profile Changes</button>
                    </div>
                </form>
            </section>

            <section class="m5-profile-card">
                <div class="m5-profile-card-heading">
                    <div>
                        <h2>Change Password</h2>
                        <p>Verify your current password before setting a new one.</p>
                    </div>
                </div>

                <form method="POST" action="passenger-profile.php" class="m5-profile-form" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= $escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="change_password">

                    <div class="m5-profile-fields">
                        <div class="m5-profile-field">
                            <label for="current_password">Current Password</label>
                            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                        </div>
                        <div class="m5-profile-field">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password" required>
                            <small>Use at least 8 characters.</small>
                        </div>
                        <div class="m5-profile-field">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                        </div>
                    </div>

                    <div class="m5-profile-actions">
                        <button type="submit" class="m5-profile-primary">Update Password</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</main>

<?php require __DIR__ . '/../partials/passenger_footer.php'; ?>
</body>
</html>
