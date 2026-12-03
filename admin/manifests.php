<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);
require_once '../classes/Database.php';

$db = (new Database())->connect();
$stmt = $db->query("SELECT b.booking_id, b.b_date, b.b_passengercount, bi.bi_name
                    FROM bookings b
                    LEFT JOIN boat_info bi ON bi.boat_id = b.boat_id
                    WHERE b.b_admin_approval = 'Approved'
                      AND b.b_status = 'Confirmed'
                      AND b.boat_id IS NOT NULL
                    ORDER BY b.b_date ASC");
$confirmedTrips = $stmt->fetchAll();

$pageTitle = 'Passenger Manifests';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>
<div class="container my-4">
    <h2 class="fw-bold mb-4">Passenger Manifests</h2>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Booking</th><th>Trip Date</th><th>Boat</th><th>Passengers</th><th class="text-end">Manifest</th></tr></thead>
                    <tbody>
                    <?php if (!$confirmedTrips): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">No approved trips with assigned boats.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($confirmedTrips as $trip): ?>
                        <tr>
                            <td class="fw-bold">#BK-<?= str_pad((int)$trip['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                            <td><?= date('d M Y', strtotime($trip['b_date'])) ?></td>
                            <td><?= htmlspecialchars($trip['bi_name']) ?></td>
                            <td><?= (int)$trip['b_passengercount'] ?> pax</td>
                            <td class="text-end"><a target="_blank" class="btn btn-sm btn-outline-primary" href="../reports/passenger_manifest.php?booking_id=<?= (int)$trip['booking_id'] ?>">Print / Save PDF</a></td>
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
