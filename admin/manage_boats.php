<?php
// admin/manage_boats.php
require_once '../includes/auth_check.php';
check_role(['Admin']);

require_once '../classes/Database.php';
require_once '../classes/Boat.php';

$database = new Database();
$db = $database->connect();
$boatObj = new Boat($db);

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['boat_id'])) {
    $boatId = (int)$_POST['boat_id'];
    $action = $_POST['action']; // 'Available' or 'Rejected'

    if ($boatObj->updateAdminApproval($boatId, $action)) {
        $msg = "Boat status updated to '$action' successfully.";
    } else {
        $msg = "Failed to update boat status.";
    }
}

$boats = $boatObj->getAllBoats();

$pageTitle = "Admin - Manage Boats";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <h2 class="fw-bold mb-4">⚓ Marine Vessel Approvals</h2>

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
                            <th>Boatman</th>
                            <th>Vessel Name</th>
                            <th>Reg No</th>
                            <th>Seaman No</th>
                            <th>Capacity</th>
                            <th>Engine Power</th>
                            <th>Rate (RM)</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($boats)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">No boat registrations found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($boats as $b): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($b['u_name']) ?></strong><br>
                                        <small class="text-muted"><?= htmlspecialchars($b['u_email']) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($b['bi_name']) ?></td>
                                    <td><?= htmlspecialchars($b['bi_registrationno']) ?></td>
                                    <td><?= htmlspecialchars($b['bi_seamanno']) ?></td>
                                    <td><?= htmlspecialchars($b['bi_capacity']) ?> pax</td>
                                    <td><?= htmlspecialchars($b['bi_enginepower']) ?></td>
                                    <td>RM <?= number_format($b['bi_rentprice'], 2) ?></td>
                                    <td>
                                        <?php $st = $b['bi_status'] ?? 'Pending'; ?>
                                        <?php if ($st === 'Available'): ?>
                                            <span class="badge bg-success">Approved / Available</span>
                                        <?php elseif ($st === 'Rejected'): ?>
                                            <span class="badge bg-danger">Rejected</span>
                                        <?php elseif ($st === 'Maintenance'): ?>
                                            <span class="badge bg-warning text-dark">Maintenance</span>
                                        <?php elseif ($st === 'Occupied'): ?>
                                            <span class="badge bg-info text-dark">Occupied</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Pending Approval</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <form action="manage_boats.php" method="POST" class="d-inline">
                                            <input type="hidden" name="boat_id" value="<?= $b['boat_id'] ?>">
                                            <button type="submit" name="action" value="Available" class="btn btn-sm btn-success me-1">Approve</button>
                                            <button type="submit" name="action" value="Rejected" class="btn btn-sm btn-outline-danger">Reject</button>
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