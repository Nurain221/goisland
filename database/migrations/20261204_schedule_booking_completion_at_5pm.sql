-- Run after 20261203_complete_bookings_at_5pm.sql.
-- Persist event_scheduler=ON under [mysqld] in my.ini so it remains enabled after MySQL restarts.
SET GLOBAL event_scheduler = ON;

-- The existing event uses the +08:00 time zone captured when it was created.
-- Run once per day at the trip-day 5 PM boundary.
ALTER EVENT complete_confirmed_bookings_at_5pm
    ON SCHEDULE EVERY 1 DAY
    STARTS CURRENT_DATE + INTERVAL 17 HOUR;
