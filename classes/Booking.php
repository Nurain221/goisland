<?php
// classes/Booking.php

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
            $operationalTopUp = round(max(0, self::MINIMUM_TRIP_FARE - $passengerFareTotal), 2);
            $bookingTotal = $passengerFareTotal + $operationalTopUp;
            $approvalSetting = $this->db->prepare("
                SELECT setting_value
                FROM app_settings
                WHERE setting_key = 'auto_booking_approval_enabled'
            ");
            $approvalSetting->execute();
            $adminApproval = $approvalSetting->fetchColumn() === '1' ? 'Approved' : 'Pending';

            // 1. Insert master record into bookings table
            $sqlBooking = "INSERT INTO bookings
                           (user_id, b_date, b_passengercount, b_booking_total, b_totaloutstandingbalance, b_status, b_admin_approval)
                           VALUES (:user_id, :b_date, :b_passengercount, 0, 0, 'Pending', :admin_approval)";
            $stmtBooking = $this->db->prepare($sqlBooking);
            $stmtBooking->execute([
                ':user_id'          => $userId,
                ':b_date'          => $bookingDate,
                ':b_passengercount' => $passengerCount,
                ':admin_approval'   => $adminApproval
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

            // Commit all changes
            $this->db->commit();
            return [
                'success' => true,
                'booking_id' => $bookingId,
                'booking_total' => round($bookingTotal, 2),
                'passenger_fare_total' => $passengerFareTotal,
                'operational_top_up' => $operationalTopUp,
                'admin_approval' => $adminApproval,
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
        $sql = "SELECT b.*, COUNT(pm.passenger_id) AS total_passengers 
                FROM bookings b 
                LEFT JOIN passenger_manifest pm ON b.booking_id = pm.booking_id 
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
            FROM ActivityAddOn ao
            JOIN Activity a ON a.ActivityID = ao.ActivityID
            WHERE ao.booking_id IN ($placeholders)
            ORDER BY ao.booking_id, a.A_name
        ");
        $addonStmt->execute($bookingIds);
        $addonsByBooking = [];
        foreach ($addonStmt->fetchAll() as $addon) {
            $addonsByBooking[(int)$addon['booking_id']][] = $addon;
        }

        foreach ($bookings as &$booking) {
            $bookingId = (int)$booking['booking_id'];
            $booking['passengers'] = $passengersByBooking[$bookingId] ?? [];
            $booking['addons'] = $addonsByBooking[$bookingId] ?? [];
        }
        unset($booking);

        return $bookings;
    }

    public function cancelBooking($bookingId, $userId) {
        $sql = "SELECT booking_id, b_date, b_status, b_admin_approval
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

        $update = "UPDATE bookings
                   SET b_status = 'Cancelled', b_admin_approval = 'Cancelled'
                   WHERE booking_id = :booking_id AND user_id = :user_id
                     AND {$approvalCondition}
                     AND b_status NOT IN ('Cancelled', 'Completed')";
        $updateStmt = $this->db->prepare($update);
        $updated = $updateStmt->execute($updateParams);

        if (!$updated || $updateStmt->rowCount() === 0) {
            return ['success' => false, 'message' => 'Booking could not be cancelled.', 'code' => 'failed'];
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