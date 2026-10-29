<?php
require_once '../includes/auth_check.php';
check_role(['Tourist', 'Agent']);

require_once '../classes/Database.php';
require_once '../classes/Booking.php';

$dashboard = ($_SESSION['role_name'] === 'Agent')
    ? '../dashboard/agent.php'
    : '../dashboard/tourist.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $dashboard);
    exit;
}

$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
if (!$bookingId) {
    header('Location: ' . $dashboard . '?cancel=invalid');
    exit;
}

$database = new Database();
$db = $database->connect();
$bookingObj = new Booking($db);
$result = $bookingObj->cancelBooking($bookingId, $_SESSION['user_id']);

header('Location: ' . $dashboard . '?cancel=' . urlencode($result['code']));
exit;
