<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';
$school = tenant_require_school_admin();
$sid = (int)$school['school_id'];
$error = '';
$success = '';
if (!empty($_SESSION['school_temp_password'])) {
    $success = 'Temporary password: ' . $_SESSION['school_temp_password'] . ' (copy it now and share it privately with the account owner).';
    unset($_SESSION['school_temp_password']);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $role = $_POST['role'] ?? '';
        $password = (string)($_POST['password'] ?? '');
        if ($name === '' || !preg_match('/^[a-z0-9._-]{3,50}$/', $username) || !in_array($role, ['teacher','learner'], true)) {
            $error = 'Enter a name, valid username, and account type.';
        } elseif (strlen($password) < 10) {
            $error = 'Use a password of at least 10 characters.';
        } elseif ($database->fetchOne('SELECT user_id FROM users WHERE LOWER(username)=?', [$username])) {
            $error = 'That username is already in use.';
        } else {
            $parts = preg_split('/\s+/', $name, 2);
            try {
                $pdo = $database->getPdo(); $pdo->beginTransaction();
                $userId = $database->insert("INSERT INTO users (username,password,role,school_id,account_origin,first_name,last_name,is_active,require_password_login) VALUES (?,?,?,?,'school',?,?,1,1)", [$username,password_hash($password,PASSWORD_DEFAULT),$role,$sid,$parts[0],$parts[1] ?? '']);
                $database->execute('INSERT INTO school_memberships (school_id,user_id,membership_role,status) VALUES (?,?,?,\'active\')', [$sid,$userId,$role]);
                tenant_audit_log('school_member.created', 'user', (int)$userId, $sid, ['role'=>$role]);
                $pdo->commit(); $success = ucfirst($role) . ' account created.';
            } catch (Throwable $e) { if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack(); error_log('School account creation failed: '.$e->getMessage()); $error = 'Could not create the account. Check the username and try again.'; }
        }
    } elseif ($action === 'reset_password' || $action === 'toggle') {
        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $member = $userId ? $database->fetchOne("SELECT user_id, role, is_active FROM users WHERE user_id=? AND school_id=? AND role IN ('teacher','learner')", [$userId,$sid]) : null;
        if (!$member) $error = 'Account not found in this school.';
        elseif ($action === 'toggle') {
            $active = (int)$member['is_active'] === 1 ? 0 : 1;
            $database->execute('UPDATE users SET is_active=? WHERE user_id=? AND school_id=?', [$active,$userId,$sid]);
            $database->execute('UPDATE school_memberships SET status=? WHERE school_id=? AND user_id=?', [$active ? 'active' : 'suspended',$sid,$userId]);
            tenant_audit_log($active ? 'school_member.activated' : 'school_member.deactivated', 'user', (int)$userId, $sid);
            $success = 'Account status updated.';
        } else {
            $temporary = bin2hex(random_bytes(6)) . '9A';
            $database->execute('UPDATE users SET password=? WHERE user_id=? AND school_id=?', [password_hash($temporary,PASSWORD_DEFAULT),$userId,$sid]);
            tenant_audit_log('school_member.password_reset', 'user', (int)$userId, $sid);
            $_SESSION['school_temp_password'] = $temporary;
            header('Location: members.php'); exit;
        }
    } else $error = 'Invalid request.';
}
$members = $database->fetchAll("SELECT user_id,username,email,role,first_name,last_name,phone,is_active,created_at FROM users WHERE school_id=? AND role IN ('teacher','learner') ORDER BY role,first_name,last_name", [$sid]);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>School accounts</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f4f7fb;color:#1c2d48}.wrap{max-width:1100px;margin:32px auto;padding:0 16px}.panel{background:white;border-radius:18px;padding:24px;box-shadow:0 12px 35px #12304e0b}.form-control,.form-select{border-radius:10px}</style></head><body><main class="wrap"><div class="mb-4"><a href="dashboard.php">← School dashboard</a><h1 class="h3 mt-2">School accounts</h1> <a class="btn btn-outline-primary btn-sm ms-2" href="import-learners.php">Import from Excel/CSV</a> <a class="btn btn-outline-secondary btn-sm" href="announcements.php">Announcements</a><div class="text-secondary"><?php echo htmlspecialchars($school['school_name']); ?></div></div><?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?><?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?><section class="panel mb-4"><h2 class="h5">Create teacher or learner</h2><form method="post" class="row g-3"><?php echo csrf_field(); ?><input type="hidden" name="action" value="create"><div class="col-md-4"><label class="form-label">Full name</label><input class="form-control" name="name" maxlength="120" required></div><div class="col-md-3"><label class="form-label">Username</label><input class="form-control" name="username" minlength="3" maxlength="50" required></div><div class="col-md-2"><label class="form-label">Account type</label><select class="form-select" name="role"><option value="learner">Learner</option><option value="teacher">Teacher</option></select></div><div class="col-md-3"><label class="form-label">Temporary password</label><input class="form-control" name="password" minlength="10" required></div><div class="col-12"><button class="btn btn-primary">Create account</button></div></form></section><section class="panel"><h2 class="h5 mb-3">Teachers and learners</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach ($members as $member): ?><tr><td><?php echo htmlspecialchars(trim($member['first_name'].' '.$member['last_name'])); ?></td><td><?php echo htmlspecialchars($member['username']); ?></td><td><?php echo htmlspecialchars(ucfirst($member['role'])); ?></td><td><?php echo $member['is_active'] ? 'Active' : 'Inactive'; ?></td><td class="d-flex gap-2"><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?php echo (int)$member['user_id']; ?>"><button class="btn btn-sm btn-outline-primary">Reset password</button></form><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?php echo (int)$member['user_id']; ?>"><button class="btn btn-sm btn-outline-secondary"><?php echo $member['is_active'] ? 'Deactivate' : 'Activate'; ?></button></form></td></tr><?php endforeach; ?><?php if (!$members): ?><tr><td colspan="5" class="text-center text-secondary py-4">No accounts yet.</td></tr><?php endif; ?></tbody></table></div></section></main></body></html>
