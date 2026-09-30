<?php
require_once '../includes/auth_check.php';
check_role(['Agent']);

$pageTitle = "Agent Portal";
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>

<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Agent Dashboard</h2>
        <a href="../booking/create.php" class="btn btn-success">+ New Client Booking</a>
    </div>

    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card bg-info text-white p-3">
                <h5>Total Bookings Processed</h5>
                <h3>0</h3>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card bg-warning text-dark p-3">
                <h5>Pending Confirmations</h5>
                <h3>0</h3>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card bg-success text-white p-3">
                <h5>Outstanding Outstanding Balance</h5>
                <h3>RM 0.00</h3>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>