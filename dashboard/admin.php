<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);

$pageTitle = "System Owner Dashboard";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container">
    <h2 class="mb-4">Admin Control Panel</h2>

    <div class="row g-4">
        <div class="col-md-6">
            <div class="card shadow-sm border-warning">
                <div class="card-body">
                    <h5 class="card-title fw-bold text-warning">Pending Booking Approvals</h5>
                    <p class="card-text">Review passenger counts, schedules, and outstanding balances before approving trips.</p>
                    <a href="../admin/approve_bookings.php" class="btn btn-outline-warning">Review Bookings</a>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm border-info">
                <div class="card-body">
                    <h5 class="card-title fw-bold text-info">Pending Boatman Approvals</h5>
                    <p class="card-text">Verify newly registered boatmen credentials, seaman licenses, and boat capacities.</p>
                    <a href="../admin/approve_boatmen.php" class="btn btn-outline-info">Review Boatmen</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>