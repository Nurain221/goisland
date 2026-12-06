<?php
// auth/register.php
session_start();
require_once '../classes/Database.php';
require_once '../classes/User.php';

$errors = [];
$success = '';
$is_malaysian = true;
$formValues = [
    'role_id' => '',
    'u_name' => '',
    'u_email' => '',
    'u_phonenum' => '',
    'u_nationality' => '',
    'u_icnum' => '',
    'u_icnum_boatman' => '',
    'u_passportnum' => '',
    'u_companyname' => '',
];

function get_post_string($key) {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role_id = filter_var(get_post_string('role_id'), FILTER_VALIDATE_INT);
    $u_name = get_post_string('u_name');
    $u_email = get_post_string('u_email');
    $raw_password = is_string($_POST['u_password'] ?? null) ? $_POST['u_password'] : '';
    $u_phonenum = get_post_string('u_phonenum');

    $is_malaysian  = isset($_POST['is_malaysian']);
    $u_nationality = $is_malaysian ? 'Malaysian' : get_post_string('u_nationality');
    
    // Read the IC/Passport fields based on the selected role.
    // Hidden inputs from other roles must not override the active role's values.
    if ($role_id == 3) {
        $u_icnum = get_post_string('u_icnum_boatman');
    } else {
        $u_icnum = get_post_string('u_icnum');
    }

    $u_passportnum = get_post_string('u_passportnum');
    $u_companyname = get_post_string('u_companyname');

    $formValues = [
        'role_id' => $role_id ?: '',
        'u_name' => $u_name,
        'u_email' => $u_email,
        'u_phonenum' => $u_phonenum,
        'u_nationality' => $u_nationality,
        'u_icnum' => get_post_string('u_icnum'),
        'u_icnum_boatman' => get_post_string('u_icnum_boatman'),
        'u_passportnum' => $u_passportnum,
        'u_companyname' => $u_companyname,
    ];

    $errors = User::validateRegistrationData([
        'role_id' => $role_id,
        'u_name' => $u_name,
        'u_email' => $u_email,
        'u_password' => $raw_password,
        'u_phonenum' => $u_phonenum,
        'u_nationality' => $u_nationality,
        'u_icnum' => $u_icnum,
        'u_passportnum' => $u_passportnum,
        'u_companyname' => $u_companyname,
    ]);

    // Process Registration via User Object
    if (empty($errors)) {
        $database = new Database();
        $db = $database->connect();
        $userObj = new User($db);

        $userData = [
            'role_id'       => $role_id,
            'u_name'        => $u_name,
            'u_email'       => $u_email,
            'u_password'    => $raw_password,
            'u_phonenum'    => $u_phonenum,
            'u_nationality' => $u_nationality,
            'u_icnum'        => $u_icnum,
            'u_passportnum' => $u_passportnum,
            'u_companyname' => $u_companyname,
        ];

        $res = $userObj->register($userData);

        if ($res['success']) {
            $success = $res['message'];
        } else {
            $errors[] = $res['message'];
        }
    }
}

$pageTitle = "Register";
require_once '../includes/header.php';
?>

<div class="container my-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm border-0">
                <div class="card-header auth-card-header py-3">
                    <h4 class="mb-0 text-center fw-bold">Create GoIsland Account</h4>
                </div>
                <div class="card-body p-4">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert auth-success-alert text-center" role="status">
                            <?= $success ?> <br><a href="login.php" class="fw-bold auth-link">Login here</a>
                        </div>
                    <?php endif; ?>

                    <form action="register.php" method="POST" id="registerForm">
                        
                        <!-- Role Selection -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">I am registering as:</label>
                            <select name="role_id" id="roleSelect" class="form-select" required>
                                <option value="" disabled <?= $formValues['role_id'] === '' ? 'selected' : '' ?>>-- Select Your Role --</option>
                                <option value="4" <?= (string)$formValues['role_id'] === '4' ? 'selected' : '' ?>>Tourist</option>
                                <option value="2" <?= (string)$formValues['role_id'] === '2' ? 'selected' : '' ?>>Agent / Operator</option>
                                <option value="3" <?= (string)$formValues['role_id'] === '3' ? 'selected' : '' ?>>Boatman</option>
                            </select>
                        </div>

                        <!-- Common Fields (Initially Hidden until Role Selected) -->
                        <div id="commonFields" class="d-none">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Full Name</label>
                                <input type="text" name="u_name" class="form-control" placeholder="John Doe" minlength="2" maxlength="100" autocomplete="name" value="<?= htmlspecialchars($formValues['u_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Email Address</label>
                                <input type="email" name="u_email" class="form-control" placeholder="name@example.com" maxlength="100" autocomplete="email" value="<?= htmlspecialchars($formValues['u_email'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Phone Number</label>
                                <input type="tel" name="u_phonenum" id="u_phonenum" class="form-control" placeholder="+60123456789" maxlength="20" autocomplete="tel" inputmode="tel" pattern="[+]?[0-9][0-9(). -]{4,18}[0-9]" title="Use 7 to 15 digits; you may include a leading +, spaces, parentheses, periods, or hyphens." value="<?= htmlspecialchars($formValues['u_phonenum'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Password</label>
                                <input type="password" name="u_password" id="u_password" class="form-control" minlength="8" maxlength="72" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,72}" title="Use at least 8 characters, including at least one letter and one number." placeholder="Minimum 8 characters, with a letter and number" autocomplete="new-password" aria-describedby="passwordHelp" required>
                                <div id="passwordHelp" class="form-text">At least 8 characters, including at least one letter and one number.</div>
                            </div>
                        </div>

                        <!-- Tourist Specific Fields -->
                        <div id="touristFields" class="d-none">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="is_malaysian" id="isMalaysianCheck" <?= $is_malaysian ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="isMalaysianCheck">
                                    I am a Malaysian Citizen
                                </label>
                            </div>

                            <div id="icGroup" class="mb-3">
                                <label class="form-label fw-semibold">IC Number / MyKad</label>
                                <input type="text" name="u_icnum" id="u_icnum" class="form-control" placeholder="900101125555" minlength="12" maxlength="14" pattern="[0-9]{6}-?[0-9]{2}-?[0-9]{4}" inputmode="numeric" value="<?= htmlspecialchars($formValues['u_icnum'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>

                            <div id="passportGroup" class="mb-3 d-none">
                                <label class="form-label fw-semibold">Nationality</label>
                                <input type="text" name="u_nationality" id="u_nationality" class="form-control" placeholder="e.g. United Kingdom" maxlength="50" value="<?= htmlspecialchars($formValues['u_nationality'], ENT_QUOTES, 'UTF-8') ?>">
                                <label class="form-label fw-semibold mt-2">Passport Number</label>
                                <input type="text" name="u_passportnum" id="u_passportnum" class="form-control" placeholder="A12345678" minlength="5" maxlength="30" pattern="[A-Za-z0-9-]{5,30}" autocomplete="off" value="<?= htmlspecialchars($formValues['u_passportnum'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <!-- Agent Specific Fields -->
                        <div id="agentFields" class="d-none">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Company Name</label>
                                <input type="text" name="u_companyname" id="u_companyname" class="form-control" placeholder="Semporna Travel & Tours Sdn Bhd" maxlength="100" value="<?= htmlspecialchars($formValues['u_companyname'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <!-- Boatman Specific Fields -->
                        <div id="boatmanFields" class="d-none">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">IC Number / MyKad</label>
                                <input type="text" name="u_icnum_boatman" id="u_icnum_boatman" class="form-control" placeholder="850505125555" minlength="12" maxlength="14" pattern="[0-9]{6}-?[0-9]{2}-?[0-9]{4}" inputmode="numeric" value="<?= htmlspecialchars($formValues['u_icnum_boatman'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="alert alert-info py-2 style-sm">
                                <small>⚓ Boat specifications and registration details can be added later under your Profile Settings.</small>
                            </div>
                        </div>

                        <button type="submit" id="submitBtn" class="btn auth-submit w-100 py-2 fw-bold d-none">Register</button>
                    </form>

                    <div class="mt-4 text-center">
                        Already have an account? <a href="login.php" class="auth-link text-decoration-none fw-semibold">Login here</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- JavaScript to dynamically toggle form fields -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('registerForm');
    const roleSelect = document.getElementById('roleSelect');
    const commonFields = document.getElementById('commonFields');
    const touristFields = document.getElementById('touristFields');
    const agentFields = document.getElementById('agentFields');
    const boatmanFields = document.getElementById('boatmanFields');
    const submitBtn = document.getElementById('submitBtn');

    const isMalaysianCheck = document.getElementById('isMalaysianCheck');
    const icGroup = document.getElementById('icGroup');
    const passportGroup = document.getElementById('passportGroup');
    const phoneInput = document.getElementById('u_phonenum');
    const icInput = document.getElementById('u_icnum');
    const nationalityInput = document.getElementById('u_nationality');
    const passportInput = document.getElementById('u_passportnum');
    const companyInput = document.getElementById('u_companyname');
    const boatmanIcInput = document.getElementById('u_icnum_boatman');

    function toggleSectionFields(section, show) {
        const fields = section.querySelectorAll('input, select, textarea');
        fields.forEach(function(field) {
            field.disabled = !show;
        });
    }

    function setRequired(input, required) {
        input.required = required;
    }

    function updateRoleFields() {
        const role = roleSelect.value;
        const showCommon = ['2', '3', '4'].includes(role);
        const isTourist = role === '4';
        const isAgent = role === '2';
        const isBoatman = role === '3';
        const isMalaysianTourist = isTourist && isMalaysianCheck.checked;

        commonFields.classList.toggle('d-none', !showCommon);
        submitBtn.classList.toggle('d-none', !showCommon);
        toggleSectionFields(commonFields, showCommon);

        touristFields.classList.toggle('d-none', !isTourist);
        agentFields.classList.toggle('d-none', !isAgent);
        boatmanFields.classList.toggle('d-none', !isBoatman);
        toggleSectionFields(touristFields, isTourist);
        toggleSectionFields(agentFields, isAgent);
        toggleSectionFields(boatmanFields, isBoatman);

        icGroup.classList.toggle('d-none', isTourist && !isMalaysianCheck.checked);
        passportGroup.classList.toggle('d-none', !isTourist || isMalaysianCheck.checked);
        toggleSectionFields(icGroup, isMalaysianTourist);
        toggleSectionFields(passportGroup, isTourist && !isMalaysianCheck.checked);
        setRequired(icInput, isMalaysianTourist);
        setRequired(boatmanIcInput, isBoatman);
        setRequired(nationalityInput, isTourist && !isMalaysianCheck.checked);
        setRequired(passportInput, isTourist && !isMalaysianCheck.checked);
        setRequired(companyInput, isAgent);
    }

    roleSelect.addEventListener('change', updateRoleFields);
    isMalaysianCheck.addEventListener('change', updateRoleFields);

    function validatePhone() {
        const value = phoneInput.value.trim();
        const digits = value.replace(/[^0-9]/g, '').length;
        const allowedFormat = /^\+?[0-9][0-9(). -]*[0-9]$/.test(value);
        phoneInput.setCustomValidity(
            value && (!allowedFormat || digits < 7 || digits > 15)
                ? 'Enter a valid phone number with 7 to 15 digits.'
                : ''
        );
    }

    phoneInput.addEventListener('input', validatePhone);
    form.addEventListener('submit', validatePhone);

    updateRoleFields();
    validatePhone();
    if (roleSelect.value === '4') {
        if (isMalaysianCheck.checked) {
            icGroup.classList.remove('d-none');
            passportGroup.classList.add('d-none');
        } else {
            icGroup.classList.add('d-none');
            passportGroup.classList.remove('d-none');
        }
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>