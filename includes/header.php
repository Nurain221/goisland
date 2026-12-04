<?php
// includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$scriptDirectory = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$appBasePath = in_array($scriptDirectory, ['dashboard', 'admin', 'booking', 'boatman', 'reports', 'auth'], true)
    ? '../'
    : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - GoIsland' : 'GoIsland Tourism System' ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($appBasePath) ?>assets/css/app.css" rel="stylesheet">
    
    <!-- PWA Manifest & Theme Color -->
    <link rel="manifest" href="/goisland/manifest.json">
    <meta name="theme-color" content="#0d6efd">
    
    <!-- Register Service Worker -->
    <script>
      if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
          navigator.serviceWorker.register('/goisland/sw.js')
            .then(reg => console.log('Service Worker registered!', reg))
            .catch(err => console.error('Service Worker registration failed:', err));
        });
      }
    </script>
</head>
<body class="bg-light<?= isset($_SESSION['user_id']) ? ' app-authenticated' : '' ?>">