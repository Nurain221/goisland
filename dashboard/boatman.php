<?php
// dashboard/boatman.php
require_once '../includes/auth_check.php';
check_role(['Boatman']);

require_once '../classes/Database.php';
require_once '../classes/Boat.php';

$database = new Database();
$db = $database->connect();
$db->exec("SET time_zone = '+08:00'");
$boatObj = new Boat($db);
$tripTimezone = new DateTimeZone('Asia/Kuala_Lumpur');
$now = new DateTimeImmutable('now', $tripTimezone);
$todayDate = $now->format('Y-m-d');
$acceptanceStartDate = $now->format('H:i:s') >= '09:00:00'
    ? $now->modify('+1 day')->format('Y-m-d')
    : $todayDate;

$msg = '';
$boat = $boatObj->getBoatByUserId($_SESSION['user_id']);

if (!$boat) {
    header("Location: ../boatman/my_boat.php?reason=profile_required");
    exit();
}

// Extract boat_id safely
$boatId = $boat['boat_id'] ?? null;

// Handle Operational Status Update (Available vs Maintenance)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $newStatus = htmlspecialchars($_POST['status_choice'] ?? '');
    if ($boatObj->updateBoatStatus($_SESSION['user_id'], $newStatus)) {
        $msg = "Boat operational status updated to '$newStatus'.";
        $boat = $boatObj->getBoatByUserId($_SESSION['user_id']);
        $boatId = $boat['boat_id'] ?? null;
    }
}

// Handle Accept Trip Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_booking_id'])) {
    $bookingId = (int)$_POST['accept_booking_id'];

    if (!$boatId) {
        $msg = "Error: No valid boat associated with your profile.";
    } else {
        $stmtTrip = $db->prepare("
            SELECT b_date
            FROM bookings
            WHERE booking_id = :booking_id
              AND b_admin_approval = 'Approved'
              AND (boat_id IS NULL OR boat_id = 0)
              AND (b_status IS NULL OR b_status = '' OR b_status = 'Pending')
        ");
        $stmtTrip->execute([':booking_id' => $bookingId]);
        $targetTrip = $stmtTrip->fetch();

        if ($targetTrip) {
            $tripDate = $targetTrip['b_date'];
            $tripStart = DateTimeImmutable::createFromFormat('!Y-m-d', $tripDate, $tripTimezone);
            $acceptanceDeadline = $tripStart ? $tripStart->setTime(9, 0) : false;

            if ($acceptanceDeadline === false || $now >= $acceptanceDeadline) {
                $msg = "This trip can only be accepted before 9:00 AM Malaysia time on the trip date.";
            } else {
                // Prevent selection if boat is already occupied on this date.
                $stmtCheck = $db->prepare("SELECT COUNT(*) FROM bookings WHERE boat_id = :boat_id AND b_date = :trip_date AND b_status = 'Confirmed'");
                $stmtCheck->execute([':boat_id' => $boatId, ':trip_date' => $tripDate]);

                if ($stmtCheck->fetchColumn() > 0) {
                    $msg = "⚠️ Your boat is already occupied on $tripDate! You cannot take another trip on this date.";
                } else {
                    $stmtAssign = $db->prepare("
                        UPDATE bookings
                        SET boat_id = :boat_id, b_status = 'Confirmed'
                        WHERE booking_id = :booking_id
                          AND b_admin_approval = 'Approved'
                          AND (boat_id IS NULL OR boat_id = 0)
                          AND (b_status IS NULL OR b_status = '' OR b_status = 'Pending')
                          AND TIMESTAMP(DATE(b_date), '09:00:00') > CURRENT_TIMESTAMP
                    ");
                    $stmtAssign->execute([':boat_id' => $boatId, ':booking_id' => $bookingId]);
                    if ($stmtAssign->rowCount() > 0) {
                        $msg = "✅ Trip #BK-" . str_pad($bookingId, 4, '0', STR_PAD_LEFT) . " confirmed for $tripDate! Your boat status is now Occupied for this date.";
                    } else {
                        $msg = "This trip is no longer available to accept.";
                    }
                }
            }
        } else {
            $msg = "This trip is no longer available to accept.";
        }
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

// Fetch open trips (EXCLUDING dates where this boat is already occupied/confirmed)
$openTrips = [];
if ($status === 'Available' && $boatId) {
    $query = "SELECT * FROM bookings 
              WHERE b_admin_approval = 'Approved' 
              AND b_date >= :acceptance_start_date
              AND (boat_id IS NULL OR boat_id = 0) 
              AND (b_status IS NULL OR b_status = '' OR b_status = 'Pending') 
              AND b_date NOT IN (
                  SELECT b_date FROM bookings WHERE boat_id = :boat_id AND b_status = 'Confirmed'
              )
              ORDER BY b_date ASC";
    
    $stmt = $db->prepare($query);
    $stmt->execute([
        ':boat_id' => $boatId,
        ':acceptance_start_date' => $acceptanceStartDate,
    ]);
    $openTrips = $stmt->fetchAll();
}

// Fetch my confirmed schedule
$myConfirmedTrips = [];
if ($boatId) {
    $stmtMy = $db->prepare("SELECT * FROM bookings WHERE boat_id = :boat_id AND b_status = 'Confirmed' ORDER BY b_date ASC");
    $stmtMy->execute([':boat_id' => $boatId]);
    $myConfirmedTrips = $stmtMy->fetchAll();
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
                                <th>Booking ID</th>
                                <th>Trip Date</th>
                                <th>Passengers</th>
                                <th>Outstanding Balance</th>
                                <th>Booking Status</th>
                                <th>Boat Status</th>
                                <th class="text-end">Manifest</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($myConfirmedTrips)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-3 text-muted">No accepted trips yet. Select from available trips below.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($myConfirmedTrips as $mt): ?>
                                    <tr>
                                        <td>#BK-<?= str_pad($mt['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                        <td><strong><?= htmlspecialchars($mt['b_date']) ?></strong></td>
                                        <td><?= htmlspecialchars($mt['b_passengercount']) ?> pax</td>
                                        <td>RM <?= number_format($mt['b_totaloutstandingbalance'], 2) ?></td>
                                        <td><span class="badge bg-success">Confirmed</span></td>
                                        <td><span class="badge bg-info text-dark">⚓ Occupied</span></td>
                                        <td class="text-end"><a target="_blank" class="btn btn-sm btn-outline-primary" href="../reports/passenger_manifest.php?booking_id=<?= (int)$mt['booking_id'] ?>">Print / Save PDF</a></td>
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
                                <th>Booking ID</th>
                                <th>Trip Date</th>
                                <th>Passengers</th>
                                <th>Balance Due</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($openTrips)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">No open trips available (or all dates match your existing confirmed schedule).</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($openTrips as $trip): ?>
                                    <tr>
                                        <td>#BK-<?= str_pad($trip['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                        <td><strong><?= htmlspecialchars($trip['b_date']) ?></strong></td>
                                        <td><?= htmlspecialchars($trip['b_passengercount']) ?> pax</td>
                                        <td>RM <?= number_format($trip['b_totaloutstandingbalance'], 2) ?></td>
                                        <td class="text-end">
                                            <form action="boatman.php" method="POST" class="d-inline">
                                                <input type="hidden" name="accept_booking_id" value="<?= $trip['booking_id'] ?>">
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