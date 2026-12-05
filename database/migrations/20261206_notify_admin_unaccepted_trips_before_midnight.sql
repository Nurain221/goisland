-- Send an important admin reminder at 11:00 PM Malaysia time for each trip tomorrow
-- that is still awaiting admin approval or boatman acceptance.
SET GLOBAL event_scheduler = ON;
SET time_zone = '+08:00';

ALTER TABLE notifications
    ADD COLUMN category ENUM('general', 'important') NOT NULL DEFAULT 'general' AFTER target_url;

CREATE EVENT IF NOT EXISTS notify_admin_unaccepted_trips_before_midnight
    ON SCHEDULE EVERY 1 DAY
    STARTS CURRENT_DATE + INTERVAL 23 HOUR
    COMMENT 'Alerts admins one hour before trip-date midnight about bookings still awaiting approval or boatman acceptance.'
    DO
        INSERT IGNORE INTO notifications
            (user_id, booking_id, title, message, target_url, category, dedupe_key)
        SELECT admin.user_id,
               b.booking_id,
               'Trip needs attention before midnight',
               CASE
                   WHEN b.b_admin_approval = 'Pending' THEN
                       CONCAT('Booking #BK-', b.booking_id, ' for ',
                              DATE_FORMAT(b.b_date, '%d %b %Y'),
                              ' is still awaiting admin approval.')
                   ELSE
                       CONCAT('Booking #BK-', b.booking_id, ' for ',
                              DATE_FORMAT(b.b_date, '%d %b %Y'),
                              ' is approved but has not been accepted by a boatman.')
               END,
               CASE
                   WHEN b.b_admin_approval = 'Pending' THEN 'admin/approve_bookings.php'
                   ELSE 'admin/trip_groups.php'
               END,
               'important',
               CONCAT('trip-midnight-reminder:', b.booking_id, ':', b.b_date, ':', admin.user_id)
        FROM bookings b
        JOIN users admin ON 1 = 1
        JOIN roles r ON r.role_id = admin.role_id AND r.role_name = 'Admin'
        WHERE b.b_date = CURRENT_DATE + INTERVAL 1 DAY
          AND b.b_status NOT IN ('Cancelled', 'Completed')
          AND b.b_admin_approval <> 'Rejected'
          AND (
              b.b_admin_approval = 'Pending'
              OR (
                  b.b_admin_approval = 'Approved'
                  AND (
                      b.b_status <> 'Confirmed'
                      OR b.boat_id IS NULL
                      OR b.boat_id = 0
                  )
              )
          );
