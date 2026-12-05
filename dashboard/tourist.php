<?php
// dashboard/tourist.php
require_once '../includes/auth_check.php';
check_role(['Tourist']);

require_once '../classes/Database.php';
require_once '../classes/Booking.php';
require_once '../config/app.php';

$database = new Database();
$db = $database->connect();
$bookingObj = new Booking($db);

$myBookings = $bookingObj->getBookingsByUser($_SESSION['user_id']);
$tripTimezone = new DateTimeZone('Asia/Kuala_Lumpur');
$todayMalaysia = (new DateTimeImmutable('now', $tripTimezone))->format('Y-m-d');

$pageTitle = "My Bookings";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">My Island Trips & Bookings</h2>
        <a href="../booking/create.php" class="btn btn-primary fw-bold">+ New Booking</a>
    </div>

    <?php if (isset($_GET['status']) && $_GET['status'] === 'booked'): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <strong>Booking Submitted Successfully!</strong> Your request is now pending review by system administration.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['cancel'])): ?>
        <?php
            $cancelCode = $_GET['cancel'];
            $cancelNotices = [
                'cancelled' => ['success', 'Booking cancelled successfully.'],
                'contact_admin' => ['warning', 'Cancellation is available only until the day before your trip. Since it is now the trip date, contact admin on WhatsApp for assistance.'],
                'awaiting_approval' => ['warning', 'This booking is not awaiting admin approval or eligible for cancellation.'],
                'not_found' => ['danger', 'Booking not found.'],
                'closed' => ['danger', 'This booking can no longer be cancelled.'],
                'invalid' => ['danger', 'Invalid booking.'],
                'failed' => ['danger', 'Booking could not be cancelled.']
            ];
            $cancelNotice = $cancelNotices[$cancelCode] ?? ['danger', 'Booking cancellation failed.'];
        ?>
        <div class="alert alert-<?= $cancelNotice[0] ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($cancelNotice[1]) ?>
            <?php if ($cancelCode === 'contact_admin'): ?>
                <a
                    class="alert-link"
                    href="https://wa.me/<?= rawurlencode(ADMIN_WHATSAPP_NUMBER) ?>?text=<?= rawurlencode('Hello, I need help with cancelling a trip booking.') ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >Message admin on WhatsApp</a>
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white py-3">
            <h5 class="mb-0 fw-bold">Booking History</h5>
        </div>
        <div class="card-body p-0">
            <?php if (!empty($myBookings)): ?>
                <div class="px-3 pt-3 small text-muted">Select a booking row to view its passenger and activity summary.</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Booking ID</th>
                                <th>Departure Date</th>
                                <th>Passengers</th>
                                <th>Admin Approval</th>
                                <th>Trip / Boat Status</th>
                                <th>Current Total</th>
                                <th>Created On</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myBookings as $b): ?>
                                <?php 
                                    $adminStatus = $b['b_admin_approval'] ?? 'Pending';
                                    $tripStatus  = $b['b_status'] ?? 'Pending';
                                    if ($tripStatus === 'Cancelled') {
                                        $adminStatus = 'Cancelled';
                                    }
                                    $hasBoat     = !empty($b['boat_id']) && $b['boat_id'] != 0;
                                    $hasTripGroup = !empty($b['trip_group_id']);
                                    $isTripDay = $b['b_date'] <= $todayMalaysia;
                                    $currentTotalDue = (float)($b['current_total_due'] ?? $b['b_totaloutstandingbalance']);
                                    $isClosedBooking = $tripStatus === 'Cancelled' || $adminStatus === 'Rejected';
                                ?>
                                <tr class="booking-summary-row" tabindex="0" role="button" data-summary-template="booking-summary-<?= (int)$b['booking_id'] ?>" aria-label="View summary for booking BK-<?= (int)$b['booking_id'] ?>">
                                    <td class="fw-bold">#BK-<?= str_pad($b['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                    <td><strong><?= date('d M Y', strtotime($b['b_date'])) ?></strong></td>
                                    <td><span class="badge bg-secondary"><?= htmlspecialchars($b['b_passengercount']) ?> Passenger(s)</span></td>
                                    
                                    <!-- Admin Approval Column -->
                                    <td>
                                        <?php if ($adminStatus === 'Pending'): ?>
                                            <span class="badge bg-warning text-dark">⏳ Awaiting Admin Approval</span>
                                        <?php elseif ($adminStatus === 'Approved'): ?>
                                            <span class="badge bg-success">Approved</span>
                                        <?php elseif ($adminStatus === 'Rejected'): ?>
                                            <span class="badge bg-danger">Rejected</span>
                                            <?php if (!empty($b['b_rejection_reason'])): ?>
                                                <div class="small text-danger mt-1"><strong>Reason:</strong> <?= nl2br(htmlspecialchars($b['b_rejection_reason'])) ?></div>
                                            <?php endif; ?>
                                        <?php elseif ($adminStatus === 'Cancelled'): ?>
                                            <span class="badge bg-danger">Cancelled</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Overall Trip & Boat Status Column -->
                                    <td>
                                        <?php if ($tripStatus === 'Cancelled'): ?>
                                            <span class="badge bg-danger">Cancelled</span>
                                        <?php elseif ($tripStatus === 'Completed'): ?>
                                            <span class="badge bg-secondary">Completed</span>
                                        <?php elseif ($adminStatus === 'Pending'): ?>
                                            <span class="text-muted small">Pending Review</span>
                                        <?php elseif ($adminStatus === 'Rejected'): ?>
                                            <span class="text-muted small">N/A</span>
                                        <?php elseif ($adminStatus === 'Approved' && !$hasBoat): ?>
                                            <span class="badge bg-info text-dark"><?= $hasTripGroup ? 'Grouped - Awaiting Boatman' : 'Approved - Awaiting Trip Group' ?></span>
                                        <?php elseif ($tripStatus === 'Confirmed' && $hasBoat): ?>
                                            <span class="badge bg-primary">⚓ Confirmed & Boat Assigned</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Cancelled</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="fw-semibold">
                                        <?php if ($isClosedBooking): ?>
                                            <span class="text-muted">Not applicable</span>
                                        <?php else: ?>
                                            RM <?= number_format($currentTotalDue, 2) ?>
                                            <?php if (!empty($b['trip_group_top_up_share'])): ?>
                                                <div class="small text-muted">
                                                    <?= !empty($b['trip_group_bill_is_final']) ? 'Final' : 'Estimated' ?>
                                                    group top-up share: RM <?= number_format((float)$b['trip_group_top_up_share'], 2) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($b['trip_group_top_up_share']) && empty($b['trip_group_bill_is_final'])): ?>
                                                <div class="small text-muted">Final amount is set at 12:00 AM on the trip date.</div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted"><?= date('d M Y, h:i A', strtotime($b['created_at'])) ?></td>
                                    <td class="text-end">
                                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                            <?php if ($adminStatus === 'Approved' && $tripStatus === 'Confirmed' && $hasBoat): ?>
                                                <a href="../booking/trip_details.php?booking_id=<?= (int)$b['booking_id'] ?>" class="btn btn-sm btn-outline-primary">Itinerary &amp; Activities</a>
                                            <?php endif; ?>
                                            <?php if ($adminStatus === 'Rejected'): ?>
                                                <a href="../booking/create.php" class="btn btn-sm btn-primary">Rebook</a>
                                            <?php elseif (in_array($adminStatus, ['Pending', 'Approved'], true) && !in_array($tripStatus, ['Cancelled', 'Completed'], true)): ?>
                                                <?php if ($adminStatus === 'Pending' || !$isTripDay): ?>
                                                    <form action="../booking/cancel.php" method="POST" class="d-inline" onsubmit="return confirm('Cancel this trip booking?');">
                                                        <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel Trip</button>
                                                    </form>
                                                <?php else: ?>
                                                    <a
                                                        class="btn btn-sm btn-outline-warning"
                                                        href="https://wa.me/<?= rawurlencode(ADMIN_WHATSAPP_NUMBER) ?>?text=<?= rawurlencode('Hello, I need help with booking BK-' . str_pad((int)$b['booking_id'], 4, '0', STR_PAD_LEFT) . ' on ' . $b['b_date'] . '.') ?>"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                    >Contact Admin</a>
                                                <?php endif; ?>
                                            <?php elseif ($adminStatus !== 'Rejected'): ?>
                                                <span class="text-muted small">Unavailable</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="p-4 text-center text-muted">
                    <p class="mb-2">You have no active trip requests yet.</p>
                    <a href="../booking/create.php" class="btn btn-outline-primary btn-sm">Create Your First Booking</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php require '../includes/booking_summary_modal.php'; ?>
</body>
</html>