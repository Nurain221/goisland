<?php

class Notification {
    private $db;

    public function __construct($dbConnection) {
        $this->db = $dbConnection;
    }

    public function getUnreadCount($userId) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*)
            FROM notifications
            WHERE user_id = :user_id AND is_read = 0
        ");
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function getCountForUser($userId) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*)
            FROM notifications
            WHERE user_id = :user_id
        ");
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function getForUser($userId, $limit = 50, $offset = 0) {
        $limit = max(1, min(100, (int)$limit));
        $offset = max(0, (int)$offset);
        $stmt = $this->db->prepare("
            SELECT notification_id, booking_id, trip_group_id, title, message, category,
                   target_url, is_read, created_at, read_at
            FROM notifications
            WHERE user_id = :user_id
            ORDER BY created_at DESC, notification_id DESC
            LIMIT {$limit} OFFSET {$offset}
        ");
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function markRead($notificationId, $userId) {
        $stmt = $this->db->prepare("
            UPDATE notifications
            SET is_read = 1, read_at = CURRENT_TIMESTAMP
            WHERE notification_id = :notification_id
              AND user_id = :user_id
              AND is_read = 0
        ");
        $stmt->execute([
            ':notification_id' => $notificationId,
            ':user_id' => $userId,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function markAllRead($userId) {
        $stmt = $this->db->prepare("
            UPDATE notifications
            SET is_read = 1, read_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id AND is_read = 0
        ");
        $stmt->execute([':user_id' => $userId]);
        return $stmt->rowCount();
    }

    public function notifyBookingParties($bookingId, $title, $message, $adminTarget, array $excludeUserIds = []) {
        $stmt = $this->db->prepare("
            SELECT b.user_id AS owner_id, bi.user_id AS boatman_id
            FROM bookings b
            LEFT JOIN boat_info bi ON bi.boat_id = b.boat_id
            WHERE b.booking_id = :booking_id
        ");
        $stmt->execute([':booking_id' => $bookingId]);
        $booking = $stmt->fetch();
        if (!$booking) {
            throw new RuntimeException('Cannot notify parties because the booking was not found.');
        }

        $recipientIds = [(int)$booking['owner_id'], (int)$booking['boatman_id']];
        $recipientIds = array_merge($recipientIds, $this->getAdminUserIds());
        $this->createForUsers(
            $recipientIds,
            $title,
            $message,
            (int)$bookingId,
            null,
            $adminTarget,
            $excludeUserIds
        );
    }

    public function notifyBookingOwnerAndAdmins($bookingId, $title, $message, $adminTarget, array $excludeUserIds = []) {
        $stmt = $this->db->prepare("
            SELECT user_id AS owner_id
            FROM bookings
            WHERE booking_id = :booking_id
        ");
        $stmt->execute([':booking_id' => $bookingId]);
        $booking = $stmt->fetch();
        if (!$booking) {
            throw new RuntimeException('Cannot notify parties because the booking was not found.');
        }

        $recipientIds = array_merge(
            [(int)$booking['owner_id']],
            $this->getAdminUserIds()
        );
        $this->createForUsers(
            $recipientIds,
            $title,
            $message,
            (int)$bookingId,
            null,
            $adminTarget,
            $excludeUserIds
        );
    }

    public function notifyTripGroupParties($tripGroupId, $title, $message, $adminTarget, array $excludeUserIds = []) {
        $stmt = $this->db->prepare("
            SELECT b.user_id AS owner_id, bi.user_id AS boatman_id
            FROM trip_groups tg
            LEFT JOIN bookings b
              ON b.trip_group_id = tg.trip_group_id
             AND b.b_status <> 'Cancelled'
            LEFT JOIN boat_info bi ON bi.boat_id = tg.boat_id
            WHERE tg.trip_group_id = :trip_group_id
        ");
        $stmt->execute([':trip_group_id' => $tripGroupId]);
        $recipientIds = [];
        foreach ($stmt->fetchAll() as $row) {
            $recipientIds[] = (int)$row['owner_id'];
            $recipientIds[] = (int)$row['boatman_id'];
        }
        $recipientIds = array_merge($recipientIds, $this->getAdminUserIds());
        $this->createForUsers(
            $recipientIds,
            $title,
            $message,
            null,
            (int)$tripGroupId,
            $adminTarget,
            $excludeUserIds
        );
    }

    public function notifyTripGroupOwners($tripGroupId, $title, $message, $adminTarget, array $excludeUserIds = []) {
        $stmt = $this->db->prepare("
            SELECT user_id
            FROM bookings
            WHERE trip_group_id = :trip_group_id
              AND b_status <> 'Cancelled'
        ");
        $stmt->execute([':trip_group_id' => $tripGroupId]);
        $this->createForUsers(
            array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)),
            $title,
            $message,
            null,
            (int)$tripGroupId,
            $adminTarget,
            $excludeUserIds
        );
    }

    private function getAdminUserIds() {
        $stmt = $this->db->query("
            SELECT u.user_id
            FROM users u
            JOIN roles r ON r.role_id = u.role_id
            WHERE r.role_name = 'Admin'
        ");
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function createForUsers(array $userIds, $title, $message, $bookingId, $tripGroupId, $adminTarget, array $excludeUserIds) {
        $excluded = array_fill_keys(array_map('intval', $excludeUserIds), true);
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $userIds = array_values(array_filter($userIds, function ($userId) use ($excluded) {
            return !isset($excluded[$userId]);
        }));
        if (!$userIds) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $this->db->prepare("
            SELECT u.user_id, r.role_name
            FROM users u
            JOIN roles r ON r.role_id = u.role_id
            WHERE u.user_id IN ($placeholders)
        ");
        $stmt->execute($userIds);
        $insert = $this->db->prepare("
            INSERT INTO notifications
                (user_id, booking_id, trip_group_id, title, message, target_url)
            VALUES
                (:user_id, :booking_id, :trip_group_id, :title, :message, :target_url)
        ");

        foreach ($stmt->fetchAll() as $recipient) {
            $role = $recipient['role_name'];
            if ($role === 'Admin') {
                $targetUrl = $adminTarget;
            } elseif ($role === 'Boatman') {
                $targetUrl = 'dashboard/boatman.php';
            } elseif ($role === 'Agent') {
                $targetUrl = 'dashboard/agent.php';
            } elseif ($role === 'Tourist') {
                $targetUrl = 'dashboard/tourist.php';
            } else {
                continue;
            }

            $insert->execute([
                ':user_id' => (int)$recipient['user_id'],
                ':booking_id' => $bookingId,
                ':trip_group_id' => $tripGroupId,
                ':title' => $title,
                ':message' => $message,
                ':target_url' => $targetUrl,
            ]);
        }
    }
}
