<?php
require_once 'includes/auth_check.php';
require_once 'classes/Database.php';
require_once 'classes/User.php';

$database = new Database();
$db = $database->connect();
$userObj = new User($db);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $uName = trim($_POST['u_name'] ?? '');
        $uEmail = filter_input(INPUT_POST, 'u_email', FILTER_VALIDATE_EMAIL);
        $uPhone = trim($_POST['u_phonenum'] ?? '');

        if (!$uName || !$uEmail || !$uPhone) {
            $message = 'Name, email, and phone number are required.';
            $messageType = 'danger';
        } else {
            $result = $userObj->updateProfile($_SESSION['user_id'], [
                'u_name' => $uName,
                'u_email' => $uEmail,
                'u_phonenum' => $uPhone,
                'u_nationality' => trim($_POST['u_nationality'] ?? 'Malaysian'),
                'u_icnum' => trim($_POST['u_icnum'] ?? ''),
                'u_passportnum' => trim($_POST['u_passportnum'] ?? ''),
                'u_companyname' => trim($_POST['u_companyname'] ?? ''),
            ]);
            $message = $result['message'];
            $messageType = $result['success'] ? 'success' : 'danger';
            if ($result['success']) {
                $_SESSION['user_name'] = $uName;
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
        $passwordErrors = User::passwordValidationErrors($newPassword);

        if ($passwordErrors) {
            $message = $passwordErrors[0];
            $messageType = 'danger';
        } elseif ($newPassword !== $confirmPassword) {
            $message = 'Password confirmation does not match.';
            $messageType = 'danger';
        } else {
            $result = $userObj->changePassword($_SESSION['user_id'], $currentPassword, $newPassword);
            $message = $result['message'];
            $messageType = $result['success'] ? 'success' : 'danger';
        }
    }
}

$user = $userObj->getById($_SESSION['user_id']);
$pageTitle = 'My Profile';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<div class="container my-4">
    <h2 class="fw-bold mb-4">My Profile</h2>
    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-primary text-white fw-bold">Profile Details</div>
                <div class="card-body p-4">
                    <form method="POST">
                        <input type="hidden" name="update_profile" value="1">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Full Name</label>
                                <input type="text" name="u_name" class="form-control" value="<?= htmlspecialchars($user['u_name']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Email Address</label>
                                <input type="email" name="u_email" class="form-control" value="<?= htmlspecialchars($user['u_email']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Phone Number</label>
                                <input type="text" name="u_phonenum" class="form-control" value="<?= htmlspecialchars($user['u_phonenum']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Role</label>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($user['role_name']) ?>" disabled>
                            </div>
                            <?php if ($user['role_name'] === 'Agent'): ?>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Company Name</label>
                                    <input type="text" name="u_companyname" class="form-control" value="<?= htmlspecialchars($user['u_companyname'] ?? '') ?>">
                                </div>
                            <?php elseif ($user['role_name'] === 'Tourist'): ?>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Nationality</label>
                                    <input type="text" name="u_nationality" class="form-control" value="<?= htmlspecialchars($user['u_nationality'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">IC Number</label>
                                    <input type="text" name="u_icnum" class="form-control" value="<?= htmlspecialchars($user['u_icnum'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Passport Number</label>
                                    <input type="text" name="u_passportnum" class="form-control" value="<?= htmlspecialchars($user['u_passportnum'] ?? '') ?>">
                                </div>
                            <?php elseif ($user['role_name'] === 'Boatman'): ?>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">IC Number</label>
                                    <input type="text" name="u_icnum" class="form-control" value="<?= htmlspecialchars($user['u_icnum'] ?? '') ?>">
                                </div>
                            <?php endif; ?>
                        </div>
                        <button type="submit" class="btn btn-primary mt-4 px-4">Save Changes</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-white fw-bold">Change Password</div>
                <div class="card-body p-4">
                    <form method="POST">
                        <input type="hidden" name="change_password" value="1">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">New Password</label>
                            <input type="password" name="new_password" class="form-control" minlength="8" maxlength="72" pattern="(?=.*[A-Za-z])(?=.*[0-9]).*" title="At least 8 characters, including at least one letter and one number." autocomplete="new-password" required>
                            <div class="form-text">At least 8 characters, including at least one letter and one number.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="8" maxlength="72" pattern="(?=.*[A-Za-z])(?=.*[0-9]).*" title="At least 8 characters, including at least one letter and one number." autocomplete="new-password" required>
                            <div class="form-text">At least 8 characters, including at least one letter and one number.</div>
                        </div>
                        <button type="submit" class="btn btn-dark w-100">Change Password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
