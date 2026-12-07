<?php
// classes/Booking.php
require_once __DIR__ . '/Notification.php';

class Booking {
    public const MINIMUM_TRIP_FARE = 500;

    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    public function getFareRates() {
        $stmt = $this->db->query("SELECT nationality_group, passenger_type, fare FROM booking_fares");
        $fares = [
            'Malaysian' => ['Adult' => null, 'Child' => null],
            'Foreigner' => ['Adult' => null, 'Child' => null],
        ];

        foreach ($stmt->fetchAll() as $row) {
            $fares[$row['nationality_group']][$row['passenger_type']] = (float)$row['fare'];
        }

        foreach ($fares as $group => $passengerTypes) {
            foreach ($passengerTypes as $type => $fare) {
                if ($fare === null) {
                    throw new RuntimeException("Missing {$group} {$type} booking fare.");
                }
            }
        }

        return $fares;
    }

    public function updateFareRates(array $fares) {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                UPDATE booking_fares
                SET fare = :fare
                WHERE nationality_group = :nationality_group
                  AND passenger_type = :passenger_type
            ");

            foreach ($fares as $nationalityGroup => $passengerTypes) {
                foreach ($passengerTypes as $passengerType => $fare) {
                    $stmt->execute([
                        ':fare' => $fare,
                        ':nationality_group' => $nationalityGroup,
                        ':passenger_type' => $passengerType,
                    ]);
                    if ($stmt->rowCount() === 0) {
                        $check = $this->db->prepare("
                            SELECT COUNT(*) FROM booking_fares
                            WHERE nationality_group = :nationality_group
                              AND passenger_type = :passenger_type
                        ");
                        $check->execute([
                            ':nationality_group' => $nationalityGroup,
                            ':passenger_type' => $passengerType,
                        ]);
                        if ((int)$check->fetchColumn() === 0) {
                            throw new RuntimeException('Booking fare configuration is incomplete.');
                        }
                    }
                }
            }

            $this->db->commit();
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return true;
    }

    // Create a new booking with passenger manifest entries inside a DB Transaction
    public function createBooking($userId, $bookingDate, $passengerCount, $passengers) {
        try {
            // Start Transaction to guarantee atomic insertion
            $this->db->beginTransaction();

            $fares = $this->getFareRates();
            $passengerFareTotal = 0;
            foreach ($passengers as $p) {
                $nationalityGroup = in_array(strtolower(trim($p['p_nationality'])), ['malaysia', 'malaysian'], true)
                    ? 'Malaysian'
                    : 'Foreigner';
                $passengerType = (int)$p['p_age'] <= 12 ? 'Child' : 'Adult';
                $passengerFareTotal += $fares[$nationalityGroup][$passengerType];
            }

            $passengerFareTotal = round($passengerFareTotal, 2);
            $potentialTopUp = round(max(0, self::MINIMUM_TRIP_FARE - $passengerFareTotal), 2);
            $bookingTotal = $passengerFareTotal;

            // 1. Insert master record into bookings table
            $sqlBooking = "INSERT INTO bookings
                           (user_id, b_date, b_passengercount, b_booking_total, b_totaloutstandingbalance, b_status, b_admin_approval)
                           VALUES (:user_id, :b_date, :b_passengercount, 0, 0, 'Pending', 'Pending')";
            $stmtBooking = $this->db->prepare($sqlBooking);
            $stmtBooking->execute([
                ':user_id'          => $userId,
                ':b_date'          => $bookingDate,
                ':b_passengercount' => $passengerCount,
            ]);

            $bookingId = $this->db->lastInsertId();

            // 2. Insert each passenger into passenger_manifest table
            $sqlManifest = "INSERT INTO passenger_manifest 
                            (booking_id, p_fullname, p_passportmykadno, p_nationality, p_age, p_gender, p_category, p_fare, p_emergencycontact, p_emergencycontactname)
                            VALUES (:booking_id, :fullname, :id_no, :nationality, :age, :gender, :category, :fare, :contact, :contact_name)";
            
            $stmtManifest = $this->db->prepare($sqlManifest);

            foreach ($passengers as $p) {
                $nationalityGroup = in_array(strtolower(trim($p['p_nationality'])), ['malaysia', 'malaysian'], true)
                    ? 'Malaysian'
                    : 'Foreigner';
                $passengerType = (int)$p['p_age'] <= 12 ? 'Child' : 'Adult';
                $fare = $fares[$nationalityGroup][$passengerType];

                $stmtManifest->execute([
                    ':booking_id'   => $bookingId,
                    ':fullname'     => $p['p_fullname'],
                    ':id_no'        => $p['p_passportmykadno'],
                    ':nationality'  => $p['p_nationality'],
                    ':age'          => $p['p_age'],
                    ':gender'       => $p['p_gender'],
                    ':category'     => $passengerType,
                    ':fare'         => $fare,
                    ':contact'      => $p['p_emergencycontact'],
                    ':contact_name' => $p['p_emergencycontactname']
                ]);
            }

            $updateTotal = $this->db->prepare("
                UPDATE bookings
                SET b_booking_total = :booking_total,
                    b_totaloutstandingbalance = :total
                WHERE booking_id = :booking_id
            ");
            $updateTotal->execute([
                ':booking_total' => $bookingTotal,
                ':total' => $bookingTotal,
                ':booking_id' => $bookingId,
            ]);

            $notifications = new Notification($this->db);
            $notifications->notifyBookingParties(
                (int)$bookingId,
                'Booking submitted',
                "Booking #BK-{$bookingId} was submitted and is waiting for admin review.",
                'admin/approve_bookings.php'
            );

            // Commit all changes
            $this->db->commit();
            return [
                'success' => true,
                'booking_id' => $bookingId,
                'booking_total' => round($bookingTotal, 2),
                'passenger_fare_total' => $passengerFareTotal,
                'potential_operational_top_up' => $potentialTopUp,
                'admin_approval' => 'Pending',
            ];

        } catch (Exception $e) {
            // Roll back if any insert fails
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ["success" => false, "message" => "Booking processing failed: " . $e->getMessage()];
        }
    }

    // Fetch all bookings for a specific user (Tourist/Agent)
    public function getBookingsByUser($userId) {
        $sql = "SELECT b.*, COUNT(pm.passenger_id) AS total_passengers,
                       bi.bi_name AS boat_name,
                       bi.bi_registrationno AS boat_registration_no,
                       boatman.u_name AS boatman_name,
                       boatman.u_phonenum AS boatman_phone
                FROM bookings b 
                LEFT JOIN passenger_manifest pm ON b.booking_id = pm.booking_id 
                LEFT JOIN boat_info bi ON bi.boat_id = b.boat_id
                LEFT JOIN users boatman ON boatman.user_id = bi.user_id
                WHERE b.user_id = :user_id 
                GROUP BY b.booking_id 
                ORDER BY b.created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        $bookings = $stmt->fetchAll();
        if (!$bookings) {
            return [];
        }

        $bookingIds = array_map('intval', array_column($bookings, 'booking_id'));
        $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));

        $passengerStmt = $this->db->prepare("
            SELECT booking_id, p_fullname, p_nationality, p_age, p_category, p_fare
            FROM passenger_manifest
            WHERE booking_id IN ($placeholders)
            ORDER BY booking_id, passenger_id
        ");
        $passengerStmt->execute($bookingIds);
        $passengersByBooking = [];
        foreach ($passengerStmt->fetchAll() as $passenger) {
            $passengersByBooking[(int)$passenger['booking_id']][] = $passenger;
        }

        $addonStmt = $this->db->prepare("
            SELECT ao.booking_id, a.A_name, a.A_price, ao.AO_quantityBooked, ao.AO_subtotal
            FROM activityaddon ao
            JOIN activity a ON a.ActivityID = ao.ActivityID
            WHERE ao.booking_id IN ($placeholders)
            ORDER BY ao.booking_id, a.A_name
        ");
        $addonStmt->execute($bookingIds);
        $addonsByBooking = [];
        foreach ($addonStmt->fetchAll() as $addon) {
            $addonsByBooking[(int)$addon['booking_id']][] = $addon;
        }

        $groupIds = array_values(array_unique(array_filter(array_map('intval', array_column($bookings, 'trip_group_id')))));
        $groupBillingByBookingId = [];
        if ($groupIds) {
            $groupPlaceholders = implode(',', array_fill(0, count($groupIds), '?'));
            $groupMembersStmt = $this->db->prepare("
                SELECT b.booking_id, b.trip_group_id, b.b_date, tg.status AS group_status,
                       b.b_booking_total, b.b_totaloutstandingbalance,
                       COALESCE(SUM(pm.p_fare), 0) AS passenger_fare_total,
                       COUNT(pm.passenger_id) AS passenger_count,
                       COALESCE(activity_totals.activity_total, 0) AS activity_total
                FROM bookings b
                JOIN trip_groups tg
                  ON tg.trip_group_id = b.trip_group_id
                 AND tg.status IN ('Open', 'Assigned')
                LEFT JOIN passenger_manifest pm ON pm.booking_id = b.booking_id
                LEFT JOIN (
                    SELECT booking_id, SUM(AO_subtotal) AS activity_total
                    FROM activityaddon
                    GROUP BY booking_id
                ) activity_totals ON activity_totals.booking_id = b.booking_id
                WHERE b.trip_group_id IN ($groupPlaceholders)
                  AND b.b_status IN ('Pending', 'Confirmed', 'Completed')
                GROUP BY b.booking_id, b.trip_group_id, b.b_date,
                         b.b_booking_total, b.b_totaloutstandingbalance, tg.status,
                         activity_totals.activity_total
                ORDER BY b.trip_group_id, b.booking_id
            ");
            $groupMembersStmt->execute($groupIds);
            $membersByGroup = [];
            foreach ($groupMembersStmt->fetchAll() as $member) {
                $membersByGroup[(int)$member['trip_group_id']][] = $member;
            }

            $timezone = new DateTimeZone('Asia/Kuala_Lumpur');
            $today = (new DateTimeImmutable('now', $timezone))->format('Y-m-d');
            foreach ($membersByGroup as $groupId => $members) {
                $allocation = self::calculateGroupMinimumTopUpShares($members);
                foreach ($members as $member) {
                    $bookingId = (int)$member['booking_id'];
                    $isAssigned = $member['group_status'] === 'Assigned';
                    $fareCents = (int)round((float)$member['passenger_fare_total'] * 100);
                    $topUpShareCents = $isAssigned
                        ? $allocation['top_up_shares'][$bookingId]
                        : null;
                    $finalBookingTotalCents = $fareCents + (int)$topUpShareCents;
                    $activityCents = (int)round((float)$member['activity_total'] * 100);
                    $currentTotalCents = $isAssigned
                        ? $finalBookingTotalCents + $activityCents
                        : (int)round((float)$member['b_totaloutstandingbalance'] * 100);

                    $groupBillingByBookingId[$bookingId] = [
                        'passenger_fare_total' => $allocation['passenger_fare_total'],
                        'passenger_count' => $allocation['passenger_count'],
                        'booking_count' => count($members),
                        'top_up_share' => $topUpShareCents === null ? null : $topUpShareCents / 100,
                        'current_total_due' => $currentTotalCents / 100,
                        'is_assigned' => $isAssigned,
                        'is_final' => $isAssigned && $member['b_date'] <= $today,
                    ];
                }
            }
        }

        foreach ($bookings as &$booking) {
            $bookingId = (int)$booking['booking_id'];
            $booking['passengers'] = $passengersByBooking[$bookingId] ?? [];
            $booking['addons'] = $addonsByBooking[$bookingId] ?? [];
            $groupBilling = $groupBillingByBookingId[$bookingId] ?? null;
            $booking['trip_group_passenger_fare_total'] = $groupBilling['passenger_fare_total'] ?? null;
            $booking['trip_group_passenger_count'] = $groupBilling['passenger_count'] ?? null;
            $booking['trip_group_booking_count'] = $groupBilling['booking_count'] ?? null;
            $booking['trip_group_top_up_share'] = $groupBilling['top_up_share'] ?? null;
            $booking['trip_group_is_assigned'] = $groupBilling['is_assigned'] ?? false;
            $booking['trip_group_bill_is_final'] = $groupBilling['is_final'] ?? false;
            $booking['current_total_due'] = $groupBilling['current_total_due']
                ?? (float)$booking['b_totaloutstandingbalance'];
        }
        unset($booking);

        return $bookings;
    }

    public static function calculateGroupMinimumTopUpShares(array $members) {
        if (!$members) {
            throw new InvalidArgumentException('A trip group must contain at least one booking.');
        }

        $passengerFareCents = 0;
        $passengerCount = 0;
        foreach ($members as $member) {
            $memberPassengerCount = (int)$member['passenger_count'];
            if ($memberPassengerCount < 1) {
                throw new InvalidArgumentException('Every trip group booking must have at least one passenger.');
            }
            $passengerFareCents += (int)round((float)$member['passenger_fare_total'] * 100);
            $passengerCount += $memberPassengerCount;
        }

        $topUpCents = max(0, self::MINIMUM_TRIP_FARE * 100 - $passengerFareCents);
        $shares = [];
        $allocatedCents = 0;
        foreach ($members as $member) {
            $bookingId = (int)$member['booking_id'];
            $shareCents = intdiv($topUpCents * (int)$member['passenger_count'], $passengerCount);
            $shares[$bookingId] = $shareCents;
            $allocatedCents += $shareCents;
        }

        $remainingCents = $topUpCents - $allocatedCents;
        $bookingIds = array_keys($shares);
        sort($bookingIds, SORT_NUMERIC);
        foreach (array_slice($bookingIds, 0, $remainingCents) as $bookingId) {
            $shares[$bookingId]++;
        }

        return [
            'passenger_fare_total' => $passengerFareCents / 100,
            'passenger_count' => $passengerCount,
            'top_up_shares' => $shares,
        ];
    }

    public function cancelBooking($bookingId, $userId) {
        $sql = "SELECT booking_id, b_date, b_status, b_admin_approval, trip_group_id
                FROM bookings
                WHERE booking_id = :booking_id AND user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':booking_id' => $bookingId,
            ':user_id' => $userId
        ]);
        $booking = $stmt->fetch();

        if (!$booking) {
            return ['success' => false, 'message' => 'Booking not found.', 'code' => 'not_found'];
        }

        $awaitingApproval = $booking['b_admin_approval'] === 'Pending';
        if (!$awaitingApproval && $booking['b_admin_approval'] !== 'Approved') {
            return ['success' => false, 'message' => 'This booking is not awaiting admin approval or eligible for cancellation.', 'code' => 'awaiting_approval'];
        }

        if (in_array($booking['b_status'], ['Cancelled', 'Completed'], true)) {
            return ['success' => false, 'message' => 'This booking can no longer be cancelled.', 'code' => 'closed'];
        }

        $tripTimezone = new DateTimeZone('Asia/Kuala_Lumpur');
        $updateParams = [
            ':booking_id' => $bookingId,
            ':user_id' => $userId
        ];
        if ($awaitingApproval) {
            $approvalCondition = "b_admin_approval = 'Pending'";
        } else {
            $departure = DateTimeImmutable::createFromFormat('!Y-m-d', $booking['b_date'], $tripTimezone);
            $now = new DateTimeImmutable('now', $tripTimezone);
            if ($departure === false || $now >= $departure) {
                return [
                    'success' => false,
                    'message' => 'Cancellation is available only until the day before your trip. Please contact admin on WhatsApp.',
                    'code' => 'contact_admin'
                ];
            }
            $approvalCondition = "b_admin_approval = 'Approved' AND DATE(b_date) > :today";
            $updateParams[':today'] = $now->format('Y-m-d');
        }

        $tripGroupId = (int)($booking['trip_group_id'] ?? 0);
        $this->db->beginTransaction();
        try {
            if ($tripGroupId > 0) {
                $groupLock = $this->db->prepare("
                    SELECT trip_group_id
                    FROM trip_groups
                    WHERE trip_group_id = :trip_group_id
                    FOR UPDATE
                ");
                $groupLock->execute([':trip_group_id' => $tripGroupId]);
            }

            $currentGroupStmt = $this->db->prepare("
                SELECT trip_group_id
                FROM bookings
                WHERE booking_id = :booking_id AND user_id = :user_id
                FOR UPDATE
            ");
            $currentGroupStmt->execute([
                ':booking_id' => $bookingId,
                ':user_id' => $userId,
            ]);
            $currentGroupId = (int)$currentGroupStmt->fetchColumn();
            if ($currentGroupId !== $tripGroupId) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'The booking changed while cancellation was starting. Refresh and try again.', 'code' => 'changed'];
            }
            if (!$awaitingApproval) {
                $now = new DateTimeImmutable('now', $tripTimezone);
                $departure = DateTimeImmutable::createFromFormat('!Y-m-d', $booking['b_date'], $tripTimezone);
                if ($departure === false || $now >= $departure) {
                    $this->db->rollBack();
                    return [
                        'success' => false,
                        'message' => 'Cancellation is available only until the day before your trip. Please contact admin on WhatsApp.',
                        'code' => 'contact_admin',
                    ];
                }
            }

            $update = "UPDATE bookings
                       SET b_status = 'Cancelled',
                           trip_group_id = NULL
                       WHERE booking_id = :booking_id AND user_id = :user_id
                         AND {$approvalCondition}
                         AND b_status NOT IN ('Cancelled', 'Completed')";
            $updateStmt = $this->db->prepare($update);
            $updated = $updateStmt->execute($updateParams);

            if (!$updated || $updateStmt->rowCount() === 0) {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'Booking could not be cancelled.', 'code' => 'failed'];
            }

            $groupStillActive = false;
            if ($tripGroupId > 0) {
                $remainingStmt = $this->db->prepare("
                    SELECT COUNT(*)
                    FROM bookings
                    WHERE trip_group_id = :trip_group_id
                      AND b_status <> 'Cancelled'
                ");
                $remainingStmt->execute([':trip_group_id' => $tripGroupId]);
                $groupStillActive = (int)$remainingStmt->fetchColumn() > 0;
                if (!$groupStillActive) {
                    $cancelGroup = $this->db->prepare("
                        UPDATE trip_groups
                        SET status = 'Cancelled', boat_id = NULL
                        WHERE trip_group_id = :trip_group_id
                    ");
                    $cancelGroup->execute([':trip_group_id' => $tripGroupId]);
                }
            }

            $notifications = new Notification($this->db);
            if ($groupStillActive) {
                $notifications->notifyTripGroupOwners(
                    $tripGroupId,
                    'Trip group changed',
                    "A booking in trip group #TG-{$tripGroupId} was cancelled. Your group and estimated balance may have changed.",
                    'admin/trip_groups.php',
                    [(int)$userId]
                );
            }
            $notifications->notifyBookingParties(
                (int)$bookingId,
                'Booking cancelled',
                "Booking #BK-{$bookingId} was cancelled.",
                $tripGroupId > 0 ? 'admin/trip_groups.php' : 'admin/approve_bookings.php'
            );

            $this->db->commit();
        } catch (Exception $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }

        return ['success' => true, 'message' => 'Booking cancelled successfully.', 'code' => 'cancelled'];
    }

    public function getActiveConfirmedBookings($userId) {
        $sql = "SELECT * FROM bookings
                WHERE user_id = :user_id
                  AND b_admin_approval = 'Approved'
                  AND b_status = 'Confirmed'
                  AND boat_id IS NOT NULL
                  AND b_date >= CURDATE()
                ORDER BY b_date ASC, booking_id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function getActiveConfirmedBooking($userId, $bookingId = null) {
        if ($bookingId === null) {
            $bookings = $this->getActiveConfirmedBookings($userId);
            return $bookings[0] ?? false;
        }

        $sql = "SELECT * FROM bookings
                WHERE user_id = :user_id
                  AND booking_id = :booking_id
                  AND b_admin_approval = 'Approved'
                  AND b_status = 'Confirmed'
                  AND boat_id IS NOT NULL
                  AND b_date >= CURDATE()
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':booking_id' => $bookingId]);
        return $stmt->fetch();
    }
}
?>