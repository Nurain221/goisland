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
$bookingDate = '';
$passengerCount = null;
$passengersRaw = [];

if (empty($_SESSION['booking_form_token'])) {
    $_SESSION['booking_form_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['booking_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['booking_form_token'], $submittedToken)) {
        $errors[] = "This booking form has already been submitted. Refresh the page before trying again.";
    }

    $bookingDate = is_string($_POST['b_date'] ?? null) ? trim($_POST['b_date']) : '';
    $passengerCountRaw = $_POST['b_passengercount'] ?? null;
    $passengerCount = is_scalar($passengerCountRaw) ? filter_var($passengerCountRaw, FILTER_VALIDATE_INT) : false;
    $passengersRaw = $_POST['passengers'] ?? [];
    if (!is_array($passengersRaw)) {
        $passengersRaw = [];
    }

    $parsedBookingDate = DateTimeImmutable::createFromFormat('!Y-m-d', $bookingDate);
    if (!$parsedBookingDate || $parsedBookingDate->format('Y-m-d') !== $bookingDate || $parsedBookingDate < new DateTimeImmutable('today')) {
        $errors[] = "Please select a valid departure date that is today or later.";
    }
    if ($passengerCount === false || $passengerCount < 1 || $passengerCount > 12) {
        $errors[] = "Passenger count must be between 1 and 12.";
    }
    if ($passengerCount !== false && count($passengersRaw) !== $passengerCount) {
        $errors[] = "Manifest details must be provided for all passengers.";
    }

    // Process Booking via OOP Model
    if (empty($errors)) {
        // Clean & sanitize each passenger record
        $sanitizedPassengers = [];
        $allowedNationalities = ['Malaysia', 'China', 'Singapore', 'Hong Kong', 'Taiwan', 'Korea', 'Others'];
        foreach ($passengersRaw as $index => $p) {
            $passengerNumber = is_int($index) ? $index + 1 : 'unknown';
            if (!is_array($p)) {
                $errors[] = "Passenger #{$passengerNumber}: details are invalid.";
                continue;
            }

            $ageRaw = $p['age'] ?? null;
            $age = is_scalar($ageRaw) ? filter_var($ageRaw, FILTER_VALIDATE_INT) : false;
            $validAge = $age !== false && $age >= 0 && $age <= 120;
            if (!$validAge) {
                $errors[] = "Passenger #{$passengerNumber}: enter a valid age from 0 to 120.";
            }

            $nationalityRaw = $p['nationality'] ?? '';
            $nationality = is_string($nationalityRaw) ? trim($nationalityRaw) : '';
            $validNationality = in_array($nationality, $allowedNationalities, true);
            if (!$validNationality) {
                $errors[] = "Passenger #{$passengerNumber}: select a valid nationality.";
            }

            $fullname = is_string($p['fullname'] ?? null) ? trim($p['fullname']) : '';
            $idNumber = is_string($p['id_no'] ?? null) ? trim($p['id_no']) : '';
            $gender = is_string($p['gender'] ?? null) ? $p['gender'] : '';
            $contactName = is_string($p['contact_name'] ?? null) ? trim($p['contact_name']) : '';
            $contactPhone = is_string($p['contact'] ?? null) ? trim($p['contact']) : '';
            $phoneDigits = preg_replace('/\D/', '', $contactPhone);
            $validPhone = preg_match('/^\+?[0-9][0-9 ().-]{5,24}$/D', $contactPhone)
                && strlen($phoneDigits) >= 7
                && strlen($phoneDigits) <= 15;

            if ($fullname === '' || $idNumber === '') {
                $errors[] = "Passenger #{$passengerNumber}: enter the full name and MyKad/passport number.";
            }
            if (!in_array($gender, ['Male', 'Female'], true)) {
                $errors[] = "Passenger #{$passengerNumber}: select a valid gender.";
            }
            if ($contactName === '') {
                $errors[] = "Passenger #{$passengerNumber}: enter an emergency contact name.";
            }
            if (!$validPhone) {
                $errors[] = "Passenger #{$passengerNumber}: enter an emergency phone with 7 to 15 digits.";
            }
            if (!$validAge || !$validNationality || $fullname === '' || $idNumber === '' || !in_array($gender, ['Male', 'Female'], true) || $contactName === '' || !$validPhone) {
                continue;
            }

            $sanitizedPassengers[] = [
                'p_fullname' => htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8'),
                'p_passportmykadno' => htmlspecialchars($idNumber, ENT_QUOTES, 'UTF-8'),
                'p_nationality' => htmlspecialchars($nationality, ENT_QUOTES, 'UTF-8'),
                'p_age' => $age,
                'p_gender' => $gender,
                'p_emergencycontact' => htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8'),
                'p_emergencycontactname' => htmlspecialchars($contactName, ENT_QUOTES, 'UTF-8'),
            ];
        }

        if (empty($errors)) {
            $res = $bookingObj->createBooking($_SESSION['user_id'], $bookingDate, $passengerCount, $sanitizedPassengers);

            if ($res['success']) {
                unset($_SESSION['booking_form_token']);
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
$bookingUiPhrases = [
    'Passenger #',
    'Trip Leader',
    'Full Name (as in MyKad / Passport)',
    'Enter the passenger\'s full legal name.',
    'MyKad / Passport Number',
    'Enter the ID number exactly as printed on the document.',
    'Nationality',
    'Select nationality',
    'Malaysia',
    'China',
    'Singapore',
    'Hong Kong',
    'Taiwan',
    'Korea',
    'Others',
    'Gender',
    'Male',
    'Female',
    'Age',
    'Age 12 and under is charged at the child fare.',
    'Use the same emergency contact as Passenger 1 (Trip Leader)',
    '(optional)',
    'Emergency Contact Name',
    'Emergency Contact Phone No.',
    'Use 7 to 15 digits. Spaces, parentheses, periods, hyphens, and a leading + are allowed.',
    'Use 7 to 15 digits, for example +60123456789.',
    'Fare category',
    'Adult',
    'Child',
    'Submit Booking Request',
    'Submitting Booking...',
    'Passenger fares are RM {total}, below the RM {minimum} minimum operating cost. If this booking cannot be combined with other passengers, you may need to pay an additional RM {topup}. No top-up is charged now.',
];
$activeBookingTranslations = goisland_translations()[goisland_current_language()] ?? [];
$bookingUiText = [];
foreach ($bookingUiPhrases as $phrase) {
    $bookingUiText[$phrase] = $activeBookingTranslations[$phrase] ?? $phrase;
}
require_once '../includes/navbar.php';
?>

<div class="container my-4">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white py-3">
                    <h4 class="mb-0 fw-bold">⚓ Trip Booking Form</h4>
                </div>
                <div class="card-body p-4">

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $error): ?>
                                    <?php
                                    if (preg_match('/^Passenger #(\d+|unknown): (.+)$/', $error, $errorParts)) {
                                        $displayError = goisland_translate_value('Passenger #') . $errorParts[1] . ': '
                                            . goisland_translate_value($errorParts[2]);
                                    } else {
                                        $displayError = goisland_translate_value($error);
                                    }
                                    ?>
                                    <li><?= $displayError ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form action="create.php" method="POST" id="bookingForm">
                        <input type="hidden" name="booking_token" value="<?= htmlspecialchars($_SESSION['booking_form_token']) ?>">
                        <p class="text-muted small mb-3">All fields marked <span class="text-danger fw-bold" aria-hidden="true">*</span> are required before you can submit the booking.</p>
                        
                        <!-- Step 1: Trip Details -->
                        <h5 class="fw-bold text-primary mb-3">1. Trip Information</h5>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="bookingDate">Departure Date <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="date" id="bookingDate" name="b_date" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($bookingDate, ENT_QUOTES, 'UTF-8') ?>" required>
                                <div class="form-text">Choose today or a future date for the trip.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="passengerCountSelect">Number of Passengers <span class="text-danger" aria-hidden="true">*</span></label>
                                <select name="b_passengercount" id="passengerCountSelect" class="form-select" required>
                                    <option value="" disabled selected>-- Select total passengers --</option>
                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option value="<?= $i ?>" <?= (int)$passengerCount === $i ? 'selected' : '' ?>><?= $i ?> <?= goisland_translate_value($i === 1 ? 'Passenger' : 'Passengers') ?></option>
                                    <?php endfor; ?>
                                </select>
                                <div class="form-text">Include the trip leader in the passenger count. Maximum 12 passengers.</div>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Step 2: Dynamic Passenger Manifest -->
                        <div id="manifestSection" class="d-none">
                            <h5 class="fw-bold text-primary mb-3">2. Passenger Manifest Details</h5>
                            <p class="text-muted small mb-3">Enter each passenger's name and ID exactly as shown on their travel document. Passengers aged 12 and under receive the child fare; age 13 and above receive the adult fare. Passenger 1 is the trip leader. For other passengers, you can copy the leader's emergency contact details.</p>
                            
                            <div id="passengerCardsContainer"></div>
                            <div class="alert alert-info">
                                <div class="d-flex justify-content-between gap-3">
                                    <span>Passenger fare subtotal</span>
                                    <strong>RM <span id="passengerFareSubtotal">0.00</span></strong>
                                </div>
                                <div id="minimumTopUpRow" class="d-none d-flex justify-content-between gap-3 mt-2">
                                    <span>Possible operating top-up (not charged)</span>
                                    <strong>RM <span id="minimumTopUpAmount">0.00</span></strong>
                                </div>
                                <hr class="my-2">
                                <div class="d-flex justify-content-between gap-3">
                                    <span>Booking total (passenger fares only)</span>
                                    <strong>RM <span id="bookingFareTotal">0.00</span></strong>
                                </div>
                            </div>
                            <div id="minimumFareNotice" class="alert alert-warning d-none" role="alert" aria-live="polite"></div>

                            <div class="d-flex gap-2 mt-3">
                                <a href="<?= $_SESSION['role_name'] === 'Agent' ? '../dashboard/agent.php' : '../dashboard/tourist.php' ?>" class="btn btn-outline-secondary btn-lg flex-fill py-2">Cancel</a>
                                <button type="submit" id="submitBookingButton" class="btn btn-success btn-lg flex-fill fw-bold py-2" disabled>Submit Booking Request</button>
                            </div>
                        </div>

                    </form>

                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="bookingConfirmationModal" tabindex="-1" aria-labelledby="bookingConfirmationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="bookingConfirmationModalLabel">Confirm booking details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                Before submitting, please confirm that the trip date, passenger names, identification numbers, and emergency contact information are complete and correct.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back and review</button>
                <button type="button" class="btn btn-primary" id="confirmBookingSubmission">Yes, all information is correct — submit booking</button>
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
    const submittedPassengers = <?= json_encode(array_values($passengersRaw), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const bookingUiText = <?= json_encode($bookingUiText, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const shouldRestoreSubmission = <?= json_encode($_SERVER['REQUEST_METHOD'] === 'POST' && $passengerCount !== false && $passengerCount > 0 && $passengerCount <= 12) ?>;
    const submittedPassengerCount = <?= json_encode($passengerCount) ?>;
    const passengerFareSubtotalElement = document.getElementById('passengerFareSubtotal');
    const fareTotalElement = document.getElementById('bookingFareTotal');
    const minimumFareNotice = document.getElementById('minimumFareNotice');
    const minimumTopUpRow = document.getElementById('minimumTopUpRow');
    const minimumTopUpAmountElement = document.getElementById('minimumTopUpAmount');
    const minimumTripFare = <?= json_encode(Booking::MINIMUM_TRIP_FARE) ?>;
    const confirmationModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bookingConfirmationModal'));
    const confirmBookingButton = document.getElementById('confirmBookingSubmission');
    let bookingSubmissionConfirmed = false;

    function translateBookingText(phrase) {
        return bookingUiText[phrase] || phrase;
    }

    function bookingHtmlText(phrase) {
        const element = document.createElement('span');
        element.textContent = translateBookingText(phrase);
        return element.innerHTML;
    }

    function updateBookingFare() {
        let total = 0;
        const passengerCards = container.querySelectorAll('.passenger-card');
        let completeFareCount = 0;
        passengerCards.forEach(function (card) {
            const nationality = card.querySelector('[name$="[nationality]"]').value.trim().toLowerCase();
            const ageValue = card.querySelector('[name$="[age]"]').value;
            const age = ageValue === '' ? NaN : Number(ageValue);
            const fareDisplay = card.querySelector('.passenger-fare-display');
            if (!nationality || !Number.isInteger(age) || age < 0 || age > 120) {
                fareDisplay.classList.add('d-none');
                return;
            }

            const group = nationality === 'malaysia' || nationality === 'malaysian' ? 'Malaysian' : 'Foreigner';
            const type = age <= 12 ? 'Child' : 'Adult';
            total += Number(fareRates[group][type] || 0);
            completeFareCount += 1;
            card.querySelector('.passenger-fare').textContent = Number(fareRates[group][type] || 0).toFixed(2);
            card.querySelector('.passenger-category').textContent = translateBookingText(type);
            fareDisplay.classList.remove('d-none');
        });
        total = Number(total.toFixed(2));
        const allFaresReady = passengerCards.length > 0 && completeFareCount === passengerCards.length;
        const potentialTopUp = allFaresReady ? Math.max(0, minimumTripFare - total) : 0;
        passengerFareSubtotalElement.textContent = total.toFixed(2);
        minimumTopUpAmountElement.textContent = potentialTopUp.toFixed(2);
        fareTotalElement.textContent = total.toFixed(2);
        const belowMinimum = allFaresReady && total < minimumTripFare;
        minimumFareNotice.classList.toggle('d-none', !belowMinimum);
        const minimumFareNoticeTemplate = translateBookingText('Passenger fares are RM {total}, below the RM {minimum} minimum operating cost. If this booking cannot be combined with other passengers, you may need to pay an additional RM {topup}. No top-up is charged now.');
        minimumFareNotice.textContent = belowMinimum
            ? minimumFareNoticeTemplate
                .replace('{total}', total.toFixed(2))
                .replace('{minimum}', minimumTripFare.toFixed(2))
                .replace('{topup}', potentialTopUp.toFixed(2))
            : '';
        minimumTopUpRow.classList.toggle('d-none', !belowMinimum);
        submitButton.disabled = false;
        submitButton.textContent = translateBookingText('Submit Booking Request');
    }

    bookingForm.addEventListener('submit', function(event) {
        if (!bookingForm.checkValidity()) {
            return;
        }
        if (!bookingSubmissionConfirmed) {
            event.preventDefault();
            updateBookingFare();
            confirmationModal.show();
            return;
        }
        updateBookingFare();
        submitButton.disabled = true;
        submitButton.textContent = translateBookingText('Submitting Booking...');
    });

    confirmBookingButton.addEventListener('click', function() {
        if (bookingSubmissionConfirmed) {
            return;
        }
        bookingSubmissionConfirmed = true;
        confirmBookingButton.disabled = true;
        confirmationModal.hide();
        bookingForm.requestSubmit();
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
                        ${bookingHtmlText('Passenger #')}${i + 1}${i === 0 ? ` — ${bookingHtmlText('Trip Leader')}` : ''}
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">${bookingHtmlText('Full Name (as in MyKad / Passport)')} <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="text" name="passengers[${i}][fullname]" class="form-control form-control-sm" autocomplete="name" required>
                                <div class="form-text">${bookingHtmlText('Enter the passenger\'s full legal name.')}</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">${bookingHtmlText('MyKad / Passport Number')} <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="text" name="passengers[${i}][id_no]" class="form-control form-control-sm" required>
                                <div class="form-text">${bookingHtmlText('Enter the ID number exactly as printed on the document.')}</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">${bookingHtmlText('Nationality')} <span class="text-danger" aria-hidden="true">*</span></label>
                                <select name="passengers[${i}][nationality]" class="form-select form-select-sm passenger-nationality" required>
                                    <option value="" disabled selected>${bookingHtmlText('Select nationality')}</option>
                                    <option value="Malaysia">${bookingHtmlText('Malaysia')}</option>
                                    <option value="China">${bookingHtmlText('China')}</option>
                                    <option value="Singapore">${bookingHtmlText('Singapore')}</option>
                                    <option value="Hong Kong">${bookingHtmlText('Hong Kong')}</option>
                                    <option value="Taiwan">${bookingHtmlText('Taiwan')}</option>
                                    <option value="Korea">${bookingHtmlText('Korea')}</option>
                                    <option value="Others">${bookingHtmlText('Others')}</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">${bookingHtmlText('Gender')} <span class="text-danger" aria-hidden="true">*</span></label>
                                <select name="passengers[${i}][gender]" class="form-select form-select-sm" required>
                                    <option value="Male">${bookingHtmlText('Male')}</option>
                                    <option value="Female">${bookingHtmlText('Female')}</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">${bookingHtmlText('Age')} <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="number" name="passengers[${i}][age]" class="form-control form-control-sm passenger-age" min="0" max="120" step="1" required>
                                <div class="form-text">${bookingHtmlText('Age 12 and under is charged at the child fare.')}</div>
                            </div>
                            ${i > 0 ? `
                            <div class="col-12">
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input same-leader-contact" id="sameLeaderContact${i}">
                                    <label class="form-check-label small" for="sameLeaderContact${i}">${bookingHtmlText('Use the same emergency contact as Passenger 1 (Trip Leader)')} <span class="text-muted">${bookingHtmlText('(optional)')}</span></label>
                                </div>
                            </div>
                            ` : ''}
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">${bookingHtmlText('Emergency Contact Name')} <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="text" name="passengers[${i}][contact_name]" class="form-control form-control-sm emergency-contact-name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">${bookingHtmlText('Emergency Contact Phone No.')} <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="tel" name="passengers[${i}][contact]" class="form-control form-control-sm emergency-contact-phone" inputmode="tel" maxlength="26" pattern="\\+?[0-9][0-9 ().-]{5,24}" title="${bookingHtmlText('Use 7 to 15 digits. Spaces, parentheses, periods, hyphens, and a leading + are allowed.')}" required>
                                <div class="form-text">${bookingHtmlText('Use 7 to 15 digits, for example +60123456789.')}</div>
                            </div>
                            <div class="col-md-6 passenger-fare-display d-none">
                                <span class="form-label small fw-semibold">${bookingHtmlText('Fare category')}</span>
                                <div><span class="passenger-category"></span> — RM <span class="passenger-fare"></span></div>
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
        if (event.target.matches('.emergency-contact-name, .emergency-contact-phone')) {
            syncLeaderEmergencyContact();
        }
    });
    container.addEventListener('change', function (event) {
        if (event.target.matches('.passenger-nationality')) {
            updateBookingFare();
        }
        if (event.target.matches('.same-leader-contact')) {
            syncLeaderEmergencyContact();
        }
    });

    function syncLeaderEmergencyContact() {
        const leaderCard = container.querySelector('.passenger-card');
        if (!leaderCard) {
            return;
        }

        const leaderName = leaderCard.querySelector('.emergency-contact-name').value;
        const leaderPhone = leaderCard.querySelector('.emergency-contact-phone').value;
        container.querySelectorAll('.passenger-card').forEach(function (card, index) {
            if (index === 0) {
                return;
            }
            const useLeaderContact = card.querySelector('.same-leader-contact');
            const nameField = card.querySelector('.emergency-contact-name');
            const phoneField = card.querySelector('.emergency-contact-phone');
            nameField.readOnly = useLeaderContact.checked;
            phoneField.readOnly = useLeaderContact.checked;
            if (useLeaderContact.checked) {
                nameField.value = leaderName;
                phoneField.value = leaderPhone;
            }
        });
    }

    if (shouldRestoreSubmission) {
        passengerSelect.value = String(submittedPassengerCount);
        passengerSelect.dispatchEvent(new Event('change'));
        container.querySelectorAll('.passenger-card').forEach(function (card, index) {
            const submittedPassenger = submittedPassengers[index];
            if (!submittedPassenger || typeof submittedPassenger !== 'object') {
                return;
            }
            ['fullname', 'id_no', 'nationality', 'gender', 'age', 'contact_name', 'contact'].forEach(function (field) {
                const value = submittedPassenger[field];
                if (typeof value !== 'string' && typeof value !== 'number') {
                    return;
                }
                const input = card.querySelector('[name="passengers[' + index + '][' + field + ']"]');
                if (input) {
                    input.value = String(value);
                }
            });
        });
        syncLeaderEmergencyContact();
        updateBookingFare();
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>