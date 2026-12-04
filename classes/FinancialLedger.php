<?php
require_once __DIR__ . '/Notification.php';

class FinancialLedger {
    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    public function getMonthlySummary($month) {
        $startDate = $month . '-01';
        $endDate = (new DateTimeImmutable($startDate))->modify('+1 month')->format('Y-m-d');

        $stmt = $this->db->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN transaction_type = 'Income' THEN amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN transaction_type = 'Expense' THEN amount ELSE 0 END), 0) AS expenses
            FROM financial_transactions
            WHERE transaction_date >= :start_date
              AND transaction_date < :end_date
              AND voided_at IS NULL
        ");
        $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
        $summary = $stmt->fetch();
        $summary['income'] = (float)$summary['income'];
        $summary['expenses'] = (float)$summary['expenses'];
        $summary['net'] = $summary['income'] - $summary['expenses'];

        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(b_totaloutstandingbalance), 0)
            FROM bookings
            WHERE b_status = 'Completed'
              AND b_date >= :start_date
              AND b_date < :end_date
        ");
        $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
        $summary['completed_booking_value'] = (float)$stmt->fetchColumn();

        return $summary;
    }

    public function getActivityPopularity($month) {
        $startDate = $month . '-01';
        $endDate = (new DateTimeImmutable($startDate))->modify('+1 month')->format('Y-m-d');
        $stmt = $this->db->prepare("
            SELECT a.A_name,
                   SUM(ao.AO_quantityBooked) AS quantity,
                   SUM(ao.AO_subtotal) AS revenue
            FROM ActivityAddOn ao
            JOIN Activity a ON a.ActivityID = ao.ActivityID
            JOIN bookings b ON b.booking_id = ao.booking_id
            WHERE b.b_status = 'Completed'
              AND b.b_date >= :start_date
              AND b.b_date < :end_date
            GROUP BY a.ActivityID, a.A_name
            ORDER BY quantity DESC, a.A_name ASC
            LIMIT 10
        ");
        $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
        return $stmt->fetchAll();
    }

    public function getEligibleBookings() {
        $stmt = $this->db->query("
            SELECT b.booking_id, b.b_date, b.b_status, b.b_totaloutstandingbalance,
                   u.u_name,
                   CASE WHEN s.booking_id IS NULL THEN 0 ELSE 1 END AS is_settled
            FROM bookings b
            JOIN users u ON u.user_id = b.user_id
            LEFT JOIN trip_financial_settlements s ON s.booking_id = b.booking_id
            WHERE b.b_admin_approval = 'Approved'
              AND b.b_status IN ('Confirmed', 'Completed')
              AND b.boat_id IS NOT NULL
              AND b.boat_id <> 0
            ORDER BY b.b_date DESC, b.booking_id DESC
        ");
        return $stmt->fetchAll();
    }

    public function getRecentTransactions($limit = 50) {
        $limit = max(1, min(200, (int)$limit));
        $stmt = $this->db->query("
            SELECT t.*, b.b_date, b.b_status, u.u_name AS booking_owner,
                   entered.u_name AS entered_by_name,
                   voider.u_name AS voided_by_name,
                   CASE WHEN s.booking_id IS NULL THEN 0 ELSE 1 END AS is_settled
            FROM financial_transactions t
            JOIN bookings b ON b.booking_id = t.booking_id
            JOIN users u ON u.user_id = b.user_id
            JOIN users entered ON entered.user_id = t.created_by
            LEFT JOIN users voider ON voider.user_id = t.voided_by
            LEFT JOIN trip_financial_settlements s ON s.booking_id = t.booking_id
            ORDER BY t.transaction_date DESC, t.transaction_id DESC
            LIMIT {$limit}
        ");
        return $stmt->fetchAll();
    }

    public function voidTransaction($transactionId, $adminId, $reason) {
        $this->db->beginTransaction();
        try {
            $transactionStmt = $this->db->prepare("
                SELECT t.booking_id, t.voided_at, t.transaction_type, t.amount
                FROM financial_transactions t
                WHERE t.transaction_id = :transaction_id
                FOR UPDATE
            ");
            $transactionStmt->execute([':transaction_id' => $transactionId]);
            $transaction = $transactionStmt->fetch();
            if (!$transaction) {
                throw new RuntimeException('Financial transaction not found.');
            }

            $bookingStmt = $this->db->prepare("
                SELECT booking_id
                FROM bookings
                WHERE booking_id = :booking_id
                FOR UPDATE
            ");
            $bookingStmt->execute([':booking_id' => $transaction['booking_id']]);
            if (!$bookingStmt->fetch()) {
                throw new RuntimeException('The trip for this transaction could not be found.');
            }

            if ($transaction['voided_at'] !== null) {
                throw new RuntimeException('This transaction has already been voided.');
            }

            $settlementStmt = $this->db->prepare("
                SELECT booking_id
                FROM trip_financial_settlements
                WHERE booking_id = :booking_id
            ");
            $settlementStmt->execute([':booking_id' => $transaction['booking_id']]);
            if ($settlementStmt->fetch()) {
                throw new RuntimeException('Transactions for a settled trip cannot be voided.');
            }

            $voidStmt = $this->db->prepare("
                UPDATE financial_transactions
                SET voided_at = CURRENT_TIMESTAMP,
                    voided_by = :voided_by,
                    void_reason = :void_reason
                WHERE transaction_id = :transaction_id
                  AND voided_at IS NULL
            ");
            $voidStmt->execute([
                ':voided_by' => $adminId,
                ':void_reason' => $reason,
                ':transaction_id' => $transactionId,
            ]);
            if ($voidStmt->rowCount() !== 1) {
                throw new RuntimeException('This transaction has already been voided.');
            }

            if ($transaction['transaction_type'] === 'Income') {
                $notifications = new Notification($this->db);
                $notifications->notifyBookingParties(
                    (int)$transaction['booking_id'],
                    'Payment record voided',
                    'An income record of RM ' . number_format((float)$transaction['amount'], 2)
                        . ' for booking #BK-' . (int)$transaction['booking_id'] . ' was voided.',
                    'admin/ledger.php',
                    [(int)$adminId]
                );
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function getSettledTrips($limit = 20) {
        $limit = max(1, min(100, (int)$limit));
        $stmt = $this->db->query("
            SELECT s.booking_id, s.settled_at, s.settlement_note,
                   b.b_date, b.b_totaloutstandingbalance,
                   owner.u_name AS booking_owner,
                   admin.u_name AS settled_by_name
            FROM trip_financial_settlements s
            JOIN bookings b ON b.booking_id = s.booking_id
            JOIN users owner ON owner.user_id = b.user_id
            JOIN users admin ON admin.user_id = s.settled_by
            ORDER BY s.settled_at DESC
            LIMIT {$limit}
        ");
        return $stmt->fetchAll();
    }

    public function recordTransaction(array $data) {
        $this->db->beginTransaction();
        try {
            $bookingStmt = $this->db->prepare("
                SELECT b.booking_id
                FROM bookings b
                WHERE b.booking_id = :booking_id
                  AND b.b_admin_approval = 'Approved'
                  AND b.b_status IN ('Confirmed', 'Completed')
                  AND b.boat_id IS NOT NULL
                  AND b.boat_id <> 0
                FOR UPDATE
            ");
            $bookingStmt->execute([':booking_id' => $data['booking_id']]);
            if (!$bookingStmt->fetch()) {
                throw new RuntimeException('Select an approved trip that has a boat assigned.');
            }

            $settlementStmt = $this->db->prepare("
                SELECT booking_id FROM trip_financial_settlements WHERE booking_id = :booking_id
            ");
            $settlementStmt->execute([':booking_id' => $data['booking_id']]);
            if ($settlementStmt->fetch()) {
                throw new RuntimeException('This trip is already settled. No further ledger entries can be added.');
            }

            $stmt = $this->db->prepare("
                INSERT INTO financial_transactions
                    (booking_id, transaction_type, category, payment_method, amount,
                     transaction_date, description, created_by)
                VALUES
                    (:booking_id, :transaction_type, :category, :payment_method, :amount,
                     :transaction_date, :description, :created_by)
            ");
            $stmt->execute([
                ':booking_id' => $data['booking_id'],
                ':transaction_type' => $data['transaction_type'],
                ':category' => $data['category'],
                ':payment_method' => $data['payment_method'],
                ':amount' => $data['amount'],
                ':transaction_date' => $data['transaction_date'],
                ':description' => $data['description'] ?: null,
                ':created_by' => $data['created_by'],
            ]);

            if ($data['transaction_type'] === 'Income') {
                $notifications = new Notification($this->db);
                $notifications->notifyBookingParties(
                    (int)$data['booking_id'],
                    'Payment recorded',
                    'A payment of RM ' . number_format((float)$data['amount'], 2)
                        . ' was recorded for booking #BK-' . (int)$data['booking_id'] . '.',
                    'admin/ledger.php',
                    [(int)$data['created_by']]
                );
            }

            $this->db->commit();
            return (int)$this->db->lastInsertId();
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function markSettled($bookingId, $adminId, $note = '') {
        $this->db->beginTransaction();
        try {
            $bookingStmt = $this->db->prepare("
                SELECT b.booking_id, b.b_status, b.b_totaloutstandingbalance
                FROM bookings b
                WHERE b.booking_id = :booking_id
                  AND b.b_admin_approval = 'Approved'
                  AND b.boat_id IS NOT NULL
                  AND b.boat_id <> 0
                FOR UPDATE
            ");
            $bookingStmt->execute([':booking_id' => $bookingId]);
            $booking = $bookingStmt->fetch();

            if (!$booking) {
                throw new RuntimeException('Approved trip not found or no boat is assigned.');
            }

            $settlementCheck = $this->db->prepare("
                SELECT booking_id FROM trip_financial_settlements WHERE booking_id = :booking_id
            ");
            $settlementCheck->execute([':booking_id' => $bookingId]);
            if ($settlementCheck->fetch()) {
                throw new RuntimeException('This trip has already been settled.');
            }
            if ($booking['b_status'] !== 'Completed') {
                throw new RuntimeException('Only completed trips can be marked Paid and Settled.');
            }

            $incomeStmt = $this->db->prepare("
                SELECT COALESCE(SUM(amount), 0)
                FROM financial_transactions
                WHERE booking_id = :booking_id
                  AND transaction_type = 'Income'
                  AND voided_at IS NULL
            ");
            $incomeStmt->execute([':booking_id' => $bookingId]);
            $receivedCents = (int)round((float)$incomeStmt->fetchColumn() * 100);
            $requiredCents = (int)round((float)$booking['b_totaloutstandingbalance'] * 100);

            if ($receivedCents < $requiredCents) {
                $remaining = ($requiredCents - $receivedCents) / 100;
                throw new RuntimeException('Recorded trip receipts are short by RM ' . number_format($remaining, 2) . '. Record the remaining payment before settling.');
            }

            $settlementStmt = $this->db->prepare("
                INSERT INTO trip_financial_settlements (booking_id, settled_by, settlement_note)
                VALUES (:booking_id, :settled_by, :settlement_note)
            ");
            $settlementStmt->execute([
                ':booking_id' => $bookingId,
                ':settled_by' => $adminId,
                ':settlement_note' => trim($note) ?: null,
            ]);

            $notifications = new Notification($this->db);
            $notifications->notifyBookingParties(
                (int)$bookingId,
                'Trip paid and settled',
                "Booking #BK-{$bookingId} was marked paid and settled.",
                'admin/ledger.php',
                [(int)$adminId]
            );

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
