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

if (empty($_SESSION['financial_ledger_token'])) {
    $_SESSION['financial_ledger_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['financial_ledger_token'], $token)) {
        $_SESSION['financial_ledger_flash'] = ['danger', 'The form expired. Please try again.'];
        header('Location: ledger.php');
        exit;
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    try {
        if ($action === 'record_transaction') {
            $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
            $transactionType = is_string($_POST['transaction_type'] ?? null) ? $_POST['transaction_type'] : '';
            $category = is_string($_POST['category'] ?? null) ? trim($_POST['category']) : '';
            $paymentMethod = is_string($_POST['payment_method'] ?? null) ? trim($_POST['payment_method']) : '';
            $rawAmount = $_POST['amount'] ?? null;
            $amount = is_scalar($rawAmount) ? filter_var($rawAmount, FILTER_VALIDATE_FLOAT) : false;
            $transactionDate = is_string($_POST['transaction_date'] ?? null) ? $_POST['transaction_date'] : '';
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $transactionDate);
            $description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
            $todayDate = new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur'));

            $incomeCategories = ['Booking Payment', 'On-site Cash'];
            $expenseCategories = ['Fuel', 'External Boat Rental', 'Jetty Fees', 'Boatman Wages', 'Seafood Supplies', 'Refund', 'Other Expense'];
            $paymentMethods = ['Cash', 'Bank Transfer', 'Card', 'E-wallet', 'Other'];

            if (!$bookingId || !in_array($transactionType, ['Income', 'Expense'], true)) {
                throw new RuntimeException('Select a trip and transaction type.');
            }
            if ($amount === false || $amount <= 0 || $amount > 99999999.99) {
                throw new RuntimeException('Enter an amount greater than RM 0.00.');
            }
            if (!$date || $date->format('Y-m-d') !== $transactionDate) {
                throw new RuntimeException('Enter a valid transaction date.');
            }
            if ($date > $todayDate) {
                throw new RuntimeException('Transaction date cannot be in the future.');
            }
            if (strlen($description) > 500) {
                throw new RuntimeException('Notes must be 500 characters or fewer.');
            }
            if ($transactionType === 'Income') {
                if (!in_array($category, $incomeCategories, true) || !in_array($paymentMethod, $paymentMethods, true)) {
                    throw new RuntimeException('Select a valid income category and payment method.');
                }
            } elseif (!in_array($category, $expenseCategories, true)) {
                throw new RuntimeException('Select a valid trip expense category.');
            } else {
                $paymentMethod = '';
            }

            $ledger->recordTransaction([
                'booking_id' => $bookingId,
                'transaction_type' => $transactionType,
                'category' => $category,
                'payment_method' => $paymentMethod ?: null,
                'amount' => round($amount, 2),
                'transaction_date' => $transactionDate,
                'description' => $description,
                'created_by' => (int)$_SESSION['user_id'],
            ]);
            $_SESSION['financial_ledger_flash'] = ['success', 'Financial transaction recorded.'];
        } elseif ($action === 'settle_trip') {
            $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$bookingId) {
                throw new RuntimeException('Select a valid trip to settle.');
            }
            $settlementNote = is_string($_POST['settlement_note'] ?? null) ? trim($_POST['settlement_note']) : '';
            if (strlen($settlementNote) > 500) {
                throw new RuntimeException('Settlement note must be 500 characters or fewer.');
            }
            $ledger->markSettled($bookingId, (int)$_SESSION['user_id'], $settlementNote);
            $_SESSION['financial_ledger_flash'] = ['success', 'Trip marked Paid and Settled.'];
        } elseif ($action === 'void_transaction') {
            $transactionId = filter_var($_POST['transaction_id'] ?? null, FILTER_VALIDATE_INT);
            $voidReason = is_string($_POST['void_reason'] ?? null) ? trim($_POST['void_reason']) : '';
            if (!$transactionId) {
                throw new RuntimeException('Select a valid financial transaction.');
            }
            if ($voidReason === '' || strlen($voidReason) > 500) {
                throw new RuntimeException('Enter a reason of 1 to 500 characters for voiding this transaction.');
            }
            $ledger->voidTransaction($transactionId, (int)$_SESSION['user_id'], $voidReason);
            $_SESSION['financial_ledger_flash'] = ['success', 'Transaction voided. It remains in the history but no longer counts in totals.'];
        } else {
            throw new RuntimeException('Invalid ledger action.');
        }
    } catch (PDOException $e) {
        $_SESSION['financial_ledger_flash'] = ['danger', 'The financial record could not be saved. Check that the ledger migration has been run.'];
    } catch (RuntimeException $e) {
        $_SESSION['financial_ledger_flash'] = ['warning', $e->getMessage()];
    }

    header('Location: ledger.php');
    exit;
}

$flash = $_SESSION['financial_ledger_flash'] ?? null;
unset($_SESSION['financial_ledger_flash']);
$eligibleBookings = $ledger->getEligibleBookings();
$recentTransactions = $ledger->getRecentTransactions();
$settledTrips = $ledger->getSettledTrips();
$completedUnsettled = array_filter($eligibleBookings, function ($booking) {
    return $booking['b_status'] === 'Completed' && !(int)$booking['is_settled'];
});

$pageTitle = 'Admin Financial Ledger';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1">Financial Ledger</h2>
            <p class="text-muted mb-0">Record transactions, settle completed trips, and review the audit trail. See <a href="report.php">Reports &amp; Analytics</a> for monthly summaries.</p>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash[0]) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($flash[1]) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-dark text-white fw-bold">Record Trip Transaction</div>
                <div class="card-body">
                    <?php if (!$eligibleBookings): ?>
                        <p class="text-muted mb-0">No approved trips with an assigned boat are available for ledger entries.</p>
                    <?php else: ?>
                        <form method="POST" id="transaction-form">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['financial_ledger_token']) ?>">
                            <input type="hidden" name="action" value="record_transaction">
                            <div class="mb-3">
                                <label for="transaction-booking" class="form-label fw-semibold">Trip</label>
                                <select id="transaction-booking" class="form-select" name="booking_id" required>
                                    <option value="">Select a trip</option>
                                    <?php foreach ($eligibleBookings as $booking): ?>
                                        <?php if (!(int)$booking['is_settled']): ?>
                                            <option value="<?= (int)$booking['booking_id'] ?>">
                                                #BK-<?= str_pad((int)$booking['booking_id'], 4, '0', STR_PAD_LEFT) ?> ·
                                                <?= htmlspecialchars(date('d M Y', strtotime($booking['b_date']))) ?> ·
                                                <?= htmlspecialchars($booking['u_name']) ?> · <?= htmlspecialchars($booking['b_status']) ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="transaction-type" class="form-label fw-semibold">Transaction type</label>
                                <select id="transaction-type" class="form-select" name="transaction_type" required>
                                    <option value="Income">Income received</option>
                                    <option value="Expense">Trip expense</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="transaction-category" class="form-label fw-semibold">Category</label>
                                <select id="transaction-category" class="form-select" name="category" required></select>
                            </div>
                            <div class="mb-3" id="payment-method-group">
                                <label for="payment-method" class="form-label fw-semibold">Payment method</label>
                                <select id="payment-method" class="form-select" name="payment_method">
                                    <option>Cash</option><option>Bank Transfer</option><option>Card</option><option>E-wallet</option><option>Other</option>
                                </select>
                            </div>
                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <label for="transaction-amount" class="form-label fw-semibold">Amount (RM)</label>
                                    <input id="transaction-amount" class="form-control" type="number" name="amount" min="0.01" max="99999999.99" step="0.01" required>
                                </div>
                                <div class="col-sm-6">
                                    <label for="transaction-date" class="form-label fw-semibold">Date received / paid</label>
                                    <input id="transaction-date" class="form-control" type="date" name="transaction_date" value="<?= htmlspecialchars($today->format('Y-m-d')) ?>" max="<?= htmlspecialchars($today->format('Y-m-d')) ?>" required>
                                </div>
                            </div>
                            <div class="mt-3 mb-3">
                                <label for="transaction-description" class="form-label fw-semibold">Notes / receipt reference</label>
                                <textarea id="transaction-description" class="form-control" name="description" rows="2" maxlength="500"></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Save Transaction</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-secondary text-white fw-bold">Completed Trips Awaiting Settlement</div>
                <div class="card-body p-0">
                    <?php if (!$completedUnsettled): ?>
                        <div class="p-4 text-muted">No completed trips are awaiting settlement.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light"><tr><th>Trip</th><th>Booking amount</th><th>Recorded receipts</th><th>Action</th></tr></thead>
                                <tbody>
                                    <?php foreach ($completedUnsettled as $booking): ?>
                                        <?php
                                            $receiptStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM financial_transactions WHERE booking_id = :booking_id AND transaction_type = 'Income' AND voided_at IS NULL");
                                            $receiptStmt->execute([':booking_id' => $booking['booking_id']]);
                                            $receipts = (float)$receiptStmt->fetchColumn();
                                            $bookingAmount = (float)$booking['b_totaloutstandingbalance'];
                                            $canSettle = round($receipts * 100) >= round($bookingAmount * 100);
                                        ?>
                                        <tr>
                                            <td>#BK-<?= str_pad((int)$booking['booking_id'], 4, '0', STR_PAD_LEFT) ?><br><small><?= htmlspecialchars(date('d M Y', strtotime($booking['b_date']))) ?></small></td>
                                            <td>RM <?= number_format($bookingAmount, 2) ?></td>
                                            <td>RM <?= number_format($receipts, 2) ?></td>
                                            <td>
                                                <?php if ($canSettle): ?>
                                                    <form method="POST" class="settle-form">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['financial_ledger_token']) ?>">
                                                        <input type="hidden" name="action" value="settle_trip">
                                                        <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">
                                                        <input type="text" class="form-control form-control-sm mb-1" name="settlement_note" maxlength="500" placeholder="Settlement note (optional)">
                                                        <button type="submit" class="btn btn-sm btn-success">Mark Paid &amp; Settled</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="small text-muted">Record full payment first</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-success text-white fw-bold">Recently Paid and Settled Trips</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Trip</th><th>Client</th><th>Booking amount</th><th>Settled on</th><th>Recorded by</th><th>Note</th></tr></thead>
                    <tbody>
                        <?php if (!$settledTrips): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No trips have been settled yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($settledTrips as $settledTrip): ?>
                                <tr>
                                    <td>#BK-<?= str_pad((int)$settledTrip['booking_id'], 4, '0', STR_PAD_LEFT) ?><br><small><?= htmlspecialchars(date('d M Y', strtotime($settledTrip['b_date']))) ?></small></td>
                                    <td><?= htmlspecialchars($settledTrip['booking_owner']) ?></td>
                                    <td>RM <?= number_format((float)$settledTrip['b_totaloutstandingbalance'], 2) ?></td>
                                    <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime($settledTrip['settled_at']))) ?></td>
                                    <td><?= htmlspecialchars($settledTrip['settled_by_name']) ?></td>
                                    <td><?= htmlspecialchars($settledTrip['settlement_note'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-dark text-white fw-bold">Recent Financial Transactions</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Date</th><th>Trip / Client</th><th>Type</th><th>Category</th><th>Method</th><th class="text-end">Amount</th><th>Recorded by</th><th>Notes / Audit</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php if (!$recentTransactions): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">No financial transactions recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentTransactions as $transaction): ?>
                                <tr>
                                    <td><?= htmlspecialchars(date('d M Y', strtotime($transaction['transaction_date']))) ?></td>
                                    <td>#BK-<?= str_pad((int)$transaction['booking_id'], 4, '0', STR_PAD_LEFT) ?><br><small><?= htmlspecialchars($transaction['booking_owner']) ?></small></td>
                                    <td>
                                        <span class="badge <?= $transaction['transaction_type'] === 'Income' ? 'bg-success' : 'bg-danger' ?>"><?= htmlspecialchars($transaction['transaction_type']) ?></span>
                                        <?php if ($transaction['voided_at'] !== null): ?><br><span class="badge bg-secondary mt-1">Voided</span><?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($transaction['category']) ?></td>
                                    <td><?= htmlspecialchars($transaction['payment_method'] ?? '—') ?></td>
                                    <td class="text-end fw-semibold <?= $transaction['voided_at'] !== null ? 'text-muted text-decoration-line-through' : '' ?>">RM <?= number_format((float)$transaction['amount'], 2) ?></td>
                                    <td><?= htmlspecialchars($transaction['entered_by_name']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($transaction['description'] ?? '') ?>
                                        <?php if ($transaction['voided_at'] !== null): ?>
                                            <div class="small text-danger mt-1">
                                                Void reason: <?= htmlspecialchars($transaction['void_reason']) ?><br>
                                                By <?= htmlspecialchars($transaction['voided_by_name'] ?? 'Admin') ?> · <?= htmlspecialchars(date('d M Y, h:i A', strtotime($transaction['voided_at']))) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($transaction['voided_at'] !== null): ?>
                                            <span class="small text-muted">Voided</span>
                                        <?php elseif ((int)$transaction['is_settled']): ?>
                                            <span class="small text-muted">Trip settled</span>
                                        <?php else: ?>
                                            <form method="POST" class="void-form">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['financial_ledger_token']) ?>">
                                                <input type="hidden" name="action" value="void_transaction">
                                                <input type="hidden" name="transaction_id" value="<?= (int)$transaction['transaction_id'] ?>">
                                                <label class="visually-hidden" for="void-reason-<?= (int)$transaction['transaction_id'] ?>">Reason for voiding</label>
                                                <input id="void-reason-<?= (int)$transaction['transaction_id'] ?>" class="form-control form-control-sm mb-1" type="text" name="void_reason" maxlength="500" placeholder="Reason required" required>
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Undo</button>
                                            </form>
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
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const type = document.getElementById('transaction-type');
    const category = document.getElementById('transaction-category');
    const methodGroup = document.getElementById('payment-method-group');
    const paymentMethod = document.getElementById('payment-method');
    const incomeCategories = ['Booking Payment', 'On-site Cash'];
    const expenseCategories = ['Fuel', 'External Boat Rental', 'Jetty Fees', 'Boatman Wages', 'Seafood Supplies', 'Refund', 'Other Expense'];

    function updateTransactionFields() {
        const isIncome = type.value === 'Income';
        const categories = isIncome ? incomeCategories : expenseCategories;
        category.replaceChildren();
        categories.forEach(function (item) {
            const option = document.createElement('option');
            option.value = item;
            option.textContent = item;
            category.appendChild(option);
        });
        methodGroup.classList.toggle('d-none', !isIncome);
        paymentMethod.required = isIncome;
        paymentMethod.disabled = !isIncome;
    }

    type.addEventListener('change', updateTransactionFields);
    updateTransactionFields();

    document.querySelectorAll('.settle-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm('Confirm that all receipts and trip costs have been reconciled and this completed trip should be marked Paid and Settled?')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('.void-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm('Void this transaction? It will remain in the audit history but no longer count in the ledger.')) {
                event.preventDefault();
            }
        });
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
