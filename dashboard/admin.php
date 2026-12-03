<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);

require_once '../classes/Database.php';

$database = new Database();
$db = $database->connect();

// Fetch pending counts for quick dashboard badges
$pendingBoatsCount = 0;
$pendingBookingsCount = 0;

try {
    $boatStmt = $db->query("SELECT COUNT(*) FROM boat_info WHERE BI_Status = 'Pending' OR BI_Status IS NULL");
    if ($boatStmt) {
        $pendingBoatsCount = $boatStmt->fetchColumn();
    }

    $bookingStmt = $db->query("SELECT COUNT(*) FROM bookings WHERE status = 'Pending'");
    if ($bookingStmt) {
        $pendingBookingsCount = $bookingStmt->fetchColumn();
    }
} catch (PDOException $e) {
    // Fallback if table names or columns vary slightly
}

$pageTitle = "System Owner Dashboard";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <h2 class="mb-4 fw-bold">Admin Control Panel</h2>

    <div class="row g-4">
        <!-- Booking Approvals Card -->
        <div class="col-md-6">
            <div class="card shadow-sm border-warning h-100">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="card-title fw-bold text-warning mb-0">Pending Booking Approvals</h5>
                            <?php if ($pendingBookingsCount > 0): ?>
                                <span class="badge bg-warning text-dark rounded-pill"><?= $pendingBookingsCount ?> Pending</span>
                            <?php endif; ?>
                        </div>
                        <p class="card-text text-muted">Review passenger counts, schedules, and outstanding balances before approving trips.</p>
                    </div>
                    <div class="mt-3">
                        <a href="../admin/approve_bookings.php" class="btn btn-outline-warning w-100 fw-semibold">Review Bookings</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Water Sports Activities Card -->
        <div class="col-md-6">
            <div class="card shadow-sm border-primary h-100">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <h5 class="card-title fw-bold text-primary mb-2">Water Sports Activities</h5>
                        <p class="card-text text-muted">Create activities such as Banana Boat and Kayaking, manage descriptions, availability, and fixed prices.</p>
                    </div>
                    <div class="mt-3">
                        <a href="../admin/manage_activities.php" class="btn btn-outline-primary w-100 fw-semibold">Manage Activities &amp; Pricing</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow-sm border-success h-100">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <h5 class="card-title fw-bold text-success mb-2">Booking Fares</h5>
                        <p class="card-text text-muted">Set Malaysian and foreign visitor adult and child prices per passenger.</p>
                    </div>
                    <div class="mt-3">
                        <a href="../admin/manage_booking_fares.php" class="btn btn-outline-success w-100 fw-semibold">Manage Booking Fares</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vessel & Boatman Approvals Card -->
        <div class="col-md-6">
            <div class="card shadow-sm border-info h-100">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="card-title fw-bold text-info mb-0">Marine Vessel & Boatman Approvals</h5>
                            <?php if ($pendingBoatsCount > 0): ?>
                                <span class="badge bg-info text-dark rounded-pill"><?= $pendingBoatsCount ?> Pending</span>
                            <?php endif; ?>
                        </div>
                        <p class="card-text text-muted">Verify newly registered boat profiles, seaman numbers, passenger capacities, and engine specs.</p>
                    </div>
                    <div class="mt-3">
                        <a href="../admin/manage_boats.php" class="btn btn-outline-info w-100 fw-semibold">Review Vessels & Boatmen</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>