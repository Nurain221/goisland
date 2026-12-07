<?php
require_once '../includes/auth_check.php';
check_role(['Tourist', 'Agent']);
require_once '../classes/Database.php';
require_once '../classes/Booking.php';
require_once '../classes/WaterSportActivity.php';

$database = new Database();
$db = $database->connect();
$db->exec("SET time_zone = '+08:00'");
$bookingObj = new Booking($db);
$activeBookings = $bookingObj->getActiveConfirmedBookings($_SESSION['user_id']);
$bookingHistory = $bookingObj->getBookingsByUser($_SESSION['user_id']);
$billingByBookingId = [];
foreach ($bookingHistory as $historyBooking) {
    $billingByBookingId[(int)$historyBooking['booking_id']] = $historyBooking;
}
foreach ($activeBookings as &$activeBookingRow) {
    $historyBooking = $billingByBookingId[(int)$activeBookingRow['booking_id']] ?? null;
    if ($historyBooking) {
        foreach ([
            'current_total_due',
            'trip_group_passenger_fare_total',
            'trip_group_passenger_count',
            'trip_group_booking_count',
            'trip_group_top_up_share',
            'trip_group_is_assigned',
            'trip_group_bill_is_final',
        ] as $billingField) {
            $activeBookingRow[$billingField] = $historyBooking[$billingField];
        }
    }
}
unset($activeBookingRow);
$error = '';
$success = '';
$successTotal = '';

$pageTitle = 'Trip Itinerary & Activities';
require_once '../includes/header.php';
require_once '../includes/navbar.php';

if (!$activeBookings):
?>
<div class="container my-4">
    <div class="alert alert-warning shadow-sm" role="alert">
        <h4 class="alert-heading">Active trip access required</h4>
        <p class="mb-0">The activity itinerary and add-on catalogue are available only when your booking has been approved by admin and a boat has been assigned.</p>
    </div>
    <a href="<?= $_SESSION['role_name'] === 'Agent' ? '../dashboard/agent.php' : '../dashboard/tourist.php' ?>" class="btn btn-outline-secondary">Back to Bookings</a>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
exit;
endif;

$requestedBookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
if (!$requestedBookingId) {
    $requestedBookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
}

if ($requestedBookingId) {
    $activeBooking = null;
    foreach ($activeBookings as $booking) {
        if ((int)$booking['booking_id'] === (int)$requestedBookingId) {
            $activeBooking = $booking;
            break;
        }
    }
} else {
    $activeBooking = $activeBookings[0];
}

if (!$activeBooking) {
    $activeBooking = $activeBookings[0];
}

$activityObj = new WaterSportActivity($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $quantities = [];
    foreach ($_POST['activities'] ?? [] as $activityId => $quantity) {
        $quantities[(int)$activityId] = max(0, (int)$quantity);
    }
    $result = $activityObj->saveAddOns((int)$activeBooking['booking_id'], $activeBooking['b_date'], $quantities);
    if ($result['success']) {
        $success = 'Activities saved. Total booking amount is RM {total}.';
        $successTotal = number_format($result['total'], 2);
        $bookingTotal = $result['booking_total'];
        $addonTotal = $result['addon_total'];
        $grandTotal = $result['total'];
    } else {
        $error = $result['message'];
    }
}

$activities = $activityObj->getAvailableForBooking(
    $activeBooking['b_date'],
    (int)$activeBooking['booking_id']
);
$selections = $activityObj->getBookingSelections((int)$activeBooking['booking_id']);
$bookingTotalsStmt = $db->prepare("
    SELECT b_booking_total, b_totaloutstandingbalance
    FROM bookings
    WHERE booking_id = :booking_id
");
$bookingTotalsStmt->execute([':booking_id' => $activeBooking['booking_id']]);
$bookingTotals = $bookingTotalsStmt->fetch();
$addonTotalStmt = $db->prepare("SELECT COALESCE(SUM(AO_subtotal), 0) FROM activityaddon WHERE booking_id = :booking_id");
$addonTotalStmt->execute([':booking_id' => $activeBooking['booking_id']]);
$addonTotal = (float)$addonTotalStmt->fetchColumn();
$bookingTotal = (float)$bookingTotals['b_booking_total'];
$passengerFareStmt = $db->prepare("SELECT COALESCE(SUM(p_fare), 0) FROM passenger_manifest WHERE booking_id = :booking_id");
$passengerFareStmt->execute([':booking_id' => $activeBooking['booking_id']]);
$passengerFareSubtotal = (float)$passengerFareStmt->fetchColumn();
$recordedTopUp = max(0, $bookingTotal - $passengerFareSubtotal);
$tripGroupFareTotal = $activeBooking['trip_group_passenger_fare_total'] ?? null;
$tripGroupTopUpShare = $activeBooking['trip_group_top_up_share'] ?? null;
$hasAssignedTripGroup = !empty($activeBooking['trip_group_is_assigned']);
$hasCombinedTripGroup = $hasAssignedTripGroup
    && (int)($activeBooking['trip_group_booking_count'] ?? 0) > 1;
$tripGroupBillIsFinal = !empty($activeBooking['trip_group_bill_is_final']);
$fareBasis = $passengerFareSubtotal;
$potentialTopUp = max(0, Booking::MINIMUM_TRIP_FARE - $fareBasis);
$bookingBill = $hasAssignedTripGroup
    ? max($bookingTotal, $passengerFareSubtotal + (float)$tripGroupTopUpShare)
    : $bookingTotal;
$grandTotal = max((float)$bookingTotals['b_totaloutstandingbalance'], $bookingBill + $addonTotal);
$tripTimezone = new DateTimeZone('Asia/Kuala_Lumpur');
$todayMalaysia = (new DateTimeImmutable('now', $tripTimezone))->format('Y-m-d');
$activityAddOnsLocked = $activeBooking['b_date'] <= $todayMalaysia;

$itinerary = [
    ['08:00 AM', 'Departure & safety briefing', 'Meet at the jetty and receive safety instructions.'],
    ['09:00 AM', 'Island hopping', 'Visit the scheduled island stop.'],
    ['11:00 AM', 'Fishing session', 'Guided fishing activity.'],
    ['12:30 PM', 'Lunch', 'Scheduled island lunch stop.'],
    ['02:00 PM', 'Water sports activities', 'Banana boat, kayaking, or selected add-on activities.'],
    ['04:00 PM', 'Return to jetty', 'Board the assigned boat for the return journey.']
];
?>
<div class="container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1">Trip Itinerary &amp; Activity Catalogue</h2>
            <p class="text-muted mb-0">Select a confirmed trip to view its itinerary and activities.</p>
        </div>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?= str_replace('{total}', htmlspecialchars($successTotal, ENT_QUOTES, 'UTF-8'), goisland_translate_value($success)) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="GET" class="card border-0 shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap align-items-end gap-3">
            <div class="flex-grow-1" style="max-width: 420px;">
                <label class="form-label fw-semibold" for="booking_id">Trip date / booking</label>
                <select class="form-select" id="booking_id" name="booking_id" onchange="this.form.submit()">
                    <?php foreach ($activeBookings as $booking): ?>
                        <?php
                        $bookingDate = new DateTimeImmutable($booking['b_date']);
                        $bookingDateLabel = $bookingDate->format('d M Y');
                        $language = goisland_current_language();
                        if ($language === 'Malay') {
                            $malayMonths = [
                                1 => 'Januari', 2 => 'Februari', 3 => 'Mac', 4 => 'April',
                                5 => 'Mei', 6 => 'Jun', 7 => 'Julai', 8 => 'Ogos',
                                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Disember',
                            ];
                            $bookingDateLabel = $bookingDate->format('d') . ' ' . $malayMonths[(int)$bookingDate->format('n')] . ' ' . $bookingDate->format('Y');
                        } elseif ($language === 'Chinese Simplified') {
                            $bookingDateLabel = $bookingDate->format('Y') . '年' . (int)$bookingDate->format('n') . '月' . $bookingDate->format('d') . '日';
                        }
                        ?>
                        <option value="<?= (int)$booking['booking_id'] ?>" <?= (int)$booking['booking_id'] === (int)$activeBooking['booking_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($bookingDateLabel, ENT_QUOTES, 'UTF-8') ?> - #<?= str_pad((int)$booking['booking_id'], 4, '0', STR_PAD_LEFT) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <span class="badge bg-secondary"><span>Passenger fares:</span> RM <?= number_format($passengerFareSubtotal, 2) ?></span>
                <span class="badge bg-secondary">
                    <span>Combined group fares:</span>
                    <?= $hasCombinedTripGroup ? 'RM ' . number_format((float)$tripGroupFareTotal, 2) : '-' ?>
                </span>
                <?php if ($hasAssignedTripGroup): ?>
                    <span class="badge bg-warning text-dark">
                        <span><?= $tripGroupBillIsFinal ? 'Final group top-up share:' : 'Estimated group top-up share:' ?></span>
                        RM <?= number_format((float)$tripGroupTopUpShare, 2) ?>
                    </span>
                <?php elseif ($recordedTopUp > 0): ?>
                    <span class="badge bg-warning text-dark"><span>Operating top-up already included in existing booking:</span> RM <?= number_format($recordedTopUp, 2) ?></span>
                <?php elseif ($potentialTopUp > 0): ?>
                    <span class="badge bg-warning text-dark"><span>Possible operating top-up (not charged):</span> RM <?= number_format($potentialTopUp, 2) ?></span>
                <?php endif; ?>
                <span class="badge bg-info text-dark"><span>Activities:</span> RM <?= number_format($addonTotal, 2) ?></span>
                <span class="badge bg-primary"><span>Total booking amount:</span> RM <?= number_format($grandTotal, 2) ?></span>
            </div>
        </div>
        <?php if ($hasAssignedTripGroup && !$tripGroupBillIsFinal && (float)$tripGroupTopUpShare > 0): ?>
            <p class="small text-muted mt-2">This estimated share is based on passenger count in the accepted trip group. The final amount is applied at 12:00 AM on the trip date.</p>
        <?php elseif (!$hasAssignedTripGroup && $recordedTopUp <= 0 && $potentialTopUp > 0): ?>
            <p class="small text-muted mt-2">
                An extra amount may only be needed if this booking cannot be combined with other passengers. It is not included in your amount due.
            </p>
        <?php endif; ?>
    </form>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-primary text-white fw-bold">Standard Trip Itinerary</div>
                <div class="card-body">
                    <?php foreach ($itinerary as $index => $stop): ?>
                        <div class="d-flex gap-3 pb-3">
                            <div class="text-primary fw-bold" style="min-width: 85px;"><?= htmlspecialchars($stop[0]) ?></div>
                            <div>
                                <h6 class="fw-bold mb-1"><?= htmlspecialchars($stop[1]) ?></h6>
                                <p class="small text-muted mb-0"><?= htmlspecialchars($stop[2]) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-dark text-white fw-bold">Available Water Sports Activities</div>
                <div class="card-body">
                    <?php if ($activityAddOnsLocked): ?>
                        <div class="alert alert-info mb-0">
                            Activity add-ons are locked from 12:00 AM on the trip date. Any activities selected earlier remain included in the final trip total.
                        </div>
                    <?php elseif (!$activities): ?>
                        <p class="text-muted mb-0">No activity add-ons are available for this trip date.</p>
                    <?php else: ?>
                        <form method="POST" id="activityAddOnForm">
                            <input type="hidden" name="booking_id" value="<?= (int)$activeBooking['booking_id'] ?>">
                            <div class="row g-3">
                                <?php foreach ($activities as $activity): ?>
                                    <?php
                                        $activityId = (int)$activity['ActivityID'];
                                        $selectedQuantity = (int)($selections[$activityId] ?? 0);
                                        $availableSlots = (int)$activity['available_slots'];
                                        $maxQuantity = max($availableSlots, $selectedQuantity);
                                    ?>
                                    <div class="col-md-6">
                                        <div class="border rounded p-3 h-100 activity-card">
                                            <h5 class="fw-bold mb-2"><?= htmlspecialchars($activity['A_name']) ?></h5>
                                            <div class="text-primary fw-bold mb-2">
                                                RM <span><?= number_format((float)$activity['A_price'], 2) ?></span>
                                                <?php if (stripos((string)$activity['A_name'], 'hiking') !== false && (float)$activity['A_price'] <= 0): ?>
                                                    <span class="text-success">(Free)</span>
                                                <?php endif; ?>
                                            </div>
                                            <input type="hidden" class="activity-price" value="<?= htmlspecialchars($activity['A_price']) ?>">
                                            <label class="form-label small" for="activity-<?= $activityId ?>">Tickets / persons</label>
                                            <input
                                                class="form-control activity-quantity"
                                                type="number"
                                                id="activity-<?= $activityId ?>"
                                                name="activities[<?= $activityId ?>]"
                                                min="0"
                                                max="<?= $maxQuantity ?>"
                                                value="<?= $selectedQuantity ?>"
                                                data-available-slots="<?= $availableSlots ?>"
                                                data-current-selection="<?= $selectedQuantity ?>"
                                            >
                                            <small class="text-muted d-block mt-1">
                                                <span class="activity-slots-left" aria-live="polite"><?= max(0, $availableSlots - $selectedQuantity) ?></span>
                                                slots available to add for this trip
                                            </small>
                                            <?php if ($selectedQuantity > $availableSlots): ?>
                                                <small class="text-danger">Current selection is above remaining capacity. Reduce it to save.</small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                                <strong>Add-on total: RM <span id="activityTotal">0.00</span></strong>
                                <button type="submit" class="btn btn-success">Save Selected Activities</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('activityAddOnForm');
    const totalElement = document.getElementById('activityTotal');
    if (!form || !totalElement) return;

    function updateTotal() {
        let total = 0;
        form.querySelectorAll('.activity-quantity').forEach(function (quantityInput) {
            const card = quantityInput.closest('.border');
            const price = parseFloat(card.querySelector('.activity-price').value) || 0;
            const quantity = Math.max(0, parseInt(quantityInput.value, 10) || 0);
            total += price * quantity;
            const selected = Math.max(0, parseInt(quantityInput.value, 10) || 0);
            const availableForBooking = parseInt(quantityInput.dataset.availableSlots, 10) || 0;
            const currentSelection = parseInt(quantityInput.dataset.currentSelection, 10) || 0;
            const maxQuantity = Math.max(availableForBooking, currentSelection);
            const remaining = Math.max(0, maxQuantity - selected);
            card.querySelector('.activity-slots-left').textContent = remaining;
            quantityInput.max = maxQuantity;
        });
        totalElement.textContent = total.toFixed(2);
    }

    form.querySelectorAll('.activity-quantity').forEach(function (input) {
        input.addEventListener('input', updateTotal);
    });
    updateTotal();
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
