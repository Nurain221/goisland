<?php
// admin/approve_bookings.php
require_once '../includes/auth_check.php';
check_role(['Admin']);

require_once '../classes/Database.php';

$database = new Database();
$db = $database->connect();

$msg = '';

// Handle Admin Action (Approve / Reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'], $_POST['action'])) {
    $bookingId = (int)$_POST['booking_id'];
    $action = $_POST['action']; // 'Approved' or 'Rejected'

    if (in_array($action, ['Approved', 'Rejected'])) {
        $stmt = $db->prepare("UPDATE bookings SET b_admin_approval = :admin_status WHERE booking_id = :booking_id");
        if ($stmt->execute([':admin_status' => $action, ':booking_id' => $bookingId])) {
            $msg = "Booking #BK-{$bookingId} marked as '{$action}' by Admin.";
        } else {
            $msg = "Failed to update admin approval status.";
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
        <a href="../admin/admin.php" class="btn btn-outline-secondary btn-sm">⬅ Back to Dashboard</a>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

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
                                            <input type="hidden" name="booking_id" value="<?= $bk['booking_id'] ?>">
                                            <button type="submit" name="action" value="Approved" class="btn btn-sm btn-success me-1">Approve Trip</button>
                                            <button type="submit" name="action" value="Cancelled" class="btn btn-sm btn-outline-danger">Reject</button>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>