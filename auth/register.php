<?php
// auth/register.php
session_start();
require_once '../classes/Database.php';
require_once '../classes/User.php';

$errors = [];
$success = '';

function sanitize_input($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role_id      = filter_input(INPUT_POST, 'role_id', FILTER_VALIDATE_INT);
    $u_name       = sanitize_input($_POST['u_name'] ?? '');
    $u_email      = filter_input(INPUT_POST, 'u_email', FILTER_VALIDATE_EMAIL);
    $raw_password = $_POST['u_password'] ?? '';
    $u_phonenum   = sanitize_input($_POST['u_phonenum'] ?? '');

    $is_malaysian  = isset($_POST['is_malaysian']);
    $u_nationality = $is_malaysian ? 'Malaysian' : sanitize_input($_POST['u_nationality'] ?? '');
    
    // Read the IC/Passport fields based on the selected role.
    // Hidden inputs from other roles must not override the active role's values.
    if ($role_id == 3) {
        $u_icnum = sanitize_input($_POST['u_icnum_boatman'] ?? '');
    } else {
        $u_icnum = sanitize_input($_POST['u_icnum'] ?? '');
    }

    $u_passportnum = sanitize_input($_POST['u_passportnum'] ?? '');
    $u_companyname = sanitize_input($_POST['u_companyname'] ?? '');

    // Form Validations
    if (!$u_name) $errors[] = "Full Name is required.";
    if (!$u_email) $errors[] = "A valid Email address is required.";
    if (strlen($raw_password) < 8) $errors[] = "Password must be at least 8 characters long.";
    if (!$u_phonenum) $errors[] = "Phone number is required.";
    if (!$role_id || !in_array($role_id, [2, 3, 4])) $errors[] = "Please select a valid user role.";

    if ($role_id == 4) { // Tourist
        if ($is_malaysian && empty($u_icnum)) {
            $errors[] = "IC Number is required for Malaysian tourists.";
        } elseif (!$is_malaysian && empty($u_passportnum)) {
            $errors[] = "Passport Number is required for foreign tourists.";
        }
    } elseif ($role_id == 2) { // Agent
        if (empty($u_companyname)) $errors[] = "Company Name is required for agents.";
    } elseif ($role_id == 3) { // Boatman
        if (empty($u_icnum)) $errors[] = "IC Number is required for boatmen.";
    }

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
                <div class="card-header bg-primary text-white py-3">
                    <h4 class="mb-0 text-center fw-bold">Create GoIsland Account</h4>
                </div>
                <div class="card-body p-4">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= $error ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success text-center">
                            <?= $success ?> <br><a href="login.php" class="fw-bold alert-link">Login here</a>
                        </div>
                    <?php endif; ?>

                    <form action="register.php" method="POST" id="registerForm">
                        
                        <!-- Role Selection -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">I am registering as:</label>
                            <select name="role_id" id="roleSelect" class="form-select" required>
                                <option value="" disabled selected>-- Select Your Role --</option>
                                <option value="4">Tourist</option>
                                <option value="2">Agent / Operator</option>
                                <option value="3">Boatman</option>
                            </select>
                        </div>

                        <!-- Common Fields (Initially Hidden until Role Selected) -->
                        <div id="commonFields" class="d-none">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Full Name</label>
                                <input type="text" name="u_name" class="form-control" placeholder="John Doe" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Email Address</label>
                                <input type="email" name="u_email" class="form-control" placeholder="name@example.com" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Phone Number</label>
                                <input type="text" name="u_phonenum" class="form-control" placeholder="+60123456789" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Password</label>
                                <input type="password" name="u_password" class="form-control" minlength="8" placeholder="Minimum 8 characters" required>
                            </div>
                        </div>

                        <!-- Tourist Specific Fields -->
                        <div id="touristFields" class="d-none">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="is_malaysian" id="isMalaysianCheck" checked>
                                <label class="form-check-label fw-semibold" for="isMalaysianCheck">
                                    I am a Malaysian Citizen
                                </label>
                            </div>

                            <div id="icGroup" class="mb-3">
                                <label class="form-label fw-semibold">IC Number / MyKad</label>
                                <input type="text" name="u_icnum" id="u_icnum" class="form-control" placeholder="900101125555">
                            </div>

                            <div id="passportGroup" class="mb-3 d-none">
                                <label class="form-label fw-semibold">Nationality</label>
                                <input type="text" name="u_nationality" id="u_nationality" class="form-control" placeholder="e.g. United Kingdom">
                                <label class="form-label fw-semibold mt-2">Passport Number</label>
                                <input type="text" name="u_passportnum" id="u_passportnum" class="form-control" placeholder="A12345678">
                            </div>
                        </div>

                        <!-- Agent Specific Fields -->
                        <div id="agentFields" class="d-none">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Company Name</label>
                                <input type="text" name="u_companyname" id="u_companyname" class="form-control" placeholder="Semporna Travel & Tours Sdn Bhd">
                            </div>
                        </div>

                        <!-- Boatman Specific Fields -->
                        <div id="boatmanFields" class="d-none">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">IC Number / MyKad</label>
                                <input type="text" name="u_icnum_boatman" id="u_icnum_boatman" class="form-control" placeholder="850505125555">
                            </div>
                            <div class="alert alert-info py-2 style-sm">
                                <small>⚓ Boat specifications and registration details can be added later under your Profile Settings.</small>
                            </div>
                        </div>

                        <button type="submit" id="submitBtn" class="btn btn-primary w-100 py-2 fw-bold d-none">Register</button>
                    </form>

                    <div class="mt-4 text-center">
                        Already have an account? <a href="login.php" class="text-decoration-none fw-semibold">Login here</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- JavaScript to dynamically toggle form fields -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const roleSelect = document.getElementById('roleSelect');
    const commonFields = document.getElementById('commonFields');
    const touristFields = document.getElementById('touristFields');
    const agentFields = document.getElementById('agentFields');
    const boatmanFields = document.getElementById('boatmanFields');
    const submitBtn = document.getElementById('submitBtn');

    const isMalaysianCheck = document.getElementById('isMalaysianCheck');
    const icGroup = document.getElementById('icGroup');
    const passportGroup = document.getElementById('passportGroup');

    function toggleSectionFields(section, show) {
        const fields = section.querySelectorAll('input, select, textarea');
        fields.forEach(function(field) {
            field.disabled = !show;
        });
    }

    // Role Selection Listener
    roleSelect.addEventListener('change', function() {
        // Show common fields & button once role is selected
        commonFields.classList.remove('d-none');
        submitBtn.classList.remove('d-none');

        // Hide all specific field containers first
        touristFields.classList.add('d-none');
        agentFields.classList.add('d-none');
        boatmanFields.classList.add('d-none');

        toggleSectionFields(touristFields, false);
        toggleSectionFields(agentFields, false);
        toggleSectionFields(boatmanFields, false);

        // Show fields based on role selected
        if (this.value === '4') { // Tourist
            touristFields.classList.remove('d-none');
            toggleSectionFields(touristFields, true);
        } else if (this.value === '2') { // Agent
            agentFields.classList.remove('d-none');
            toggleSectionFields(agentFields, true);
        } else if (this.value === '3') { // Boatman
            boatmanFields.classList.remove('d-none');
            toggleSectionFields(boatmanFields, true);
        }
    });

    // Malaysian Checkbox Listener (For Tourist)
    isMalaysianCheck.addEventListener('change', function() {
        if (this.checked) {
            icGroup.classList.remove('d-none');
            passportGroup.classList.add('d-none');
            document.getElementById('u_icnum').disabled = false;
            document.getElementById('u_passportnum').disabled = true;
        } else {
            icGroup.classList.add('d-none');
            passportGroup.classList.remove('d-none');
            document.getElementById('u_icnum').disabled = true;
            document.getElementById('u_passportnum').disabled = false;
        }
    });

    // Initial state for hidden role fields
    toggleSectionFields(touristFields, false);
    toggleSectionFields(agentFields, false);
    toggleSectionFields(boatmanFields, false);
    document.getElementById('u_icnum').disabled = false;
    document.getElementById('u_passportnum').disabled = true;
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>