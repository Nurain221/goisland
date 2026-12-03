<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);
require_once '../classes/Database.php';
require_once '../classes/Booking.php';

$db = (new Database())->connect();
$bookingObj = new Booking($db);
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fareInput = $_POST['fares'] ?? [];
    $fares = [];
    foreach (['Malaysian', 'Foreigner'] as $nationalityGroup) {
        foreach (['Adult', 'Child'] as $passengerType) {
            $rawFare = $fareInput[$nationalityGroup][$passengerType] ?? null;
            $fare = filter_var($rawFare, FILTER_VALIDATE_FLOAT);
            if ($fare === false || $fare < 0) {
                $error = 'All fares must be valid amounts of RM 0 or greater.';
                break 2;
            }
            $fares[$nationalityGroup][$passengerType] = round($fare, 2);
        }
    }

    if (!$error) {
        try {
            $bookingObj->updateFareRates($fares);
            $message = 'Booking fares updated. New bookings will use these prices; existing bookings keep their saved fares.';
        } catch (PDOException $e) {
            $error = 'Booking fares could not be updated. Check that the booking fares migration has been run.';
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

$fares = $bookingObj->getFareRates();
$pageTitle = 'Manage Booking Fares';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold mb-0">Manage Booking Fares</h2>
        <a href="../dashboard/admin.php" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
    </div>

    <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-dark text-white fw-bold">Passenger fare per trip</div>
        <div class="card-body p-4">
            <p class="text-muted">Passengers aged 12 and under receive the child fare; passengers aged 13 and above receive the adult fare. Nationality is classified as Malaysian only when the passenger nationality is entered as “Malaysian”; all other nationalities use foreigner fares.</p>
            <form method="POST">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr><th>Passenger nationality</th><th>Adult (13+)</th><th>Child (12 and under)</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (['Malaysian' => 'Malaysian', 'Foreigner' => 'Foreigner / other nationality'] as $group => $label): ?>
                                <tr>
                                    <th scope="row"><?= htmlspecialchars($label) ?></th>
                                    <?php foreach (['Adult', 'Child'] as $type): ?>
                                        <td>
                                            <label class="visually-hidden" for="fare-<?= strtolower($group) ?>-<?= strtolower($type) ?>">
                                                <?= htmlspecialchars($label . ' ' . strtolower($type) . ' fare') ?>
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text">RM</span>
                                                <input
                                                    type="number"
                                                    class="form-control"
                                                    id="fare-<?= strtolower($group) ?>-<?= strtolower($type) ?>"
                                                    name="fares[<?= htmlspecialchars($group) ?>][<?= htmlspecialchars($type) ?>]"
                                                    min="0"
                                                    step="0.01"
                                                    required
                                                    value="<?= htmlspecialchars(number_format($fares[$group][$type], 2, '.', '')) ?>"
                                                >
                                            </div>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="btn btn-success">Save Fare Prices</button>
            </form>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
