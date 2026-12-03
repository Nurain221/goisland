-- Enable MySQL's Event Scheduler for the current server run.
-- To keep it enabled after a MySQL restart, also add `event_scheduler=ON`
-- under the [mysqld] section of the XAMPP MySQL my.ini file.
SET GLOBAL event_scheduler = ON;

-- Store and evaluate the schedule in Malaysia time.
SET time_zone = '+08:00';

CREATE EVENT IF NOT EXISTS complete_confirmed_bookings_at_5pm
    ON SCHEDULE EVERY 1 MINUTE
    STARTS CURRENT_TIMESTAMP + INTERVAL 1 MINUTE
    COMMENT 'Completes approved, confirmed boat bookings from 5 PM Malaysia time on the trip date.'
    DO
        UPDATE bookings
        SET b_status = 'Completed'
        WHERE b_admin_approval = 'Approved'
          AND b_status = 'Confirmed'
          AND boat_id IS NOT NULL
          AND boat_id <> 0
          AND b_date <= CURRENT_DATE
          AND CURRENT_TIME >= '17:00:00';
