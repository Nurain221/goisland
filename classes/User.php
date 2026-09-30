<?php
// classes/User.php

class User {
    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    // Check if email already exists
    public function emailExists($email) {
        $stmt = $this->db->prepare("SELECT user_id FROM users WHERE u_email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        return $stmt->fetch() ? true : false;
    }

    // Register User
    public function register($data) {
        if ($this->emailExists($data['u_email'])) {
            return ["success" => false, "message" => "An account with this email already exists."];
        }

        $hashed_password = password_hash($data['u_password'], PASSWORD_BCRYPT);

        $sql = "INSERT INTO users (role_id, u_name, u_email, u_password, u_phonenum, u_nationality, u_icnum, u_passportnum, u_companyname) 
                VALUES (:role_id, :u_name, :u_email, :u_password, :u_phonenum, :u_nationality, :u_icnum, :u_passportnum, :u_companyname)";

        $stmt = $this->db->prepare($sql);
        $result = $stmt->execute([
            ':role_id'       => $data['role_id'],
            ':u_name'        => $data['u_name'],
            ':u_email'       => $data['u_email'],
            ':u_password'    => $hashed_password,
            ':u_phonenum'    => $data['u_phonenum'],
            ':u_nationality' => $data['u_nationality'] ?: 'Malaysian',
            ':u_icnum'        => $data['u_icnum'] ?: null,
            ':u_passportnum' => $data['u_passportnum'] ?: null,
            ':u_companyname' => $data['u_companyname'] ?: null,
        ]);

        if ($result) {
            return ["success" => true, "message" => "Registration successful! You can now log in."];
        }

        return ["success" => false, "message" => "Failed to complete registration due to a server error."];
    }

    // Login User
    public function login($email, $password) {
        $stmt = $this->db->prepare("
            SELECT u.*, r.role_name 
            FROM users u 
            JOIN roles r ON u.role_id = r.role_id 
            WHERE u.u_email = :email 
            LIMIT 1
        ");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['u_password'])) {
            session_regenerate_id(true);

            $_SESSION['user_id']   = $user['user_id'];
            $_SESSION['user_name'] = $user['u_name'];
            $_SESSION['role_id']   = $user['role_id'];
            $_SESSION['role_name'] = $user['role_name'];

            return ["success" => true, "role_name" => $user['role_name']];
        }

        return ["success" => false, "message" => "Invalid email or password."];
    }
}
?>