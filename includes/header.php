<?php
// includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/i18n.php';
if (isset($_SESSION['user_id']) && !isset($_SESSION['preferred_language'])) {
    require_once __DIR__ . '/../classes/Database.php';
    if (!isset($db) || !($db instanceof PDO)) {
        $db = (new Database())->connect();
    }
    $languageStmt = $db->prepare('SELECT u_preferredlang FROM users WHERE user_id = :user_id');
    $languageStmt->execute([':user_id' => (int)$_SESSION['user_id']]);
    $_SESSION['preferred_language'] = goisland_normalize_language($languageStmt->fetchColumn());
}
$currentLanguage = goisland_current_language();
ob_start('goisland_translate_output');
$scriptDirectory = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$isNestedPage = in_array($scriptDirectory, ['dashboard', 'admin', 'booking', 'boatman', 'reports', 'auth'], true);
$appBasePath = $isNestedPage
    ? '../'
    : '';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
$appRootPath = $isNestedPage ? dirname(dirname($scriptName)) : dirname($scriptName);
$appRootPath = rtrim($appRootPath, '/');
if ($appRootPath === '.') {
    $appRootPath = '';
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(goisland_supported_languages()[$currentLanguage]['html'], ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? htmlspecialchars(goisland_translate_value($pageTitle), ENT_QUOTES, 'UTF-8') . ' - GoIsland' : 'GoIsland Tourism System' ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($appBasePath) ?>assets/css/app.css" rel="stylesheet">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= htmlspecialchars($appRootPath . '/assets/img/goisland-icon-192.png', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars($appRootPath . '/assets/img/goisland-icon-192.png', ENT_QUOTES, 'UTF-8') ?>">
    
    <!-- PWA Manifest & Theme Color -->
    <link rel="manifest" href="<?= htmlspecialchars($appRootPath . '/manifest.json', ENT_QUOTES, 'UTF-8') ?>">
    <meta name="theme-color" content="#0d6efd">
    
    <!-- Register Service Worker -->
    <script>
      if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
          navigator.serviceWorker.register(<?= json_encode($appRootPath . '/sw.js') ?>)
            .then(reg => console.log('Service Worker registered!', reg))
            .catch(err => console.error('Service Worker registration failed:', err));
        });
      }
    </script>
</head>
<body class="bg-light<?= isset($_SESSION['user_id']) ? ' app-authenticated' : '' ?>">