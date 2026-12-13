<?php
$escape = static function ($value): string {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

$fullName = trim((string) ($passenger['fullname'] ?? 'Passenger'));
$nameParts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY);
$initials = '';

if (!empty($nameParts)) {
    $firstInitial = function_exists('mb_substr')
        ? mb_substr($nameParts[0], 0, 1, 'UTF-8')
        : substr($nameParts[0], 0, 1);

    $lastName = $nameParts[count($nameParts) - 1];
    $lastInitial = function_exists('mb_substr')
        ? mb_substr($lastName, 0, 1, 'UTF-8')
        : substr($lastName, 0, 1);

    $initials = function_exists('mb_strtoupper')
        ? mb_strtoupper($firstInitial . $lastInitial, 'UTF-8')
        : strtoupper($firstInitial . $lastInitial);
}

$memberSince = !empty($passenger['created_at'])
    ? date('M Y', strtotime($passenger['created_at']))
    : 'Not available';

$homeStationId = $passenger['home_station_id'] ?? '';
$icNumber = trim((string) ($passenger['ic_number'] ?? ''));

if ($icNumber === '') {
    $maskedIcNumber = 'Not provided';
} else {
    $lastFourDigits = mb_substr($icNumber, -4, null, 'UTF-8');
    $maskedIcNumber = '••••••••' . $lastFourDigits;
}

$totalBookings = (int) ($bookingStats['total_bookings'] ?? 0);
$upcomingBookings = (int) ($bookingStats['upcoming_bookings'] ?? 0);
$completedBookings = (int) ($bookingStats['completed_bookings'] ?? 0);
$cancelledBookings = (int) ($bookingStats['cancelled_bookings'] ?? 0);
$totalSpent = 'RM ' . number_format(
    (float) ($bookingStats['total_spent'] ?? 0),
    2
);

$successMessage = (string) ($_SESSION['success'] ?? '');
$errorMessage = (string) ($_SESSION['error'] ?? '');

unset($_SESSION['success'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | RailMY</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link
        rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap"
    >
    <link rel="stylesheet" href="assets/css/passenger-nav.css?v=20261213-2">
    <link rel="stylesheet" href="assets/css/m5-profile.css?v=20261213-2">
</head>
<body class="m5-profile-body">
<?php
$navActive = 'profile';
require __DIR__ . '/../partials/passenger_nav.php';
?>

<main class="m5-profile-page">
    <h1 class="m5-profile-title">My profile</h1>

    <?php if ($successMessage !== ''): ?>
        <div class="m5-profile-toast" role="status">
            <?= $escape($successMessage) ?>
        </div>
    <?php elseif ($errorMessage !== ''): ?>
        <div class="m5-profile-toast error" role="alert">
            <?= $escape($errorMessage) ?>
        </div>
    <?php endif; ?>

    <div class="m5-profile-columns">
        <aside class="m5-profile-left">
            <section class="m5-profile-card">
                <div class="m5-profile-identity">
                    <span class="m5-profile-avatar large">
                        <?= $escape($initials !== '' ? $initials : 'P') ?>
                    </span>

                    <div class="m5-profile-identity-details">
                        <h2><?= $escape($fullName) ?></h2>
                        <p>Member since <?= $escape($memberSince) ?></p>
                        <span class="m5-profile-tag">Passenger account</span>
                    </div>
                </div>
            </section>

            <section class="m5-profile-card" aria-label="Booking statistics">
                <h2 class="m5-profile-section-title">Booking statistics</h2>

                <div class="m5-profile-stat-grid">
                    <div class="m5-profile-stat">
                        <strong><?= $totalBookings ?></strong>
                        <span>Total bookings</span>
                    </div>

                    <div class="m5-profile-stat">
                        <strong><?= $upcomingBookings ?></strong>
                        <span>Upcoming</span>
                    </div>

                    <div class="m5-profile-stat">
                        <strong><?= $completedBookings ?></strong>
                        <span>Completed</span>
                    </div>

                    <div class="m5-profile-stat">
                        <strong><?= $cancelledBookings ?></strong>
                        <span>Cancelled</span>
                    </div>
                </div>

                <div class="m5-profile-total-spent">
                    <span>Total spent</span>
                    <strong><?= $escape($totalSpent) ?></strong>
                </div>

                <a class="m5-profile-button ghost full-width" href="booking-history.php">
                    View booking history
                </a>
            </section>

            <section class="m5-profile-card" aria-label="Account actions">
                <h2 class="m5-profile-section-title">Account</h2>

                <button
                    class="m5-profile-button danger full-width"
                    id="openLogoutDialog"
                    type="button"
                >
                    Log out
                </button>
            </section>
        </aside>

        <div class="m5-profile-right">
            <section class="m5-profile-card" aria-label="Profile information">
                <div class="m5-profile-card-heading">
                    <h2 class="m5-profile-section-title">Profile information</h2>

                    <button
                        class="m5-profile-button ghost"
                        id="editProfileButton"
                        type="button"
                    >
                        Edit profile
                    </button>
                </div>

                <form
                    id="profileForm"
                    class="m5-profile-form"
                    method="POST"
                    action="passenger-profile.php"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= $escape(csrf_token()) ?>"
                    >
                    <input type="hidden" name="action" value="update_profile">

                    <div class="m5-profile-field-grid">
                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="pf1">Full name</label>
                            <input
                                class="m5-profile-input"
                                id="pf1"
                                name="fullname"
                                type="text"
                                maxlength="100"
                                value="<?= $escape($fullName) ?>"
                                data-profile-field
                                readonly
                                required
                            >
                        </div>

                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="pf2">Email address</label>
                            <input
                                class="m5-profile-input"
                                id="pf2"
                                name="email"
                                type="email"
                                maxlength="100"
                                value="<?= $escape($passenger['email'] ?? '') ?>"
                                data-profile-field
                                readonly
                                required
                            >
                        </div>

                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="pf3">Phone number</label>
                            <input
                                class="m5-profile-input"
                                id="pf3"
                                name="phone"
                                type="tel"
                                maxlength="20"
                                value="<?= $escape($passenger['phone'] ?? '') ?>"
                                data-profile-field
                                readonly
                                required
                            >
                        </div>

                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="pf4">Home station</label>
                            <select
                                class="m5-profile-input"
                                id="pf4"
                                name="home_station_id"
                                data-profile-select
                                disabled
                            >
                                <option value="">Select a station</option>
                                <?php foreach ($stations as $station): ?>
                                    <option
                                        value="<?= (int) $station['station_id'] ?>"
                                        <?= (string) $homeStationId === (string) $station['station_id'] ? 'selected' : '' ?>
                                    >
                                        <?= $escape($station['station_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="pf5">IC number</label>
                            <input
                                class="m5-profile-input"
                                id="pf5"
                                type="text"
                                value="<?= $escape($maskedIcNumber) ?>"
                                readonly
                            >
                        </div>
                    </div>

                    <div class="m5-profile-form-actions" id="profileFormActions" hidden>
                        <button class="m5-profile-button gold" type="submit">
                            Save changes
                        </button>

                        <button
                            class="m5-profile-button ghost"
                            id="cancelProfileEdit"
                            type="button"
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </section>

            <section class="m5-profile-card" aria-label="Change password">
                <h2 class="m5-profile-section-title">Change password</h2>

                <form
                    class="m5-profile-form"
                    method="POST"
                    action="passenger-profile.php"
                    autocomplete="off"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= $escape(csrf_token()) ?>"
                    >
                    <input type="hidden" name="action" value="change_password">

                    <div class="m5-profile-field-grid">
                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="current_password">
                                Current password
                            </label>
                            <input
                                class="m5-profile-input"
                                id="current_password"
                                name="current_password"
                                type="password"
                                autocomplete="current-password"
                                required
                            >
                        </div>

                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="new_password">
                                New password
                            </label>
                            <input
                                class="m5-profile-input"
                                id="new_password"
                                name="new_password"
                                type="password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                            <small class="m5-profile-hint">
                                Use at least 8 characters, including a number.
                            </small>
                        </div>

                        <div class="m5-profile-field">
                            <label class="m5-profile-label" for="confirm_password">
                                Confirm new password
                            </label>
                            <input
                                class="m5-profile-input"
                                id="confirm_password"
                                name="confirm_password"
                                type="password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                        </div>
                    </div>

                    <div class="m5-profile-form-actions">
                        <button class="m5-profile-button primary" type="submit">
                            Update password
                        </button>
                    </div>
                </form>
            </section>

            <section class="m5-profile-card" aria-label="Account settings">
                <h2 class="m5-profile-section-title">Account settings</h2>

                <div class="m5-profile-settings">
                    <label class="m5-profile-toggle">
                        <span>
                            <strong>E-ticket by email</strong>
                            <small>Send tickets and receipts to your email address</small>
                        </span>
                        <input type="checkbox" data-preference="email" checked>
                    </label>

                    <label class="m5-profile-toggle">
                        <span>
                            <strong>SMS alerts</strong>
                            <small>Departure reminders and platform changes</small>
                        </span>
                        <input type="checkbox" data-preference="sms">
                    </label>

                    <label class="m5-profile-toggle">
                        <span>
                            <strong>Promotions</strong>
                            <small>Offers and discount codes from RailMY</small>
                        </span>
                        <input type="checkbox" data-preference="promo" checked>
                    </label>
                </div>

                <div class="m5-profile-language">
                    <label class="m5-profile-label" for="profileLanguage">Language</label>
                    <select class="m5-profile-input" id="profileLanguage">
                        <option value="English">English</option>
                        <option value="Bahasa Malaysia">Bahasa Malaysia</option>
                    </select>
                </div>
            </section>
        </div>
    </div>
</main>

<dialog class="m5-profile-dialog" id="logoutDialog" aria-labelledby="logoutDialogTitle">
    <div class="m5-profile-dialog-content">
        <h2 id="logoutDialogTitle">Log out of RailMY?</h2>
        <p>
            Your session will end and you will return to the login page.
            Unsaved changes will be lost.
        </p>

        <div class="m5-profile-dialog-actions">
            <button class="m5-profile-button ghost" id="cancelLogout" type="button">
                Stay signed in
            </button>

            <a class="m5-profile-button danger" href="logout.php">
                Log out
            </a>
        </div>
    </div>
</dialog>

<script>
(() => {
    const profileForm = document.getElementById('profileForm');
    const editButton = document.getElementById('editProfileButton');
    const cancelButton = document.getElementById('cancelProfileEdit');
    const formActions = document.getElementById('profileFormActions');

    const profileFields = profileForm.querySelectorAll('[data-profile-field]');
    const profileSelects = profileForm.querySelectorAll('[data-profile-select]');

    const setProfileEditing = (editing) => {
        profileFields.forEach((field) => {
            field.readOnly = !editing;
        });

        profileSelects.forEach((field) => {
            field.disabled = !editing;
        });

        editButton.hidden = editing;
        formActions.hidden = !editing;
    };

    editButton.addEventListener('click', () => {
        setProfileEditing(true);
    });

    cancelButton.addEventListener('click', () => {
        profileForm.reset();
        setProfileEditing(false);
    });

    const preferenceKey = 'railmy_profile_preferences_<?= (int) $passengerId ?>';
    const defaultPreferences = {
        email: true,
        sms: false,
        promo: true,
        language: 'English'
    };

    let preferences = { ...defaultPreferences };

    try {
        const savedPreferences = JSON.parse(
            localStorage.getItem(preferenceKey) || '{}'
        );

        preferences = {
            ...defaultPreferences,
            ...savedPreferences
        };
    } catch (error) {
        preferences = { ...defaultPreferences };
    }

    const savePreferences = () => {
        try {
            localStorage.setItem(
                preferenceKey,
                JSON.stringify(preferences)
            );
        } catch (error) {
            // Keep the controls usable when browser storage is unavailable.
        }
    };

    document.querySelectorAll('[data-preference]').forEach((toggle) => {
        const preference = toggle.dataset.preference;
        toggle.checked = Boolean(preferences[preference]);

        toggle.addEventListener('change', () => {
            preferences[preference] = toggle.checked;
            savePreferences();
        });
    });

    const languageSelect = document.getElementById('profileLanguage');
    languageSelect.value = preferences.language;

    languageSelect.addEventListener('change', () => {
        preferences.language = languageSelect.value;
        savePreferences();
    });

    const logoutDialog = document.getElementById('logoutDialog');
    const openLogoutButton = document.getElementById('openLogoutDialog');
    const cancelLogoutButton = document.getElementById('cancelLogout');

    openLogoutButton.addEventListener('click', () => {
        logoutDialog.showModal();
    });

    cancelLogoutButton.addEventListener('click', () => {
        logoutDialog.close();
    });
})();
</script>
</body>
</html>
