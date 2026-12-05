<?php
require_once 'includes/auth_check.php';
require_once 'classes/Database.php';
require_once 'classes/Notification.php';

$db = (new Database())->connect();
$notificationService = new Notification($db);
$userId = (int)$_SESSION['user_id'];

if (empty($_SESSION['notifications_csrf_token'])) {
    $_SESSION['notifications_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['notifications_csrf_token'];
$notice = $_SESSION['notifications_flash'] ?? null;
unset($_SESSION['notifications_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $_SESSION['notifications_flash'] = ['danger', 'Your session expired. Refresh the page and try again.'];
    } elseif ($action === 'mark_all_read') {
        $notificationService->markAllRead($userId);
        $_SESSION['notifications_flash'] = ['success', 'All notifications marked as read.'];
    } elseif ($action === 'mark_read') {
        $notificationIdRaw = $_POST['notification_id'] ?? null;
        $notificationId = is_scalar($notificationIdRaw)
            ? filter_var($notificationIdRaw, FILTER_VALIDATE_INT)
            : false;
        if (!$notificationId || $notificationId < 1) {
            $_SESSION['notifications_flash'] = ['danger', 'Select a valid notification.'];
        } elseif (!$notificationService->markRead((int)$notificationId, $userId)) {
            $_SESSION['notifications_flash'] = ['info', 'That notification is already read or no longer available.'];
        } else {
            $_SESSION['notifications_flash'] = ['success', 'Notification marked as read.'];
        }
    } else {
        $_SESSION['notifications_flash'] = ['danger', 'Invalid notification action.'];
    }
    header('Location: notifications.php');
    exit;
}

$perPage = 50;
$pageRaw = $_GET['page'] ?? 1;
$pageNumber = is_scalar($pageRaw) ? filter_var($pageRaw, FILTER_VALIDATE_INT) : false;
$pageNumber = $pageNumber && $pageNumber > 0 ? (int)$pageNumber : 1;
$totalNotifications = $notificationService->getCountForUser($userId);
$totalPages = max(1, (int)ceil($totalNotifications / $perPage));
$pageNumber = min($pageNumber, $totalPages);
$notifications = $notificationService->getForUser($userId, $perPage, ($pageNumber - 1) * $perPage);
$unreadCount = $notificationService->getUnreadCount($userId);
$pageTitle = 'Notifications';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<main class="container my-4 app-notifications-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">Notifications</h1>
            <p class="text-muted mb-0"><?= $unreadCount ?> unread · <?= $totalNotifications ?> total</p>
        </div>
        <?php if ($unreadCount > 0): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn btn-outline-primary">Mark all as read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (is_array($notice)): ?>
        <div class="alert alert-<?= htmlspecialchars($notice[0]) ?>" role="status">
            <?= htmlspecialchars($notice[1]) ?>
        </div>
    <?php endif; ?>

    <?php if (!$notifications): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body py-5 text-center text-muted">You have no notifications yet.</div>
        </div>
    <?php else: ?>
        <div class="app-notification-list">
            <?php foreach ($notifications as $notification): ?>
                <article class="card border-0 shadow-sm app-notification-card<?= (int)$notification['is_read'] === 0 ? ' is-unread' : '' ?>">
                    <div class="card-body d-flex flex-wrap justify-content-between align-items-start gap-3">
                        <div class="flex-grow-1">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h2 class="h6 fw-bold mb-0"><?= htmlspecialchars($notification['title']) ?></h2>
                                <?php if (($notification['category'] ?? 'general') === 'important'): ?>
                                    <span class="badge text-bg-danger">Important</span>
                                <?php endif; ?>
                                <?php if ((int)$notification['is_read'] === 0): ?>
                                    <span class="badge text-bg-primary">New</span>
                                <?php endif; ?>
                            </div>
                            <p class="mb-1"><?= htmlspecialchars($notification['message']) ?></p>
                            <time class="small text-muted" datetime="<?= htmlspecialchars(date(DATE_ATOM, strtotime($notification['created_at']))) ?>">
                                <?= htmlspecialchars(date('d M Y, g:i A', strtotime($notification['created_at']))) ?>
                            </time>
                        </div>
                        <div class="d-flex gap-2">
                            <?php if ($notification['target_url'] !== ''): ?>
                                <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars($notification['target_url']) ?>">View</a>
                            <?php endif; ?>
                            <?php if ((int)$notification['is_read'] === 0): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="notification_id" value="<?= (int)$notification['notification_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Mark read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($totalPages > 1): ?>
            <nav class="mt-4" aria-label="Notification pages">
                <ul class="pagination justify-content-center">
                    <li class="page-item<?= $pageNumber <= 1 ? ' disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= max(1, $pageNumber - 1) ?>" aria-label="Previous page">Previous</a>
                    </li>
                    <li class="page-item disabled">
                        <span class="page-link">Page <?= $pageNumber ?> of <?= $totalPages ?></span>
                    </li>
                    <li class="page-item<?= $pageNumber >= $totalPages ? ' disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= min($totalPages, $pageNumber + 1) ?>" aria-label="Next page">Next</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
