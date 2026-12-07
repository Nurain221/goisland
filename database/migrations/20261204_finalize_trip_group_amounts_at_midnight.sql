-- Finalize assigned trip-group bills at 12:00 AM Malaysia time on the trip date.
-- Replaces any earlier individual top-up with the accepted group's passenger-count allocation.
-- Rounding cents are distributed by booking ID and payment transactions are not changed.
-- To keep the event scheduler enabled after a MySQL restart, set event_scheduler=ON in my.ini.
SET GLOBAL event_scheduler = ON;
SET time_zone = '+08:00';

CREATE EVENT IF NOT EXISTS finalize_trip_group_amounts_at_midnight
    ON SCHEDULE EVERY 1 DAY
    STARTS CURRENT_DATE + INTERVAL 1 DAY
    COMMENT 'Applies each assigned booking its passenger-count share of any group minimum fare at midnight Malaysia time.'
    DO
        UPDATE bookings AS target
        JOIN (
            SELECT allocated.booking_id,
                   allocated.passenger_fare_total + allocated.final_top_up_share AS final_booking_total,
                   allocated.passenger_fare_total
                       + allocated.final_top_up_share
                       + allocated.activity_total AS final_balance
            FROM (
                SELECT ranked.*,
                       ranked.base_top_up_share
                           + CASE
                               WHEN ranked.booking_order <= ranked.remaining_top_up_cents THEN 0.01
                               ELSE 0
                             END AS final_top_up_share
                FROM (
                    SELECT shares.*,
                           ROW_NUMBER()
                               OVER (PARTITION BY shares.trip_group_id ORDER BY shares.booking_id) AS booking_order,
                           ROUND(
                               (shares.group_top_up - SUM(shares.base_top_up_share)
                                   OVER (PARTITION BY shares.trip_group_id)) * 100,
                               0
                           ) AS remaining_top_up_cents
                    FROM (
                        SELECT group_totals.*,
                               GREATEST(500.00 - group_totals.group_fare_total, 0.00) AS group_top_up,
                               FLOOR(
                                   GREATEST(500.00 - group_totals.group_fare_total, 0.00)
                                   * group_totals.passenger_count
                                   / group_totals.group_passenger_count
                                   * 100
                               ) / 100 AS base_top_up_share
                        FROM (
                            SELECT members.*,
                                   SUM(members.passenger_fare_total)
                                       OVER (PARTITION BY members.trip_group_id) AS group_fare_total,
                                   SUM(members.passenger_count)
                                       OVER (PARTITION BY members.trip_group_id) AS group_passenger_count
                            FROM (
                                SELECT b.booking_id, b.trip_group_id,
                                       COALESCE(SUM(pm.p_fare), 0) AS passenger_fare_total,
                                       COUNT(pm.passenger_id) AS passenger_count,
                                       COALESCE(activity_totals.activity_total, 0) AS activity_total
                                FROM bookings b
                                JOIN trip_groups tg
                                  ON tg.trip_group_id = b.trip_group_id
                                 AND tg.status = 'Assigned'
                                 AND tg.b_date = CURRENT_DATE
                                LEFT JOIN passenger_manifest pm
                                  ON pm.booking_id = b.booking_id
                                LEFT JOIN (
                                    SELECT booking_id, SUM(AO_subtotal) AS activity_total
                                    FROM activityaddon
                                    GROUP BY booking_id
                                ) activity_totals
                                  ON activity_totals.booking_id = b.booking_id
                                WHERE b.b_admin_approval = 'Approved'
                                  AND b.b_status = 'Confirmed'
                                  AND b.boat_id IS NOT NULL
                                  AND b.boat_id <> 0
                                GROUP BY b.booking_id, b.trip_group_id,
                                         activity_totals.activity_total
                                HAVING COUNT(pm.passenger_id) > 0
                            ) members
                        ) group_totals
                    ) shares
                ) ranked
            ) allocated
        ) AS final_bills
          ON final_bills.booking_id = target.booking_id
        SET target.b_booking_total = final_bills.final_booking_total,
            target.b_totaloutstandingbalance = final_bills.final_balance;
