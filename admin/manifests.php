<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);
require_once '../classes/Database.php';

$db = (new Database())->connect();
$groupStmt = $db->query("
    SELECT tg.trip_group_id, tg.b_date, bi.bi_name,
           COUNT(DISTINCT b.booking_id) AS booking_count,
           COUNT(pm.passenger_id) AS passenger_count
    FROM trip_groups tg
    JOIN bookings b ON b.trip_group_id = tg.trip_group_id
    JOIN passenger_manifest pm ON pm.booking_id = b.booking_id
    LEFT JOIN boat_info bi ON bi.boat_id = tg.boat_id
    WHERE tg.status = 'Assigned'
      AND tg.boat_id IS NOT NULL
      AND b.b_admin_approval = 'Approved'
      AND b.b_status IN ('Confirmed', 'Completed')
    GROUP BY tg.trip_group_id, tg.b_date, bi.bi_name
    ORDER BY tg.b_date ASC, tg.trip_group_id ASC
");
$confirmedGroups = $groupStmt->fetchAll();
$legacyStmt = $db->query("
    SELECT b.booking_id, b.b_date, bi.bi_name,
           COUNT(pm.passenger_id) AS passenger_count
    FROM bookings b
    LEFT JOIN boat_info bi ON bi.boat_id = b.boat_id
    LEFT JOIN passenger_manifest pm ON pm.booking_id = b.booking_id
    WHERE b.b_admin_approval = 'Approved'
      AND b.b_status IN ('Confirmed', 'Completed')
      AND b.boat_id IS NOT NULL
      AND b.trip_group_id IS NULL
    GROUP BY b.booking_id, b.b_date, bi.bi_name
    ORDER BY b.b_date ASC, b.booking_id ASC
");
$legacyTrips = $legacyStmt->fetchAll();

$pageTitle = 'Passenger Manifests';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>
<div class="container my-4">
    <h2 class="fw-bold mb-4">Passenger Manifests</h2>
    <h3 class="h5 fw-bold">Combined trip-group manifests</h3>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Trip Group</th><th>Trip Date</th><th>Boat</th><th>Bookings</th><th>Passengers</th><th class="text-end">Manifest</th></tr></thead>
                    <tbody>
                    <?php if (!$confirmedGroups): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">No assigned trip groups.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($confirmedGroups as $group): ?>
                        <tr>
                            <td class="fw-bold">#TG-<?= str_pad((int)$group['trip_group_id'], 4, '0', STR_PAD_LEFT) ?></td>
                            <td><?= date('d M Y', strtotime($group['b_date'])) ?></td>
                            <td><?= htmlspecialchars($group['bi_name'] ?? 'N/A') ?></td>
                            <td><?= (int)$group['booking_count'] ?></td>
                            <td><?= (int)$group['passenger_count'] ?> pax</td>
                            <td class="text-end"><a target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" href="../reports/passenger_manifest.php?trip_group_id=<?= (int)$group['trip_group_id'] ?>">Print / Save PDF</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <h3 class="h5 fw-bold mt-4">Legacy individual manifests</h3>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Booking</th><th>Trip Date</th><th>Boat</th><th>Passengers</th><th class="text-end">Manifest</th></tr></thead>
                    <tbody>
                    <?php if (!$legacyTrips): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">No legacy individual manifests.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($legacyTrips as $trip): ?>
                        <tr>
                            <td class="fw-bold">#BK-<?= str_pad((int)$trip['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                            <td><?= date('d M Y', strtotime($trip['b_date'])) ?></td>
                            <td><?= htmlspecialchars($trip['bi_name'] ?? 'N/A') ?></td>
                            <td><?= (int)$trip['passenger_count'] ?> pax</td>
                            <td class="text-end"><a target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" href="../reports/passenger_manifest.php?booking_id=<?= (int)$trip['booking_id'] ?>">Print / Save PDF</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
