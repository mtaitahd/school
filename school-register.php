<?php
require_once __DIR__ . '/php/includes/session.php';
require_once __DIR__ . '/php/includes/security.php';
require_once __DIR__ . '/php/includes/csrf.php';
require_once __DIR__ . '/php/db_connection.php';

sec_send_headers();
sec_require_rate_limit();
$error = '';
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $schoolName = trim((string)($_POST['school_name'] ?? ''));
    $registrationNumber = trim((string)($_POST['registration_number'] ?? ''));
    $region = trim((string)($_POST['region'] ?? ''));
    $district = trim((string)($_POST['district'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $adminName = trim((string)($_POST['admin_name'] ?? ''));
    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if (strlen($schoolName) < 2 || strlen($schoolName) > 180 || $adminName === '' || strlen($username) < 3 || strlen($username) > 50) {
        $error = 'Enter a valid school name, administrator name, and username.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid contact email address.';
    } elseif (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $error = 'Choose a password with at least 10 characters, including a letter and a number.';
    } else {
        $exists = $database->fetchOne('SELECT user_id FROM users WHERE LOWER(username) = ? OR LOWER(email) = ?', [$username, $email]);
        if ($exists) {
            $error = 'That username or email is already registered.';
        } else {
            try {
                $pdo = $database->getPdo();
                $pdo->beginTransaction();
                $schoolCode = 'SMC-' . strtoupper(bin2hex(random_bytes(5)));
                $schoolId = $database->insert(
                    "INSERT INTO schools (school_code, school_name, registration_number, region, district, address, phone, email, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                    [$schoolCode, $schoolName, $registrationNumber ?: null, $region ?: null, $district ?: null, $address ?: null, $phone ?: null, $email]
                );
                if (!$schoolId) throw new RuntimeException('School application could not be saved.');
                $nameParts = preg_split('/\s+/', $adminName, 2);
                $firstName = $nameParts[0] ?? $adminName;
                $lastName = $nameParts[1] ?? '';
                $userId = $database->insert(
                    "INSERT INTO users (username, email, password, role, school_id, account_origin, first_name, last_name, phone, is_active) VALUES (?, ?, ?, 'school_admin', ?, 'school', ?, ?, ?, 0)",
                    [$username, $email, password_hash($password, PASSWORD_DEFAULT), $schoolId, $firstName, $lastName, $phone ?: null]
                );
                if (!$userId) throw new RuntimeException('Administrator account could not be saved.');
                $database->execute(
                    "INSERT INTO school_memberships (school_id, user_id, membership_role, status) VALUES (?, ?, 'school_admin', 'pending')",
                    [$schoolId, $userId]
                );
                $pdo->commit();
                $submitted = true;
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                error_log('School application failed: ' . $e->getMessage());
                $error = 'We could not submit the application. Check that the multi-school database migration has been applied, then try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register a School - Kona Ya Hisabati</title>
<link rel="icon" href="assets/images/logo.png"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f3f7fc;color:#1d2b45;font-family:Arial,sans-serif}.wrap{max-width:900px;margin:5vh auto;padding:0 16px}.card{border:0;border-radius:20px;box-shadow:0 18px 50px #203b6412}.hero{background:linear-gradient(120deg,#134b8c,#317bd0);color:white;border-radius:20px 20px 0 0;padding:30px}.form-label{font-weight:600}.btn-primary{background:#2468b4;border:0;border-radius:10px;padding:12px}</style>
</head><body><main class="wrap"><div class="card"><header class="hero"><h1 class="h3 mb-2">Register your school</h1><p class="mb-0">Apply for a dedicated Kona Ya Hisabati school space. A platform administrator will review your application.</p></header><div class="p-4 p-md-5">
<?php if ($submitted): ?><div class="alert alert-success"><h2 class="h5">Application submitted</h2><p class="mb-2">Your school is pending review. Your administrator account will be activated after approval.</p><a href="login.php">Go to login</a></div>
<?php else: ?><?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
<form method="post"><?php echo csrf_field(); ?><h2 class="h5 mb-3">School details</h2><div class="row g-3">
<div class="col-md-8"><label class="form-label">School name *</label><input name="school_name" class="form-control" maxlength="180" required value="<?php echo htmlspecialchars($_POST['school_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-md-4"><label class="form-label">Registration number</label><input name="registration_number" class="form-control" maxlength="100" value="<?php echo htmlspecialchars($_POST['registration_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-md-6"><label class="form-label">Region</label><input name="region" class="form-control" maxlength="100" value="<?php echo htmlspecialchars($_POST['region'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-md-6"><label class="form-label">District</label><input name="district" class="form-control" maxlength="100" value="<?php echo htmlspecialchars($_POST['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-md-6"><label class="form-label">School phone</label><input name="phone" class="form-control" maxlength="40" value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-md-6"><label class="form-label">Contact email *</label><input name="email" type="email" class="form-control" maxlength="150" required value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($_POST['address'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
</div><hr class="my-4"><h2 class="h5 mb-3">School administrator</h2><div class="row g-3">
<div class="col-md-6"><label class="form-label">Full name *</label><input name="admin_name" class="form-control" maxlength="120" required value="<?php echo htmlspecialchars($_POST['admin_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-md-6"><label class="form-label">Username *</label><input name="username" class="form-control" minlength="3" maxlength="50" required autocomplete="username" value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
<div class="col-md-6"><label class="form-label">Password *</label><input name="password" type="password" class="form-control" minlength="10" required autocomplete="new-password"><div class="form-text">At least 10 characters with a letter and a number.</div></div>
<div class="col-12 mt-4"><button class="btn btn-primary w-100">Submit school application</button></div></div></form>
<p class="text-center mt-4 mb-0">Already have an account? <a href="login.php">Log in</a> · <a href="independent-register.php">Learn independently</a></p><?php endif; ?></div></div></main></body></html>
