<?php
session_start();
require_once '../classes/Database.php';
require_once '../classes/User.php';

$token = $_GET['token'] ?? '';
$message = '';
$messageType = 'success';
$resetSucceeded = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    $password = $_POST['u_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {
        $message = 'Password must be at least 8 characters.';
        $messageType = 'danger';
    } elseif ($password !== $confirm) {
        $message = 'Password confirmation does not match.';
        $messageType = 'danger';
    } else {
        $database = new Database();
        $db = $database->connect();
        $userObj = new User($db);
        $result = $userObj->resetPassword($token, $password);
        $message = $result['message'];
        $messageType = $result['success'] ? 'success' : 'danger';
        $resetSucceeded = $result['success'];
    }
}

$pageTitle = 'Reset Password';
require_once '../includes/header.php';
?>
<div class="container my-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white py-3">
                    <h4 class="mb-0 text-center fw-bold">Reset Password</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($message): ?>
                        <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>
                    <?php if ($token && !$resetSucceeded): ?>
                        <form method="POST">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                            <label class="form-label fw-semibold">New Password</label>
                            <input type="password" name="u_password" class="form-control mb-3" minlength="8" required>
                            <label class="form-label fw-semibold">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control mb-3" minlength="8" required>
                            <button type="submit" class="btn btn-primary w-100 fw-bold">Reset Password</button>
                        </form>
                    <?php endif; ?>
                    <div class="text-center mt-3"><a href="login.php">Back to login</a></div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
