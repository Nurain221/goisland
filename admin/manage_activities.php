<?php
require_once '../includes/auth_check.php';
check_role(['Admin']);
require_once '../classes/Database.php';
require_once '../classes/WaterSportActivity.php';

$database = new Database();
$db = $database->connect();
$activityObj = new WaterSportActivity($db);
$message = '';
$error = '';
$editing = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_schedule') {
        $activityId = filter_input(INPUT_POST, 'activity_id', FILTER_VALIDATE_INT);
        if (!$activityId || !$activityObj->getById($activityId)) {
            $error = 'Activity not found.';
        } else {
            $availability = [];
            for ($offset = 0; $offset < 7; $offset++) {
                $date = date('Y-m-d', strtotime('+' . $offset . ' days'));
                $availability[$date] = false;
            }
            foreach ($_POST['availability'] ?? [] as $date => $value) {
                if (isset($availability[$date]) && $value === '1') {
                    $availability[$date] = true;
                }
            }
            $activityObj->saveAvailabilitySchedule($activityId, $availability);
            header('Location: manage_activities.php?schedule=' . $activityId . '&message=schedule_saved');
            exit;
        }
    } elseif ($action === 'delete') {
        $activityId = filter_input(INPUT_POST, 'activity_id', FILTER_VALIDATE_INT);
        try {
            $activityObj->delete($activityId);
            header('Location: manage_activities.php?message=deleted');
            exit;
        } catch (PDOException $e) {
            $error = 'This activity cannot be deleted because it is already used by a booking.';
        }
    } else {
        $activityId = filter_input(INPUT_POST, 'activity_id', FILTER_VALIDATE_INT);
        $name = trim($_POST['A_name'] ?? '');
        $price = filter_var($_POST['A_price'] ?? '', FILTER_VALIDATE_FLOAT);
        $dailyLimit = filter_input(INPUT_POST, 'A_dailyLimit', FILTER_VALIDATE_INT);
        $isAvailable = isset($_POST['A_isAvailableToday']) ? 1 : 0;

        if ($name === '') {
            $error = 'Activity name is required.';
        } elseif ($price === false || $price < 0) {
            $error = 'Fixed price must be zero or greater.';
        } elseif ($dailyLimit === false || $dailyLimit < 0) {
            $error = 'Daily limit must be zero or greater.';
        } else {
            try {
                if ($action === 'update' && $activityId) {
                    $activityObj->update($activityId, $name, $price, $dailyLimit, $isAvailable);
                    header('Location: manage_activities.php?message=updated');
                    exit;
                }
                if ($action === 'create') {
                    $activityObj->create($name, $price, $dailyLimit, $isAvailable);
                    header('Location: manage_activities.php?message=created');
                    exit;
                }
                $error = 'Invalid action.';
            } catch (PDOException $e) {
                $error = 'Activity could not be saved. Check that the name is unique.';
            }
        }
    }
}

if (isset($_GET['edit'])) {
    $editing = $activityObj->getById((int)$_GET['edit']);
}

$activities = $activityObj->getAll();
$scheduledActivityId = filter_input(INPUT_GET, 'schedule', FILTER_VALIDATE_INT);
$scheduledActivity = $scheduledActivityId ? $activityObj->getById($scheduledActivityId) : null;
$availabilitySchedule = $scheduledActivity
    ? $activityObj->getAvailabilitySchedule($scheduledActivityId, date('Y-m-d'), 7)
    : [];
$messages = [
    'created' => 'Activity created successfully.',
    'updated' => 'Activity updated successfully.',
    'deleted' => 'Activity deleted successfully.',
    'schedule_saved' => 'Seven-day availability saved successfully.'
];
if (isset($_GET['message'], $messages[$_GET['message']])) {
    $message = $messages[$_GET['message']];
}

$pageTitle = 'Water Sports Activities';
require_once '../includes/header.php';
require_once '../includes/navbar.php';
?>
<div class="container my-4">
    <h2 class="fw-bold mb-4">Water Sports Activities &amp; Fixed Pricing</h2>

    <?php if ($message): ?><div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($message) ?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($error) ?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-white fw-bold"><?= $editing ? 'Edit Activity' : 'Add Activity' ?></div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                        <?php if ($editing): ?><input type="hidden" name="activity_id" value="<?= (int)$editing['ActivityID'] ?>"><?php endif; ?>
                        <div class="mb-3"><label class="form-label">Activity Name</label><input class="form-control" name="A_name" maxlength="100" required value="<?= htmlspecialchars($editing['A_name'] ?? '') ?>"></div>
                        <div class="mb-3"><label class="form-label">Fixed Price (RM)</label><input type="number" class="form-control" name="A_price" min="0" step="0.01" required value="<?= htmlspecialchars($editing['A_price'] ?? '') ?>"></div>
                        <div class="mb-3"><label class="form-label">Daily Limit</label><input type="number" class="form-control" name="A_dailyLimit" min="0" required value="<?= htmlspecialchars($editing['A_dailyLimit'] ?? '0') ?>"></div>
                        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="A_isAvailableToday" id="available" <?= !$editing || $editing['A_isAvailableToday'] ? 'checked' : '' ?>><label class="form-check-label" for="available">Available today</label></div>
                        <button class="btn btn-primary w-100" type="submit"><?= $editing ? 'Save Changes' : 'Add Activity' ?></button>
                        <?php if ($editing): ?><a class="btn btn-outline-secondary w-100 mt-2" href="manage_activities.php">Cancel Edit</a><?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Name</th><th>Fixed Price</th><th>Daily Limit</th><th>Availability</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php if (!$activities): ?><tr><td colspan="5" class="text-center py-4 text-muted">No activities found.</td></tr><?php endif; ?>
                <?php foreach ($activities as $activity): ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($activity['A_name']) ?></td>
                        <td>
                            RM <?= number_format((float)$activity['A_price'], 2) ?>
                            <?php if (stripos((string)$activity['A_name'], 'hiking') !== false && (float)$activity['A_price'] <= 0): ?>
                                <span class="text-success">(Free)</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)$activity['A_dailyLimit'] ?></td>
                        <td><span class="badge <?= $activity['A_isAvailableToday'] ? 'bg-success' : 'bg-secondary' ?>"><?= $activity['A_isAvailableToday'] ? 'Available' : 'Unavailable' ?></span></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="manage_activities.php?schedule=<?= (int)$activity['ActivityID'] ?>">Schedule</a><a class="btn btn-sm btn-outline-primary" href="manage_activities.php?edit=<?= (int)$activity['ActivityID'] ?>">Edit</a><form method="POST" class="d-inline" onsubmit="return confirm('Delete this activity?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="activity_id" value="<?= (int)$activity['ActivityID'] ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div></div></div>
        </div>
    </div>

    <?php if ($scheduledActivity): ?>
        <div class="card border-0 shadow-sm mt-4" id="availabilitySchedule">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                <span class="fw-bold">7-Day Availability: <?= htmlspecialchars($scheduledActivity['A_name']) ?></span>
                <a href="manage_activities.php" class="btn btn-sm btn-outline-light" aria-label="Close availability schedule">Close</a>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="save_schedule">
                    <input type="hidden" name="activity_id" value="<?= (int)$scheduledActivity['ActivityID'] ?>">
                    <div class="row row-cols-2 row-cols-md-4 row-cols-xl-7 g-3">
                        <?php foreach ($availabilitySchedule as $day): ?>
                            <div class="col">
                                <label class="border rounded p-3 h-100 w-100 text-center availability-day <?= $day['available'] ? 'border-success bg-success-subtle' : 'border-secondary bg-light' ?>">
                                    <strong class="d-block"><?= date('D', strtotime($day['date'])) ?></strong>
                                    <span class="d-block mb-2"><?= date('d M', strtotime($day['date'])) ?></span>
                                    <input class="form-check-input" type="checkbox" name="availability[<?= $day['date'] ?>]" value="1" <?= $day['available'] ? 'checked' : '' ?>>
                                    <span class="d-block small mt-1 availability-label"><?= $day['available'] ? 'Available' : 'Unavailable' ?></span>
                                    <?php if (!$day['overridden']): ?><small class="text-muted">Default</small><?php endif; ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="btn btn-primary mt-4">Save 7-Day Availability</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
<script>
document.querySelectorAll('.availability-day input[type="checkbox"]').forEach(function (checkbox) {
    checkbox.addEventListener('change', function () {
        const label = checkbox.closest('.availability-day');
        label.querySelector('.availability-label').textContent = checkbox.checked ? 'Available' : 'Unavailable';
        label.classList.toggle('border-success', checkbox.checked);
        label.classList.toggle('bg-success-subtle', checkbox.checked);
        label.classList.toggle('border-secondary', !checkbox.checked);
        label.classList.toggle('bg-light', !checkbox.checked);
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
