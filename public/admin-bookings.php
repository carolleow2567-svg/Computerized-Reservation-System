<?php

require_once __DIR__ . '/../app/helpers/m7_admin_guard.php';

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/controllers/BookingController.php';

$controller = new BookingController($pdo);

$search = trim($_GET['search'] ?? '');
$search = mb_substr($search, 0, 100);

$statusFilter = $_GET['status'] ?? '';
$paymentFilter = $_GET['payment_status'] ?? '';
$dateFilter = $_GET['departure_date'] ?? '';

$allowedStatuses = ['pending', 'confirmed', 'cancelled'];
$allowedPaymentStatuses = ['unpaid', 'paid', 'failed', 'refunded'];

// Validate filter values.
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

if (!in_array($paymentFilter, $allowedPaymentStatuses, true)) {
    $paymentFilter = '';
}

// Accept only a valid YYYY-MM-DD date.
if (
    $dateFilter !== '' &&
    (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter) ||
        !DateTime::createFromFormat('!Y-m-d', $dateFilter)
    )
) {
    $dateFilter = '';
}

$perPage = 20;
$requestedPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;

$filters = [
    'search' => $search,
    'status' => $statusFilter,
    'payment_status' => $paymentFilter,
    'departure_date' => $dateFilter,
];

[$bookings, $totalBookings, $currentPage, $totalPages] =
    $controller->listPage($filters, $requestedPage, $perPage);

// Query string (without "page") reused by the pagination links.
$pageQuery = http_build_query(array_filter($filters, fn($v) => $v !== ''));

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Bookings | CRS Admin</title>

    <link rel="stylesheet" href="assets/css/m7.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/m7.css') ?>">

</head>

<body>

<?php
$adminActive = 'bookings';
$adminCrumb  = 'Manage Bookings';
require __DIR__ . '/../app/views/partials/admin_start.php';
?>

    <?php if (!empty($_SESSION['success'])): ?>
        <div class="success-message">
            <?= e($_SESSION['success']) ?>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['error'])): ?>
        <div class="error-message">
            <?= e($_SESSION['error']) ?>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <header class="page-header">
        <div>
            <h1>Manage Bookings</h1>
            <p>View and manage passenger reservations.</p>
        </div>
    </header>

    <section class="table-section" aria-label="Search and filters">
        <form method="get" action="admin-bookings.php" class="toolbar">
            <div class="grow">
                <label for="fSearch">Search</label>
                <input id="fSearch" name="search" type="search" autocomplete="off"
                    value="<?= e($search) ?>" maxlength="100"
                    placeholder="Reference, passenger, email or train">
            </div>
            <div>
                <label for="fStatus">Booking status</label>
                <select id="fStatus" name="status">
                    <option value="">All</option>
                    <?php foreach ($allowedStatuses as $status): ?>
                        <option value="<?= e($status) ?>"<?= $status === $statusFilter ? ' selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="fPayment">Payment status</label>
                <select id="fPayment" name="payment_status">
                    <option value="">All</option>
                    <?php foreach ($allowedPaymentStatuses as $payment): ?>
                        <option value="<?= e($payment) ?>"<?= $payment === $paymentFilter ? ' selected' : '' ?>><?= e(ucfirst($payment)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="fDate">Departure date</label>
                <input id="fDate" name="departure_date" type="date" value="<?= e($dateFilter) ?>">
            </div>
            <a href="admin-bookings.php" class="btn-secondary" id="fClear">Clear</a>
        </form>
        <div class="filter-count"><span id="fShown"><?= (int)$totalBookings ?></span> booking(s) found</div>
    </section>

    <section class="table-section card-flush" aria-label="Booking records">

        <div class="table-heading">
            <h2>Booking Records</h2>
            <span>Total Bookings: <?= (int)$totalBookings ?></span>
        </div>

        <div class="table-wrapper">

            <table id="recordTable">

                <thead>
                    <tr>
                        <th>Booking Ref.</th>
                        <th>Passenger</th>
                        <th>Train</th>
                        <th>Route</th>
                        <th data-sortable>Departs</th>
                        <th>Seats-Coach Class</th>
                        <th>Payment</th>
                        <th>Booking</th>
                        <th>Refund</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($bookings)): ?>

                    <tr>
                        <td colspan="10" class="empty">
                            No booking records found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($bookings as $booking): ?>

                        <tr data-status="<?= e($booking['booking_status']) ?>"
                            data-payment="<?= e($booking['payment_status']) ?>"
                            data-date="<?= e(date('Y-m-d', strtotime($booking['departure_datetime']))) ?>">

                            <td class="b">
                                <?= e($booking['booking_reference']) ?>
                            </td>

                            <td>
                                <?php if (!empty($booking['passenger_details'])): ?>

                                    <?= e($booking['passenger_details']) ?>

                                    <br>

                                    <small>
                                        <?= (int)$booking['passenger_count'] ?>
                                        passenger(s)
                                    </small>

                                <?php else: ?>

                                    <span><?= e($booking['account_holder'] ?? 'Unknown account holder') ?></span>
                                    <br>
                                    <small>Account holder · Passenger record unavailable</small>

                                <?php endif; ?>
                            </td>

                            <td>
                                <?= e($booking['train_number']) ?><br>
                                <?= e($booking['train_name']) ?>
                            </td>

                            <td>
                                <?= e($booking['origin_name']) ?>
                                <br>&nbsp;→
                                <?= e($booking['destination_name']) ?>
                            </td>

                            <td data-value="<?= e($booking['departure_datetime']) ?>">
                                <?php if ($booking): ?>
                                    <?= e(date('H:i', strtotime($booking['departure_datetime']))) ?>
                                    <br><small><?= e(date('d M Y', strtotime($booking['departure_datetime']))) ?></small>
                                <?php else: ?>
                                    <span class="mut">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= !empty($booking['seat_details']) ? e($booking['seat_details']) : 'Not assigned' ?>
                            </td>

                            <td>
                                <span class="schedule-status pay-<?= e($booking['payment_status']) ?>">
                                    <?= e(ucfirst($booking['payment_status'])) ?>
                                </span>
                            </td>

                            <td>
                                <span class="schedule-status <?= e($booking['booking_status']) ?>">
                                    <?= e(ucfirst($booking['booking_status'])) ?>
                                </span>
                            </td>

                            <td>
                                <?= e(number_format((float)$booking['refund_amount'], 2)) ?>
                            </td>

                            <td>
                                <div class="row-actions">
                                <a
                                    href="admin-booking-edit.php?id=<?= (int)$booking['booking_id'] ?>"
                                    class="btn-view">
                                    View
                                </a>

                                <a
                                    href="admin-booking-edit.php?id=<?= (int)$booking['booking_id'] ?>"
                                    class="btn-edit">
                                    Edit
                                </a>

                                <?php if ($booking['booking_status'] !== 'cancelled'): ?>
                                    <a
                                        href="admin-booking-edit.php?id=<?= (int)$booking['booking_id'] ?>&action=cancel"
                                        class="btn-edit danger">
                                        Cancel
                                    </a>
                                <?php endif; ?>
                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Booking pages" style="display:flex;gap:.5rem;justify-content:center;padding:1rem;">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="admin-bookings.php?<?= e($pageQuery . ($pageQuery !== '' ? '&' : '') . 'page=' . $i) ?>"
                       class="<?= $i === $currentPage ? 'btn-primary' : 'btn-secondary' ?>"
                       <?= $i === $currentPage ? 'aria-current="page"' : '' ?>><?= $i ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>

    </section>

    <script>
// Click a header marked data-sortable to sort the table by that column.
(function () {
    document.querySelectorAll('th[data-sortable]').forEach(function (th) {
        th.setAttribute('data-sort', 'none');
        th.tabIndex = 0;

        function sort() {
            var table = th.closest('table');
            var tbody = table.tBodies[0];
            var col = th.cellIndex;
            var dir = th.getAttribute('data-sort') === 'asc' ? 'desc' : 'asc';

            table.querySelectorAll('th[data-sortable]').forEach(function (h) {
                h.setAttribute('data-sort', 'none');
            });
            th.setAttribute('data-sort', dir);

            var rows = Array.prototype.slice.call(tbody.rows).filter(function (r) {
                return r.cells.length > col;      // skip the "no records" row
            });

            function val(row) {
                var c = row.cells[col];
                return (c.getAttribute('data-value') || c.textContent).trim();
            }

            rows.sort(function (a, b) {
                var r = val(a).localeCompare(val(b), undefined, {numeric: true, sensitivity: 'base'});
                return dir === 'asc' ? r : -r;
            });

            rows.forEach(function (r) { tbody.appendChild(r); });
        }

        th.addEventListener('click', sort);
        th.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(); }
        });
    });
})();
</script>

<script>
// Automatically apply booking filters when a filter value changes.
(function () {
    var form = document.querySelector('form.toolbar');
    if (!form) { return; }
    var search = form.querySelector('[name="search"]');
    var timer;
    form.querySelectorAll('select, input[type="date"]').forEach(function (field) {
        field.addEventListener('change', function () { form.requestSubmit(); });
    });
    if (search) {
        search.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(function () { form.requestSubmit(); }, 400);
        });
    }
})();
</script>

<?php require __DIR__ . '/../app/views/partials/admin_end.php'; ?>
