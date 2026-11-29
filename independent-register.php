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
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Independent Learning Registration</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f0f7f6}.box{max-width:620px;margin:7vh auto;background:#fff;padding:34px;border-radius:20px;box-shadow:0 18px 48px #164a3b12}.btn{background:#14845b;color:white}</style></head><body><main class="box"><h1 class="h3">Learn independently</h1><p>Create your own learning account. You do not need to join a school.</p><?php if ($created): ?><div class="alert alert-success">Account created. Claim code for parent linking: <strong><?php echo htmlspecialchars($claimCode, ENT_QUOTES, 'UTF-8'); ?></strong>. Keep this code private. <a href="login.php">Log in</a> with your username and password.</div><?php else: ?><?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?><form method="post"><?php echo csrf_field(); ?><label class="form-label">Learner name</label><input class="form-control mb-3" name="name" maxlength="100" required value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><label class="form-label">Username</label><input class="form-control mb-3" name="username" minlength="3" maxlength="50" autocomplete="username" required value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><label class="form-label">Password</label><input class="form-control mb-3" type="password" name="password" minlength="10" autocomplete="new-password" required><label class="form-label">Learning level</label><select class="form-select mb-3" name="learning_level" required><option value="">Choose a level</option><?php foreach (['Pre-Primary','Standard 1','Standard 2'] as $option): ?><option value="<?php echo $option; ?>" <?php echo (($_POST['learning_level'] ?? '') === $option) ? 'selected' : ''; ?>><?php echo $option; ?></option><?php endforeach; ?></select><label class="form-label">Language</label><select class="form-select mb-3" name="preferred_language"><option value="en">English</option><option value="sw">Kiswahili</option></select><hr><p class="small text-secondary">A parent or guardian must complete this section to consent to the learner account and progress tracking.</p><label class="form-label">Parent/guardian name</label><input class="form-control mb-3" name="guardian_name" maxlength="120" required><label class="form-label">Parent/guardian phone</label><input class="form-control mb-3" name="guardian_phone" type="tel" maxlength="30" required><div class="form-check mb-4"><input class="form-check-input" type="checkbox" name="guardian_consent" id="guardian_consent" required><label class="form-check-label" for="guardian_consent">I am the learner’s parent or guardian and I consent to this account and its learning progress being stored.</label></div><button class="btn w-100">Create learning account</button></form><?php endif; ?><p class="text-center mt-4"><a href="school-register.php">Register a school</a> · <a href="login.php">Login</a></p></main></body></html>
