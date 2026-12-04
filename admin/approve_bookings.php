<?php
// admin/approve_bookings.php
require_once '../includes/auth_check.php';
check_role(['Admin']);

require_once '../classes/Database.php';
require_once '../classes/Notification.php';

$database = new Database();
$db = $database->connect();

$msg = '';
$msgType = 'info';

if (empty($_SESSION['admin_approval_csrf_token'])) {
    $_SESSION['admin_approval_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['admin_approval_csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $msg = 'Your session expired. Refresh the page and try again.';
        $msgType = 'danger';
    } elseif (!is_string($action)) {
        $msg = 'Invalid booking action.';
        $msgType = 'danger';
    } else {
        $bookingIdRaw = $_POST['booking_id'] ?? null;
        $bookingId = is_scalar($bookingIdRaw) ? filter_var($bookingIdRaw, FILTER_VALIDATE_INT) : false;
        $rejectionReasonRaw = $_POST['rejection_reason'] ?? '';
        $rejectionReason = is_string($rejectionReasonRaw) ? trim($rejectionReasonRaw) : '';

        if (!$bookingId || !in_array($action, ['Approved', 'Rejected'], true)) {
            $msg = 'Invalid booking action.';
            $msgType = 'danger';
        } elseif ($action === 'Rejected' && $rejectionReason === '') {
            $msg = 'Please provide a reason before rejecting this booking.';
            $msgType = 'danger';
        } elseif ($action === 'Rejected' && mb_strlen($rejectionReason, 'UTF-8') > 2000) {
            $msg = 'The rejection reason must be 2000 characters or fewer.';
            $msgType = 'danger';
        } else {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("
                    UPDATE bookings
                    SET b_admin_approval = :admin_status,
                        b_rejection_reason = :rejection_reason
                    WHERE booking_id = :booking_id
                      AND b_admin_approval = 'Pending'
                ");
                $stmt->execute([
                    ':admin_status' => $action,
                    ':rejection_reason' => $action === 'Rejected' ? $rejectionReason : null,
                    ':booking_id' => $bookingId,
                ]);

                if ($stmt->rowCount() > 0) {
                    $notifications = new Notification($db);
                    $notifications->notifyBookingParties(
                        (int)$bookingId,
                        $action === 'Rejected' ? 'Booking rejected' : 'Booking approved',
                        $action === 'Rejected'
                            ? "Booking #BK-{$bookingId} was rejected. See your booking history for the reason."
                            : "Booking #BK-{$bookingId} was approved by an admin.",
                        'admin/approve_bookings.php',
                        [(int)$_SESSION['user_id']]
                    );
                    $db->commit();
                    $msg = $action === 'Rejected'
                        ? "Booking #BK-{$bookingId} rejected. The reason has been saved and will be shown to the tourist or agent."
                        : "Booking #BK-{$bookingId} approved.";
                } else {
                    $db->commit();
                    $msg = "Booking #BK-{$bookingId} was not updated. It may no longer be pending approval.";
                    $msgType = 'warning';
                }
            } catch (Exception $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }
        }
    }
}

// Fetch all bookings awaiting admin approval
$sql = "SELECT b.*, u.u_name, u.u_email, u.u_phonenum 
        FROM bookings b 
        JOIN users u ON b.user_id = u.user_id 
        WHERE b.b_admin_approval = 'Pending' 
        ORDER BY b.created_at DESC";
$stmt = $db->query($sql);
$pendingBookings = $stmt ? $stmt->fetchAll() : [];
$pageTitle = "Admin - Pending Bookings";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">📋 Pending Booking Approvals</h2>
        <a href="../dashboard/admin.php" class="btn btn-outline-secondary btn-sm">⬅ Back to Dashboard</a>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= htmlspecialchars($msgType) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="alert alert-info" role="status">
        All new bookings require manual admin review. After approving bookings, review their trip grouping suggestions before making a combined trip available to boatmen.
    </div>
    <p><a class="btn btn-outline-primary btn-sm mb-3" href="trip_groups.php">Review Trip Grouping Suggestions</a></p>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Trip Date</th>
                            <th>Passengers</th>
                            <th>Outstanding Balance</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pendingBookings)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">No pending bookings waiting for approval.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($pendingBookings as $bk): ?>
                                <tr>
                                    <td><strong>#BK-<?= htmlspecialchars($bk['booking_id']) ?></strong></td>
                                    <td>
                                        <strong><?= htmlspecialchars($bk['u_name']) ?></strong><br>
                                        <small class="text-muted"><?= htmlspecialchars($bk['u_email']) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($bk['u_phonenum'] ?? 'N/A') ?></td>
                                    <td><strong><?= htmlspecialchars($bk['b_date']) ?></strong></td>
                                    <td><?= htmlspecialchars($bk['b_passengercount']) ?> pax</td>
                                    <td>RM <?= number_format($bk['b_totaloutstandingbalance'], 2) ?></td>
                                    <td><span class="badge bg-warning text-dark">Pending Admin Approval</span></td>
                                    <td class="text-end">
                                        <form action="approve_bookings.php" method="POST" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="booking_id" value="<?= $bk['booking_id'] ?>">
                                            <button type="submit" name="action" value="Approved" class="btn btn-sm btn-success me-1">Approve Trip</button>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#rejectBookingModal"
                                                data-booking-id="<?= (int)$bk['booking_id'] ?>"
                                            >Reject</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="rejectBookingModal" tabindex="-1" aria-labelledby="rejectBookingModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="approve_bookings.php" method="POST" id="rejectBookingForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="rejectBookingModalLabel">Confirm booking rejection</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="booking_id" id="rejectBookingId">
                    <input type="hidden" name="action" value="Rejected">
                    <p>Are you sure you want to reject booking <strong id="rejectBookingNumber"></strong>?</p>
                    <label for="rejectionReason" class="form-label">Reason for rejection</label>
                    <textarea
                        class="form-control"
                        id="rejectionReason"
                        name="rejection_reason"
                        rows="4"
                        maxlength="2000"
                        required
                        aria-describedby="rejectionReasonHelp"
                    ></textarea>
                    <div id="rejectionReasonHelp" class="form-text">This reason will be visible to the tourist or agent who made the booking.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep booking</button>
                    <button type="submit" class="btn btn-danger">Confirm rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('rejectBookingModal').addEventListener('show.bs.modal', function (event) {
    const bookingId = event.relatedTarget.getAttribute('data-booking-id');
    document.getElementById('rejectBookingId').value = bookingId;
    document.getElementById('rejectBookingNumber').textContent = '#BK-' + bookingId;
    document.getElementById('rejectionReason').value = '';
});

document.getElementById('rejectBookingForm').addEventListener('submit', function (event) {
    if (!window.confirm('Confirm rejection of this booking? The reason will be shared with the tourist or agent.')) {
        event.preventDefault();
    }
});
</script>
</body>
</html>