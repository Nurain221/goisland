<?php
session_start();
require_once '../classes/Database.php';
require_once '../classes/User.php';

$message = '';
$messageType = 'success';
$resetLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'u_email', FILTER_VALIDATE_EMAIL);
    if (!$email) {
        $message = 'Please enter a valid registered email address.';
        $messageType = 'danger';
    } else {
        $database = new Database();
        $db = $database->connect();
        $userObj = new User($db);
        $result = $userObj->requestPasswordReset($email);

        $message = 'If that email is registered, password reset instructions have been prepared.';
        if (!empty($result['token'])) {
            $resetLink = 'reset_password.php?token=' . urlencode($result['token']);
        }
    }
}

$pageTitle = 'Forgot Password';
require_once '../includes/header.php';
?>
<div class="container my-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-warning text-dark py-3">
                    <h4 class="mb-0 text-center fw-bold">Forgot Password</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($message): ?>
                        <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>
                    <?php if ($resetLink): ?>
                        <div class="alert alert-info">
                            <strong>Development reset link:</strong>
                            <a href="<?= htmlspecialchars($resetLink) ?>">Reset password</a>
                        </div>
                    <?php endif; ?>
                    <form method="POST">
                        <label class="form-label fw-semibold">Registered Email Address</label>
                        <input type="email" name="u_email" class="form-control mb-3" required>
                        <button type="submit" class="btn btn-warning w-100 fw-bold">Request Reset</button>
                    </form>
                    <div class="text-center mt-3"><a href="login.php">Back to login</a></div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
