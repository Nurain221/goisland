<?php
// includes/navbar.php
$role = $_SESSION['role_name'] ?? '';
$userName = $_SESSION['user_name'] ?? 'User';
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4 shadow-sm">
  <div class="container">
    <a class="navbar-brand fw-bold text-info" href="#">⚓ GoIsland</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMenu">
      <ul class="navbar-navbar nav me-auto">
        
        <?php if ($role === 'Tourist'): ?>
            <li class="nav-item"><a class="nav-link text-white" href="../dashboard/tourist.php">Bookings</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../booking/create.php">+ New Booking</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../booking/trip_details.php">Itinerary &amp; Activities</a></li>
            
        <?php elseif ($role === 'Agent'): ?>
            <li class="nav-item"><a class="nav-link text-white" href="../dashboard/agent.php">Bookings</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../booking/create.php">+ New Booking</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../booking/trip_details.php">Itinerary &amp; Activities</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../agent/commission.php">Commissions & Ledger</a></li>

        <?php elseif ($role === 'Boatman'): ?>
            <li class="nav-item"><a class="nav-link text-white" href="../dashboard/boatman.php">Available Trips</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../boatman/my_boat.php">Boat Profile & Specs</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../boatman/manifests.php">Passenger Manifests</a></li>

        <?php elseif ($role === 'Admin'): ?>
            <li class="nav-item"><a class="nav-link text-white" href="../dashboard/admin.php">Overview</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../admin/approve_bookings.php">Approve Bookings</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../admin/manifests.php">Passenger Manifests</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../admin/manage_activities.php">Activities &amp; Pricing</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../admin/approve_boatmen.php">Approve Boatmen</a></li>
            <li class="nav-item"><a class="nav-link text-white" href="../admin/reports.php">System Reports</a></li>
        <?php endif; ?>

      </ul>
      <div class="d-flex align-items-center text-light">
        <span class="me-3">Logged in as: <strong><?= htmlspecialchars($userName) ?></strong> (<?= htmlspecialchars($role) ?>)</span>
        <a href="../profile.php" class="btn btn-outline-light btn-sm me-2">Profile</a>
        <a href="../auth/logout.php" class="btn btn-outline-danger btn-sm">Logout</a>
      </div>
    </div>
  </div>
</nav>