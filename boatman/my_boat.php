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
$errors = [];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = Boat::validateBoatDetails($_POST);
    if (!$errors && $boatObj->saveBoatDetails($_SESSION['user_id'], $_POST)) {
        $msg = "Boat details saved successfully! Waiting for admin approval.";
        $msgType = "success";
    } elseif (!$errors) {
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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $errors) {
    foreach (['bi_name', 'bi_capacity', 'bi_registrationno', 'bi_seamanno', 'bi_enginepower', 'bi_rentprice'] as $field) {
        if (isset($_POST[$field]) && is_scalar($_POST[$field])) {
            $boat[$field] = (string)$_POST[$field];
        }
    }
}

$pageTitle = "My Boat Profile";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">Boat Registration</h2>
        <a href="../dashboard/boatman.php" class="btn btn-outline-secondary btn-sm">⬅ Back to Dashboard</a>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <p class="fw-semibold mb-2">Please correct the following:</p>
            <ul class="mb-0">
                <?php foreach ($errors as $validationError): ?>
                    <li><?= htmlspecialchars($validationError, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <form action="my_boat.php" method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Vessel Name</label>
                        <input type="text" name="bi_name" class="form-control" value="<?= htmlspecialchars($boat['bi_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required maxlength="100" autocomplete="off" placeholder="e.g. Sea Breeze Express">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Passenger Capacity</label>
                        <input type="number" name="bi_capacity" class="form-control" value="<?= htmlspecialchars($boat['bi_capacity'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required min="1" max="2147483647" step="1" inputmode="numeric" placeholder="e.g. 12">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Registration Number</label>
                        <input type="text" name="bi_registrationno" class="form-control" value="<?= htmlspecialchars($boat['bi_registrationno'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required maxlength="50" autocomplete="off" placeholder="e.g. REG-88392">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Seaman License Number</label>
                        <input type="text" name="bi_seamanno" class="form-control" value="<?= htmlspecialchars($boat['bi_seamanno'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required maxlength="50" autocomplete="off" placeholder="e.g. SMN-10293">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Engine Power Specs</label>
                        <input type="text" name="bi_enginepower" class="form-control" value="<?= htmlspecialchars($boat['bi_enginepower'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required maxlength="50" autocomplete="off" placeholder="e.g. Twin Outboard 250HP">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold">Standard Rental Price (RM)</label>
                        <input type="number" step="0.01" min="0" max="99999999.99" inputmode="decimal" name="bi_rentprice" class="form-control" value="<?= htmlspecialchars($boat['bi_rentprice'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required placeholder="e.g. 450.00">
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