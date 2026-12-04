<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);
require_once '../classes/Database.php';
require_once '../classes/FinancialLedger.php';

date_default_timezone_set('Asia/Kuala_Lumpur');
$db = (new Database())->connect();
$db->exec("SET time_zone = '+08:00'");
$ledger = new FinancialLedger($db);

$today = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
$monthInput = $_GET['month'] ?? $today->format('Y-m');
$month = is_string($monthInput) ? $monthInput : $today->format('Y-m');
$monthDate = DateTimeImmutable::createFromFormat('!Y-m', $month);
if (!$monthDate || $monthDate->format('Y-m') !== $month) {
    $month = $today->format('Y-m');
}

$summary = $ledger->getMonthlySummary($month);
$activityPopularity = $ledger->getActivityPopularity($month);

$startDate = $month . '-01';
$endDate = (new DateTimeImmutable($startDate))->modify('+1 month')->format('Y-m-d');
$expenseStmt = $db->prepare("
    SELECT category, SUM(amount) AS total
    FROM financial_transactions
    WHERE transaction_type = 'Expense'
      AND voided_at IS NULL
      AND transaction_date >= :start_date
      AND transaction_date < :end_date
    GROUP BY category
    ORDER BY total DESC, category ASC
");
$expenseStmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
$expenseBreakdown = $expenseStmt->fetchAll();
$expenseBreakdown = array_values(array_filter($expenseBreakdown, function ($expense) {
    return (float)$expense['total'] > 0;
}));

$expenseColors = ['#0798b5', '#f59e0b', '#1d2938', '#94a3b8', '#10b981', '#ef4444', '#8b5cf6'];
$expenseTotal = 0;
foreach ($expenseBreakdown as $expense) {
    $expenseTotal += (float)$expense['total'];
}

$expenseChartRows = [];
$expenseGradientSlices = [];
$expenseChartDescription = [];
$angleStart = 0;
foreach ($expenseBreakdown as $index => $expense) {
    $amount = (float)$expense['total'];
    $angleEnd = $index === count($expenseBreakdown) - 1
        ? 360
        : $angleStart + ($amount / $expenseTotal * 360);
    $color = $expenseColors[$index % count($expenseColors)];
    $share = $amount / $expenseTotal * 100;
    $expenseChartRows[] = [
        'category' => $expense['category'],
        'amount' => $amount,
        'share' => $share,
        'color' => $color,
    ];
    $expenseGradientSlices[] = $color . ' ' .
        number_format($angleStart, 2, '.', '') . 'deg ' .
        number_format($angleEnd, 2, '.', '') . 'deg';
    $expenseChartDescription[] = $expense['category'] . ': ' . number_format($share, 1) . '%';
    $angleStart = $angleEnd;
}
$expensePieBackground = $expenseGradientSlices
    ? 'conic-gradient(from -90deg, ' . implode(', ', $expenseGradientSlices) . ')'
    : '';

$maxPopularity = $activityPopularity
    ? max(array_map(function ($row) { return (int)$row['quantity']; }, $activityPopularity))
    : 0;

$pageTitle = 'Reports & Analytics';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<main class="container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1">Reports &amp; Analytics</h2>
            <p class="text-muted mb-0">Review recorded cash, completed-trip add-ons, and expenses.</p>
        </div>
        <form method="GET" class="d-flex align-items-center gap-2">
            <label for="report-month" class="form-label mb-0 fw-semibold text-nowrap">Reporting month</label>
            <input id="report-month" type="month" class="form-control" name="month" value="<?= htmlspecialchars($month) ?>">
            <button type="submit" class="btn btn-outline-primary">View</button>
        </form>
    </div>

    <div class="alert alert-info" role="note">
        <strong>Accounting note:</strong> booking totals are amounts due, not proof of payment. Only active income entries recorded below count as receipts or earnings. Mistaken entries can be voided with a reason; the audit record remains visible. Online payments are not automatically imported because this system does not yet have a payment gateway.
    </div>

    <section class="row g-3 mb-4" aria-label="Monthly financial summary">
        <div class="col-12 col-sm-6 col-xl-3">
            <article class="card h-100"><div class="card-body">
                <div class="small text-muted">Recorded receipts · <?= htmlspecialchars($month) ?></div>
                <div class="fs-4 fw-bold text-success">RM <?= number_format($summary['income'], 2) ?></div>
            </div></article>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <article class="card h-100"><div class="card-body">
                <div class="small text-muted">Recorded expenses · <?= htmlspecialchars($month) ?></div>
                <div class="fs-4 fw-bold text-danger">RM <?= number_format($summary['expenses'], 2) ?></div>
            </div></article>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <article class="card h-100"><div class="card-body">
                <div class="small text-muted">Net recorded cash · <?= htmlspecialchars($month) ?></div>
                <div class="fs-4 fw-bold">RM <?= number_format($summary['net'], 2) ?></div>
            </div></article>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <article class="card h-100"><div class="card-body">
                <div class="small text-muted">Completed booking value · <?= htmlspecialchars($month) ?></div>
                <div class="fs-4 fw-bold text-primary">RM <?= number_format($summary['completed_booking_value'], 2) ?></div>
                <div class="small text-muted">Not necessarily collected.</div>
            </div></article>
        </div>
    </section>

    <section class="row g-4" aria-label="Monthly add-on and expense reports">
        <div class="col-12 col-lg-6">
            <article class="card h-100">
                <div class="card-header bg-primary text-white fw-bold">Popular Add-ons · Completed Trips</div>
                <div class="card-body">
                    <?php if (!$activityPopularity): ?>
                        <p class="text-muted mb-0">No completed-trip add-on activity for this month.</p>
                    <?php else: ?>
                        <?php foreach ($activityPopularity as $activity): ?>
                            <?php $barWidth = $maxPopularity > 0 ? ((int)$activity['quantity'] / $maxPopularity) * 100 : 0; ?>
                            <div class="mb-3">
                                <div class="d-flex justify-content-between flex-wrap gap-1 small mb-1">
                                    <strong><?= htmlspecialchars($activity['A_name']) ?></strong>
                                    <span><?= (int)$activity['quantity'] ?> tickets · Add-on value RM <?= number_format((float)$activity['revenue'], 2) ?></span>
                                </div>
                                <div
                                    class="progress"
                                    role="progressbar"
                                    aria-label="<?= htmlspecialchars($activity['A_name']) ?> popularity"
                                    aria-valuenow="<?= (int)$activity['quantity'] ?>"
                                    aria-valuemin="0"
                                    aria-valuemax="<?= $maxPopularity ?>"
                                >
                                    <div class="progress-bar" style="width: <?= number_format($barWidth, 2, '.', '') ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </article>
        </div>
        <div class="col-12 col-lg-6">
            <article class="card h-100">
                <div class="card-header bg-dark text-white fw-bold">Expense Breakdown · <?= htmlspecialchars($month) ?></div>
                <div class="card-body">
                    <?php if (!$expenseChartRows): ?>
                        <p class="text-muted mb-0">No trip expenses recorded this month.</p>
                    <?php else: ?>
                        <div class="report-expense-visual">
                            <div
                                class="report-expense-pie"
                                role="img"
                                aria-label="Expense share: <?= htmlspecialchars(implode(', ', $expenseChartDescription)) ?>"
                                style="background: <?= htmlspecialchars($expensePieBackground, ENT_QUOTES, 'UTF-8') ?>"
                            ></div>
                            <ul class="report-expense-legend">
                                <?php foreach ($expenseChartRows as $expense): ?>
                                    <li>
                                        <span class="report-expense-swatch" style="--expense-color: <?= htmlspecialchars($expense['color'], ENT_QUOTES, 'UTF-8') ?>"></span>
                                        <span class="report-expense-legend-copy">
                                            <strong><?= htmlspecialchars($expense['category']) ?></strong>
                                            <small><?= number_format($expense['share'], 1) ?>% · RM <?= number_format($expense['amount'], 2) ?></small>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </article>
        </div>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
