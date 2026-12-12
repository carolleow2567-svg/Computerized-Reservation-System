<?php
// passenger-details.php  -  Step 3: Passenger details
session_start();

// ------------------------------------------------------------
// 1. BOOKING INFO (demo data for now)
//    Later, your teammates' seat-hold page will fill $_SESSION['hold'].
// ------------------------------------------------------------
if (!isset($_SESSION['hold'])) {
    $_SESSION['hold'] = [
        'route' => 'KL Sentral → Ipoh',
        'when'  => 'Thu, 12 Nov 2026 · 09:05 → 11:33',
        'train' => 'ETS 23 ETS Gold',
        'class' => 'Gold',
        'coach' => 'C',
        'seats' => [
            ['id' => 101, 'label' => '4A'],
            ['id' => 102, 'label' => '4B'],
        ],
    ];
}
$hold  = $_SESSION['hold'];
$seats = $hold['seats'];

// ------------------------------------------------------------
// 2. FARE (calculated by PHP, not by the browser)
//    Later you can replace 41.00 with SeatModel::fareFor(...)
// ------------------------------------------------------------
$fare_per_seat = 41.00;
$booking_fee   = 3.00;
$discount      = 0.00;

$base_fare = $fare_per_seat * count($seats);                 // 82.00
$sst       = round(($base_fare - $discount + $booking_fee) * 0.06, 2);  // 5.10
$total     = $base_fare - $discount + $booking_fee + $sst;   // 90.10

// ------------------------------------------------------------
// 3. WHEN THE FORM IS SUBMITTED
// ------------------------------------------------------------
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $names   = $_POST['name'];
    $ics     = $_POST['ic'];
    $ages    = $_POST['age'];
    $genders = $_POST['gender'];
    $email   = trim($_POST['email']);
    $phone   = trim($_POST['phone']);

    // check every passenger
    for ($i = 0; $i < count($seats); $i++) {
        if (trim($names[$i]) == '') {
            $errors['name' . $i] = 'Please enter the full name.';
        }
        if (trim($ics[$i]) == '') {
            $errors['ic' . $i] = 'Please enter IC / passport number.';
        }
        if ($ages[$i] == '' || $ages[$i] < 0 || $ages[$i] > 120) {
            $errors['age' . $i] = 'Enter a valid age.';
        }
        if ($genders[$i] == '') {
            $errors['gender' . $i] = 'Please select gender.';
        }
    }

    // check contact details
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email.';
    }
    if ($phone == '') {
        $errors['phone'] = 'Enter your phone number.';
    }

    // no errors -> save in session and go to payment page
    if (count($errors) == 0) {
        $passengers = [];
        for ($i = 0; $i < count($seats); $i++) {
            $passengers[] = [
                'seat_id' => $seats[$i]['id'],
                'name'    => trim($names[$i]),
                'ic'      => trim($ics[$i]),
                'age'     => (int)$ages[$i],
                'gender'  => $genders[$i],
            ];
        }
        $_SESSION['passengers'] = $passengers;
        $_SESSION['contact'] = ['email' => $email, 'phone' => $phone];

        header('Location: payment.php');
        exit;
    }
}

// ------------------------------------------------------------
// 4. VALUES TO SHOW IN THE FORM
//    After a failed submit -> show what the user typed.
//    First visit -> show the prototype's sample for passenger 1.
// ------------------------------------------------------------
function old($field, $i, $sample = '') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return htmlspecialchars($_POST[$field][$i] ?? '');
    }
    return $i == 0 ? $sample : '';
}
function error($errors, $key) {
    if (isset($errors[$key])) {
        echo '<span class="error">' . $errors[$key] . '</span>';
    }
}
$old_email = $_SERVER['REQUEST_METHOD'] === 'POST' ? htmlspecialchars($_POST['email']) : 'aisyah.rahman@email.com';
$old_phone = $_SERVER['REQUEST_METHOD'] === 'POST' ? htmlspecialchars($_POST['phone']) : '+60 12-345 6789';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Passenger details - RailMY</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap">

<style>
/* ---------- basic ---------- */
* { box-sizing: border-box; }
body {
  margin: 0;
  font-family: 'Figtree', Arial, sans-serif;
  background: #f3f5fa;
  color: #16213a;
  font-size: 13px;
}

/* ---------- top navigation bar ---------- */
.navbar {
  background: #0b2a5b;
  height: 46px;
  padding: 0 40px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.navbar a { color: white; text-decoration: none; font-weight: 600; padding: 8px 10px; border-radius: 6px; }
.navbar a.active { background: #173a73; }
.logo { font-weight: 800; font-size: 15px; margin-right: 20px; }
.user { color: white; font-weight: 700; display: flex; align-items: center; gap: 8px; }
.avatar {
  width: 24px; height: 24px; border-radius: 50%;
  background: #f5a01a; color: #0b2a5b;
  display: flex; align-items: center; justify-content: center;
  font-size: 10px; font-weight: 800;
}

/* ---------- page area ---------- */
.page { max-width: 1000px; margin: 0 auto; padding: 18px 40px 40px; }

/* step bar */
.steps { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
.step {
  font-size: 10px; font-weight: 700; padding: 6px 12px;
  border-radius: 999px; border: 1px solid #cfd8e6;
  background: white; color: #0b2a5b;
}
.step.done { background: #dbe8f7; }
.step.now  { background: #0b2a5b; color: white; border-color: #0b2a5b; }

/* title row */
.title-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
h1 { margin: 0; font-size: 22px; font-weight: 800; color: #0b2a5b; }
.back-btn {
  border: 1px solid #173a73; background: white; color: #0b2a5b;
  font-weight: 600; font-size: 11px; padding: 9px 14px;
  border-radius: 6px; text-decoration: none;
}

/* two columns: form on the left, summary on the right */
.layout { display: grid; grid-template-columns: 1fr 200px; gap: 14px; align-items: start; }

/* ---------- white cards ---------- */
.card {
  background: white; border: 1px solid #cfd8e6;
  border-radius: 8px; padding: 14px; margin-bottom: 14px;
}
.card-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.card-top h2 { margin: 0; font-size: 13px; color: #0b2a5b; display: flex; align-items: center; gap: 7px; }
.number {
  width: 17px; height: 17px; border-radius: 50%;
  background: #0b2a5b; color: white; font-size: 10px;
  display: flex; align-items: center; justify-content: center;
}
.seat-tag {
  font-size: 9px; font-weight: 700; background: #dbe8f7;
  color: #0b2a5b; padding: 3px 8px; border-radius: 999px;
}

/* ---------- form fields ---------- */
.row3 { display: grid; grid-template-columns: 1.1fr 1.1fr 0.9fr; gap: 10px; margin-bottom: 10px; }
.row2 { display: grid; grid-template-columns: 1.1fr 1.1fr; gap: 10px; }
label { display: block; font-size: 10px; font-weight: 700; color: #0b2a5b; margin-bottom: 4px; }
input, select {
  width: 100%; height: 30px; padding: 0 9px;
  border: 1px solid #173a73; border-radius: 6px;
  font-family: 'Figtree', Arial, sans-serif; font-size: 11px;
  background: white; color: #16213a;
}
input::placeholder { color: #8a96ae; }
.gender-box { max-width: 165px; }
.error { display: block; color: #c62828; font-size: 10px; font-weight: 600; margin-top: 3px; }
.hint { font-size: 10px; color: #5b6784; margin: 8px 0 0; }

/* ---------- booking summary (right side) ---------- */
.summary {
  background: white; border: 1px solid #cfd8e6;
  border-radius: 8px; padding: 14px;
}
.summary h3 { margin: 0 0 8px; font-size: 13px; color: #0b2a5b; }
.route { font-size: 14px; font-weight: 800; color: #0b2a5b; }
.when { font-size: 9px; color: #5b6784; margin: 2px 0 10px; }
.line { display: flex; justify-content: space-between; font-size: 10px; padding: 4px 0; }
.line span:first-child { color: #5b6784; }
.line span:last-child { font-weight: 600; }
hr { border: 0; border-top: 1px solid #cfd8e6; margin: 8px 0; }
.total { display: flex; justify-content: space-between; align-items: center; }
.total b { font-size: 10px; color: #0b2a5b; }
.total span { font-size: 17px; font-weight: 800; color: #0b2a5b; }
.note { font-size: 9px; color: #5b6784; margin: 8px 0 12px; }
.pay-btn {
  width: 100%; border: 0; background: #f5a01a; color: #1a1a1a;
  font-family: 'Figtree', Arial, sans-serif; font-weight: 800;
  font-size: 11px; padding: 11px; border-radius: 6px; cursor: pointer;
}

/* ---------- small screens (phone) ---------- */
@media (max-width: 820px) {
  .navbar, .page { padding-left: 14px; padding-right: 14px; }
  .layout, .row3, .row2 { grid-template-columns: 1fr; }
}
</style>
</head>

<body>

<!-- ========== NAVIGATION BAR ========== -->
<div class="navbar">
  <div>
    <a class="logo" href="index.php">RailMY</a>
    <a href="index.php">Home</a>
    <a class="active" href="search.php">Search Trains</a>
    <a href="my-bookings.php">My Bookings</a>
    <a href="help.php">Help</a>
  </div>
  <div class="user"><span class="avatar">AR</span> Aisyah</div>
</div>

<div class="page">

  <!-- ========== STEP BAR ========== -->
  <div class="steps">
  <a class="step done" href="search.php">1 Search</a>
  <a class="step done" href="seats.php">2 Seats</a>
  <span class="step now">3 Passenger details</span>

  <?php if (isset($_SESSION['passengers'])) { ?>
    <a class="step done" href="payment.php">4 Payment</a>
  <?php } else { ?>
    <span class="step">4 Payment</span>
  <?php } ?>

  <span class="step">5 E-ticket</span>
</div>

  <div class="title-row">
    <h1>Passenger details</h1>
    <a class="back-btn" href="seats.php">← Back to seats</a>
  </div>

  <form method="post" action="passenger-details.php">
  <div class="layout">

    <!-- ========== LEFT SIDE: FORMS ========== -->
    <div>

      <!-- one card for each seat -->
      <?php for ($i = 0; $i < count($seats); $i++) { ?>
      <div class="card">
        <div class="card-top">
          <h2><span class="number"><?php echo $i + 1; ?></span> Passenger <?php echo $i + 1; ?></h2>
          <span class="seat-tag">Seat <?php echo $seats[$i]['label']; ?> (Coach <?php echo $hold['coach']; ?>)</span>
        </div>

        <div class="row3">
          <div>
            <label>Full name (as on IC / passport)</label>
            <input type="text" name="name[]" placeholder="e.g. Aisyah binti Rahman"
                   value="<?php echo old('name', $i, 'Aisyah binti Rahman'); ?>">
            <?php error($errors, 'name' . $i); ?>
          </div>
          <div>
            <label>IC / passport number</label>
            <input type="text" name="ic[]" placeholder="e.g. 990101-14-5566"
                   value="<?php echo old('ic', $i, '990101-14-5566'); ?>">
            <?php error($errors, 'ic' . $i); ?>
          </div>
          <div>
            <label>Age</label>
            <input type="number" name="age[]" min="0" max="120"
                   value="<?php echo old('age', $i, '24'); ?>">
            <?php error($errors, 'age' . $i); ?>
          </div>
        </div>

        <div class="gender-box">
          <label>Gender</label>
          <?php $g = old('gender', $i, 'Female'); ?>
          <select name="gender[]">
            <option value="">Select</option>
            <option value="Male"   <?php if ($g == 'Male')   echo 'selected'; ?>>Male</option>
            <option value="Female" <?php if ($g == 'Female') echo 'selected'; ?>>Female</option>
          </select>
          <?php error($errors, 'gender' . $i); ?>
        </div>
      </div>
      <?php } ?>

      <!-- contact details -->
      <div class="card">
        <div class="card-top"><h2>Contact details</h2></div>
        <div class="row2">
          <div>
            <label>Email address</label>
            <input type="email" name="email" value="<?php echo $old_email; ?>">
            <?php error($errors, 'email'); ?>
          </div>
          <div>
            <label>Phone number</label>
            <input type="text" name="phone" value="<?php echo $old_phone; ?>">
            <?php error($errors, 'phone'); ?>
          </div>
        </div>
        <p class="hint">Your e-ticket and booking updates will be sent to these contacts.</p>
      </div>

    </div>

    <!-- ========== RIGHT SIDE: BOOKING SUMMARY ========== -->
    <div class="summary">
      <h3>Booking summary</h3>
      <div class="route"><?php echo $hold['route']; ?></div>
      <div class="when"><?php echo $hold['when']; ?></div>

      <div class="line"><span>Train</span><span><?php echo $hold['train']; ?></span></div>
      <div class="line"><span>Class</span><span><?php echo $hold['class']; ?></span></div>
      <div class="line"><span>Coach &amp; seats</span>
        <span>Coach <?php echo $hold['coach']; ?> · <?php echo implode(', ', array_column($seats, 'label')); ?></span></div>
      <hr>
      <div class="line"><span>Base fare (<?php echo count($seats); ?> x RM <?php echo number_format($fare_per_seat, 2); ?>)</span>
        <span>RM <?php echo number_format($base_fare, 2); ?></span></div>
      <div class="line"><span>Discounts</span><span>RM <?php echo number_format($discount, 2); ?></span></div>
      <div class="line"><span>Booking fee</span><span>RM <?php echo number_format($booking_fee, 2); ?></span></div>
      <div class="line"><span>SST (6%)</span><span>RM <?php echo number_format($sst, 2); ?></span></div>
      <hr>
      <div class="total"><b>Total</b><span>RM <?php echo number_format($total, 2); ?></span></div>
      <p class="note">Promo codes can be applied on the payment page.</p>
      <button type="submit" class="pay-btn">Continue to payment</button>
    </div>

  </div>
  </form>

</div>
</body>
</html>
