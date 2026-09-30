<?php
// boatman/my_boat.php
require_once '../includes/auth_check.php';
check_role(['Boatman']);

require_once '../classes/Database.php';
require_once '../classes/Boat.php';

$database = new Database();
$db =$database->connect();
$boatObj = new Boat($db);

$errors = [];$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $biName      = htmlspecialchars(trim($_POST['BI_name'] ?? ''), ENT_QUOTES, 'UTF-8');
    $biCapacity  = filter_input(INPUT_POST, 'BI_capacity', FILTER_VALIDATE_INT);$biPower     = htmlspecialchars(trim($_POST['BI_enginePower'] ?? ''), ENT_QUOTES, 'UTF-8');$biRentPrice = filter_input(INPUT_POST, 'BI_rentPrice', FILTER_VALIDATE_FLOAT);
    $biDetails   = htmlspecialchars(trim($_POST['BI_details'] ?? ''), ENT_QUOTES, 'UTF-8');
    $biRegNo     = htmlspecialchars(trim($_POST['BI_RegistrationNo'] ?? ''), ENT_QUOTES, 'UTF-8');
    $biSeamanNo  = htmlspecialchars(trim($_POST['BI_seamanNo'] ?? ''), ENT_QUOTES, 'UTF-8');

    // Form Validations
    if (!$biName)$errors[] = "Vessel display name is required.";
    if (!$biCapacity || $biCapacity < 1)$errors[] = "Valid passenger capacity threshold is required.";
    if (!$biPower)$errors[] = "Engine performance details are required.";
    if ($biRentPrice === false || $biRentPrice < 0)$errors[] = "Please specify a valid flat rental rate.";
    if (!$biRegNo)$errors[] = "Official commercial registration tag is required.";
    if (!$biSeamanNo)$errors[] = "Marine authority seaman book registration profile is required.";

    if (empty($errors)) {$res = $boatObj->saveBoatDetails($_SESSION['user_id'], [
            'BI_name'           => $biName,
            'BI_capacity'       => $biCapacity,
            'BI_enginePower'    => $biPower,
            'BI_rentPrice'      => $biRentPrice,
            'BI_details'        => $biDetails,
            'BI_RegistrationNo' => $biRegNo,
            'BI_seamanNo'       => $biSeamanNo
        ]);

        if ($res['success']) {
            $success =$res['message'];
        } else {
            $errors[] = "Failed to process boat profile updates.";
        }
    }
}

$boat = $boatObj->getBoatByUserId($_SESSION['user_id']);

$pageTitle = "My Boat Profile";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="row justify-content-center">
        <div class="col-lg-9">

            <?php if (isset($_GET['reason']) &&$_GET['reason'] === 'profile_required'): ?>
                <div class="alert alert-warning border-warning shadow-sm" role="alert">
                    <h5 class="alert-heading fw-bold">⚠️ Vessel Profile Required</h5>
                    <p class="mb-0">Please register your boat and marine licensing specs below before accessing open trip schedules.</p>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= $success ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as$e): ?>
                            <li><?= $e ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-dark text-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">🚤 Marine Vehicle Specifications</h5>
                    <?php if ($boat): ?>
                        <span class="badge bg-info">Status: <?= htmlspecialchars($boat['BI_Status']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="card-body p-4">
                    <form action="my_boat.php" method="POST">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Vessel Name</label>
                                <input type="text" name="BI_name" class="form-control" value="<?= htmlspecialchars($boat['BI_name'] ?? '') ?>" placeholder="e.g., Sea Hawk 1" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Registration Tag No.</label>
                                <input type="text" name="BI_RegistrationNo" class="form-control" value="<?= htmlspecialchars($boat['BI_RegistrationNo'] ?? '') ?>" placeholder="e.g., JPN-99231-B" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Seaman Book No.</label>
                                <input type="text" name="BI_seamanNo" class="form-control" value="<?= htmlspecialchars($boat['BI_seamanNo'] ?? '') ?>" placeholder="e.g., SB-883912" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Engine Power Specs</label>
                                <input type="text" name="BI_enginePower" class="form-control" value="<?= htmlspecialchars($boat['BI_enginePower'] ?? '') ?>" placeholder="e.g., Twin 250HP Yamaha Outboard" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Max Passenger Capacity</label>
                                <input type="number" name="BI_capacity" class="form-control" min="1" max="100" value="<?= htmlspecialchars($boat['BI_capacity'] ?? '') ?>" placeholder="e.g., 12" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Flat Rental Rate (RM)</label>
                                <input type="number" step="0.01" name="BI_rentPrice" class="form-control" value="<?= htmlspecialchars($boat['BI_rentPrice'] ?? '') ?>" placeholder="e.g., 450.00" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Operational Rules / Details</label>
                                <textarea name="BI_details" class="form-control" rows="3" placeholder="Enter safety instructions or boat guidelines..."><?= htmlspecialchars($boat['BI_details'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div class="mt-4 pt-2">
                            <button type="submit" class="btn btn-primary fw-bold px-4">
                                <?= $boat ? 'Update Boat Specifications' : 'Save & Register Boat' ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>