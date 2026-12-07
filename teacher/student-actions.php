<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/db_connection.php';
require_once __DIR__ . '/../php/claim_code_generator.php';
require_once __DIR__ . '/../php/learner_credentials.php';
require_once __DIR__ . '/../php/sms_service.php';

sec_require_rate_limit();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
    header('Location: login');
    exit;
}

$teacher_id = (int) $_SESSION['user_id'];
$school_id = !empty($_SESSION['school_id']) ? (int)$_SESSION['school_id'] : null;
$redirect = in_array($_POST['redirect'] ?? '', ['learners', 'dashboard'], true)
    ? $_POST['redirect']
    : 'learners';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'add_student') {
    header('Location: ' . $redirect);
    exit;
}

csrf_require();

$fullname = trim((string)($_POST['fullname'] ?? ''));
$age = isset($_POST['age']) ? (int) $_POST['age'] : 0;
$gender = trim((string)($_POST['gender'] ?? ''));
$parent_phone = trim((string)($_POST['parent_phone'] ?? ''));
$class_id = !empty($_POST['class_id']) ? (int) $_POST['class_id'] : null;

$nameParts = preg_split('/\s+/u', $fullname, 2) ?: [];
$first_name = $nameParts[0] ?? '';
$last_name = $nameParts[1] ?? '';

if ($fullname === '' || strlen($first_name) > 50 || strlen($last_name) > 50 || $age < 1 || $age > 120 || !in_array($gender, ['Male', 'Female', 'Other'], true) || strlen($parent_phone) > 20) {
    header('Location: ' . $redirect . '?error=missing_fields');
    exit;
}

if ($class_id) {
    $ownedClass = $database->fetchOne('SELECT class_id FROM classes WHERE class_id=? AND teacher_id=? AND is_active=1 AND (school_id = ? OR (school_id IS NULL AND ? IS NULL))', [$class_id,$teacher_id,$school_id,$school_id]);
    if (!$ownedClass) { header('Location: ' . $redirect . '?error=invalid_class'); exit; }
}

// Check for duplicate name (same first_name + last_name already exists as learner)
$existingName = $database->fetchOne(
    "SELECT user_id, username FROM users WHERE role = 'learner' AND (school_id = ? OR (school_id IS NULL AND ? IS NULL)) AND LOWER(TRIM(first_name)) = LOWER(?) AND LOWER(TRIM(last_name)) = LOWER(?)",
    [$school_id,$school_id,$first_name, $last_name]
);
if ($existingName) {
    header('Location: ' . $redirect . '?error=duplicate_name&existing=' . urlencode($existingName['username']));
    exit;
}

// Auto-generate username in SMART/chil/NNN format
$username = learner_next_username($database);

// Auto-generate password
$password = bin2hex(random_bytes(8)) . '9A';
$hashed = password_hash($password, PASSWORD_DEFAULT);

$codeGenerator = new ClaimCodeGenerator();
$claim_code = $codeGenerator->generateCode();

$pdo = null;
try {
    $pdo = $database->getPdo();
    $pdo->beginTransaction();
    $student_id = $database->insert(
        "INSERT INTO users (username, password, role, school_id, require_password_login, account_origin, first_name, last_name, age, gender, parent_phone, claim_code, claim_code_created_at)
         VALUES (?, ?, 'learner', ?, 1, ?, ?, ?, ?, ?, ?, ?, NOW())",
        [$username, $hashed, $school_id, $school_id ? 'school' : 'legacy', $first_name, $last_name, $age, $gender, $parent_phone ?: null, $claim_code]
    );
    if (!$student_id) throw new RuntimeException('Learner account insert failed.');

    $access_code = strtoupper(bin2hex(random_bytes(4)));
    if (!$database->insert(
        'INSERT INTO student_access_codes (student_id, teacher_id, access_code) VALUES (?, ?, ?)',
        [$student_id, $teacher_id, $access_code]
    )) throw new RuntimeException('Learner access code insert failed.');

    if ($school_id && !$database->insert(
        "INSERT INTO school_memberships (school_id,user_id,membership_role,status) VALUES (?,?,'learner','active')",
        [$school_id, $student_id]
    )) throw new RuntimeException('Learner school membership insert failed.');

    if ($class_id && !$database->insert(
        'INSERT INTO class_enrollments (class_id, student_id, school_id) VALUES (?, ?, ?)',
        [$class_id, $student_id, $school_id]
    )) throw new RuntimeException('Learner class enrollment insert failed.');
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Teacher add learner failed: ' . $e->getMessage());
    header('Location: ' . $redirect . '?error=create_failed');
    exit;
}

$_SESSION['new_learner_credentials'] = [
    'username' => $username,
    'password' => $password,
    'claim_code' => $claim_code,
    'name' => $fullname,
];
$smsErrorParam = '';
if ($parent_phone !== '') {
    try {
        $sms = new SmsService();
        $msg = "Kona Ya Hisabati: Learner username: $username. Ask the school for the initial password. Claim code: $claim_code. Use the claim code to link your child on your parent dashboard.";
        $smsResult = $sms->sendSMS($parent_phone, $msg, 'parent_link', 'parent', $student_id);
        if (empty($smsResult['success'])) {
            $smsErrorParam = '&sms_error=' . urlencode('Message not sent');
        } elseif (!empty($smsResult['queued'])) {
            $smsErrorParam = '&sms_error=' . urlencode('Message sent');
        }
    } catch (Throwable $e) {
        error_log('Learner parent SMS failed: ' . $e->getMessage());
        $smsErrorParam = '&sms_error=' . urlencode('Message not sent');
    }
}
header('Location: ' . $redirect . '?success=1' . $smsErrorParam);
exit;



