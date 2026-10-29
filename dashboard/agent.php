<?php
require_once '../includes/auth_check.php';
check_role(['Agent']);

require_once '../classes/Database.php';
require_once '../classes/Booking.php';

$database = new Database();
$db = $database->connect();
$bookingObj = new Booking($db);
$myBookings = $bookingObj->getBookingsByUser($_SESSION['user_id']);

$pageTitle = "Agent Portal";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Agent Dashboard</h2>
        <a href="../booking/create.php" class="btn btn-success">+ New Client Booking</a>
    </div>

    <?php if (isset($_GET['cancel'])): ?>
        <?php
            $cancelNotices = [
                'cancelled' => ['success', 'Booking cancelled successfully.'],
                'contact_admin' => ['warning', 'Please contact admin.'],
                'not_found' => ['danger', 'Booking not found.'],
                'closed' => ['danger', 'This booking can no longer be cancelled.'],
                'invalid' => ['danger', 'Invalid booking.'],
                'failed' => ['danger', 'Booking could not be cancelled.']
            ];
            $cancelNotice = $cancelNotices[$_GET['cancel']] ?? ['danger', 'Booking cancellation failed.'];
        ?>
        <div class="alert alert-<?= $cancelNotice[0] ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($cancelNotice[1]) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white"><h5 class="mb-0">Client Trip Bookings</h5></div>
        <div class="card-body p-0">
            <?php if (!empty($myBookings)): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr>
                            <th>Booking ID</th><th>Departure Date</th><th>Passengers</th><th>Status</th><th class="text-end">Action</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($myBookings as $b): ?>
                            <?php $tripStatus = $b['b_status'] ?? 'Pending'; ?>
                            <tr>
                                <td class="fw-bold">#BK-<?= str_pad((int)$b['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                <td><?= date('d M Y', strtotime($b['b_date'])) ?></td>
                                <td><?= (int)$b['b_passengercount'] ?> Passenger(s)</td>
                                <td><?= htmlspecialchars($b['b_admin_approval'] ?? 'Pending') ?> / <?= htmlspecialchars($tripStatus) ?></td>
                                <td class="text-end">
                                    <?php if (!in_array($tripStatus, ['Cancelled', 'Completed'], true)): ?>
                                        <form action="../booking/cancel.php" method="POST" class="d-inline" onsubmit="return confirm('Cancel this trip booking?');">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Cancel Trip</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">Unavailable</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="p-4 text-center text-muted">
                    No trip bookings yet. <a href="../booking/create.php">Create a booking</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>