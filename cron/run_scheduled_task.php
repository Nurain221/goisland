<?php
// cron/run_scheduled_tasks.php

// Ensure CLI execution (or block direct public browser access if desired)
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../classes/Database.php';

try {
    $db = new Database();
    $conn = $db->connect();

    // Align MySQL session time with Malaysia Time (+08:00) so CURRENT_DATE and CURRENT_TIME match
    $conn->exec("SET time_zone = '+08:00'");

    // 1. Complete approved, confirmed boat bookings from 5:00 PM onward
    $completeSql = "
        UPDATE bookings
        SET b_status = 'Completed'
        WHERE b_admin_approval = 'Approved'
          AND b_status = 'Confirmed'
          AND boat_id IS NOT NULL
          AND boat_id <> 0
          AND b_date <= CURRENT_DATE
          AND CURRENT_TIME >= '17:00:00'
    ";
    $completedCount = $conn->exec($completeSql);

    // 2. Notify admins one day before trip date about pending or unconfirmed/unassigned bookings
    $notifySql = "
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
          )
    ";
    $notifiedCount = $conn->exec($notifySql);

    echo "[" . date('Y-m-d H:i:s') . "] Completed bookings: {$completedCount}, Notifications inserted: {$notifiedCount}\n";
} catch (Throwable $e) {
    error_log('[GoIsland Cron Error] ' . $e->getMessage());
    echo "[" . date('Y-m-d H:i:s') . "] Error: " . $e->getMessage() . "\n";
    exit(1);
}