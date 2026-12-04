<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);
require_once '../classes/Database.php';
require_once '../classes/Booking.php';
require_once '../classes/TripGroup.php';

$db = (new Database())->connect();
$tripGroups = new TripGroup($db);
$message = '';
$messageType = 'info';

if (empty($_SESSION['trip_group_csrf_token'])) {
    $_SESSION['trip_group_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['trip_group_csrf_token'];

$notice = $_GET['notice'] ?? '';
if (is_string($notice)) {
    $notices = [
        'confirmed' => ['success', 'Trip group confirmed and made available to eligible boatmen.'],
        'released' => ['success', 'Group released. Its bookings are available for new suggestions.'],
    ];
    if (isset($notices[$notice])) {
        $messageType = $notices[$notice][0];
        $message = $notices[$notice][1];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $message = 'Your session expired. Refresh the page and try again.';
        $messageType = 'danger';
    } elseif ($action === 'confirm_suggestion') {
        $bookingIds = $_POST['booking_ids'] ?? [];
        if (!is_array($bookingIds)) {
            $message = 'The suggested booking list is invalid. Refresh and try again.';
            $messageType = 'danger';
        } else {
            $result = $tripGroups->confirmSuggestion($_SESSION['user_id'], $bookingIds);
            if ($result['success']) {
                header('Location: trip_groups.php?notice=confirmed');
                exit;
            }
            $message = $result['message'];
            $messageType = 'warning';
        }
    } elseif ($action === 'release_group') {
        $groupIdRaw = $_POST['trip_group_id'] ?? null;
        $groupId = is_scalar($groupIdRaw) ? filter_var($groupIdRaw, FILTER_VALIDATE_INT) : false;
        if (!$groupId || $groupId < 1) {
            $message = 'Invalid trip group.';
            $messageType = 'danger';
        } else {
            $result = $tripGroups->releaseGroup($groupId, (int)$_SESSION['user_id']);
            if ($result['success']) {
                header('Location: trip_groups.php?notice=released');
                exit;
            }
            $message = $result['message'];
            $messageType = 'warning';
        }
    } else {
        $message = 'Invalid trip group action.';
        $messageType = 'danger';
    }
}

$groupingTimezone = new DateTimeZone('Asia/Kuala_Lumpur');
$groupingNow = new DateTimeImmutable('now', $groupingTimezone);
$todayMalaysia = $groupingNow->format('Y-m-d');
$groupingStartDate = $groupingNow->modify('+1 day')->format('Y-m-d');
$suggestions = $tripGroups->getGroupingSuggestions($groupingStartDate);
$groups = $tripGroups->getAdminGroups();
$pageTitle = 'Admin - Trip Grouping';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1">Trip Grouping</h2>
            <p class="text-muted mb-0">Review system suggestions for approved bookings on the same date. Each group is limited to 12 passengers.</p>
        </div>
        <a href="../dashboard/admin.php" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType) ?>" role="status"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="alert alert-info">
        Confirming a group links the bookings for one shared trip and manifest. It does not merge or alter customers' booking totals, payments, or ownership. Only confirmed groups are offered to boatmen.
    </div>

    <section class="mb-5">
        <h3 class="h4 fw-bold mb-3">Suggested groups</h3>
        <?php if (!$suggestions['groups']): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-body text-muted">There are no approved, ungrouped bookings ready for trip grouping.</div>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($suggestions['groups'] as $index => $suggestion): ?>
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-dark text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <strong>Suggestion <?= $index + 1 ?> · <?= htmlspecialchars(date('d M Y', strtotime($suggestion['trip_date']))) ?></strong>
                                <span><?= (int)$suggestion['passenger_count'] ?> / <?= TripGroup::MAX_PASSENGERS ?> passengers</span>
                            </div>
                            <div class="card-body">
                                <?php $potentialTopUp = max(0, Booking::MINIMUM_TRIP_FARE - $suggestion['passenger_fare_total']); ?>
                                <p class="small">
                                    Combined passenger fares: <strong>RM <?= number_format($suggestion['passenger_fare_total'], 2) ?></strong>
                                    <?php if ($potentialTopUp > 0): ?>
                                        · Possible top-up if the group remains below RM <?= number_format(Booking::MINIMUM_TRIP_FARE, 2) ?>:
                                        <strong>RM <?= number_format($potentialTopUp, 2) ?></strong> (not charged)
                                    <?php endif; ?>
                                </p>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-3">
                                        <thead><tr><th>Booking</th><th>Booking owner</th><th>Passengers</th><th class="text-end">Outstanding balance</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($suggestion['bookings'] as $booking): ?>
                                                <tr>
                                                    <td>#BK-<?= str_pad((int)$booking['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                                    <td>
                                                        <?= htmlspecialchars($booking['u_name']) ?>
                                                        <div class="small text-muted">
                                                            <?php foreach ($booking['passengers'] as $passengerIndex => $passenger): ?>
                                                                <?= $passengerIndex > 0 ? ', ' : '' ?><?= htmlspecialchars($passenger['p_fullname']) ?>
                                                                (<?= (int)$passenger['p_age'] ?>)
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </td>
                                                    <td><?= (int)$booking['passenger_count'] ?></td>
                                                    <td class="text-end">RM <?= number_format((float)$booking['b_totaloutstandingbalance'], 2) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <form id="confirm-group-<?= $index ?>" method="POST" class="text-end">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <?php foreach ($suggestion['bookings'] as $booking): ?>
                                        <input type="hidden" name="booking_ids[]" value="<?= (int)$booking['booking_id'] ?>">
                                    <?php endforeach; ?>
                                    <button type="submit" name="action" value="confirm_suggestion" class="btn btn-success">
                                        Confirm group and offer to boatmen
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($suggestions['invalid_bookings']): ?>
            <div class="alert alert-warning mt-3">
                <strong>Some approved bookings need attention:</strong> Their passenger manifests are empty or exceed 12 passengers, so they were not included in suggestions.
                <?php foreach ($suggestions['invalid_bookings'] as $booking): ?>
                    <div>#BK-<?= (int)$booking['booking_id'] ?> — <?= htmlspecialchars($booking['u_name']) ?> (<?= (int)$booking['passenger_count'] ?> passengers)</div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section>
        <h3 class="h4 fw-bold mb-3">Confirmed groups</h3>
        <?php if (!$groups): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-body text-muted">No trip groups have been confirmed yet.</div>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($groups as $group): ?>
                    <?php
                        $groupStatus = $group['status'];
                        if ($groupStatus === 'Assigned'
                            && (int)$group['booking_count'] > 0
                            && (int)$group['completed_booking_count'] === (int)$group['booking_count']) {
                            $groupStatus = 'Completed';
                        }
                    ?>
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <strong>Group #TG-<?= str_pad((int)$group['trip_group_id'], 4, '0', STR_PAD_LEFT) ?> · <?= htmlspecialchars(date('d M Y', strtotime($group['b_date']))) ?></strong>
                                <span class="badge bg-<?= $groupStatus === 'Assigned' || $groupStatus === 'Completed' ? 'primary' : ($groupStatus === 'Open' ? 'success' : 'secondary') ?>">
                                    <?= htmlspecialchars($groupStatus === 'Open' ? 'Confirmed · Awaiting boatman' : $groupStatus) ?>
                                </span>
                            </div>
                            <div class="card-body">
                                <p class="small text-muted">
                                    <?= (int)$group['booking_count'] ?> separate booking(s) ·
                                    <?= (int)$group['passenger_count'] ?> passenger(s) ·
                                    Passenger fares: RM <?= number_format((float)$group['passenger_fare_total'], 2) ?>
                                    <?php $groupPotentialTopUp = max(0, Booking::MINIMUM_TRIP_FARE - (float)$group['passenger_fare_total']); ?>
                                    <?php if ($groupPotentialTopUp > 0): ?>
                                        <?php if ($group['status'] === 'Assigned' && $group['b_date'] <= $todayMalaysia): ?>
                                            · Group minimum top-up allocated at trip-date midnight: RM <?= number_format($groupPotentialTopUp, 2) ?>
                                        <?php else: ?>
                                            · Possible top-up: RM <?= number_format($groupPotentialTopUp, 2) ?> (not charged)
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if (!empty($group['bi_name'])): ?> · Vessel: <?= htmlspecialchars($group['bi_name']) ?><?php endif; ?>
                                </p>
                                <ul class="mb-3">
                                    <?php foreach ($group['bookings'] as $booking): ?>
                                        <li>
                                            #BK-<?= str_pad((int)$booking['booking_id'], 4, '0', STR_PAD_LEFT) ?> —
                                            <?= htmlspecialchars($booking['u_name']) ?>,
                                            <?= (int)$booking['passenger_count'] ?> passenger(s),
                                            RM <?= number_format((float)$booking['b_totaloutstandingbalance'], 2) ?> outstanding
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if ($group['status'] === 'Open'): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="trip_group_id" value="<?= (int)$group['trip_group_id'] ?>">
                                        <button type="submit" name="action" value="release_group" class="btn btn-sm btn-outline-danger">
                                            Release and regroup
                                        </button>
                                    </form>
                                <?php elseif ($group['status'] === 'Assigned'): ?>
                                    <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener noreferrer" href="../reports/passenger_manifest.php?trip_group_id=<?= (int)$group['trip_group_id'] ?>">
                                        View combined manifest
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
