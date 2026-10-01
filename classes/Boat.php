<?php
// classes/Boat.php

class Boat {
    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    // Get boat details for a specific boatman
    public function getBoatByUserId($userId) {
        $stmt = $this->db->prepare("SELECT * FROM boat_info WHERE user_id = :user_id LIMIT 1");
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetch();
    }

    // Get all boats with user details for admin management
    public function getAllBoats() {
        $sql = "SELECT b.*, u.u_name, u.u_email 
                FROM boat_info b 
                JOIN users u ON b.user_id = u.user_id 
                ORDER BY b.boat_id DESC";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll();
    }

    // Admin action: approve or reject a boat
    public function updateAdminApproval($boatId, $status) {
        $allowedStatuses = ['Available', 'Rejected', 'Pending'];
        if (!in_array($status, $allowedStatuses)) return false;

        $stmt = $this->db->prepare("UPDATE boat_info SET bi_status = :status WHERE boat_id = :boat_id");
        return $stmt->execute([':status' => $status, ':boat_id' => $boatId]);
    }

    // Update boat status by boat_id
    public function updateBoatStatusByBoatId($boatId, $status) {
    $allowedStatuses = ['Available', 'Occupied', 'Maintenance'];
    if (!in_array($status, $allowedStatuses)) return false;

    $stmt = $this->db->prepare("UPDATE boat_info SET bi_status = :status WHERE boat_id = :boat_id");
    return $stmt->execute([':status' => $status, ':boat_id' => $boatId]);
    }

    // Boatman action: update boat availability/operational status
    public function updateBoatStatus($userId, $status) {
        $allowedStatuses = ['Available', 'Occupied', 'Maintenance'];
        if (!in_array($status, $allowedStatuses)) return false;

        $stmt = $this->db->prepare("UPDATE boat_info SET bi_status = :status WHERE user_id = :user_id");
        return $stmt->execute([':status' => $status, ':user_id' => $userId]);
    }

    // Save or update boat details
    public function saveBoatDetails($userId, $data) {
    $existingBoat = $this->getBoatByUserId($userId);

    // Extract input values safely whether submitted in upper or lower case
    $name       = $data['bi_name']           ?? $data['BI_name']           ?? '';
    $capacity   = $data['bi_capacity']       ?? $data['BI_capacity']       ?? 0;
    $engine     = $data['bi_enginepower']    ?? $data['BI_enginePower']    ?? $data['bi_enginePower'] ?? '';
    $price      = $data['bi_rentprice']      ?? $data['BI_rentPrice']      ?? 0;
    $regNo      = $data['bi_registrationno'] ?? $data['BI_RegistrationNo'] ?? '';
    $seamanNo   = $data['bi_seamanno']       ?? $data['BI_seamanNo']       ?? '';

    if ($existingBoat) {
        $sql = "UPDATE boat_info SET 
                bi_name           = :bi_name, 
                bi_capacity       = :bi_capacity, 
                bi_enginepower    = :bi_enginepower, 
                bi_rentprice      = :bi_rentprice, 
                bi_registrationno = :bi_regno, 
                bi_seamanno       = :bi_seamanno 
                WHERE user_id = :user_id";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':bi_name'        => $name,
            ':bi_capacity'    => $capacity,
            ':bi_enginepower' => $engine,
            ':bi_rentprice'   => $price,
            ':bi_regno'       => $regNo,
            ':bi_seamanno'    => $seamanNo,
            ':user_id'        => $userId
        ]);
    } else {
        $sql = "INSERT INTO boat_info 
                (user_id, bi_name, bi_capacity, bi_enginepower, bi_rentprice, bi_status, bi_registrationno, bi_seamanno, bi_isinternalasset) 
                VALUES (:user_id, :bi_name, :bi_capacity, :bi_enginepower, :bi_rentprice, 'Pending', :bi_regno, :bi_seamanno, 0)";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':user_id'        => $userId,
            ':bi_name'        => $name,
            ':bi_capacity'    => $capacity,
            ':bi_enginepower' => $engine,
            ':bi_rentprice'   => $price,
            ':bi_regno'       => $regNo,
            ':bi_seamanno'    => $seamanNo
        ]);
    }
    }
}
?>