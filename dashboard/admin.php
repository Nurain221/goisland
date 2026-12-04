<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);

require_once '../classes/Database.php';

$db = (new Database())->connect();
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur'));
$todayString = $today->format('Y-m-d');
$tomorrow = $today->modify('+1 day')->format('Y-m-d');
$monthStart = $today->modify('first day of this month')->format('Y-m-d');
$trendStart = $today->modify('first day of -5 months')->format('Y-m-d');
$trendEnd = $today->modify('first day of next month')->format('Y-m-d');

$todayStmt = $db->prepare('SELECT COUNT(*) FROM bookings WHERE b_date = :today');
$todayStmt->execute([':today' => $todayString]);
$todayBookings = (int)$todayStmt->fetchColumn();

$touristStmt = $db->query("
    SELECT COUNT(*)
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE r.role_name = 'Tourist'
");
$touristCount = (int)$touristStmt->fetchColumn();

$upcomingStmt = $db->prepare("
    SELECT COUNT(*)
    FROM bookings
    WHERE b_admin_approval = 'Approved'
      AND COALESCE(b_status, '') NOT IN ('Completed', 'Cancelled')
      AND b_date >= :today
");
$upcomingStmt->execute([':today' => $todayString]);
$upcomingTrips = (int)$upcomingStmt->fetchColumn();

$pendingStmt = $db->query("SELECT COUNT(*) FROM bookings WHERE b_admin_approval = 'Pending'");
$pendingBookingsCount = (int)$pendingStmt->fetchColumn();

$pendingVesselsStmt = $db->query("
    SELECT COUNT(*)
    FROM boat_info
    WHERE COALESCE(bi_status, 'Pending') = 'Pending'
");
$pendingBoatsCount = (int)$pendingVesselsStmt->fetchColumn();

$monthlyValueStmt = $db->prepare("
    SELECT COALESCE(SUM(b_totaloutstandingbalance), 0)
    FROM bookings
    WHERE b_status = 'Completed'
      AND b_date >= :month_start
      AND b_date < :tomorrow
");
$monthlyValueStmt->execute([':month_start' => $monthStart, ':tomorrow' => $tomorrow]);
$completedValueThisMonth = (float)$monthlyValueStmt->fetchColumn();

$monthlyTrendStmt = $db->prepare("
    SELECT DATE_FORMAT(b_date, '%Y-%m') AS trip_month,
           SUM(b_totaloutstandingbalance) AS completed_value
    FROM bookings
    WHERE b_status = 'Completed'
      AND b_date >= :trend_start
      AND b_date < :trend_end
    GROUP BY DATE_FORMAT(b_date, '%Y-%m')
    ORDER BY trip_month ASC
");
$monthlyTrendStmt->execute([':trend_start' => $trendStart, ':trend_end' => $trendEnd]);
$monthlyTrend = [];
foreach ($monthlyTrendStmt->fetchAll() as $row) {
    $monthlyTrend[$row['trip_month']] = (float)$row['completed_value'];
}

$weekStart = $today->modify('-6 days')->format('Y-m-d');
$weeklyStmt = $db->prepare("
    SELECT b_date, COUNT(*) AS booking_count
    FROM bookings
    WHERE b_date >= :week_start
      AND b_date < :tomorrow
    GROUP BY b_date
");
$weeklyStmt->execute([':week_start' => $weekStart, ':tomorrow' => $tomorrow]);
$weeklyCounts = [];
foreach ($weeklyStmt->fetchAll() as $row) {
    $weeklyCounts[$row['b_date']] = (int)$row['booking_count'];
}

$recentStmt = $db->query("
    SELECT b.booking_id, b.b_date, b.b_passengercount, b.b_admin_approval,
           b.b_status, b.b_totaloutstandingbalance, u.u_name
    FROM bookings b
    JOIN users u ON u.user_id = b.user_id
    ORDER BY b.created_at DESC, b.booking_id DESC
    LIMIT 6
");
$recentBookings = $recentStmt->fetchAll();

$chartMonths = [];
for ($offset = 5; $offset >= 0; $offset--) {
    $month = $today->modify("first day of -{$offset} months");
    $chartMonths[] = ['key' => $month->format('Y-m'), 'label' => $month->format('M')];
}
$maxMonthlyValue = max(array_merge([0], array_values($monthlyTrend)));
$revenuePoints = [];
foreach ($chartMonths as $index => $month) {
    $value = $monthlyTrend[$month['key']] ?? 0;
    $x = 40 + ($index * 59);
    $y = $maxMonthlyValue > 0 ? 165 - (($value / $maxMonthlyValue) * 135) : 165;
    $revenuePoints[] = [
        'x' => $x,
        'y' => $y,
        'key' => $month['key'],
        'label' => $month['label'],
        'value' => $value,
    ];
}
$revenuePolyline = implode(' ', array_map(function ($point) {
    return $point['x'] . ',' . number_format($point['y'], 1, '.', '');
}, $revenuePoints));
$revenueYTicks = [];
foreach ([30, 75, 120, 165] as $index => $y) {
    $tickValue = $maxMonthlyValue * (1 - ($index / 3));
    $revenueYTicks[] = [
        'y' => $y,
        'label' => $tickValue >= 1000
            ? number_format($tickValue / 1000, 1) . 'k'
            : number_format($tickValue, 0),
    ];
}
$weeklyChart = [];
for ($offset = 6; $offset >= 0; $offset--) {
    $date = $today->modify("-{$offset} days");
    $weeklyChart[] = ['key' => $date->format('Y-m-d'), 'label' => $date->format('D')];
}
$maxWeeklyCount = max(array_merge([0], array_values($weeklyCounts)));

$pageTitle = 'Admin Dashboard';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<main class="container my-4">
    <section class="admin-dashboard-heading mb-4">
        <div>
            <h2 class="fw-bold">Dashboard</h2>
            <p>Welcome back, <?= htmlspecialchars($_SESSION['user_name'] ?? 'Admin') ?>. Here's your operation at a glance.</p>
        </div>
        <div class="admin-dashboard-actions">
            <a class="btn" href="../admin/approve_bookings.php">Review Bookings<?= $pendingBookingsCount ? ' (' . $pendingBookingsCount . ')' : '' ?> <span aria-hidden="true">→</span></a>
            <a class="btn" href="../admin/manage_boats.php">Review Vessels &amp; Boatmen<?= $pendingBoatsCount ? ' (' . $pendingBoatsCount . ')' : '' ?> <span aria-hidden="true">→</span></a>
            <a class="btn" href="../admin/ledger.php">Financial Ledger <span aria-hidden="true">→</span></a>
        </div>
    </section>

    <section class="row g-3 mb-4" aria-label="Key booking statistics">
        <?php
        $stats = [
            ["Today's Bookings", number_format($todayBookings), 'Trips scheduled for today', '▣'],
            ['Total Tourists', number_format($touristCount), 'Registered tourist accounts', '♙'],
            ['Upcoming Trips', number_format($upcomingTrips), 'Approved trips ahead', '⚓'],
            ['Completed Value This Month', 'RM ' . number_format($completedValueThisMonth, 2), 'Completed booking value', '$'],
        ];
        foreach ($stats as $stat):
        ?>
            <div class="col-12 col-sm-6 col-xl-3">
                <article class="card admin-stat-card h-100">
                    <span class="admin-stat-icon" aria-hidden="true"><?= htmlspecialchars($stat[3]) ?></span>
                    <div class="admin-stat-label"><?= htmlspecialchars($stat[0]) ?></div>
                    <div class="admin-stat-value"><?= htmlspecialchars($stat[1]) ?></div>
                    <div class="admin-stat-note"><?= htmlspecialchars($stat[2]) ?></div>
                </article>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="row g-3 mb-4" aria-label="Booking and completed value analysis">
        <div class="col-12 col-xl-6">
            <article class="card admin-chart-card">
                <h3 class="admin-chart-title">Completed Booking Value</h3>
                <svg class="admin-revenue-chart" viewBox="0 0 360 205" role="img" aria-label="Completed booking value in ringgit for the last six months">
                    <?php foreach ($revenueYTicks as $tick): ?>
                        <line class="admin-chart-gridline" x1="40" y1="<?= $tick['y'] ?>" x2="345" y2="<?= $tick['y'] ?>"></line>
                        <text class="admin-chart-axis-label" x="35" y="<?= $tick['y'] + 4 ?>" text-anchor="end"><?= htmlspecialchars($tick['label']) ?></text>
                    <?php endforeach; ?>
                    <polyline class="admin-revenue-line" points="<?= htmlspecialchars($revenuePolyline) ?>"></polyline>
                    <?php foreach ($revenuePoints as $point): ?>
                        <circle
                            class="admin-revenue-point<?= $point['key'] === $today->format('Y-m') ? ' is-highlight' : '' ?>"
                            cx="<?= $point['x'] ?>"
                            cy="<?= number_format($point['y'], 1, '.', '') ?>"
                            r="4"
                        >
                            <title><?= htmlspecialchars($point['label'] . ': RM ' . number_format($point['value'], 2)) ?></title>
                        </circle>
                        <text class="admin-chart-month-label" x="<?= $point['x'] ?>" y="195" text-anchor="middle"><?= htmlspecialchars($point['label']) ?></text>
                    <?php endforeach; ?>
                </svg>
                <div class="admin-chart-legend">
                    <span><i></i>Completed trip value (RM)</span>
                    <span><i class="legend-highlight"></i>Current month marker</span>
                </div>
            </article>
        </div>
        <div class="col-12 col-xl-6">
            <article class="card admin-chart-card">
                <h3 class="admin-chart-title">Bookings This Week</h3>
                <div class="admin-chart" role="img" aria-label="Bookings scheduled for the last seven days">
                    <?php foreach ($weeklyChart as $day):
                        $count = $weeklyCounts[$day['key']] ?? 0;
                        $height = $maxWeeklyCount > 0 ? max(3, ($count / $maxWeeklyCount) * 100) : 3;
                    ?>
                        <div class="admin-chart-column" title="<?= htmlspecialchars($day['key'] . ': ' . $count . ' bookings') ?>">
                            <span class="admin-chart-bar<?= $day['key'] === $todayString ? ' is-highlight' : '' ?>" style="height: <?= number_format($height, 1, '.', '') ?>%"></span>
                            <span class="admin-chart-label"><?= htmlspecialchars($day['label']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="admin-chart-legend">
                    <span><i></i>Scheduled bookings</span>
                    <span><i class="legend-highlight"></i>Today</span>
                </div>
            </article>
        </div>
    </section>

    <section class="card admin-recent-bookings">
        <div class="card-header">
            <h3>Recent Bookings</h3>
            <a href="../admin/approve_bookings.php">Review pending bookings <span aria-hidden="true">→</span></a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Tourist / Agent</th>
                        <th>Trip Date</th>
                        <th>Passengers</th>
                        <th>Approval</th>
                        <th>Trip Status</th>
                        <th class="text-end">Booking Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$recentBookings): ?>
                        <tr><td colspan="7" class="py-4 text-center text-muted">No bookings have been submitted yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentBookings as $booking): ?>
                            <?php
                                $approval = $booking['b_admin_approval'] ?? 'Pending';
                                $approvalClass = $approval === 'Approved'
                                    ? 'success'
                                    : (in_array($approval, ['Rejected', 'Cancelled'], true) ? 'danger' : 'warning text-dark');
                                $tripStatus = $booking['b_status'] ?: 'Pending';
                            ?>
                            <tr>
                                <td class="fw-semibold">#BK-<?= str_pad((int)$booking['booking_id'], 4, '0', STR_PAD_LEFT) ?></td>
                                <td><?= htmlspecialchars($booking['u_name']) ?></td>
                                <td><?= date('d M Y', strtotime($booking['b_date'])) ?></td>
                                <td><?= (int)$booking['b_passengercount'] ?> pax</td>
                                <td><span class="badge bg-<?= $approvalClass ?>"><?= htmlspecialchars($approval) ?></span></td>
                                <td><?= htmlspecialchars($tripStatus) ?></td>
                                <td class="text-end">RM <?= number_format((float)$booking['b_totaloutstandingbalance'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
