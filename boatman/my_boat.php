<?php
// boatman/my_boat.php
require_once '../includes/auth_check.php';
check_role(['Boatman']);

require_once '../classes/Database.php';
require_once '../classes/Boat.php';

$database = new Database();
$db = $database->connect();
$boatObj = new Boat($db);

$msg = '';
$msgType = 'info';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($boatObj->saveBoatDetails($_SESSION['user_id'], $_POST)) {
        $msg = "Boat details saved successfully! Waiting for admin approval.";
        $msgType = "success";
    } else {
        $msg = "Failed to process boat profile updates.";
        $msgType = "danger";
    }
}

// Fetch boat profile safely
$boat = $boatObj->getBoatByUserId($_SESSION['user_id']);

// If no boat found or query returned false, initialize as empty array
if (!is_array($boat)) {
    $boat = [];
}

$pageTitle = "My Boat Profile";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">🛥️ Marine Vessel Registration</h2>
        <a href="../dashboard/boatman.php" class="btn btn-outline-secondary btn-sm">⬅ Back to Dashboard</a>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <form action="my_boat.php" method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Vessel Name</label>
                        <input type="text" name="bi_name" class="form-control" value="<?= htmlspecialchars($boat['bi_name'] ?? '') ?>" required placeholder="e.g. Sea Breeze Express">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Passenger Capacity</label>
                        <input type="number" name="bi_capacity" class="form-control" value="<?= htmlspecialchars($boat['bi_capacity'] ?? '') ?>" required placeholder="e.g. 12">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Registration Number</label>
                        <input type="text" name="bi_registrationno" class="form-control" value="<?= htmlspecialchars($boat['bi_registrationno'] ?? '') ?>" required placeholder="e.g. REG-88392">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Seaman License Number</label>
                        <input type="text" name="bi_seamanno" class="form-control" value="<?= htmlspecialchars($boat['bi_seamanno'] ?? '') ?>" required placeholder="e.g. SMN-10293">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Engine Power Specs</label>
                        <input type="text" name="bi_enginepower" class="form-control" value="<?= htmlspecialchars($boat['bi_enginepower'] ?? '') ?>" required placeholder="e.g. Twin Outboard 250HP">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Standard Rental Price (RM)</label>
                        <input type="number" step="0.01" name="bi_rentprice" class="form-control" value="<?= htmlspecialchars($boat['bi_rentprice'] ?? '') ?>" required placeholder="e.g. 450.00">
                    </div>
                </div>

                <div class="mt-4 text-end">
                    <button type="submit" class="btn btn-primary px-4 fw-bold">Save Boat Details</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>