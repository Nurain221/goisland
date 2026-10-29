<?php
// classes/Booking.php

class Booking {
    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    // Create a new booking with passenger manifest entries inside a DB Transaction
    public function createBooking($userId, $bookingDate, $passengerCount, $passengers) {
        try {
            // Start Transaction to guarantee atomic insertion
            $this->db->beginTransaction();

            // 1. Insert master record into bookings table
            $sqlBooking = "INSERT INTO bookings (user_id, b_date, b_passengercount, b_status) 
                           VALUES (:user_id, :b_date, :b_passengercount, 'Pending')";
            $stmtBooking = $this->db->prepare($sqlBooking);
            $stmtBooking->execute([
                ':user_id'          => $userId,
                ':b_date'          => $bookingDate,
                ':b_passengercount' => $passengerCount
            ]);

            $bookingId = $this->db->lastInsertId();

            // 2. Insert each passenger into passenger_manifest table
            $sqlManifest = "INSERT INTO passenger_manifest 
                            (booking_id, p_fullname, p_passportmykadno, p_nationality, p_gender, p_category, p_emergencycontact, p_emergencycontactname) 
                            VALUES (:booking_id, :fullname, :id_no, :nationality, :gender, :category, :contact, :contact_name)";
            
            $stmtManifest = $this->db->prepare($sqlManifest);

            foreach ($passengers as $p) {
                $stmtManifest->execute([
                    ':booking_id'   => $bookingId,
                    ':fullname'     => $p['p_fullname'],
                    ':id_no'        => $p['p_passportmykadno'],
                    ':nationality'  => $p['p_nationality'],
                    ':gender'       => $p['p_gender'],
                    ':category'     => $p['p_category'],
                    ':contact'      => $p['p_emergencycontact'],
                    ':contact_name' => $p['p_emergencycontactname']
                ]);
            }

            // Commit all changes
            $this->db->commit();
            return ["success" => true, "booking_id" => $bookingId];

        } catch (Exception $e) {
            // Roll back if any insert fails
            $this->db->rollBack();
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
        return $stmt->fetchAll();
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

        if (in_array($booking['b_status'], ['Cancelled', 'Completed'], true)) {
            return ['success' => false, 'message' => 'This booking can no longer be cancelled.', 'code' => 'closed'];
        }

        $departure = strtotime($booking['b_date'] . ' 00:00:00');
        if ($departure === false || time() >= $departure) {
            return ['success' => false, 'message' => 'Please contact admin.', 'code' => 'contact_admin'];
        }

        $update = "UPDATE bookings
                   SET b_status = 'Cancelled', b_admin_approval = 'Cancelled'
                   WHERE booking_id = :booking_id AND user_id = :user_id
                     AND b_status NOT IN ('Cancelled', 'Completed')";
        $updateStmt = $this->db->prepare($update);
        $updated = $updateStmt->execute([
            ':booking_id' => $bookingId,
            ':user_id' => $userId
        ]);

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