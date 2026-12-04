<?php
require_once '../includes/auth_check.php';
check_role(['Admin', 'Boatman']);
require_once '../classes/Database.php';

/* ------------------------------------------------------------------
   SETTINGS - change these to match your business / folder structure
------------------------------------------------------------------- */
const MANIFEST_COMPANY   = 'SIMUNUL WATER VILLAGE AGROTOURISM'; // printed after "Company ;"
const MANIFEST_DEST_DEF  = 'TIMBUN MATA (SANGKAR IKAN)';        // used if bookings has no destination column
const MANIFEST_TIME_DEF  = '9:00 AM';                           // used if bookings has no departure time column
const MANIFEST_LOGO_PATH = '../assets/img/mds_logo.png';        // put the MDS logo image here
const MIN_ROWS           = 12;                                  // the real form always prints 12 rows

$hasBookingId = array_key_exists('booking_id', $_GET);
$hasTripGroupId = array_key_exists('trip_group_id', $_GET);
$bookingId = $hasBookingId ? filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT) : null;
$tripGroupId = $hasTripGroupId ? filter_input(INPUT_GET, 'trip_group_id', FILTER_VALIDATE_INT) : null;
if ($hasBookingId === $hasTripGroupId
    || ($hasBookingId && (!$bookingId || $bookingId < 1))
    || ($hasTripGroupId && (!$tripGroupId || $tripGroupId < 1))) {
    http_response_code(400);
    exit('Provide one valid booking ID or trip group ID.');
}

$database = new Database();
$db = $database->connect();

if ($hasTripGroupId) {
    $stmt = $db->prepare("
        SELECT tg.trip_group_id, tg.b_date, tg.boat_id,
               bi.bi_name, bi.bi_registrationno, bi.bi_seamanno,
               owner.u_name AS boatman_name, owner.u_phonenum AS boatman_phone,
               owner.u_icnum AS boatman_ic
        FROM trip_groups tg
        LEFT JOIN boat_info bi ON bi.boat_id = tg.boat_id
        LEFT JOIN users owner ON owner.user_id = bi.user_id
        WHERE tg.trip_group_id = :trip_group_id
          AND tg.status = 'Assigned'
          AND tg.boat_id IS NOT NULL
    ");
    $stmt->execute([':trip_group_id' => $tripGroupId]);
    $booking = $stmt->fetch();
    $manifestTitle = 'Trip Group #' . str_pad((int)$tripGroupId, 4, '0', STR_PAD_LEFT);
} else {
    $stmt = $db->prepare("
        SELECT b.*, bi.bi_name, bi.bi_registrationno, bi.bi_seamanno,
               owner.u_name AS boatman_name, owner.u_phonenum AS boatman_phone,
               owner.u_icnum AS boatman_ic,
               customer.u_name AS customer_name
        FROM bookings b
        LEFT JOIN boat_info bi ON bi.boat_id = b.boat_id
        LEFT JOIN users owner ON owner.user_id = bi.user_id
        LEFT JOIN users customer ON customer.user_id = b.user_id
        WHERE b.booking_id = :booking_id
          AND b.b_admin_approval = 'Approved'
          AND b.b_status IN ('Confirmed', 'Completed')
          AND b.boat_id IS NOT NULL
          AND b.trip_group_id IS NULL
    ");
    $stmt->execute([':booking_id' => $bookingId]);
    $booking = $stmt->fetch();
    $manifestTitle = 'Booking #' . str_pad((int)$bookingId, 4, '0', STR_PAD_LEFT);
}

if (!$booking) {
    http_response_code(404);
    exit('Assigned trip or group not found.');
}

if ($_SESSION['role_name'] === 'Boatman') {
    $ownership = $db->prepare("SELECT COUNT(*) FROM boat_info WHERE boat_id = :boat_id AND user_id = :user_id");
    $ownership->execute([
        ':boat_id' => $booking['boat_id'],
        ':user_id' => $_SESSION['user_id']
    ]);
    if ((int)$ownership->fetchColumn() === 0) {
        http_response_code(403);
        exit('You can only print manifests for trips assigned to your boat.');
    }
}

if ($hasTripGroupId) {
    $passengersStmt = $db->prepare("
        SELECT pm.*
        FROM passenger_manifest pm
        JOIN bookings b ON b.booking_id = pm.booking_id
        WHERE b.trip_group_id = :trip_group_id
          AND b.b_admin_approval = 'Approved'
          AND b.b_status IN ('Confirmed', 'Completed')
        ORDER BY b.booking_id, pm.passenger_id
    ");
    $passengersStmt->execute([':trip_group_id' => $tripGroupId]);
} else {
    $passengersStmt = $db->prepare("
        SELECT * FROM passenger_manifest
        WHERE booking_id = :booking_id
        ORDER BY passenger_id ASC
    ");
    $passengersStmt->execute([':booking_id' => $bookingId]);
}
$passengers = $passengersStmt->fetchAll();

/* ---------- helpers ---------- */
function up($v): string {
    return htmlspecialchars(mb_strtoupper((string)($v ?? ''), 'UTF-8'));
}

// Optional columns: use them if your tables have them, otherwise fall back to defaults/blank.
$destination   = $booking['b_destination']   ?? MANIFEST_DEST_DEF;
$departureTime = $booking['b_departuretime'] ?? MANIFEST_TIME_DEF;
$assistName    = $booking['assist_name']     ?? '';
$assistIc      = $booking['assist_icnum']    ?? '';

$tripDate  = date('j.n.Y', strtotime($booking['b_date']));   // e.g. 12.3.2026
$totalRows = max(MIN_ROWS, count($passengers));
$logoOk    = file_exists(__DIR__ . '/' . MANIFEST_LOGO_PATH);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Passenger Manifest <?= htmlspecialchars($manifestTitle) ?></title>
    <style>
        @page { size: A4 landscape; margin: 6mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Times New Roman", Times, serif; color: #000; background: #fff; font-size: 10px; }
        .toolbar { padding: 10px 14px; text-align: right; background: #f4f4f4; border-bottom: 1px solid #ccc; font-family: Arial, sans-serif; }
        .toolbar button { border: 0; border-radius: 4px; padding: 8px 16px; background: #0d6efd; color: #fff; cursor: pointer; }
        .sheet { width: 285mm; margin: 0 auto; padding: 4mm 0; }

        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { font-size: 10px; vertical-align: middle; padding: 0 2px; }
        b, .b { font-weight: bold; }

        /* header */
        .hdr td { vertical-align: top; }
        .hdr .left  { width: 38%; font-weight: bold; font-size: 11px; line-height: 1.35; }
        .hdr .mid   { width: 24%; text-align: center; }
        .hdr .right { width: 38%; }
        .logo { height: 24mm; }
        .logo-ph { height: 24mm; line-height: 24mm; font-size: 9px; color: #888; }
        .office { width: 62%; margin-left: auto; border: 2px solid #000; }
        .office td { border: 1px solid #000; text-align: center; font-weight: bold; font-size: 10px; height: 5mm; }
        .office .tall td { height: 12mm; }

        /* trip info */
        .trip { margin-top: 3mm; }
        .trip td { font-weight: bold; font-size: 10.5px; line-height: 1.4; vertical-align: top; }
        .trip .r { width: 30%; }

        /* passenger table */
        .pax { margin-top: 2mm; border: 2px solid #1a237e; }
        .pax th, .pax td { border: 1px solid #000; height: 4.9mm; font-size: 9.5px; text-align: left; overflow: hidden; white-space: nowrap; }
        .pax th { text-align: center; font-weight: bold; height: 4.6mm; }
        .pax td.c { text-align: center; font-weight: bold; }
        .pax td.f { font-weight: bold; }

        /* crew block */
        .crew { margin-top: 2mm; }
        .crew td { font-weight: bold; font-size: 10px; height: 4.6mm; vertical-align: bottom; }
        .line { border-bottom: 1px solid #000; }
        .sign { text-align: center; vertical-align: bottom; }

        /* extra passengers */
        .extra { margin-top: 2mm; border: 2px solid #000; }
        .extra th { text-align: left; font-size: 9.5px; border-bottom: 1px solid #000; height: 5mm; }
        .extra td { border: 1px solid #000; height: 4.6mm; }

        /* approvals */
        .appr { margin-top: 3mm; border: 2px solid #000; }
        .appr .t { font-weight: bold; font-size: 10.5px; height: 5mm; }
        .appr .sp td { height: 10mm; }
        .appr .nm td { font-weight: bold; font-size: 9.5px; text-align: center; height: 5mm; border-top: 1px solid #000; }
        .appr .nm td.gap { border-top: 0; }

        /* footer */
        .foot { margin-top: 2.5mm; }
        .foot td { vertical-align: top; font-weight: bold; font-size: 9px; line-height: 1.35; }
        .foot .r { width: 36%; }

        @media print {
            body { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .toolbar { display: none; }
            html, body { height: auto; }
            .sheet { width: 100%; padding: 0; margin: 0; }
            table, tr { page-break-inside: avoid; }
            .foot { page-break-before: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>

    <div class="sheet">

        <!-- HEADER -->
        <table class="hdr">
            <tr>
                <td class="left">
                    Majlis Daerah Semporna<br>
                    Peti Surat 134, 91308 Semporna<br>
                    Sabah<br><br>
                    <span style="font-size:11px;">Passenger Manifest Form ( For All Resort Company )</span>
                </td>
                <td class="mid">
                    <?php if ($logoOk): ?>
                        <img class="logo" src="<?= MANIFEST_LOGO_PATH ?>" alt="Majlis Daerah Semporna">
                    <?php else: ?>
                        <div class="logo-ph">[ MDS logo ]</div>
                    <?php endif; ?>
                </td>
                <td class="right">
                    <table class="office">
                        <tr><td colspan="2">For Office Use</td></tr>
                        <tr><td>Jetty Fee</td><td>Boat Fee</td></tr>
                        <tr class="tall"><td></td><td></td></tr>
                        <tr><td>Ref Number</td><td></td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- TRIP INFO -->
        <table class="trip">
            <tr>
                <td>From Semporna to : <?= up($destination) ?></td>
                <td class="r">Date : <?= $tripDate ?></td>
            </tr>
            <tr>
                <td>Company ; <?= up(MANIFEST_COMPANY) ?></td>
                <td class="r">Departure Time: <?= up($departureTime) ?></td>
            </tr>
        </table>

        <!-- PASSENGER LIST -->
        <table class="pax">
            <thead>
                <tr>
                    <th style="width:4%">NO.</th>
                    <th style="width:22%">Guest Name List</th>
                    <th style="width:14%">I/C / Passport No.</th>
                    <th style="width:9%">Nationality</th>
                    <th style="width:6%">Gender</th>
                    <th style="width:17%">Activity</th>
                    <th style="width:16%">Next Of Kin</th>
                    <th style="width:12%">Emergency Contact No.</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 0; $i < $totalRows; $i++):
                    $p = $passengers[$i] ?? null; ?>
                    <tr>
                        <td class="c"><?= $i + 1 ?></td>
                        <td><?= $p ? up($p['p_fullname']) : '' ?></td>
                        <td><?= $p ? up($p['p_passportmykadno']) : '' ?></td>
                        <td class="f"><?= $p ? up($p['p_nationality']) : '' ?></td>
                        <td class="c"><?= $p ? up($p['p_gender']) : '' ?></td>
                        <td class="f"><?= $p ? up($p['p_activity'] ?? '') : '' ?></td>
                        <td><?= $p ? up($p['p_emergencycontactname'] ?? '') : '' ?></td>
                        <td class="f"><?= $p ? htmlspecialchars((string)($p['p_emergencycontact'] ?? '')) : '' ?></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <!-- CREW BLOCK -->
        <table class="crew">
            <tr>
                <td style="width:30%">Boatman : <?= up($booking['boatman_name']) ?></td>
                <td style="width:22%">GUIDE :</td>
                <td style="width:12%">Boat No</td>
                <td style="width:20%"><?= up($booking['bi_registrationno']) ?></td>
                <td style="width:16%">Submitted by :</td>
            </tr>
            <tr>
                <td>Seaman Number : <?= up($booking['bi_seamanno']) ?></td>
                <td>NUMBER :</td>
                <td></td><td></td>
                <td class="sign line" rowspan="2">&nbsp;</td>
            </tr>
            <tr>
                <td>Asst.Boatman : <?= up($assistName) ?></td>
                <td>Divemaster : <span class="line">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span></td>
                <td></td><td></td>
            </tr>
            <tr>
                <td>IC Number : <?= up($assistIc ?: $booking['boatman_ic'] ?? '') ?></td>
                <td>Number : <span class="line">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span></td>
                <td></td><td></td>
                <td class="sign">(Name &amp; Signature)<br>Company Chop)</td>
            </tr>
        </table>

        <!-- EXTRA PASSENGERS -->
        <table class="extra">
            <tr><th colspan="8">EXTRA PASSENGER WITH PERMISSON OF OFFICER OF Jabatan Pelabuhan &amp; Dermaga</th></tr>
            <?php for ($i = 1; $i <= 3; $i++): ?>
                <tr>
                    <td style="width:4%; text-align:center; font-weight:bold;"><?= $i ?></td>
                    <td style="width:22%"></td><td style="width:14%"></td><td style="width:9%"></td>
                    <td style="width:6%"></td><td style="width:17%"></td><td style="width:16%"></td><td style="width:12%"></td>
                </tr>
            <?php endfor; ?>
        </table>

        <!-- APPROVALS -->
        <table class="appr">
            <tr><td class="t" colspan="7">Approved By;</td></tr>
            <tr class="sp"><td colspan="7"></td></tr>
            <tr class="nm">
                <td style="width:23%">Jabatan Pelabuhan &amp; Dermaga</td>
                <td class="gap" style="width:2%"></td>
                <td style="width:23%">Polis DiRaja Malaysia ( PDRM )</td>
                <td class="gap" style="width:2%"></td>
                <td style="width:23%">Jabatan Laut Malaysia</td>
                <td class="gap" style="width:2%"></td>
                <td style="width:25%">Taman Taman Sabah</td>
            </tr>
        </table>

        <!-- FOOTER -->
        <table class="foot">
            <tr>
                <td>
                    Procedure of Passenger Manifest in Tourist Jetty &amp; Information Centre Semporna<br>
                    1) Fill in guest name, passport number, gender and nationality.<br>
                    2) Obtain Boat Fee receipt from Hartawan Stabil Sdn Bhd Office<br>
                    3) Attach passenger Jetty Fee ticket<br>
                    4) Obtain approval from government agencies<br>
                    5) Submit form upon embarkation
                </td>
                <td class="r">
                    Hartawan Stabil Sdn. Bhd. (Co. No. 877086-H)<br>
                    (Tourist Jetty Management Company)<br>
                    Office No 1, Tourist Jetty &amp; Information Centre,<br>
                    Jalan Bangau - Bangau<br>
                    91307 Semporna, Sabah<br>
                    089-784481
                </td>
            </tr>
        </table>

    </div>
</body>
</html>