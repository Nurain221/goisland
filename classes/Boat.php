<?php
// classes/Boat.php

class Boat {
    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    // Get boat details for a specific boatman (user_id)
    public function getBoatByUserId($userId) {
        $stmt = $this->db->prepare("SELECT * FROM boat_info WHERE user_id = :user_id LIMIT 1");
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetch();
    }

    // Create or update boat details matching the boat_info schema
    public function saveBoatDetails($userId, $data) {
        $existingBoat = $this->getBoatByUserId($userId);

        if ($existingBoat) {
            // Update existing boat
            $sql = "UPDATE boat_info SET 
                    BI_name            = :bi_name, 
                    BI_capacity        = :bi_capacity, 
                    BI_enginePower     = :bi_enginepower, 
                    BI_rentPrice       = :bi_rentprice, 
                    BI_details         = :bi_details, 
                    BI_RegistrationNo  = :bi_regno, 
                    BI_seamanNo        = :bi_seamanno 
                    WHERE user_id = :user_id";
            
            $stmt = $this->db->prepare($sql);
            $result = $stmt->execute([
                ':bi_name'        => $data['BI_name'],
                ':bi_capacity'    => $data['BI_capacity'],
                ':bi_enginepower' => $data['BI_enginePower'],
                ':bi_rentprice'   => $data['BI_rentPrice'],
                ':bi_details'     => $data['BI_details'],
                ':bi_regno'       => $data['BI_RegistrationNo'],
                ':bi_seamanno'    => $data['BI_seamanNo'],
                ':user_id'        => $userId
            ]);

            return ["success" => (bool)$result, "message" => "Boat specifications updated successfully."];
        } else {
            // Insert new boat profile
            $sql = "INSERT INTO boat_info 
                    (user_id, BI_name, BI_capacity, BI_enginePower, BI_rentPrice, BI_details, BI_Status, BI_RegistrationNo, BI_seamanNo, BI_IsInternalAsset) 
                    VALUES (:user_id, :bi_name, :bi_capacity, :bi_enginepower, :bi_rentprice, :bi_details, 'Available', :bi_regno, :bi_seamanno, 0)";
            
            $stmt = $this->db->prepare($sql);
            $result = $stmt->execute([
                ':user_id'        => $userId,
                ':bi_name'        => $data['BI_name'],
                ':bi_capacity'    => $data['BI_capacity'],
                ':bi_enginepower' => $data['BI_enginePower'],
                ':bi_rentprice'   => $data['BI_rentPrice'],
                ':bi_details'     => $data['BI_details'],
                ':bi_regno'       => $data['BI_RegistrationNo'],
                ':bi_seamanno'    => $data['BI_seamanNo']
            ]);

            return ["success" => (bool)$result, "message" => "Boat profile created successfully!"];
        }
    }
}
?>