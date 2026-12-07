<?php
// includes/navbar.php
$role = $_SESSION['role_name'] ?? '';
$userName = $_SESSION['user_name'] ?? 'User';
$currentPath = parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH);
$currentPage = basename($currentPath);
$dashboardByRole = [
    'Admin' => 'admin.php',
    'Agent' => 'agent.php',
    'Boatman' => 'boatman.php',
    'Tourist' => 'tourist.php',
];
$dashboardPage = $dashboardByRole[$role] ?? '';

require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Notification.php';
if (!isset($db) || !($db instanceof PDO)) {
    $db = (new Database())->connect();
}
$notificationService = new Notification($db);
$unreadNotificationCount = $notificationService->getUnreadCount((int)($_SESSION['user_id'] ?? 0));

$navigation = [
    'Admin' => [
        'Main' => [
            ['label' => 'Dashboard', 'href' => 'dashboard/admin.php', 'page' => 'admin.php'],
            ['label' => 'Review Bookings', 'href' => 'admin/approve_bookings.php', 'page' => 'approve_bookings.php'],
            ['label' => 'Trip Grouping', 'href' => 'admin/trip_groups.php', 'page' => 'trip_groups.php'],
            ['label' => 'Activities & Pricing', 'href' => 'admin/manage_activities.php', 'page' => 'manage_activities.php'],
            ['label' => 'Review Vessels & Boatmen', 'href' => 'admin/manage_boats.php', 'page' => 'manage_boats.php'],
            ['label' => 'Financial Ledger', 'href' => 'admin/ledger.php', 'page' => 'ledger.php'],
            ['label' => 'Reports & Analytics', 'href' => 'admin/report.php', 'page' => 'report.php'],
            ['label' => 'Passenger Manifests', 'href' => 'admin/manifests.php', 'page' => 'manifests.php'],
            ['label' => 'Booking Fares', 'href' => 'admin/manage_booking_fares.php', 'page' => 'manage_booking_fares.php'],
        ],
    ],
    'Agent' => [
        'Main' => [
            ['label' => 'Dashboard & Bookings', 'href' => 'dashboard/agent.php', 'page' => 'agent.php'],
            ['label' => 'New Booking', 'href' => 'booking/create.php', 'page' => 'create.php'],
            ['label' => 'Itinerary & Activities', 'href' => 'booking/trip_details.php', 'page' => 'trip_details.php'],
        ],
    ],
    'Tourist' => [
        'Main' => [
            ['label' => 'My Bookings', 'href' => 'dashboard/tourist.php', 'page' => 'tourist.php'],
            ['label' => 'Book a Trip', 'href' => 'booking/create.php', 'page' => 'create.php'],
            ['label' => 'Itinerary & Activities', 'href' => 'booking/trip_details.php', 'page' => 'trip_details.php'],
        ],
    ],
    'Boatman' => [
        'Main' => [
            ['label' => 'Trip Dashboard', 'href' => 'dashboard/boatman.php', 'page' => 'boatman.php'],
            ['label' => 'Vessel Profile', 'href' => 'boatman/my_boat.php', 'page' => 'my_boat.php'],
        ],
    ],
];

$menuGroups = $navigation[$role] ?? [];
$menuGroups['Account'] = [
    ['label' => 'My Profile', 'href' => 'profile.php', 'page' => 'profile.php'],
    ['label' => 'Language', 'href' => 'language.php', 'page' => 'language.php'],
    ['label' => 'Sign Out', 'href' => 'auth/logout.php', 'page' => 'logout.php'],
];
?>
<aside class="app-sidebar" id="appSidebar" aria-label="Main navigation">
    <a class="app-brand" href="<?= htmlspecialchars($appBasePath) ?>dashboard/<?= htmlspecialchars($dashboardPage) ?>">
        <img class="app-brand-mark" src="<?= htmlspecialchars($appBasePath) ?>assets/img/goisland-icon-192.png" alt="">
        <span class="app-brand-copy"><strong>GoIsland</strong><small><?= htmlspecialchars($role) ?></small></span>
    </a>
    <nav class="app-menu">
        <?php foreach ($menuGroups as $groupLabel => $items): ?>
            <section class="app-menu-group" aria-label="<?= htmlspecialchars($groupLabel) ?>">
                <h2 class="app-menu-heading"><?= htmlspecialchars($groupLabel) ?></h2>
                <?php foreach ($items as $item): ?>
                    <?php $isActive = $currentPage === $item['page']; ?>
                    <a
                        class="app-menu-link<?= $isActive ? ' is-active' : '' ?>"
                        href="<?= htmlspecialchars($appBasePath . $item['href']) ?>"
                        <?= $isActive ? 'aria-current="page"' : '' ?>
                        title="<?= htmlspecialchars($item['label']) ?>"
                    >
                        <span class="app-menu-label"><?= htmlspecialchars($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </nav>
    <div class="app-sidebar-user">
        <span class="app-avatar" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></span>
        <span class="app-user-copy"><strong><?= htmlspecialchars($userName) ?></strong><small><?= htmlspecialchars($role) ?></small></span>
    </div>
</aside>
<button class="app-sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Close navigation"></button>
<header class="app-topbar">
    <button class="app-menu-toggle" id="menuToggle" type="button" aria-label="Toggle navigation" aria-controls="appSidebar" aria-expanded="true">
        <span aria-hidden="true">☰</span>
    </button>
    <label class="app-topbar-search">
        <span aria-hidden="true">⌕</span>
        <span class="visually-hidden">Find a menu item</span>
        <input id="menuSearch" type="search" placeholder="Search menu items..." autocomplete="off">
    </label>
    <a class="app-notification-link" href="<?= htmlspecialchars($appBasePath) ?>notifications.php" aria-label="Notifications<?= $unreadNotificationCount ? ', ' . $unreadNotificationCount . ' unread' : '' ?>">
        <span class="app-notification-label">Notifications</span>
        <?php if ($unreadNotificationCount > 0): ?>
            <span class="app-notification-count"><?= $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount ?></span>
        <?php endif; ?>
    </a>
    <div class="app-topbar-user">
        <span class="app-topbar-greeting">Welcome, <?= htmlspecialchars($userName) ?></span>
        <span class="app-avatar" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr($userName, 0, 1))) ?></span>
    </div>
</header>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const toggle = document.getElementById('menuToggle');
    const backdrop = document.getElementById('sidebarBackdrop');
    const search = document.getElementById('menuSearch');

    function setMobileMenu(open) {
        body.classList.toggle('app-mobile-menu-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (window.matchMedia('(max-width: 760px)').matches) {
        toggle.setAttribute('aria-expanded', 'false');
    }

    toggle.addEventListener('click', function () {
        if (window.matchMedia('(max-width: 760px)').matches) {
            setMobileMenu(!body.classList.contains('app-mobile-menu-open'));
        } else {
            body.classList.toggle('app-sidebar-collapsed');
            toggle.setAttribute('aria-expanded', body.classList.contains('app-sidebar-collapsed') ? 'false' : 'true');
        }
    });

    backdrop.addEventListener('click', function () {
        setMobileMenu(false);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') setMobileMenu(false);
    });

    search.addEventListener('input', function () {
        const query = search.value.trim().toLowerCase();
        document.querySelectorAll('.app-menu-link').forEach(function (link) {
            link.hidden = !link.textContent.toLowerCase().includes(query);
        });
        document.querySelectorAll('.app-menu-group').forEach(function (group) {
            group.hidden = !group.querySelector('.app-menu-link:not([hidden])');
        });
    });
});
</script>