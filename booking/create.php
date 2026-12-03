<?php
// booking/create.php
require_once '../includes/auth_check.php';
// Only Tourists and Agents can create bookings
check_role(['Tourist', 'Agent']);

require_once '../classes/Database.php';
require_once '../classes/Booking.php';

$database = new Database();
$db = $database->connect();
$bookingObj = new Booking($db);
$fareRates = $bookingObj->getFareRates();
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
    if (!is_array($passengersRaw)) {
        $passengersRaw = [];
    }

    // Basic Validation
    if (!$bookingDate || strtotime($bookingDate) < strtotime(date('Y-m-d'))) {
        $errors[] = "Please select a valid future booking date.";
    }
    if (!$passengerCount || $passengerCount < 1 || $passengerCount > 20) {
        $errors[] = "Passenger count must be between 1 and 20.";
    }
    if ($passengerCount && count($passengersRaw) !== $passengerCount) {
        $errors[] = "Manifest details must be provided for all passengers.";
    }

    // Process Booking via OOP Model
    if (empty($errors)) {
        // Clean & sanitize each passenger record
        $sanitizedPassengers = [];
        foreach ($passengersRaw as $p) {
            if (!is_array($p)) {
                $errors[] = 'Invalid passenger details.';
                continue;
            }

            $age = filter_var($p['age'] ?? null, FILTER_VALIDATE_INT);
            if ($age === false || $age < 0 || $age > 120) {
                $errors[] = 'Each passenger must have a valid age from 0 to 120.';
                continue;
            }

            $nationality = trim($p['nationality'] ?? '');
            if ($nationality === '') {
                $errors[] = 'Nationality is required for every passenger.';
                continue;
            }

            $sanitizedPassengers[] = [
                'p_fullname' => htmlspecialchars(trim($p['fullname'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'p_passportmykadno' => htmlspecialchars(trim($p['id_no'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'p_nationality' => htmlspecialchars($nationality, ENT_QUOTES, 'UTF-8'),
                'p_age' => $age,
                'p_gender' => in_array($p['gender'] ?? '', ['Male', 'Female']) ? $p['gender'] : 'Male',
                'p_emergencycontact' => htmlspecialchars(trim($p['contact'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'p_emergencycontactname' => htmlspecialchars(trim($p['contact_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
            ];
        }

        if (empty($errors)) {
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
                            <p class="text-muted small mb-3">Please enter each passenger's accurate details. Passengers aged 12 and under receive the child fare; age 13 and above receive the adult fare.</p>
                            
                            <div id="passengerCardsContainer"></div>
                            <div class="alert alert-info d-flex justify-content-between align-items-center">
                                <span>Estimated booking fare</span>
                                <strong>RM <span id="bookingFareTotal">0.00</span></strong>
                            </div>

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
    const fareRates = <?= json_encode($fareRates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const fareTotalElement = document.getElementById('bookingFareTotal');

    function updateBookingFare() {
        let total = 0;
        container.querySelectorAll('.passenger-card').forEach(function (card) {
            const nationality = card.querySelector('[name$="[nationality]"]').value.trim().toLowerCase();
            const age = parseInt(card.querySelector('[name$="[age]"]').value, 10);
            const group = nationality === 'malaysian' ? 'Malaysian' : 'Foreigner';
            const type = Number.isInteger(age) && age <= 12 ? 'Child' : 'Adult';
            total += Number(fareRates[group][type] || 0);
            card.querySelector('.passenger-fare').textContent = Number(fareRates[group][type] || 0).toFixed(2);
            card.querySelector('.passenger-category').textContent = type;
        });
        fareTotalElement.textContent = total.toFixed(2);
    }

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
                card.className = 'card mb-3 border-light bg-light shadow-sm passenger-card';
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
                                <input type="text" name="passengers[${i}][nationality]" class="form-control form-control-sm passenger-nationality" value="Malaysian" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Gender</label>
                                <select name="passengers[${i}][gender]" class="form-select form-select-sm" required>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Age</label>
                                <input type="number" name="passengers[${i}][age]" class="form-control form-control-sm passenger-age" min="0" max="120" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Emergency Contact Name</label>
                                <input type="text" name="passengers[${i}][contact_name]" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Emergency Contact Phone No.</label>
                                <input type="text" name="passengers[${i}][contact]" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-6">
                                <span class="form-label small fw-semibold">Fare category</span>
                                <div><span class="passenger-category">Adult</span> — RM <span class="passenger-fare">0.00</span></div>
                            </div>
                        </div>
                    </div>
                `;
                container.appendChild(card);
            }
            updateBookingFare();
        } else {
            manifestSection.classList.add('d-none');
        }
    });

    container.addEventListener('input', function (event) {
        if (event.target.matches('.passenger-age, .passenger-nationality')) {
            updateBookingFare();
        }
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>