<?php
// dashboard/tourist.php
require_once '../includes/auth_check.php';
check_role(['Tourist']);

require_once '../classes/Database.php';
require_once '../classes/Booking.php';

$database = new Database();
$db = $database->connect();
$bookingObj = new Booking($db);

$myBookings = $bookingObj->getBookingsByUser($_SESSION['user_id']);

$pageTitle = "My Bookings";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">My Island Trips & Bookings</h2>
        <a href="../booking/create.php" class="btn btn-primary fw-bold">+ New Booking Request</a>
    </div>

    <?php if (isset($_GET['status']) && $_GET['status'] === 'booked'): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <strong>Booking Submitted Successfully!</strong> Your request is now pending review by system administration.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white py-3">
            <h5 class="mb-0 fw-bold">Booking History</h5>
        </div>
        <div class="card-body p-0">
            <?php if (!empty($myBookings)): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Booking ID</th>
                                <th>Departure Date</th>
                                <th>Passengers</th>
                                <th>Admin Approval</th>
                                <th>Trip / Boat Status</th>
                                <th>Created On</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myBookings as $b): ?>
                                <?php 
                                    $adminStatus = $b['b_admin_approval'] ?? 'Pending';
                                    $tripStatus  = $b['b_status'] ?? 'Pending';
                                    $hasBoat     = !empty($b['boat_id']) && $b['boat_id'] != 0;
                                ?>
                                <tr>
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
                                        <?php endif; ?>
                                    </td>

                                    <!-- Overall Trip & Boat Status Column -->
                                    <td>
                                        <?php if ($adminStatus === 'Pending'): ?>
                                            <span class="text-muted small">Pending Review</span>
                                        <?php elseif ($adminStatus === 'Rejected'): ?>
                                            <span class="text-muted small">N/A</span>
                                        <?php elseif ($adminStatus === 'Approved' && !$hasBoat): ?>
                                            <span class="badge bg-info text-dark">🌊 Approved - Searching Boatman</span>
                                        <?php elseif ($tripStatus === 'Confirmed' && $hasBoat): ?>
                                            <span class="badge bg-primary">⚓ Confirmed & Boat Assigned</span>
                                        <?php elseif ($tripStatus === 'Completed'): ?>
                                            <span class="badge bg-secondary">Completed</span>
                                        <?php else: ?>
                                            <span class="badge bg-outline-danger">Cancelled</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="small text-muted"><?= date('d M Y, h:i A', strtotime($b['created_at'])) ?></td>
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
</body>
</html>