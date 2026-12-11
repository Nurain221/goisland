<?php
// auth/login.php
session_start();
require_once '../classes/Database.php';
require_once '../classes/User.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = filter_input(INPUT_POST, 'u_email', FILTER_VALIDATE_EMAIL);
    $password = $_POST['u_password'] ?? '';

    if ($email && $password) {
        $database = new Database();
        $db = $database->connect();
        $userObj = new User($db);

        $result = $userObj->login($email, $password);

        if ($result['success']) {
            switch ($result['role_name']) {
                case 'Admin':
                    header("Location: ../dashboard/admin.php");
                    break;
                case 'Agent':
                    header("Location: ../dashboard/agent.php");
                    break;
                case 'Boatman':
                    header("Location: ../dashboard/boatman.php");
                    break;
                default:
                    header("Location: ../dashboard/tourist.php");
                    break;
            }
            exit;
        } else {
            $error = $result['message'];
        }
    } else {
        $error = "Please fill in all required fields.";
    }
}

$pageTitle = "Login";
require_once '../includes/header.php';
?>

<div class="container my-5">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-4">
            <div class="card shadow-sm border-0">
                <div class="card-header auth-card-header py-3">
                    <h4 class="mb-0 text-center fw-bold">GoIsland Login</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger text-center py-2"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <form action="login.php" method="POST">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Email Address</label>
                            <input type="email" name="u_email" class="form-control" placeholder="name@example.com" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Password</label>
                            <input type="password" name="u_password" class="form-control" placeholder="Enter your password" required>
                        </div>
                        <button type="submit" class="btn auth-submit w-100 py-2 fw-bold">Login</button>
                    </form>
                    <div class="mt-4 text-center">
                        <!-- <a href="forgot_password.php" class="auth-link text-decoration-none">Forgot password?</a><br> -->
                        Don't have an account? <a href="register.php" class="auth-link text-decoration-none fw-semibold">Register here</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>