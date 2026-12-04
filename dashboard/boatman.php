<?php
// dashboard/boatman.php
require_once '../includes/auth_check.php';
check_role(['Boatman']);

require_once '../classes/Database.php';
require_once '../classes/Boat.php';
require_once '../classes/TripGroup.php';

$database = new Database();
$db = $database->connect();
$db->exec("SET time_zone = '+08:00'");
$boatObj = new Boat($db);
$tripGroupObj = new TripGroup($db);
$tripTimezone = new DateTimeZone('Asia/Kuala_Lumpur');
$now = new DateTimeImmutable('now', $tripTimezone);
$todayDate = $now->format('Y-m-d');
$acceptanceStartDate = $now->modify('+1 day')->format('Y-m-d');

$msg = '';
$boat = $boatObj->getBoatByUserId($_SESSION['user_id']);

if (!$boat) {
    header("Location: ../boatman/my_boat.php?reason=profile_required");
    exit();
}

// Extract boat_id safely
$boatId = $boat['boat_id'] ?? null;
$boatCapacity = (int)($boat['bi_capacity'] ?? 0);

if (empty($_SESSION['boatman_group_csrf_token'])) {
    $_SESSION['boatman_group_csrf_token'] = bin2hex(random_bytes(32));
}
$groupCsrfToken = $_SESSION['boatman_group_csrf_token'];

// Handle Operational Status Update (Available vs Maintenance)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $newStatus = htmlspecialchars($_POST['status_choice'] ?? '');
    if ($boatObj->updateBoatStatus($_SESSION['user_id'], $newStatus)) {
        $msg = "Boat operational status updated to '$newStatus'.";
        $boat = $boatObj->getBoatByUserId($_SESSION['user_id']);
        $boatId = $boat['boat_id'] ?? null;
    }
}

// Handle acceptance of an admin-confirmed trip group.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_trip_group_id'])) {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $groupIdRaw = $_POST['accept_trip_group_id'];
    $groupId = is_scalar($groupIdRaw) ? filter_var($groupIdRaw, FILTER_VALIDATE_INT) : false;

    if (!is_string($submittedToken) || !hash_equals($groupCsrfToken, $submittedToken)) {
        $msg = 'Your session expired. Refresh the page and try again.';
    } elseif (!$boatId || !$groupId || $groupId < 1) {
        $msg = 'Invalid trip group or vessel.';
    } elseif (($boat['bi_status'] ?? 'Pending') !== 'Available') {
        $msg = 'Your vessel must be available to accept a trip group.';
    } else {
        $result = $tripGroupObj->acceptGroup($groupId, $boatId);
        $msg = $result['message'];
    }
}

$status = $boat['bi_status'] ?? 'Pending';

// Check if vessel is occupied TODAY
$isOccupiedToday = false;
if ($boatId) {
    $stmtToday = $db->prepare("SELECT COUNT(*) FROM bookings WHERE boat_id = :boat_id AND b_date = :today AND b_status = 'Confirmed'");
    $stmtToday->execute([':boat_id' => $boatId, ':today' => $todayDate]);
    $isOccupiedToday = ($stmtToday->fetchColumn() > 0);
}

// Only admin-confirmed groups with a compatible passenger count are available.
$openTrips = [];
if ($status === 'Available' && $boatId) {
    $openTrips = $tripGroupObj->getOpenGroupsForBoatman($boatId, $boatCapacity, $acceptanceStartDate);
}

// Fetch my confirmed schedule
$myConfirmedTrips = [];
if ($boatId) {
    $myConfirmedTrips = $tripGroupObj->getBoatmanSchedule($boatId);
}

$pageTitle = "Boatman Dashboard";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <?php if ($msg): ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">Boatman Dashboard</h2>
        <a href="../boatman/my_boat.php" class="btn btn-outline-secondary btn-sm">⚙️ Edit Vessel Specs</a>
    </div>

    <!-- Vessel Status Overview -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <h5 class="fw-bold text-dark mb-1">
                        🛥️ Assigned Vessel: <?= htmlspecialchars($boat['bi_name'] ?? 'N/A') ?>
                    </h5>
                    <p class="text-muted mb-0">
                        <strong>Reg No:</strong> <?= htmlspecialchars($boat['bi_registrationno'] ?? 'N/A') ?> | 
                        <strong>Capacity:</strong> <?= htmlspecialchars($boat['bi_capacity'] ?? '0') ?> Pax | 
                        <strong>Today's Status:</strong> 
                        <?php if ($status === 'Maintenance'): ?>
                            <span class="badge bg-warning text-dark">Under Maintenance</span>
                        <?php elseif ($isOccupiedToday): ?>
                            <span class="badge bg-info text-dark">Occupied Today</span>
                        <?php else: ?>
                            <span class="badge bg-success">Available Today</span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="col-md-5 mt-3 mt-md-0 text-md-end">
                    <?php if ($status === 'Pending'): ?>
                        <span class="badge bg-warning text-dark fs-6 px-3 py-2">⏳ Pending Admin Approval</span>
                    <?php elseif ($status === 'Rejected'): ?>
                        <span class="badge bg-danger fs-6 px-3 py-2">❌ Profile Rejected</span>
                    <?php else: ?>
                        <form action="boatman.php" method="POST" class="d-inline-flex gap-2 justify-content-md-end align-items-center">
                            <label class="fw-bold text-muted small">Operational Status:</label>
                            <select name="status_choice" class="form-select form-select-sm w-auto">
                                <option value="Available" <?= $status === 'Available' ? 'selected' : '' ?>>🟢 Available</option>
                                <option value="Maintenance" <?= $status === 'Maintenance' ? 'selected' : '' ?>>🛠️ Maintenance</option>
                            </select>
                            <button type="submit" name="update_status" class="btn btn-primary btn-sm">Save</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($status === 'Available'): ?>
        <!-- Confirmed Trips Schedule -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-primary text-white py-3">
                <h5 class="card-title fw-bold mb-0">📅 My Confirmed Schedule (Boat Status: Occupied on these dates)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Trip / Group</th>
                                <th>Trip Date</th>
                                <th>Bookings</th>
                                <th>Passengers</th>
                                <th>Booking Status</th>
                                <th class="text-end">Manifest</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($myConfirmedTrips)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-3 text-muted">No accepted trips yet. Select from available groups below.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($myConfirmedTrips as $mt): ?>
                                    <tr>
                                        <td>
                                            <?php if ($mt['trip_type'] === 'group'): ?>
                                                #TG-<?= str_pad((int)$mt['trip_id'], 4, '0', STR_PAD_LEFT) ?>
                                            <?php else: ?>
                                                #BK-<?= str_pad((int)$mt['trip_id'], 4, '0', STR_PAD_LEFT) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?= htmlspecialchars($mt['trip_date']) ?></strong></td>
                                        <td><?= (int)$mt['booking_count'] ?></td>
                                        <td><?= (int)$mt['passenger_count'] ?> pax</td>
                                        <td><span class="badge bg-success">Confirmed</span></td>
                                        <td class="text-end">
                                            <?php if ($mt['trip_type'] === 'group'): ?>
                                                <a target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" href="../reports/passenger_manifest.php?trip_group_id=<?= (int)$mt['trip_id'] ?>">Print combined manifest</a>
                                            <?php else: ?>
                                                <a target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" href="../reports/passenger_manifest.php?booking_id=<?= (int)$mt['trip_id'] ?>">Print manifest</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Available Open Trips -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white py-3">
                <h5 class="card-title fw-bold mb-0">🌊 Available Open Trips</h5>
            </div>
            <div class="card-body border-bottom py-2 text-muted small">
                Trips can be accepted until 9:00 AM Malaysia time on the trip date.
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Trip Group</th>
                                <th>Trip Date</th>
                                <th>Bookings</th>
                                <th>Passengers</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($openTrips)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">No admin-confirmed groups fit your vessel or available dates.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($openTrips as $trip): ?>
                                    <tr>
                                        <td>#TG-<?= str_pad((int)$trip['trip_group_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                        <td><strong><?= htmlspecialchars($trip['b_date']) ?></strong></td>
                                        <td><?= (int)$trip['booking_count'] ?></td>
                                        <td><?= (int)$trip['passenger_count'] ?> pax</td>
                                        <td class="text-end">
                                            <form action="boatman.php" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($groupCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="accept_trip_group_id" value="<?= (int)$trip['trip_group_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-success fw-bold">Accept Trip</button>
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
    <?php elseif ($status === 'Maintenance'): ?>
        <div class="alert alert-warning shadow-sm" role="alert">
            <h5 class="alert-heading fw-bold">🛠️ Vessel Under Maintenance</h5>
            <p class="mb-0">Your boat status is set to Maintenance. Switch back to <strong>Available</strong> once ready to accept new trips.</p>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>