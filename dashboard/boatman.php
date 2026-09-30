<?php
// dashboard/boatman.php
require_once '../includes/auth_check.php';
check_role(['Boatman']);

require_once '../classes/Database.php';
require_once '../classes/Boat.php';

$database = new Database();
$db = $database->connect();
$boatObj = new Boat($db);

// Check if boat profile exists
$boat = $boatObj->getBoatByUserId($_SESSION['user_id']);

// Redirect to boat registration if no boat profile is found
if (!$boat) {
    header("Location: ../boatman/my_boat.php?reason=profile_required");
    exit;
}

$pageTitle = "Boatman Schedule";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Available Trips & Schedule</h2>
        <a href="../boatman/my_boat.php" class="btn btn-outline-secondary btn-sm">⚙️ Manage Boat Profile</a>
    </div>

    <!-- Boat Details Card Header -->
    <div class="card bg-light border-0 shadow-sm mb-4">
        <div class="card-body d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-1 fw-bold">🚤 Assigned Vessel: <?= htmlspecialchars($boat['b_name']) ?></h5>
                <small class="text-muted">
                    Reg No: <strong><?= htmlspecialchars($boat['b_registration_no']) ?></strong> | 
                    Capacity: <strong><?= $boat['b_capacity'] ?> Passengers</strong> | 
                    Engine: <strong><?= $boat['b_engine_hp'] ?> HP</strong>
                </small>
            </div>
            <div>
                <?php if ($boat['b_status'] === 'Approved'): ?>
                    <span class="badge bg-success fs-6">Verified Boat</span>
                <?php else: ?>
                    <span class="badge bg-warning text-dark fs-6">Pending Admin Approval</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($boat['b_status'] !== 'Approved'): ?>
        <div class="alert alert-info shadow-sm" role="alert">
            <h5 class="alert-heading fw-bold">🔒 Pending Approval</h5>
            <p class="mb-0">Your boat profile has been registered and is currently waiting for system administrator approval. Once approved, available trip assignments will appear here.</p>
        </div>
    <?php else: ?>
        <!-- Trips Search & Claim Section -->
        <div class="card shadow-sm border-0">
            <div class="card-header bg-dark text-white py-3">
                <h5 class="mb-0 fw-bold">Unassigned Approved Trips</h5>
            </div>
            <div class="card-body">
                <p class="text-muted">There are currently no open trips matching your boat's passenger capacity of <?= $boat['b_capacity'] ?>.</p>
            </div>
        </div>
    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>