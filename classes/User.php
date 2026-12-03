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

    public function getById($userId) {
        $stmt = $this->db->prepare("
            SELECT u.*, r.role_name
            FROM users u
            JOIN roles r ON u.role_id = r.role_id
            WHERE u.user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetch();
    }

    public function updateProfile($userId, $data) {
        $current = $this->getById($userId);
        if (!$current) {
            return ["success" => false, "message" => "User account not found."];
        }

        if ($data['u_email'] !== $current['u_email']) {
            $stmt = $this->db->prepare("SELECT user_id FROM users WHERE u_email = :email AND user_id != :user_id LIMIT 1");
            $stmt->execute([':email' => $data['u_email'], ':user_id' => $userId]);
            if ($stmt->fetch()) {
                return ["success" => false, "message" => "An account with this email already exists."];
            }
        }

        $stmt = $this->db->prepare("
            UPDATE users
            SET u_name = :u_name,
                u_email = :u_email,
                u_phonenum = :u_phonenum,
                u_nationality = :u_nationality,
                u_icnum = :u_icnum,
                u_passportnum = :u_passportnum,
                u_companyname = :u_companyname
            WHERE user_id = :user_id
        ");

        $result = $stmt->execute([
            ':user_id'       => $userId,
            ':u_name'        => $data['u_name'],
            ':u_email'       => $data['u_email'],
            ':u_phonenum'    => $data['u_phonenum'],
            ':u_nationality' => $data['u_nationality'] ?: 'Malaysian',
            ':u_icnum'       => $data['u_icnum'] ?: null,
            ':u_passportnum' => $data['u_passportnum'] ?: null,
            ':u_companyname' => $data['u_companyname'] ?: null,
        ]);

        if ($result) {
            return ["success" => true, "message" => "Profile updated successfully."];
        }

        return ["success" => false, "message" => "Failed to update profile."];
    }

    public function changePassword($userId, $currentPassword, $newPassword) {
        $stmt = $this->db->prepare("SELECT u_password FROM users WHERE user_id = :user_id LIMIT 1");
        $stmt->execute([':user_id' => $userId]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($currentPassword, $user['u_password'])) {
            return ["success" => false, "message" => "The current password is incorrect."];
        }

        $stmt = $this->db->prepare("UPDATE users SET u_password = :password WHERE user_id = :user_id");
        $result = $stmt->execute([
            ':password' => password_hash($newPassword, PASSWORD_BCRYPT),
            ':user_id' => $userId,
        ]);

        return $result
            ? ["success" => true, "message" => "Password changed successfully."]
            : ["success" => false, "message" => "Failed to change password."];
    }

    public function requestPasswordReset($email) {
        $stmt = $this->db->prepare("SELECT user_id FROM users WHERE u_email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            return ["success" => true];
        }

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS password_reset_tokens (
                token_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY token_hash_unique (token_hash),
                INDEX user_id_index (user_id)
            ) ENGINE=InnoDB
        ");

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        $stmt = $this->db->prepare("DELETE FROM password_reset_tokens WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $user['user_id']]);

        $stmt = $this->db->prepare("
            INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
            VALUES (:user_id, :token_hash, :expires_at)
        ");
        $stmt->execute([
            ':user_id' => $user['user_id'],
            ':token_hash' => $tokenHash,
            ':expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);

        return ["success" => true, "token" => $token];
    }

    public function resetPassword($token, $newPassword) {
        $tokenHash = hash('sha256', $token);
        $stmt = $this->db->prepare("
            SELECT user_id
            FROM password_reset_tokens
            WHERE token_hash = :token_hash
              AND expires_at >= NOW()
            LIMIT 1
        ");
        $stmt->execute([':token_hash' => $tokenHash]);
        $reset = $stmt->fetch();

        if (!$reset) {
            return ["success" => false, "message" => "This reset link is invalid or has expired."];
        }

        $stmt = $this->db->prepare("UPDATE users SET u_password = :password WHERE user_id = :user_id");
        $updated = $stmt->execute([
            ':password' => password_hash($newPassword, PASSWORD_BCRYPT),
            ':user_id' => $reset['user_id'],
        ]);

        if ($updated) {
            $stmt = $this->db->prepare("DELETE FROM password_reset_tokens WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $reset['user_id']]);
        }

        return $updated
            ? ["success" => true, "message" => "Password reset successfully. You can now log in."]
            : ["success" => false, "message" => "Failed to reset password."];
    }
}
?>