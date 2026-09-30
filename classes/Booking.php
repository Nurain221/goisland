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
}
?>