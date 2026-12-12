<?php
$escape = static function ($value): string {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >
    <link rel="stylesheet" href="assets/css/m5-profile.css">
    <link rel="stylesheet" href="assets/css/passenger-nav.css">
</head>
<body class="m5-profile-body">
<?php require __DIR__ . '/../partials/passenger_nav.php'; ?>

<main class="m5-profile-page">
    <h1 class="h1">My profile</h1>

    <?php if (!empty($profileNotice)): ?>
        <div
            class="profile-notice <?= $escape($profileNotice['type']) ?>"
            role="<?= $profileNotice['type'] === 'error' ? 'alert' : 'status' ?>"
        >
            <?= $escape($profileNotice['message']) ?>
        </div>
    <?php endif; ?>

    <div class="cols">
        <aside class="lc">
            <section class="card profile-identity">
                <div class="row identity-row">
                    <span class="av big"><?= $escape($avatarInitials) ?></span>
                    <div class="identity-copy">
                        <div class="b identity-name">
                            <?= $escape($passenger['fullname']) ?>
                        </div>
                        <div class="mut sm">Member since <?= $escape($memberSince) ?></div>
                        <span class="tag identity-tag">Passenger account</span>
                    </div>
                </div>
            </section>

            <section class="card" aria-label="Booking statistics">
                <h2 class="h2">Booking statistics</h2>

                <div class="st">
                    <div>
                        <b><?= $totalBookings ?></b>
                        <span class="sm">Total bookings</span>
                    </div>
                    <div>
                        <b><?= $upcomingBookings ?></b>
                        <span class="sm">Upcoming</span>
                    </div>
                    <div>
                        <b><?= $completedBookings ?></b>
                        <span class="sm">Completed</span>
                    </div>
                    <div>
                        <b><?= $cancelledBookings ?></b>
                        <span class="sm">Cancelled</span>
                    </div>
                </div>

                <div class="row sp total-spent">
                    <span class="mut">Total spent</span>
                    <strong>RM <?= number_format($totalSpent, 2) ?></strong>
                </div>

                <a class="btn ghost history-link" href="booking-history.php">
                    View booking history
                </a>
            </section>

            <section class="card" aria-label="Account actions">
                <h2 class="h2">Account</h2>
                <button
                    class="btn danger account-logout"
                    type="button"
                    id="openLogoutDialog"
                >
                    Log out
                </button>
            </section>
        </aside>

        <div class="rc">
            <section class="card" aria-label="Profile information">
                <div class="row sp section-heading">
                    <h2 class="h2">Profile information</h2>
                    <button
                        class="btn ghost"
                        type="button"
                        id="editProfileButton"
                    >
                        Edit profile
                    </button>
                </div>

                <form method="POST" action="passenger-profile.php" id="profileForm">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= $escape(csrf_token()) ?>"
                    >
                    <input type="hidden" name="action" value="update_profile">

                    <div class="g">
                        <div>
                            <label class="lbl" for="profileName">Full name</label>
                            <input
                                class="in profile-editable"
                                id="profileName"
                                name="full_name"
                                type="text"
                                maxlength="100"
                                value="<?= $escape($profileForm['full_name']) ?>"
                                readonly
                                required
                            >
                        </div>

                        <div>
                            <label class="lbl" for="profileEmail">Email address</label>
                            <input
                                class="in profile-editable"
                                id="profileEmail"
                                name="email"
                                type="email"
                                maxlength="100"
                                value="<?= $escape($profileForm['email']) ?>"
                                readonly
                                required
                            >
                        </div>

                        <div>
                            <label class="lbl" for="profilePhone">Phone number</label>
                            <input
                                class="in profile-editable"
                                id="profilePhone"
                                name="phone"
                                type="tel"
                                maxlength="20"
                                value="<?= $escape($profileForm['phone']) ?>"
                                readonly
                                required
                            >
                        </div>

                        <div>
                            <label class="lbl" for="homeStation">Home station</label>
                            <select
                                class="in profile-editable"
                                id="homeStation"
                                name="home_station"
                                disabled
                                required
                            >
                                <option value="">Select a home station</option>
                                <?php foreach ($stations as $station): ?>
                                    <option
                                        value="<?= $escape($station) ?>"
                                        <?= $profileForm['home_station'] === $station ? 'selected' : '' ?>
                                    >
                                        <?= $escape($station) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="lbl" for="profileIdentity">IC or passport number</label>
                            <input
                                class="in"
                                id="profileIdentity"
                                type="text"
                                value="<?= $escape($maskedIdentity) ?>"
                                readonly
                            >
                        </div>
                    </div>

                    <div class="row profile-actions" id="profileActions" hidden>
                        <button class="btn gold" type="submit">Save changes</button>
                        <button class="btn ghost" type="button" id="cancelProfileEdit">
                            Cancel
                        </button>
                    </div>
                </form>
            </section>

            <section class="card" aria-label="Change password">
                <h2 class="h2">Change password</h2>

                <form
                    method="POST"
                    action="passenger-profile.php"
                    class="profile-form"
                    autocomplete="off"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= $escape(csrf_token()) ?>"
                    >
                    <input type="hidden" name="action" value="change_password">

                    <div class="g">
                        <div>
                            <label class="lbl" for="currentPassword">Current password</label>
                            <input
                                class="in"
                                id="currentPassword"
                                name="current_password"
                                type="password"
                                autocomplete="current-password"
                                required
                            >
                        </div>

                        <div>
                            <label class="lbl" for="newPassword">New password</label>
                            <input
                                class="in"
                                id="newPassword"
                                name="new_password"
                                type="password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                            <p class="mut sm field-hint">
                                Use at least 8 characters, including a number.
                            </p>
                        </div>

                        <div>
                            <label class="lbl" for="confirmPassword">Confirm new password</label>
                            <input
                                class="in"
                                id="confirmPassword"
                                name="confirm_password"
                                type="password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                        </div>
                    </div>

                    <div class="row profile-actions">
                        <button class="btn" type="submit">Update password</button>
                    </div>
                </form>
            </section>

            <section class="card" aria-label="Account settings">
                <h2 class="h2">Account settings</h2>

                <form
                    method="POST"
                    action="passenger-profile.php"
                    id="preferencesForm"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= $escape(csrf_token()) ?>"
                    >
                    <input type="hidden" name="action" value="save_preferences">

                    <label class="tg">
                        <span>
                            <span class="b">E-ticket by email</span>
                            <span class="mut sm">Send tickets and receipts to your email address</span>
                        </span>
                        <input
                            type="checkbox"
                            name="email_ticket"
                            value="1"
                            <?= !empty($preferences['email_ticket']) ? 'checked' : '' ?>
                        >
                    </label>

                    <label class="tg">
                        <span>
                            <span class="b">SMS alerts</span>
                            <span class="mut sm">Departure reminders and platform changes</span>
                        </span>
                        <input
                            type="checkbox"
                            name="sms_alerts"
                            value="1"
                            <?= !empty($preferences['sms_alerts']) ? 'checked' : '' ?>
                        >
                    </label>

                    <label class="tg">
                        <span>
                            <span class="b">Promotions</span>
                            <span class="mut sm">Offers and discount codes from RailMY</span>
                        </span>
                        <input
                            type="checkbox"
                            name="promotions"
                            value="1"
                            <?= !empty($preferences['promotions']) ? 'checked' : '' ?>
                        >
                    </label>

                    <div class="language-field">
                        <label class="lbl" for="profileLanguage">Language</label>
                        <select class="in" id="profileLanguage" name="language">
                            <option
                                value="English"
                                <?= $preferences['language'] === 'English' ? 'selected' : '' ?>
                            >
                                English
                            </option>
                            <option
                                value="Bahasa Malaysia"
                                <?= $preferences['language'] === 'Bahasa Malaysia' ? 'selected' : '' ?>
                            >
                                Bahasa Malaysia
                            </option>
                        </select>
                    </div>

                    <noscript>
                        <button class="btn gold" type="submit">Save settings</button>
                    </noscript>
                    <p class="settings-status" id="settingsStatus" role="status"></p>
                </form>
            </section>
        </div>
    </div>
</main>

<div class="modal" id="logoutDialog" hidden>
    <section
        class="dlg"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="logoutTitle"
        aria-describedby="logoutDescription"
    >
        <h2 id="logoutTitle">Log out of RailMY?</h2>
        <p id="logoutDescription">
            Your session will end and you will return to the login page.
            Unsaved changes will be lost.
        </p>

        <div class="row dialog-actions">
            <button class="btn ghost" type="button" id="cancelLogout">
                Stay signed in
            </button>

            <form method="POST" action="logout.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= $escape(csrf_token()) ?>"
                >
                <button class="btn dbg" type="submit">Log out</button>
            </form>
        </div>
    </section>
</div>

<script>
(() => {
    const profileForm = document.getElementById('profileForm');
    const editButton = document.getElementById('editProfileButton');
    const cancelButton = document.getElementById('cancelProfileEdit');
    const profileActions = document.getElementById('profileActions');
    const editableFields = profileForm.querySelectorAll('.profile-editable');

    const setEditing = (editing) => {
        editableFields.forEach((field) => {
            if (field.tagName === 'SELECT') {
                field.disabled = !editing;
            } else {
                field.readOnly = !editing;
            }
        });

        editButton.hidden = editing;
        profileActions.hidden = !editing;
    };

    const originalValues = Array.from(editableFields, (field) => field.value);

    editButton.addEventListener('click', () => {
        setEditing(true);
        editableFields[0].focus();
    });

    cancelButton.addEventListener('click', () => {
        editableFields.forEach((field, index) => {
            field.value = originalValues[index];
        });
        setEditing(false);
    });

    const logoutDialog = document.getElementById('logoutDialog');
    const openLogoutButton = document.getElementById('openLogoutDialog');
    const cancelLogoutButton = document.getElementById('cancelLogout');

    openLogoutButton.addEventListener('click', () => {
        logoutDialog.hidden = false;
        cancelLogoutButton.focus();
    });

    cancelLogoutButton.addEventListener('click', () => {
        logoutDialog.hidden = true;
        openLogoutButton.focus();
    });

    logoutDialog.addEventListener('click', (event) => {
        if (event.target === logoutDialog) {
            logoutDialog.hidden = true;
            openLogoutButton.focus();
        }
    });

    const preferencesForm = document.getElementById('preferencesForm');
    const settingsStatus = document.getElementById('settingsStatus');
    let preferenceTimer;

    preferencesForm.addEventListener('change', () => {
        window.clearTimeout(preferenceTimer);
        settingsStatus.textContent = 'Saving settings…';

        preferenceTimer = window.setTimeout(() => {
            preferencesForm.requestSubmit();
        }, 250);
    });
})();
</script>

<?php require __DIR__ . '/../partials/passenger_footer.php'; ?>
</body>
</html>
