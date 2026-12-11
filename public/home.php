<?php

session_start();

// Protect this page: passenger must be logged in
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'passenger'
) {
    header('Location: login.php');
    exit;
}

$fullName = $_SESSION['full_name'] ?? $_SESSION['user_name'] ?? 'Passenger';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Passenger Home - CRS</title>

    <link rel="stylesheet" href="assets/css/auth.css">
    <link rel="stylesheet" href="assets/css/passenger-nav.css">
</head>

<body class="home-page">
    <?php $navActive = 'home'; require __DIR__ . '/../app/views/partials/passenger_nav.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="home-container">

        <!-- WELCOME SECTION -->
        <section class="welcome-card">

            <h1>
                Welcome, <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>!
            </h1>

            <p>
                You are successfully logged in to the
                Computerized Reservation System.
            </p>

            <p>
                <strong>Ready for your next journey?</strong>
                Explore the passenger dashboard below.
            </p>

        </section>

        <!-- DASHBOARD -->
        <h2 class="dashboard-title">
            Passenger Dashboard
        </h2>

        <div class="dashboard-grid">

            <a class="dashboard-card" href="train-search.php" style="text-decoration:none;color:inherit;display:block;">
                <h3>Train Schedules</h3>

                <p>
                    Check available train schedules
                    and plan your journey.
                </p>
            </a>

            <a class="dashboard-card" href="booking-history.php" style="text-decoration:none;color:inherit;display:block;">
                <h3>My Bookings</h3>

                <p>
                    Manage your train reservations
                    and booking information.
                </p>
            </a>

            <a class="dashboard-card" href="passenger-profile.php" style="text-decoration:none;color:inherit;display:block;">
                <h3>My Profile</h3>

                <p>
                    View your passenger account
                    and personal information.
                </p>
            </a>

        </div>

    </main>

    <!-- FOOTER -->
    <footer class="home-footer">

        <p>
            &copy; <?= date('Y') ?>
            Computerized Reservation System.
        </p>

    </footer>

<?php require __DIR__ . '/../app/views/partials/passenger_footer.php'; ?>
</body>
</html>
