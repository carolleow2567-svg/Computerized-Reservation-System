<?php
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/m2_helpers.php';
require_once __DIR__ . '/../app/models/PassengerCheckout.php';

$userId = require_passenger($pdo);
$draft = $_SESSION['booking_draft'] ?? null;
$passengers = $_SESSION['booking_passenger_details'] ?? [];
$checkoutBookingId = isset($_SESSION['checkout_booking_id'])
    ? (int) $_SESSION['checkout_booking_id']
    : null;
$checkoutReference = '';
$previousPaymentFailed = false;

if (!is_array($draft) || !is_array($passengers) || !$passengers) {
    header('Location: passenger-details.php');
    exit;
}

if ($checkoutBookingId !== null) {
    $existing = $pdo->prepare(
        "SELECT booking_reference, booking_status, payment_status
         FROM bookings
         WHERE booking_id = :booking_id AND user_id = :user_id
         LIMIT 1"
    );
    $existing->execute(['booking_id' => $checkoutBookingId, 'user_id' => $userId]);
    $existingStatus = $existing->fetch(PDO::FETCH_ASSOC);

    if (!$existingStatus) {
        unset($_SESSION['checkout_booking_id']);
        $checkoutBookingId = null;
    } elseif ($existingStatus['booking_status'] === 'confirmed' && $existingStatus['payment_status'] === 'paid') {
        header('Location: eticket.php?id=' . $checkoutBookingId);
        exit;
    } else {
        $checkoutReference = (string) $existingStatus['booking_reference'];
        $previousPaymentFailed = $existingStatus['payment_status'] === 'failed';
    }
}

$checkout = new PassengerCheckout($pdo);
$error = $previousPaymentFailed ? 'Your previous demo payment attempt was declined. You may retry while the seat hold is active.' : '';
$paymentFailed = $previousPaymentFailed;
$paymentMethod = 'card';
$demoOutcome = 'success';
$summary = null;

try {
    $summary = $checkout->summary($userId, $draft, $passengers, $checkoutBookingId);
} catch (RuntimeException $e) {
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('Passenger checkout summary error: ' . $e->getMessage());
    $error = 'We could not load your checkout details. Please try again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $summary !== null) {
    csrf_check();

    $paymentMethod = (string) ($_POST['payment_method'] ?? 'card');
    $demoOutcome = (string) ($_POST['demo_outcome'] ?? 'success');
    if (!in_array($paymentMethod, ['card', 'online_banking', 'ewallet'], true)) { $paymentMethod = 'card'; }
    if (!in_array($demoOutcome, ['success', 'fail'], true)) { $demoOutcome = 'success'; }
    $termsAccepted = isset($_POST['terms']) && $_POST['terms'] === '1';

    if (!$termsAccepted) {
        $paymentFailed = false;
        $error = 'Please accept the booking and cancellation terms before continuing.';
    } else {
        try {
            $result = $checkout->process(
                $userId,
                $draft,
                $passengers,
                $checkoutBookingId,
                $paymentMethod,
                $demoOutcome
            );

            if ($result['status'] === 'paid') {
                $bookingId = (int) $result['booking_id'];
                unset(
                    $_SESSION['checkout_booking_id'],
                    $_SESSION['booking_draft'],
                    $_SESSION['booking_passenger_details'],
                    $_SESSION['passenger_details_saved_at']
                );
                $_SESSION['last_booking_id'] = $bookingId;
                header('Location: eticket.php?id=' . $bookingId);
                exit;
            }

            $checkoutBookingId = (int) $result['booking_id'];
            $checkoutReference = (string) $result['booking_reference'];
            $_SESSION['checkout_booking_id'] = $checkoutBookingId;
            $paymentFailed = true;
            $error = 'The simulated payment was declined. No money was collected. Your booking remains unpaid and you may retry while the seat hold is active.';
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Passenger payment error: ' . $e->getMessage());
            $error = 'We could not process this payment attempt. Please try again while your seat hold is active.';
        }
    }
}

$pageTitle = 'Payment';
$pageStyles = ['assets/css/payment.css'];
$step = 4;
$navActive = 'search';
require __DIR__ . '/../app/views/partials/m2_header.php';
?>

<div class="pay-heading">
    <div>
        <h1 class="h1">Payment</h1>
        <p class="mut">Review your booking and choose a demo payment method.</p>
    </div>
    <a class="btn ghost" href="passenger-details.php">&larr; Back to Passenger Details</a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert <?= $paymentFailed ? 'warn' : 'bad' ?>" role="alert">
        <strong><?= $paymentFailed ? 'Payment failed' : 'Unable to continue' ?></strong>
        <p><?= e($error) ?></p>
        <?php if ($paymentFailed && !empty($_SESSION['checkout_booking_id'])): ?>
            <p class="sm">Booking reference: <?= e($checkoutReference) ?></p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($summary === null): ?>
    <section class="card pay-expired">
        <p>Your checkout cannot continue with the current seat hold or passenger details.</p>
        <a class="btn gold" href="train-search.php">Search trains again</a>
    </section>
<?php else: ?>
<div class="pay-layout">
    <div class="pay-main">
        <form id="paymentForm" method="post" action="payment.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="payment_method" id="paymentMethod" value="<?= e($paymentMethod) ?>">

            <section class="card pay-card" aria-labelledby="methodHeading">
                <div class="pay-card-heading">
                    <div>
                        <h2 class="h2" id="methodHeading">Payment Method</h2>
                        <p class="mut sm">Select how you would like to simulate the payment.</p>
                    </div>
                    <span class="pay-secure-label"><span aria-hidden="true">▣</span> Demo checkout</span>
                </div>

                <div class="pay-methods" role="group" aria-label="Choose payment method">
                    <button type="button" class="pay-method is-active" data-method="card" aria-pressed="true">Credit / Debit Card</button>
                    <button type="button" class="pay-method" data-method="online_banking" aria-pressed="false">Online Banking</button>
                    <button type="button" class="pay-method" data-method="ewallet" aria-pressed="false">E-Wallet</button>
                </div>

                <div class="alert warn pay-demo-warning" role="note">
                    <strong>Demonstration only.</strong> Do not enter real card or bank details. Card and account fields below are checked only in your browser; they are not submitted to or stored by RailMY. No real payment will be made.
                </div>

                <div class="pay-panel" data-panel="card">
                    <div class="pay-fields">
                        <div class="pay-field pay-full">
                            <label for="cardNumber">Card Number</label>
                            <input id="cardNumber" type="text" inputmode="numeric" autocomplete="off" placeholder="0000 0000 0000 0000">
                            <small class="pay-field-error" data-error-for="cardNumber"></small>
                        </div>
                        <div class="pay-field pay-full">
                            <label for="cardName">Name on Card</label>
                            <input id="cardName" type="text" autocomplete="off" placeholder="Enter demo cardholder name">
                            <small class="pay-field-error" data-error-for="cardName"></small>
                        </div>
                        <div class="pay-field">
                            <label for="cardExpiry">Expiry Date (MM/YY)</label>
                            <input id="cardExpiry" type="text" inputmode="numeric" autocomplete="off" placeholder="MM/YY">
                            <small class="pay-field-error" data-error-for="cardExpiry"></small>
                        </div>
                        <div class="pay-field">
                            <label for="cardCvv">CVV</label>
                            <input id="cardCvv" type="password" inputmode="numeric" autocomplete="off" placeholder="3 or 4 digits">
                            <small class="pay-field-error" data-error-for="cardCvv"></small>
                        </div>
                    </div>
                </div>

                <div class="pay-panel" data-panel="online_banking" hidden>
                    <div class="pay-field">
                        <label for="bankProvider">Select Your Bank</label>
                        <select id="bankProvider" class="in">
                            <option value="">Choose a bank</option>
                            <option>Maybank2u</option>
                            <option>CIMB Clicks</option>
                            <option>Public Bank</option>
                            <option>RHB Now</option>
                            <option>Bank Islam</option>
                            <option>Hong Leong Connect</option>
                        </select>
                        <small class="pay-field-error" data-error-for="bankProvider"></small>
                    </div>
                    <p class="mut sm pay-method-note">A live system would redirect you to your bank for approval. This project only simulates that step.</p>
                </div>

                <div class="pay-panel" data-panel="ewallet" hidden>
                    <div class="pay-fields">
                        <div class="pay-field">
                            <label for="walletProvider">E-Wallet Provider</label>
                            <select id="walletProvider" class="in">
                                <option value="">Choose an e-wallet</option>
                                <option>Touch 'n Go eWallet</option>
                                <option>GrabPay</option>
                                <option>Boost</option>
                                <option>ShopeePay</option>
                            </select>
                            <small class="pay-field-error" data-error-for="walletProvider"></small>
                        </div>
                        <div class="pay-field">
                            <label for="walletPhone">Registered Phone Number</label>
                            <input id="walletPhone" type="tel" autocomplete="off" placeholder="+60 12-345 6789">
                            <small class="pay-field-error" data-error-for="walletPhone"></small>
                        </div>
                    </div>
                </div>
            </section>

            <section class="card pay-confirm-card">
                <h2 class="h2">Confirm Payment</h2>
                <label class="pay-terms">
                    <input type="checkbox" name="terms" value="1" required>
                    <span>I have reviewed the booking details and agree to the <a href="help-contact.php">booking and cancellation terms</a>.</span>
                </label>

                <div class="pay-demo-control">
                    <label for="demoOutcome">Demo Payment Result</label>
                    <select id="demoOutcome" name="demo_outcome" class="in">
                        <option value="success" <?= $demoOutcome === 'success' ? 'selected' : '' ?>>Payment succeeds</option>
                        <option value="fail" <?= $demoOutcome === 'fail' ? 'selected' : '' ?>>Payment fails</option>
                    </select>
                    <small>This control is for project testing only.</small>
                </div>

                <div class="pay-submit-row">
                    <span class="mut sm">Total due: <strong><?= e(money($summary['total'])) ?></strong></span>
                    <button type="submit" class="btn gold pay-submit">Confirm Payment · <?= e(money($summary['total'])) ?></button>
                </div>
                <p class="pay-privacy-note">RailMY does not receive or store the card number, expiry date, CVV, bank login or e-wallet credentials entered in this demo form.</p>
                <p class="pay-form-error" id="paymentFormError" role="alert" hidden>Please complete the highlighted fields before continuing.</p>
            </section>
        </form>
    </div>

    <aside class="card pay-summary" aria-label="Booking summary">
        <h2 class="h2">Booking Summary</h2>
        <p class="pay-route">
            <?= e($summary['stations'][(int) $draft['from_station_id']] ?? 'Departure') ?>
            <span aria-hidden="true">&rarr;</span>
            <?= e($summary['stations'][(int) $draft['to_station_id']] ?? 'Arrival') ?>
        </p>
        <p class="mut sm"><?= e(date('l, j F Y', strtotime($summary['segment']['dep']))) ?></p>

        <dl class="pay-summary-list">
            <dt>Train</dt><dd><?= e($summary['segment']['train_no']) ?> · <?= e($summary['segment']['name']) ?></dd>
            <dt>Departure</dt><dd><?= e(date('H:i', strtotime($summary['segment']['dep']))) ?></dd>
            <dt>Arrival</dt><dd><?= e(date('H:i', strtotime($summary['segment']['arr']))) ?></dd>
            <dt>Class</dt><dd><?= e($draft['class']) ?></dd>
            <dt>Passengers</dt><dd><?= (int) $summary['passenger_count'] ?></dd>
            <dt>Seats</dt><dd><?= e(implode(', ', $summary['seat_labels'])) ?></dd>
            <dt>Fare per passenger</dt><dd><?= e(money($summary['fare'])) ?></dd>
        </dl>

        <div class="pay-total">
            <span>Total Amount</span>
            <strong><?= e(money($summary['total'])) ?></strong>
        </div>
        <p class="pay-hold-note">
            Seat hold expires at <?= e($summary['hold_expiry'] ? date('H:i', strtotime($summary['hold_expiry'])) : 'the displayed expiry time') ?>.
            Complete the demo payment before the hold expires.
        </p>
    </aside>
</div>
<?php endif; ?>

<script src="assets/js/payment.js" defer></script>
<?php require __DIR__ . '/../app/views/partials/m2_footer.php'; ?>

