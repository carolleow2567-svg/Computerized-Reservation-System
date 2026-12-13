<?php
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/m2_helpers.php';
require_once __DIR__ . '/../app/models/SeatModel.php';

$userId = require_passenger($pdo);
$seatModel = new SeatModel($pdo);
$draft = $_SESSION['booking_draft'] ?? null;
$fatal = '';
$errors = [];
$formPassengers = [];
$passengerCount = 0;
$segment = null;
$stations = [];
$farePerPassenger = 0.0;
$holdExpiry = null;
$minutesRemaining = 0;
$seatLabels = [];

if (
    !is_array($draft) ||
    empty($draft['schedule_id']) ||
    empty($draft['from_station_id']) ||
    empty($draft['to_station_id']) ||
    empty($draft['class']) ||
    !isset($draft['from_seq'], $draft['to_seq']) ||
    empty($draft['seat_ids']) ||
    !is_array($draft['seat_ids'])
) {
    $fatal = 'Your seat selection session is missing. Please search for a train and select your seats again.';
} else {
    $passengerCount = filter_var($draft['passengers'] ?? null, FILTER_VALIDATE_INT);
    $seatIds = array_values(array_unique(array_filter(
        array_map('intval', $draft['seat_ids']),
        static fn($id) => $id > 0
    )));
    $seatLabels = is_array($draft['seat_labels'] ?? null) ? $draft['seat_labels'] : [];

    if (
        $passengerCount === false ||
        $passengerCount < 1 ||
        $passengerCount > MAX_PASSENGERS ||
        count($seatIds) !== $passengerCount
    ) {
        $fatal = 'The booking details are incomplete. Please select your seats again.';
    } else {
        try {
            $segment = $seatModel->segment(
                (int) $draft['schedule_id'],
                (int) $draft['from_station_id'],
                (int) $draft['to_station_id']
            );
            $farePerPassenger = $seatModel->fareFor(
                (int) $draft['schedule_id'],
                (int) $draft['from_station_id'],
                (int) $draft['to_station_id'],
                (string) $draft['class']
            ) ?? 0.0;

            if (!$segment || $farePerPassenger <= 0) {
                $fatal = 'This train is no longer available for your journey. Please search again.';
            } else {
                $stationQuery = $pdo->prepare(
                    'SELECT station_id, station_name
                     FROM stations
                     WHERE station_id IN (?, ?)'
                );
                $stationQuery->execute([
                    (int) $draft['from_station_id'],
                    (int) $draft['to_station_id']
                ]);
                foreach ($stationQuery->fetchAll(PDO::FETCH_ASSOC) as $station) {
                    $stations[(int) $station['station_id']] = $station['station_name'];
                }

                $placeholders = implode(',', array_fill(0, count($seatIds), '?'));
                $holdQuery = $pdo->prepare(
                    "SELECT COUNT(DISTINCT seat_id) AS held_count,
                            MIN(hold_expires_at) AS hold_expiry
                     FROM seat_allocations
                     WHERE schedule_id = ?
                       AND user_id = ?
                       AND allocation_status = 'held'
                       AND hold_expires_at > NOW()
                       AND from_seq = ?
                       AND to_seq = ?
                       AND seat_id IN ($placeholders)"
                );
                $holdQuery->execute([
                    (int) $draft['schedule_id'],
                    $userId,
                    (int) $draft['from_seq'],
                    (int) $draft['to_seq'],
                    ...$seatIds
                ]);
                $hold = $holdQuery->fetch(PDO::FETCH_ASSOC) ?: [];

                if ((int) ($hold['held_count'] ?? 0) !== $passengerCount || empty($hold['hold_expiry'])) {
                    unset($_SESSION['booking_draft'], $_SESSION['booking_passenger_details']);
                    $fatal = 'Your seat hold has expired or is no longer valid. Please choose your seats again.';
                } else {
                    $holdExpiry = $hold['hold_expiry'];
                    $minutesRemaining = max(0, (int) ceil((strtotime($holdExpiry) - time()) / 60));
                }
            }
        } catch (Throwable $e) {
            error_log('Passenger details page: ' . $e->getMessage());
            $fatal = 'We could not load your booking details. Please try again.';
        }
    }
}

if ($fatal === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $submitted = $_POST['passengers'] ?? null;

    if (!is_array($submitted) || count($submitted) !== $passengerCount) {
        $errors['general'] = 'Please provide details for each selected passenger.';
    } else {
        $cleanPassengers = [];
        $length = static function (string $value): int {
            return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        };

        for ($i = 0; $i < $passengerCount; $i++) {
            $row = is_array($submitted[$i] ?? null) ? $submitted[$i] : [];
            $name = trim((string) ($row['name'] ?? ''));
            $email = trim((string) ($row['email'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $ic = trim((string) ($row['ic'] ?? ''));

            if ($name === '' || $email === '' || $phone === '' || $ic === '') {
                $errors[$i] = 'Complete all four fields for this passenger.';
            } elseif (
                $length($name) > 100 ||
                $length($email) > 100 ||
                $length($phone) > 20 ||
                $length($ic) > 30
            ) {
                $errors[$i] = 'One or more fields exceed the permitted length.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[$i] = 'Enter a valid email address for this passenger.';
            } else {
                $cleanPassengers[$i] = [
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'ic' => $ic
                ];
            }
        }

        $formPassengers = $submitted;
        if (!$errors && count($cleanPassengers) === $passengerCount) {
            // M3 payment/booking persistence is not part of this page yet.
            // Keep validated passenger data in the active session draft for the next step.
            $_SESSION['booking_passenger_details'] = $cleanPassengers;
            $_SESSION['passenger_details_saved_at'] = time();
            header('Location: payment.php');
            exit;
        }
    }
}

$accountDetails = [];

if ($fatal === '') {
    try {
        $accountQuery = $pdo->prepare(
            "
                SELECT full_name, email, phone_number
                FROM users
                WHERE user_id = :user_id
                  AND role = 'passenger'
                LIMIT 1
            "
        );
        $accountQuery->execute(['user_id' => $userId]);
        $accountDetails = $accountQuery->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $exception) {
        error_log('Passenger account details lookup: ' . $exception->getMessage());
        $accountDetails = [];
    }
}

if ($fatal === '' && !$formPassengers) {
    $savedDetails = $_SESSION['booking_passenger_details'] ?? [];

    if (is_array($savedDetails) && count($savedDetails) === $passengerCount) {
        $formPassengers = $savedDetails;
    } else {
        // Do not assume that the account holder is travelling.
        for ($i = 0; $i < $passengerCount; $i++) {
            $formPassengers[$i] = [
                'name' => '',
                'email' => '',
                'phone' => '',
                'ic' => '',
            ];
        }
    }
}

$detailsSaved = $fatal === ''
    && !$errors
    && is_array($_SESSION['booking_passenger_details'] ?? null)
    && count($_SESSION['booking_passenger_details']) === $passengerCount;

$pageTitle = 'Passenger Details';
$pageStyles = ['assets/css/passenger-details.css'];
$step = 3;
$navActive = 'search';
require __DIR__ . '/../app/views/partials/m2_header.php';
?>

<?php if ($fatal !== ''): ?>
    <section class="card pd-message-card">
        <div class="alert bad" role="alert"><?= e($fatal) ?></div>
        <a class="btn gold" href="train-search.php">Back to Train Search</a>
    </section>
<?php else: ?>
    <?php if (isset($_GET['saved']) && $_GET['saved'] === '1'): ?>
        <div class="alert info" role="status">
            Passenger details have been saved for this booking. Continue to Payment to complete the checkout.
        </div>
    <?php endif; ?>

    <?php if (!empty($errors['general'])): ?>
        <div class="alert bad" role="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <div class="pd-heading">
        <div>
            <h1 class="h1">Passenger Details</h1>
            <p class="mut">Enter the information for every passenger travelling on this booking.</p>
        </div>
        <span class="tag warn"><?= (int) $minutesRemaining ?> min seat hold remaining</span>
    </div>

    <div class="pd-layout">
        <section class="card pd-passenger-card">
            <div class="pd-card-heading">
                <h2 class="h2">Passenger Information</h2>
                <p class="mut sm">
                    Fields marked with * are required. Enter the details of each person travelling.
                </p>
            </div>

            <form method="POST" action="passenger-details.php" class="pd-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div
                    class="pd-account-option"
                    data-account-name="<?= e($accountDetails['full_name'] ?? '') ?>"
                    data-account-email="<?= e($accountDetails['email'] ?? '') ?>"
                    data-account-phone="<?= e($accountDetails['phone_number'] ?? '') ?>"
                >
                    <label for="use_account_details">
                        <input
                            type="checkbox"
                            id="use_account_details"
                        >
                        <span>
                            <strong>I am also travelling on this booking</strong>
                            <small>Use my account details for Passenger 1. You can still edit the information.</small>
                        </span>
                    </label>
                </div>

                <?php for ($i = 0; $i < $passengerCount; $i++):
                    $passenger = is_array($formPassengers[$i] ?? null) ? $formPassengers[$i] : [];
                ?>
                    <fieldset class="pd-passenger">
                        <legend>Passenger <?= $i + 1 ?><?= $i === 0 ? ' · Lead Passenger' : '' ?></legend>
                        <?php if (!empty($errors[$i])): ?>
                            <p class="pd-error" role="alert"><?= e($errors[$i]) ?></p>
                        <?php endif; ?>

                        <div class="pd-fields">
                            <div class="pd-field">
                                <label for="passenger_name_<?= $i ?>">Full Name *</label>
                                <input
    class="in"
    type="text"
    id="passenger_name_<?= $i ?>"
    name="passengers[<?= $i ?>][name]"
    maxlength="100"
    autocomplete="name"
    required
    value="<?= e($passenger['name'] ?? '') ?>"
>
                            </div>
                            <div class="pd-field">
                                <label for="passenger_email_<?= $i ?>">Email Address *</label>
                                <input
    class="in"
    type="email"
    id="passenger_email_<?= $i ?>"
    name="passengers[<?= $i ?>][email]"
    maxlength="100"
    autocomplete="email"
    required
    value="<?= e($passenger['email'] ?? '') ?>"
>
                            </div>
                            <div class="pd-field">
                                <label for="passenger_phone_<?= $i ?>">Phone Number *</label>
                                <input
    class="in"
    type="tel"
    id="passenger_phone_<?= $i ?>"
    name="passengers[<?= $i ?>][phone]"
    maxlength="20"
    autocomplete="tel"
    required
    value="<?= e($passenger['phone'] ?? '') ?>"
>
                            </div>
                            <div class="pd-field">
                                <label for="passenger_ic_<?= $i ?>">NRIC / Passport Number *</label>
                                <input
    class="in"
    type="text"
    id="passenger_ic_<?= $i ?>"
    name="passengers[<?= $i ?>][ic]"
    maxlength="30"
    autocomplete="off"
    required
    value="<?= e($passenger['ic'] ?? '') ?>"
>
                            </div>
                        </div>
                    </fieldset>
                <?php endfor; ?>

                <div class="pd-actions">
                    <a class="btn ghost" href="seat-selection.php?<?= e(http_build_query([
                        'schedule_id' => (int) $draft['schedule_id'],
                        'date' => substr($segment['dep'], 0, 10),
                        'from' => (int) $draft['from_station_id'],
                        'to' => (int) $draft['to_station_id'],
                        'n' => (int) $passengerCount,
                        'class' => (string) $draft['class']
                    ])) ?>">Back to Seat Selection</a>
                    <button class="btn gold" type="submit">Save &amp; Continue to Payment</button>
                </div>
            </form>
        </section>

        <aside class="card pd-summary">
            <h2 class="h2">Journey Summary</h2>
            <p class="pd-route">
                <?= e($stations[(int) $draft['from_station_id']] ?? 'Departure') ?>
                <span aria-hidden="true">→</span>
                <?= e($stations[(int) $draft['to_station_id']] ?? 'Arrival') ?>
            </p>
            <p class="mut sm"><?= e(date('D, j M Y', strtotime($segment['dep']))) ?></p>

            <dl class="pd-summary-list">
                <dt>Train</dt><dd><?= e($segment['train_no']) ?> · <?= e($segment['name']) ?></dd>
                <dt>Departure</dt><dd><?= e(date('H:i', strtotime($segment['dep']))) ?></dd>
                <dt>Arrival</dt><dd><?= e(date('H:i', strtotime($segment['arr']))) ?></dd>
                <dt>Class</dt><dd><?= e($draft['class']) ?></dd>
                <dt>Passengers</dt><dd><?= (int) $passengerCount ?></dd>
                <dt>Selected Seats</dt><dd><?= e(implode(', ', $seatLabels)) ?></dd>
                <dt>Fare per Passenger</dt><dd><?= e(money($farePerPassenger)) ?></dd>
            </dl>

            <div class="pd-total">
                <span>Estimated Total Fare</span>
                <strong><?= e(money($farePerPassenger * $passengerCount)) ?></strong>
            </div>

            <p class="pd-hold-note">Your selected seats remain held only until the displayed hold period expires.</p>

            <?php if ($detailsSaved): ?>
                <a class="btn gold wide" href="payment.php">Continue to Payment</a>
            <?php else: ?>
                <button class="btn gold wide" type="button" disabled>Save passenger details to continue</button>
            <?php endif; ?>
            <p class="pd-pending-note">Your passenger details are stored temporarily in this session. The booking will only be created and confirmed after a successful demo payment.</p>
        </aside>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const accountOption = document.querySelector('.pd-account-option');
    const accountToggle = document.getElementById('use_account_details');

    if (!accountOption || !accountToggle) {
        return;
    }

    const accountValues = {
        name: accountOption.dataset.accountName || '',
        email: accountOption.dataset.accountEmail || '',
        phone: accountOption.dataset.accountPhone || ''
    };

    const firstPassengerFields = {
        name: document.getElementById('passenger_name_0'),
        email: document.getElementById('passenger_email_0'),
        phone: document.getElementById('passenger_phone_0')
    };

    accountToggle.addEventListener('change', function () {
        Object.entries(firstPassengerFields).forEach(function ([fieldName, field]) {
            if (!field) {
                return;
            }

            if (accountToggle.checked && accountValues[fieldName] !== '') {
                field.value = accountValues[fieldName];
                return;
            }

            if (!accountToggle.checked && field.value === accountValues[fieldName]) {
                field.value = '';
            }
        });
    });
});
</script>

<?php require __DIR__ . '/../app/views/partials/m2_footer.php'; ?>
