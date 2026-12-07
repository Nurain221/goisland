<?php
require_once __DIR__ . '/Notification.php';

class WaterSportActivity {
    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    public function getAll() {
        $stmt = $this->db->query("SELECT * FROM activity ORDER BY A_name ASC");
        return $stmt->fetchAll();
    }

    public function getAvailable($tripDate = null) {
        if (!$tripDate) {
            return $this->getAvailable(date('Y-m-d'));
        }

        $sql = "SELECT a.*
                FROM activity a
                LEFT JOIN activitydateavailability av
                  ON av.ActivityID = a.ActivityID
                 AND av.available_date = :trip_date
                WHERE COALESCE(av.is_available, a.A_isAvailableToday) = 1
                ORDER BY a.A_name ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':trip_date' => $tripDate]);
        return $stmt->fetchAll();
    }

    public function getAvailableForBooking($tripDate, $bookingId) {
        $activities = $this->getAvailable($tripDate);
        $usedStmt = $this->db->prepare("
            SELECT COALESCE(SUM(ao.AO_quantityBooked), 0)
            FROM activityaddon ao
            JOIN bookings b ON b.booking_id = ao.booking_id
            WHERE ao.ActivityID = :activity_id
              AND b.b_date = :trip_date
              AND b.booking_id != :booking_id
              AND COALESCE(b.b_status, '') != 'Cancelled'
              AND COALESCE(b.b_admin_approval, '') NOT IN ('Rejected', 'Cancelled')
        ");

        foreach ($activities as &$activity) {
            $usedStmt->execute([
                ':activity_id' => $activity['ActivityID'],
                ':trip_date' => $tripDate,
                ':booking_id' => $bookingId,
            ]);
            $usedByOtherBookings = (int)$usedStmt->fetchColumn();
            $activity['available_slots'] = max(0, (int)$activity['A_dailyLimit'] - $usedByOtherBookings);
        }
        unset($activity);

        return $activities;
    }

    public function getById($activityId) {
        $stmt = $this->db->prepare("SELECT * FROM activity WHERE ActivityID = :activity_id");
        $stmt->execute([':activity_id' => $activityId]);
        return $stmt->fetch();
    }

    public function create($name, $price, $dailyLimit, $isAvailable) {
        $stmt = $this->db->prepare("INSERT INTO activity
                                    (A_name, A_price, A_dailyLimit, A_isAvailableToday)
                                    VALUES (:name, :price, :daily_limit, :available)");
        return $stmt->execute([
            ':name' => $name,
            ':price' => $price,
            ':daily_limit' => $dailyLimit,
            ':available' => $isAvailable
        ]);
    }

    public function update($activityId, $name, $price, $dailyLimit, $isAvailable) {
        $stmt = $this->db->prepare("UPDATE activity SET
                                    A_name = :name,
                                    A_price = :price,
                                    A_dailyLimit = :daily_limit,
                                    A_isAvailableToday = :available
                                    WHERE ActivityID = :activity_id");
        $stmt->execute([
            ':activity_id' => $activityId,
            ':name' => $name,
            ':price' => $price,
            ':daily_limit' => $dailyLimit,
            ':available' => $isAvailable
        ]);
        return $stmt->rowCount() >= 0;
    }

    public function delete($activityId) {
        $stmt = $this->db->prepare("DELETE FROM activity WHERE ActivityID = :activity_id");
        $stmt->execute([':activity_id' => $activityId]);
        return true;
    }

    public function getAvailabilitySchedule($activityId, $startDate, $days = 7) {
        $schedule = [];
        $activity = $this->getById($activityId);
        if (!$activity) {
            return $schedule;
        }

        for ($offset = 0; $offset < $days; $offset++) {
            $date = date('Y-m-d', strtotime("$startDate +$offset days"));
            $stmt = $this->db->prepare("SELECT is_available
                                        FROM activitydateavailability
                                        WHERE ActivityID = :activity_id
                                          AND available_date = :available_date");
            $stmt->execute([
                ':activity_id' => $activityId,
                ':available_date' => $date
            ]);
            $override = $stmt->fetchColumn();
            $schedule[] = [
                'date' => $date,
                'available' => $override === false ? (int)$activity['A_isAvailableToday'] : (int)$override,
                'overridden' => $override !== false
            ];
        }
        return $schedule;
    }

    public function saveAvailabilitySchedule($activityId, array $availability) {
        $stmt = $this->db->prepare("INSERT INTO activitydateavailability
                                    (ActivityID, available_date, is_available)
                                    VALUES (:activity_id, :available_date, :available)
                                    ON DUPLICATE KEY UPDATE is_available = VALUES(is_available)");
        foreach ($availability as $date => $available) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }
            $stmt->execute([
                ':activity_id' => $activityId,
                ':available_date' => $date,
                ':available' => $available ? 1 : 0
            ]);
        }
        return true;
    }

    public function getBookingSelections($bookingId) {
        $stmt = $this->db->prepare("SELECT ActivityID, AO_quantityBooked
                                    FROM activityaddon
                                    WHERE booking_id = :booking_id");
        $stmt->execute([':booking_id' => $bookingId]);
        $selections = [];
        foreach ($stmt->fetchAll() as $row) {
            $selections[(int)$row['ActivityID']] = (int)$row['AO_quantityBooked'];
        }
        return $selections;
    }

    public function saveAddOns($bookingId, $tripDate, $quantities) {
        try {
            $this->db->beginTransaction();
            $bookingStmt = $this->db->prepare("
                SELECT b_date, b_status, b_admin_approval, boat_id
                FROM bookings
                WHERE booking_id = :booking_id
                FOR UPDATE
            ");
            $bookingStmt->execute([':booking_id' => $bookingId]);
            $booking = $bookingStmt->fetch();
            if (!$booking
                || $booking['b_date'] !== $tripDate
                || $booking['b_status'] !== 'Confirmed'
                || $booking['b_admin_approval'] !== 'Approved'
                || empty($booking['boat_id'])) {
                throw new RuntimeException('Activities can only be changed for an approved trip with an assigned boat.');
            }

            $timezone = new DateTimeZone('Asia/Kuala_Lumpur');
            $today = (new DateTimeImmutable('now', $timezone))->format('Y-m-d');
            if ($booking['b_date'] <= $today) {
                throw new RuntimeException('Activity add-ons are locked from 12:00 AM on the trip date.');
            }

            $available = $this->getAvailable($tripDate);
            $availableIds = array_column($available, 'ActivityID');

            $delete = $this->db->prepare("DELETE FROM activityaddon
                                          WHERE booking_id = :booking_id AND ActivityID = :activity_id");
            $upsert = $this->db->prepare("INSERT INTO activityaddon
                                          (booking_id, ActivityID, AO_quantityBooked, AO_subtotal)
                                          VALUES (:booking_id, :activity_id, :quantity, :subtotal)
                                          ON DUPLICATE KEY UPDATE
                                          AO_quantityBooked = VALUES(AO_quantityBooked),
                                          AO_subtotal = VALUES(AO_subtotal)");

            $total = 0;
            foreach ($quantities as $activityId => $quantity) {
                $activityId = (int)$activityId;
                $quantity = (int)$quantity;
                if ($quantity < 0 || !in_array($activityId, $availableIds, false)) {
                    throw new Exception('Invalid activity quantity or activity is unavailable.');
                }

                if ($quantity === 0) {
                    $delete->execute([':booking_id' => $bookingId, ':activity_id' => $activityId]);
                    continue;
                }

                $activity = $this->getById($activityId);
                if (!$activity) {
                    throw new Exception('Activity not found.');
                }

                $usedStmt = $this->db->prepare("SELECT COALESCE(SUM(ao.AO_quantityBooked), 0)
                                                FROM activityaddon ao
                                                JOIN bookings b ON b.booking_id = ao.booking_id
                                                WHERE ao.ActivityID = :activity_id
                                                  AND b.b_date = :trip_date
                                                  AND b.booking_id != :booking_id
                                                  AND COALESCE(b.b_status, '') != 'Cancelled'
                                                  AND COALESCE(b.b_admin_approval, '') NOT IN ('Rejected', 'Cancelled')");
                $usedStmt->execute([
                    ':activity_id' => $activityId,
                    ':trip_date' => $tripDate,
                    ':booking_id' => $bookingId
                ]);
                $alreadyUsed = (int)$usedStmt->fetchColumn();
                if ($alreadyUsed + $quantity > (int)$activity['A_dailyLimit']) {
                    throw new Exception($activity['A_name'] . ' has exceeded its daily limit.');
                }

                $subtotal = $quantity * (float)$activity['A_price'];
                $total += $subtotal;
                $upsert->execute([
                    ':booking_id' => $bookingId,
                    ':activity_id' => $activityId,
                    ':quantity' => $quantity,
                    ':subtotal' => $subtotal
                ]);
            }

            $existingStmt = $this->db->prepare("SELECT COALESCE(SUM(AO_subtotal), 0)
                                                FROM activityaddon WHERE booking_id = :booking_id");
            $existingStmt->execute([':booking_id' => $bookingId]);
            $addonTotal = (float)$existingStmt->fetchColumn();

            $bookingStmt = $this->db->prepare("SELECT b_booking_total
                                               FROM bookings
                                               WHERE booking_id = :booking_id");
            $bookingStmt->execute([':booking_id' => $bookingId]);
            $bookingTotal = (float)$bookingStmt->fetchColumn();
            $total = $bookingTotal + $addonTotal;

            $balanceStmt = $this->db->prepare("UPDATE bookings
                                               SET b_totaloutstandingbalance = :total
                                               WHERE booking_id = :booking_id");
            $balanceStmt->execute([':total' => $total, ':booking_id' => $bookingId]);

            $notifications = new Notification($this->db);
            $notifications->notifyBookingOwnerAndAdmins(
                (int)$bookingId,
                'Activity add-ons updated',
                "Activity add-ons for booking #BK-{$bookingId} were updated. The total is RM " . number_format($total, 2) . '.',
                'admin/manifests.php'
            );

            $this->db->commit();
            return [
                'success' => true,
                'booking_total' => $bookingTotal,
                'addon_total' => $addonTotal,
                'total' => $total,
            ];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
