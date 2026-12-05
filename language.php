<?php
require_once 'includes/auth_check.php';
require_once 'includes/i18n.php';
require_once 'classes/Database.php';

$db = (new Database())->connect();
$userId = (int)$_SESSION['user_id'];
$languages = goisland_supported_languages();
$message = '';
$messageType = 'success';

if (empty($_SESSION['language_csrf_token'])) {
    $_SESSION['language_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['language_csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $language = $_POST['preferred_language'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $message = 'Your session expired. Refresh the page and try again.';
        $messageType = 'danger';
    } elseif (!is_string($language) || !array_key_exists($language, $languages)) {
        $message = 'Select a supported language.';
        $messageType = 'danger';
    } else {
        $stmt = $db->prepare('UPDATE users SET u_preferredlang = :language WHERE user_id = :user_id');
        $stmt->execute([
            ':language' => $language,
            ':user_id' => $userId,
        ]);
        if ($stmt->rowCount() === 0) {
            $exists = $db->prepare('SELECT user_id FROM users WHERE user_id = :user_id');
            $exists->execute([':user_id' => $userId]);
            if (!$exists->fetchColumn()) {
                throw new RuntimeException('Your account could not be found while saving the language preference.');
            }
        }
        $_SESSION['preferred_language'] = $language;
        header('Location: language.php?saved=1');
        exit;
    }
}

$currentLanguage = goisland_current_language();
$pageTitle = 'Language Settings';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<main class="container my-4">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <section class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-white fw-bold">Language Preference</div>
                <div class="card-body p-4">
                    <p class="text-muted">Choose the language used across GoIsland.</p>
                    <?php if (isset($_GET['saved']) && $_GET['saved'] === '1'): ?>
                        <div class="alert alert-success" role="status">Your language preference has been saved.</div>
                    <?php endif; ?>
                    <?php if ($message !== ''): ?>
                        <div class="alert alert-<?= htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8') ?>" role="alert">
                            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="preferred_language">System language</label>
                            <select class="form-select" id="preferred_language" name="preferred_language" required>
                                <?php foreach ($languages as $language => $details): ?>
                                    <option value="<?= htmlspecialchars($language, ENT_QUOTES, 'UTF-8') ?>" <?= $currentLanguage === $language ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($details['label'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn-primary" type="submit">Save Language</button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>
</body>
</html>
