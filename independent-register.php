<?php
require_once __DIR__ . '/php/includes/session.php';
require_once __DIR__ . '/php/includes/security.php';
require_once __DIR__ . '/php/includes/csrf.php';
require_once __DIR__ . '/php/db_connection.php';
require_once __DIR__ . '/php/claim_code_generator.php';
sec_send_headers();
sec_require_rate_limit();
$error = '';
$created = false;
$claimCode = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $name = trim((string)($_POST['name'] ?? ''));
    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $level = trim((string)($_POST['learning_level'] ?? ''));
    $language = ($_POST['preferred_language'] ?? 'en') === 'sw' ? 'sw' : 'en';
    $guardianName = trim((string)($_POST['guardian_name'] ?? ''));
    $guardianPhone = trim((string)($_POST['guardian_phone'] ?? ''));
    if ($name === '' || strlen($name) > 100 || !preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        $error = 'Enter your name and a username with 3–50 letters, numbers, dots, underscores, or hyphens.';
    } elseif (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $error = 'Choose a password with at least 10 characters, including a letter and a number.';
    } elseif (!in_array($level, ['Pre-Primary', 'Standard 1', 'Standard 2'], true)) {
        $error = 'Select your learning level.';
    } elseif (!isset($_POST['guardian_consent']) || $guardianName === '' || !preg_match('/^[+0-9][0-9 ()-]{7,24}$/', $guardianPhone)) {
        $error = 'A parent or guardian must provide their name, phone, and consent before creating a learner account.';
    } elseif ($database->fetchOne('SELECT user_id FROM users WHERE LOWER(username) = ?', [$username])) {
        $error = 'That username is already taken.';
    } else {
        $parts = preg_split('/\s+/', $name, 2);
        try {
            $pdo = $database->getPdo(); $pdo->beginTransaction();
            $codeGenerator = new ClaimCodeGenerator();
            $claimCode = $codeGenerator->generateCode();
            $id = $database->insert("INSERT INTO users (username, password, role, first_name, last_name, is_active, learning_level, preferred_language, require_password_login, account_origin, claim_code, claim_code_created_at) VALUES (?, ?, 'learner', ?, ?, 1, ?, ?, 1, 'independent', ?, NOW())", [$username, password_hash($password, PASSWORD_DEFAULT), $parts[0], $parts[1] ?? '', $level, $language, $claimCode]);
            $database->execute('INSERT INTO parental_consents (learner_id, guardian_name, guardian_phone) VALUES (?, ?, ?)', [$id, $guardianName, $guardianPhone]);
            $pdo->commit(); $created = true;
        } catch (Throwable $e) { if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack(); error_log('Independent learner registration failed: '.$e->getMessage()); $claimCode=''; $error = 'Registration failed. Apply the multi-school migration and try again.'; }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Independent Learning Registration - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="auth-page auth-split-page auth-registration-page">
<?php
$auth_base = '';
$auth_tagline = 'A joyful place for every child to learn at their own pace';
include 'php/includes/auth-split-start.php';
?>
            <div class="auth-registration-content">
                <header class="auth-form-header">
                    <h1 class="auth-form-title">Learn independently</h1>
                    <p class="auth-form-subtitle">Create a learner account without joining a school.</p>
                </header>
                <?php if ($created): ?>
                    <div class="alert alert-success" role="status">
                        <h2 class="h5">Account created</h2>
                        <p>Use this claim code to link a parent or guardian to the account:</p>
                        <p class="auth-claim-code"><strong><?php echo htmlspecialchars($claimCode, ENT_QUOTES, 'UTF-8'); ?></strong></p>
                        <p class="mb-0">Keep the code private. <a href="login.php">Log in</a> with your username and password.</p>
                    </div>
                <?php else: ?>
                    <?php if ($error): ?>
                        <div class="alert-child alert-child-error" role="alert"><i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <form method="post" class="auth-form">
                        <?php echo csrf_field(); ?>
                        <div class="auth-form-grid">
                            <div class="form-group-child auth-form-grid-full"><label class="form-label-child" for="name">Learner name</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-child"></i></span><input id="name" class="form-control-child auth-input" name="name" maxlength="100" required value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Learner's full name"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="username">Username</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-at"></i></span><input id="username" class="form-control-child auth-input" name="username" minlength="3" maxlength="50" autocomplete="username" required value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Choose a username"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="password">Password</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-lock"></i></span><input id="password" class="form-control-child auth-input" type="password" name="password" minlength="10" autocomplete="new-password" required placeholder="Create a secure password"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="learning_level">Learning level</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-book-open"></i></span><select id="learning_level" class="form-control-child auth-input" name="learning_level" required><option value="">Choose a level</option><?php foreach (['Pre-Primary','Standard 1','Standard 2'] as $option): ?><option value="<?php echo $option; ?>" <?php echo (($_POST['learning_level'] ?? '') === $option) ? 'selected' : ''; ?>><?php echo $option; ?></option><?php endforeach; ?></select></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="preferred_language">Language</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-language"></i></span><select id="preferred_language" class="form-control-child auth-input" name="preferred_language"><option value="en" <?php echo (($_POST['preferred_language'] ?? 'en') === 'en') ? 'selected' : ''; ?>>English</option><option value="sw" <?php echo (($_POST['preferred_language'] ?? '') === 'sw') ? 'selected' : ''; ?>>Kiswahili</option></select></div></div>
                        </div>

                        <section class="auth-guardian-section" aria-labelledby="guardian-heading">
                            <h2 id="guardian-heading" class="auth-registration-section-title">Parent or guardian</h2>
                            <p class="auth-form-subtitle">A parent or guardian must complete this section and consent to the learner account and progress tracking.</p>
                            <div class="auth-form-grid">
                                <div class="form-group-child"><label class="form-label-child" for="guardian_name">Parent/guardian name</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-user-shield"></i></span><input id="guardian_name" class="form-control-child auth-input" name="guardian_name" maxlength="120" required value="<?php echo htmlspecialchars($_POST['guardian_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Full name"></div></div>
                                <div class="form-group-child"><label class="form-label-child" for="guardian_phone">Parent/guardian phone</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-phone"></i></span><input id="guardian_phone" class="form-control-child auth-input" name="guardian_phone" type="tel" maxlength="30" required value="<?php echo htmlspecialchars($_POST['guardian_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Phone number"></div></div>
                            </div>
                            <div class="form-check auth-consent-check"><input class="form-check-input" type="checkbox" name="guardian_consent" id="guardian_consent" required <?php echo isset($_POST['guardian_consent']) ? 'checked' : ''; ?>><label class="form-check-label" for="guardian_consent">I am the learner's parent or guardian and I consent to this account and its learning progress being stored.</label></div>
                        </section>
                        <button type="submit" class="btn-child btn-child-primary auth-submit-btn"><span class="auth-btn-text"><i class="fas fa-user-plus me-2"></i>Create learning account</span></button>
                    </form>
                    <footer class="auth-form-footer"><p>Already registered? <a href="login.php">Log in</a></p><a href="school-register.php" class="auth-link-muted"><i class="fas fa-school"></i> Register a school</a></footer>
                <?php endif; ?>
            </div>
<?php include 'php/includes/auth-split-end.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/auth-ui.js"></script>
</body>
</html>
