<?php
require_once __DIR__ . '/php/includes/session.php';
require_once __DIR__ . '/php/includes/security.php';
require_once __DIR__ . '/php/includes/csrf.php';
require_once __DIR__ . '/php/db_connection.php';
require_once __DIR__ . '/php/claim_code_generator.php';
require_once __DIR__ . '/php/learner_credentials.php';
sec_send_headers();
sec_require_rate_limit();
$error = '';
$created = false;
$claimCode = '';
$draftKey = 'independent_registration_draft';
$currentStep = 1;
$formValues = $_SESSION[$draftKey] ?? [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['wizard_action'] ?? '';
    if ($action === 'learner_next') {
        $stepOne = [
            'name' => trim((string)($_POST['name'] ?? '')),
            'learning_level' => trim((string)($_POST['learning_level'] ?? '')),
            'preferred_language' => ($_POST['preferred_language'] ?? 'en') === 'sw' ? 'sw' : 'en',
        ];
        if ($stepOne['name'] === '' || strlen($stepOne['name']) > 100) {
            $error = 'Enter the learner name (up to 100 characters).';
        } elseif (!in_array($stepOne['learning_level'], ['Pre-Primary', 'Standard 1', 'Standard 2'], true)) {
            $error = 'Select the learner\'s learning level.';
        } else {
            $stepOne['username'] = learner_next_username($database);
            $_SESSION[$draftKey] = array_merge($_SESSION[$draftKey] ?? [], $stepOne);
            header('Location: independent-register.php?step=2');
            exit;
        }
        $currentStep = 1;
        $formValues = array_merge($formValues, $_POST);
    } elseif ($action === 'learner_back') {
        $_SESSION[$draftKey]['guardian_name'] = trim((string)($_POST['guardian_name'] ?? ''));
        $_SESSION[$draftKey]['guardian_phone'] = trim((string)($_POST['guardian_phone'] ?? ''));
        $_SESSION[$draftKey]['guardian_consent'] = isset($_POST['guardian_consent']) ? '1' : '';
        header('Location: independent-register.php?step=1');
        exit;
    } elseif ($action === 'learner_submit') {
        $currentStep = 2;
        $formValues = array_merge($formValues, $_POST);
        $learner = $_SESSION[$draftKey] ?? null;
        $username = trim((string)($learner['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $guardianName = trim((string)($_POST['guardian_name'] ?? ''));
        $guardianPhone = trim((string)($_POST['guardian_phone'] ?? ''));

        if (!$learner || empty($learner['name']) || empty($learner['learning_level'])) {
            unset($_SESSION[$draftKey]);
            $currentStep = 1;
            $error = 'Your saved learner details expired. Please enter them again.';
        } elseif (!preg_match('/^[a-z0-9._\/-]{3,50}$/i', $username)) {
            $error = 'The generated learner username is invalid. Please go back and continue again.';
        } elseif (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $error = 'Choose a password with at least 10 characters, including a letter and a number.';
        } elseif (!isset($_POST['guardian_consent']) || $guardianName === '' || strlen($guardianName) > 120 || !preg_match('/^[+0-9][0-9 ()-]{7,24}$/', $guardianPhone)) {
            $error = 'A parent or guardian must provide their name, phone, and consent before creating a learner account.';
        } elseif ($database->fetchOne('SELECT user_id FROM users WHERE LOWER(username) = LOWER(?)', [$username])) {
            $error = 'That username is already taken.';
        } else {
            $parts = preg_split('/\s+/', $learner['name'], 2);
            try {
                $pdo = $database->getPdo(); $pdo->beginTransaction();
                $codeGenerator = new ClaimCodeGenerator();
                $claimCode = $codeGenerator->generateCode();
                $id = $database->insert("INSERT INTO users (username, password, role, first_name, last_name, is_active, learning_level, preferred_language, require_password_login, account_origin, claim_code, claim_code_created_at) VALUES (?, ?, 'learner', ?, ?, 1, ?, ?, 1, 'independent', ?, NOW())", [$username, password_hash($password, PASSWORD_DEFAULT), $parts[0], $parts[1] ?? '', $learner['learning_level'], $learner['preferred_language'], $claimCode]);
                $database->execute('INSERT INTO parental_consents (learner_id, guardian_name, guardian_phone) VALUES (?, ?, ?)', [$id, $guardianName, $guardianPhone]);
                $pdo->commit();
                $createdUsername = $username;
                unset($_SESSION[$draftKey]);
                $created = true;
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Independent learner registration failed: '.$e->getMessage());
                $claimCode=''; $error = 'Registration failed. Apply the multi-school migration and try again.';
            }
        }
    }
} elseif (($_GET['step'] ?? '') === '2' && !empty($_SESSION[$draftKey])) {
    $currentStep = 2;
}
$formValues = array_merge($_SESSION[$draftKey] ?? [], $formValues, $_POST);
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
    <link rel="stylesheet" href="css/style.css?v=20261129-5">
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
                        <p>Your learner username is:</p>
                        <p class="auth-claim-code"><strong><?php echo htmlspecialchars($createdUsername ?? '', ENT_QUOTES, 'UTF-8'); ?></strong></p>
                        <p>Use this claim code to link a parent or guardian to the account:</p>
                        <p class="auth-claim-code"><strong><?php echo htmlspecialchars($claimCode, ENT_QUOTES, 'UTF-8'); ?></strong></p>
                        <p class="mb-0">Keep the code private. <a href="learner/login.php">Log in</a> with this username and the password you created.</p>
                    </div>
                <?php else: ?>
                    <?php if ($error): ?>
                        <div class="alert-child alert-child-error" role="alert"><i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="registration-steps" aria-label="Registration progress">
                        <span class="<?php echo $currentStep === 1 ? 'is-current' : 'is-complete'; ?>"><b>1</b><span>Learner details</span></span>
                        <i class="registration-steps-line" aria-hidden="true"></i>
                        <span class="<?php echo $currentStep === 2 ? 'is-current' : ''; ?>"><b>2</b><span>Account & guardian</span></span>
                    </div>
                    <form method="post" class="auth-form">
                        <?php echo csrf_field(); ?>
                        <?php if ($currentStep === 1): ?>
                        <h2 class="auth-registration-section-title">Learner details</h2>
                        <div class="auth-form-grid">
                            <div class="form-group-child auth-form-grid-full"><label class="form-label-child" for="name">Learner name</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-child"></i></span><input id="name" class="form-control-child auth-input" name="name" maxlength="100" required value="<?php echo htmlspecialchars($formValues['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Learner's full name"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="learning_level">Learning level</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-book-open"></i></span><select id="learning_level" class="form-control-child auth-input" name="learning_level" required><option value="">Choose a level</option><?php foreach (['Pre-Primary','Standard 1','Standard 2'] as $option): ?><option value="<?php echo $option; ?>" <?php echo (($formValues['learning_level'] ?? '') === $option) ? 'selected' : ''; ?>><?php echo $option; ?></option><?php endforeach; ?></select></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="preferred_language">Language</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-language"></i></span><select id="preferred_language" class="form-control-child auth-input" name="preferred_language"><option value="en" <?php echo (($formValues['preferred_language'] ?? 'en') === 'en') ? 'selected' : ''; ?>>English</option><option value="sw" <?php echo (($formValues['preferred_language'] ?? '') === 'sw') ? 'selected' : ''; ?>>Kiswahili</option></select></div></div>
                        </div>
                        <button type="submit" name="wizard_action" value="learner_next" class="btn-child btn-child-primary auth-submit-btn"><span class="auth-btn-text">Next <i class="fas fa-arrow-right ms-2"></i></span></button>
                        <?php else: ?>
                        <h2 class="auth-registration-section-title">Create learner account</h2>
                        <div class="auth-form-grid">
                        <div class="form-group-child"><label class="form-label-child" for="username">Learner username</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-at"></i></span><input id="username" class="form-control-child auth-input" value="<?php echo htmlspecialchars($formValues['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" readonly aria-readonly="true"></div><small class="form-text">The system creates this username. Keep it for login.</small></div>
                            <div class="form-group-child"><label class="form-label-child" for="password">Password</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-lock"></i></span><input id="password" class="form-control-child auth-input" type="password" name="password" minlength="10" autocomplete="new-password" required placeholder="Create a secure password"></div></div>
                        </div>
                        <section class="auth-guardian-section" aria-labelledby="guardian-heading">
                            <h2 id="guardian-heading" class="auth-registration-section-title">Parent or guardian</h2>
                            <p class="auth-form-subtitle">A parent or guardian must complete this section and consent to the learner account and progress tracking.</p>
                            <div class="auth-form-grid">
                                <div class="form-group-child"><label class="form-label-child" for="guardian_name">Parent/guardian name</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-user-shield"></i></span><input id="guardian_name" class="form-control-child auth-input" name="guardian_name" maxlength="120" required value="<?php echo htmlspecialchars($formValues['guardian_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Full name"></div></div>
                                <div class="form-group-child"><label class="form-label-child" for="guardian_phone">Parent/guardian phone</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-phone"></i></span><input id="guardian_phone" class="form-control-child auth-input" name="guardian_phone" type="tel" maxlength="30" required value="<?php echo htmlspecialchars($formValues['guardian_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Phone number"></div></div>
                            </div>
                            <div class="form-check auth-consent-check"><input class="form-check-input" type="checkbox" name="guardian_consent" id="guardian_consent" required <?php echo isset($formValues['guardian_consent']) ? 'checked' : ''; ?>><label class="form-check-label" for="guardian_consent">I am the learner's parent or guardian and I consent to this account and its learning progress being stored.</label></div>
                        </section>
                        <div class="auth-registration-actions"><button type="submit" name="wizard_action" value="learner_back" class="auth-step-back"><i class="fas fa-arrow-left me-2"></i>Back</button><button type="submit" name="wizard_action" value="learner_submit" class="btn-child btn-child-primary auth-submit-btn"><span class="auth-btn-text"><i class="fas fa-user-plus me-2"></i>Create learning account</span></button></div>
                        <?php endif; ?>
                    </form>
                    <footer class="auth-form-footer"><p>Already registered? <a href="login.php">Log in</a></p><a href="school-register.php" class="auth-link-muted"><i class="fas fa-school"></i> Register a school</a></footer>
                <?php endif; ?>
            </div>
<?php include 'php/includes/auth-split-end.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/auth-ui.js"></script>
</body>
</html>
