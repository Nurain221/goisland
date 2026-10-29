<?php
// booking/create.php
require_once '../includes/auth_check.php';
// Only Tourists and Agents can create bookings
check_role(['Tourist', 'Agent']);

require_once '../classes/Database.php';
require_once '../classes/Booking.php';

$errors = [];
$success = '';

if (empty($_SESSION['booking_form_token'])) {
    $_SESSION['booking_form_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['booking_token'] ?? '';
    if (!hash_equals($_SESSION['booking_form_token'], $submittedToken)) {
        $errors[] = "This booking form has already been submitted. Refresh the page before trying again.";
    }

    $bookingDate = $_POST['b_date'] ?? '';
    $passengerCount = filter_input(INPUT_POST, 'b_passengercount', FILTER_VALIDATE_INT);
    $passengersRaw = $_POST['passengers'] ?? [];

    // Basic Validation
    if (!$bookingDate || strtotime($bookingDate) < strtotime(date('Y-m-d'))) {
        $errors[] = "Please select a valid future booking date.";
    }
    if (!$passengerCount || $passengerCount < 1 || $passengerCount > 20) {
        $errors[] = "Passenger count must be between 1 and 20.";
    }
    if (count($passengersRaw) !== $passengerCount) {
        $errors[] = "Manifest details must be provided for all passengers.";
    }

    // Process Booking via OOP Model
    if (empty($errors)) {
        $database = new Database();
        $db = $database->connect();
        $bookingObj = new Booking($db);

        // Clean & sanitize each passenger record
        $sanitizedPassengers = [];
        foreach ($passengersRaw as $index => $p) {
            $sanitizedPassengers[] = [
                'p_fullname' => htmlspecialchars(trim($p['fullname'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'p_passportmykadno' => htmlspecialchars(trim($p['id_no'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'p_nationality' => htmlspecialchars(trim($p['nationality'] ?? 'Malaysian'), ENT_QUOTES, 'UTF-8'),
                'p_gender' => in_array($p['gender'] ?? '', ['Male', 'Female']) ? $p['gender'] : 'Male',
                'p_category' => in_array($p['category'] ?? '', ['Adult', 'Child']) ? $p['category'] : 'Adult',
                'p_emergencycontact' => htmlspecialchars(trim($p['contact'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'p_emergencycontactname' => htmlspecialchars(trim($p['contact_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
            ];
        }

        unset($_SESSION['booking_form_token']);
        $res = $bookingObj->createBooking($_SESSION['user_id'], $bookingDate, $passengerCount, $sanitizedPassengers);

        if ($res['success']) {
            $redirectPage = ($_SESSION['role_name'] === 'Agent') ? '../dashboard/agent.php' : '../dashboard/tourist.php';
            header("Location: " . $redirectPage . "?status=booked");
            exit;
        } else {
            $errors[] = $res['message'];
        }
    }
}

$pageTitle = "Create Booking Request";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white py-3">
                    <h4 class="mb-0 fw-bold">⚓ Island Trip Booking & Manifest Form</h4>
                </div>
                <div class="card-body p-4">

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as$error): ?>
                                    <li><?= $error ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form action="create.php" method="POST" id="bookingForm">
                        <input type="hidden" name="booking_token" value="<?= htmlspecialchars($_SESSION['booking_form_token']) ?>">
                        
                        <!-- Step 1: Trip Details -->
                        <h5 class="fw-bold text-primary mb-3">1. Trip Information</h5>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Departure Date</label>
                                <input type="date" name="b_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Number of Passengers</label>
                                <select name="b_passengercount" id="passengerCountSelect" class="form-select" required>
                                    <option value="" disabled selected>-- Select Total Passengers --</option>
                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option value="<?= $i ?>"><?= $i ?> Passenger<?= $i > 1 ? 's' : '' ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Step 2: Dynamic Passenger Manifest -->
                        <div id="manifestSection" class="d-none">
                            <h5 class="fw-bold text-primary mb-3">2. Passenger Manifest Details</h5>
                            <p class="text-muted small mb-3">Please fill in accurate MyKad / Passport details for all passengers as required by marine safety regulations.</p>
                            
                            <div id="passengerCardsContainer"></div>

                            <button type="submit" id="submitBookingButton" class="btn btn-success btn-lg w-100 fw-bold mt-3 py-2">Submit Booking Request</button>
                        </div>

                    </form>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- Dynamic Manifest Generator Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const passengerSelect = document.getElementById('passengerCountSelect');
    const manifestSection = document.getElementById('manifestSection');
    const container = document.getElementById('passengerCardsContainer');
    const bookingForm = document.getElementById('bookingForm');
    const submitButton = document.getElementById('submitBookingButton');

    bookingForm.addEventListener('submit', function() {
        if (!bookingForm.checkValidity()) {
            return;
        }
        submitButton.disabled = true;
        submitButton.textContent = 'Submitting Booking...';
    });

    passengerSelect.addEventListener('change', function() {
        const count = parseInt(this.value);
        container.innerHTML = ''; // Clear existing inputs

        if (count > 0) {
            manifestSection.classList.remove('d-none');

            for (let i = 0; i < count; i++) {
                const card = document.createElement('div');
                card.className = 'card mb-3 border-light bg-light shadow-sm';
                card.innerHTML = `
                    <div class="card-header bg-secondary text-white fw-semibold py-2">
                        Passenger #${i + 1}
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Full Name (as in IC / Passport)</label>
                                <input type="text" name="passengers[${i}][fullname]" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">MyKad / Passport Number</label>
                                <input type="text" name="passengers[${i}][id_no]" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Nationality</label>
                                <input type="text" name="passengers[${i}][nationality]" class="form-control form-control-sm" value="Malaysian" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Gender</label>
                                <select name="passengers[${i}][gender]" class="form-select form-select-sm" required>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Category</label>
                                <select name="passengers[${i}][category]" class="form-select form-select-sm" required>
                                    <option value="Adult">Adult</option>
                                    <option value="Child">Child</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Emergency Contact Name</label>
                                <input type="text" name="passengers[${i}][contact_name]" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Emergency Contact Phone No.</label>
                                <input type="text" name="passengers[${i}][contact]" class="form-control form-control-sm" required>
                            </div>
                        </div>
                    </div>
                `;
                container.appendChild(card);
            }
        } else {
            manifestSection.classList.add('d-none');
        }
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>