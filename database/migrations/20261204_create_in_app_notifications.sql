CREATE TABLE IF NOT EXISTS notifications (
    notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    booking_id INT NULL,
    trip_group_id INT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(500) NOT NULL,
    target_url VARCHAR(255) NOT NULL,
    dedupe_key VARCHAR(190) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (notification_id),
    UNIQUE KEY notifications_dedupe_key_uq (dedupe_key),
    INDEX notifications_user_unread_idx (user_id, is_read, created_at),
    INDEX notifications_booking_idx (booking_id, created_at),
    INDEX notifications_group_idx (trip_group_id, created_at),
    CONSTRAINT notifications_user_fk
        FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TRIGGER notifications_after_booking_completed
AFTER UPDATE ON bookings
FOR EACH ROW
INSERT IGNORE INTO notifications
    (user_id, booking_id, title, message, target_url, dedupe_key)
SELECT u.user_id,
       NEW.booking_id,
       'Trip completed',
       CONCAT('Booking #BK-', NEW.booking_id, ' is now completed.'),
       CASE r.role_name
           WHEN 'Admin' THEN 'admin/ledger.php'
           WHEN 'Boatman' THEN 'dashboard/boatman.php'
           WHEN 'Agent' THEN 'dashboard/agent.php'
           ELSE 'dashboard/tourist.php'
       END,
       CONCAT('booking-completed:', NEW.booking_id, ':', u.user_id)
FROM users u
JOIN roles r ON r.role_id = u.role_id
WHERE OLD.b_status <> 'Completed'
  AND NEW.b_status = 'Completed'
  AND (
      u.user_id = NEW.user_id
      OR r.role_name = 'Admin'
      OR (
          r.role_name = 'Boatman'
          AND EXISTS (
              SELECT 1
              FROM boat_info bi
              WHERE bi.boat_id = NEW.boat_id
                AND bi.user_id = u.user_id
          )
      )
  );

CREATE TRIGGER notifications_after_trip_total_finalized
AFTER UPDATE ON bookings
FOR EACH ROW
INSERT IGNORE INTO notifications
    (user_id, booking_id, title, message, target_url, dedupe_key)
SELECT u.user_id,
       NEW.booking_id,
       'Final trip total ready',
       CONCAT('The final total for booking #BK-', NEW.booking_id, ' is RM ',
              FORMAT(NEW.b_totaloutstandingbalance, 2), '.'),
       CASE r.role_name
           WHEN 'Admin' THEN 'admin/ledger.php'
           WHEN 'Boatman' THEN 'dashboard/boatman.php'
           WHEN 'Agent' THEN 'dashboard/agent.php'
           ELSE 'dashboard/tourist.php'
       END,
       CONCAT('booking-final-total:', NEW.booking_id, ':', NEW.b_date, ':', u.user_id)
FROM users u
JOIN roles r ON r.role_id = u.role_id
WHERE (
      OLD.b_booking_total <> NEW.b_booking_total
      OR OLD.b_totaloutstandingbalance <> NEW.b_totaloutstandingbalance
  )
  AND NEW.b_admin_approval = 'Approved'
  AND NEW.b_status = 'Confirmed'
  AND NEW.boat_id IS NOT NULL
  AND NEW.boat_id <> 0
  AND NEW.b_date <= CURRENT_DATE
  AND (
      u.user_id = NEW.user_id
      OR r.role_name = 'Admin'
      OR (
          r.role_name = 'Boatman'
          AND EXISTS (
              SELECT 1
              FROM boat_info bi
              WHERE bi.boat_id = NEW.boat_id
                AND bi.user_id = u.user_id
          )
      )
  );
