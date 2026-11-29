<?php
require_once __DIR__ . '/php/includes/session.php';
require_once __DIR__ . '/php/includes/security.php';
require_once __DIR__ . '/php/includes/csrf.php';
require_once __DIR__ . '/php/db_connection.php';

sec_send_headers();
sec_require_rate_limit();
$error = '';
$submitted = false;
$draftKey = 'school_registration_draft';
$currentStep = 1;
$formValues = $_SESSION[$draftKey] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['wizard_action'] ?? '';
    $stepOneFields = ['school_name', 'registration_number', 'region', 'district', 'phone', 'email', 'address'];

    if ($action === 'school_next') {
        $stepOne = [];
        foreach ($stepOneFields as $field) $stepOne[$field] = trim((string)($_POST[$field] ?? ''));
        $stepOne['email'] = strtolower($stepOne['email']);

        if (strlen($stepOne['school_name']) < 2 || strlen($stepOne['school_name']) > 180) {
            $error = 'Enter a valid school name.';
        } elseif (!filter_var($stepOne['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid contact email address.';
        } elseif (strlen($stepOne['email']) > 150 || strlen($stepOne['registration_number']) > 100 || strlen($stepOne['region']) > 100 || strlen($stepOne['district']) > 100 || strlen($stepOne['phone']) > 40 || strlen($stepOne['address']) > 255) {
            $error = 'Some school details are longer than allowed. Please review them.';
        } else {
            $_SESSION[$draftKey] = array_merge($_SESSION[$draftKey] ?? [], $stepOne);
            header('Location: school-register.php?step=2');
            exit;
        }
        $currentStep = 1;
        $formValues = array_merge($formValues, $_POST);
    } elseif ($action === 'school_back') {
        $_SESSION[$draftKey]['admin_name'] = trim((string)($_POST['admin_name'] ?? ''));
        $_SESSION[$draftKey]['username'] = strtolower(trim((string)($_POST['username'] ?? '')));
        header('Location: school-register.php?step=1');
        exit;
    } elseif ($action === 'school_submit') {
        $currentStep = 2;
        $formValues = array_merge($formValues, $_POST);
        $school = $_SESSION[$draftKey] ?? null;
        $adminName = trim((string)($_POST['admin_name'] ?? ''));
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        if (!$school || empty($school['school_name']) || empty($school['email'])) {
            unset($_SESSION[$draftKey]);
            $currentStep = 1;
            $error = 'Your saved school details expired. Please enter them again.';
        } elseif ($adminName === '' || strlen($adminName) > 120 || strlen($username) < 3 || strlen($username) > 50) {
            $error = 'Enter a valid administrator name and username.';
        } elseif (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $error = 'Choose a password with at least 10 characters, including a letter and a number.';
        } else {
            $exists = $database->fetchOne('SELECT user_id FROM users WHERE LOWER(username) = ? OR LOWER(email) = ?', [$username, $school['email']]);
            if ($exists) {
                $error = 'That username or email is already registered.';
            } else {
                try {
                    $pdo = $database->getPdo();
                    $pdo->beginTransaction();
                    $schoolCode = 'SMC-' . strtoupper(bin2hex(random_bytes(5)));
                    $schoolId = $database->insert(
                        "INSERT INTO schools (school_code, school_name, registration_number, region, district, address, phone, email, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                        [$schoolCode, $school['school_name'], $school['registration_number'] ?: null, $school['region'] ?: null, $school['district'] ?: null, $school['address'] ?: null, $school['phone'] ?: null, $school['email']]
                    );
                    if (!$schoolId) throw new RuntimeException('School application could not be saved.');
                    $nameParts = preg_split('/\s+/', $adminName, 2);
                    $firstName = $nameParts[0] ?? $adminName;
                    $lastName = $nameParts[1] ?? '';
                    $userId = $database->insert(
                        "INSERT INTO users (username, email, password, role, school_id, account_origin, first_name, last_name, phone, is_active) VALUES (?, ?, ?, 'school_admin', ?, 'school', ?, ?, ?, 0)",
                        [$username, $school['email'], password_hash($password, PASSWORD_DEFAULT), $schoolId, $firstName, $lastName, $school['phone'] ?: null]
                    );
                    if (!$userId) throw new RuntimeException('Administrator account could not be saved.');
                    $database->execute(
                        "INSERT INTO school_memberships (school_id, user_id, membership_role, status) VALUES (?, ?, 'school_admin', 'pending')",
                        [$schoolId, $userId]
                    );
                    $pdo->commit();
                    unset($_SESSION[$draftKey]);
                    $submitted = true;
                } catch (Throwable $e) {
                    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                    error_log('School application failed: ' . $e->getMessage());
                    $error = 'We could not submit the application. Check that the multi-school database migration has been applied, then try again.';
                }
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
    <title>Register a School - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css?v=20261129-5">
</head>
<body class="auth-page auth-split-page auth-registration-page">
<?php
$auth_base = '';
$auth_tagline = 'Bring playful mathematics learning to your school';
include 'php/includes/auth-split-start.php';
?>
            <div class="auth-registration-content">
                <header class="auth-form-header">
                    <h1 class="auth-form-title">Register your school</h1>
                    <p class="auth-form-subtitle">Apply for a dedicated Kona Ya Hisabati school space. An administrator will review your application.</p>
                </header>
                <?php if ($submitted): ?>
                    <div class="alert alert-success" role="status">
                        <h2 class="h5">Application submitted</h2>
                        <p>Your school application is awaiting Super Admin approval. You can sign in after it has been approved and your administrator account is activated.</p>
                        <p class="mb-2">Administrator username: <strong><?php echo htmlspecialchars($username ?? '', ENT_QUOTES, 'UTF-8'); ?></strong></p>
                        <a href="login.php">Go to login after approval</a>
                    </div>
                <?php else: ?>
                    <?php if ($error): ?>
                        <div class="alert-child alert-child-error" role="alert"><i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="registration-steps" aria-label="Registration progress">
                        <span class="<?php echo $currentStep === 1 ? 'is-current' : 'is-complete'; ?>"><b>1</b><span>School details</span></span>
                        <i class="registration-steps-line" aria-hidden="true"></i>
                        <span class="<?php echo $currentStep === 2 ? 'is-current' : ''; ?>"><b>2</b><span>Administrator</span></span>
                    </div>
                    <form method="post" class="auth-form">
                        <?php echo csrf_field(); ?>
                        <?php if ($currentStep === 1): ?>
                        <h2 class="auth-registration-section-title">School details</h2>
                        <div class="auth-form-grid">
                            <div class="form-group-child"><label class="form-label-child" for="school_name">School name *</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-school"></i></span><input id="school_name" name="school_name" class="form-control-child auth-input" maxlength="180" required value="<?php echo htmlspecialchars($formValues['school_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Enter school name"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="registration_number">Registration number</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-id-card"></i></span><input id="registration_number" name="registration_number" class="form-control-child auth-input" maxlength="100" value="<?php echo htmlspecialchars($formValues['registration_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Optional"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="region">Region</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-map-marker-alt"></i></span><input id="region" name="region" class="form-control-child auth-input" maxlength="100" value="<?php echo htmlspecialchars($formValues['region'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Region"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="district">District</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-map"></i></span><input id="district" name="district" class="form-control-child auth-input" maxlength="100" value="<?php echo htmlspecialchars($formValues['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="District"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="phone">School phone</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-phone"></i></span><input id="phone" name="phone" class="form-control-child auth-input" maxlength="40" value="<?php echo htmlspecialchars($formValues['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Phone number"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="email">Contact email *</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-envelope"></i></span><input id="email" name="email" type="email" class="form-control-child auth-input" maxlength="150" required value="<?php echo htmlspecialchars($formValues['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="name@school.com"></div></div>
                            <div class="form-group-child auth-form-grid-full"><label class="form-label-child" for="address">Address</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-location-dot"></i></span><input id="address" name="address" class="form-control-child auth-input" maxlength="255" value="<?php echo htmlspecialchars($formValues['address'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="School address"></div></div>
                        </div>
                        <button type="submit" name="wizard_action" value="school_next" class="btn-child btn-child-primary auth-submit-btn"><span class="auth-btn-text">Next <i class="fas fa-arrow-right ms-2"></i></span></button>
                        <?php else: ?>
                        <h2 class="auth-registration-section-title auth-registration-admin-title">School administrator</h2>
                        <div class="auth-form-grid">
                            <div class="form-group-child"><label class="form-label-child" for="admin_name">Full name *</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-user"></i></span><input id="admin_name" name="admin_name" class="form-control-child auth-input" maxlength="120" required value="<?php echo htmlspecialchars($formValues['admin_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Administrator's full name"></div></div>
                            <div class="form-group-child"><label class="form-label-child" for="username">Username *</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-at"></i></span><input id="username" name="username" class="form-control-child auth-input" minlength="3" maxlength="50" required autocomplete="username" value="<?php echo htmlspecialchars($formValues['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Choose a username"></div></div>
                            <div class="form-group-child auth-form-grid-full"><label class="form-label-child" for="password">Password *</label><div class="auth-input-wrap"><span class="auth-input-icon" aria-hidden="true"><i class="fas fa-lock"></i></span><input id="password" name="password" type="password" class="form-control-child auth-input" minlength="10" required autocomplete="new-password" placeholder="Create a secure password"></div><small class="form-text">At least 10 characters with a letter and a number.</small></div>
                        </div>
                        <div class="auth-registration-actions"><button type="submit" name="wizard_action" value="school_back" class="auth-step-back"><i class="fas fa-arrow-left me-2"></i>Back</button><button type="submit" name="wizard_action" value="school_submit" class="btn-child btn-child-primary auth-submit-btn"><span class="auth-btn-text"><i class="fas fa-paper-plane me-2"></i>Submit school application</span></button></div>
                        <?php endif; ?>
                    </form>
                    <footer class="auth-form-footer"><p>Already have an account? <a href="login.php">Log in</a></p><a href="independent-register.php" class="auth-link-muted"><i class="fas fa-user-graduate"></i> Learn independently</a></footer>
                <?php endif; ?>
            </div>
<?php include 'php/includes/auth-split-end.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/auth-ui.js"></script>
</body>
</html>
