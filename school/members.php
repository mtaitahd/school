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
<?php $pageTitle='School Users'; $sidebar_active='members'; include __DIR__.'/layout-start.php'; ?>
<div class="admin-page-heading"><div><h1>School Users</h1><p>Manage teacher and learner accounts for <?php echo htmlspecialchars($school['school_name'],ENT_QUOTES,'UTF-8'); ?>.</p></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="import-learners.php"><i class="fas fa-file-import me-2"></i>Import Learners</a><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createMemberModal"><i class="fas fa-user-plus me-2"></i>Add User</button></div></div>
<?php if ($error): ?><div class="alert alert-danger admin-alert"><i class="fas fa-circle-exclamation me-2"></i><?php echo htmlspecialchars($error,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success admin-alert"><i class="fas fa-circle-check me-2"></i><?php echo htmlspecialchars($success,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?>
<?php if ($members): ?><div class="row g-3 mb-4"><div class="col-sm-6 col-xl-3"><div class="admin-stat-card"><div class="admin-stat-icon purple"><i class="fas fa-users"></i></div><div class="admin-stat-copy"><strong><?php echo count($members); ?></strong><span>School users</span></div></div></div><div class="col-sm-6 col-xl-3"><div class="admin-stat-card"><div class="admin-stat-icon blue"><i class="fas fa-chalkboard-teacher"></i></div><div class="admin-stat-copy"><strong><?php echo count(array_filter($members,static fn($m)=>$m['role']==='teacher')); ?></strong><span>Teachers</span></div></div></div><div class="col-sm-6 col-xl-3"><div class="admin-stat-card"><div class="admin-stat-icon green"><i class="fas fa-user-graduate"></i></div><div class="admin-stat-copy"><strong><?php echo count(array_filter($members,static fn($m)=>$m['role']==='learner')); ?></strong><span>Learners</span></div></div></div><div class="col-sm-6 col-xl-3"><div class="admin-stat-card"><div class="admin-stat-icon teal"><i class="fas fa-user-check"></i></div><div class="admin-stat-copy"><strong><?php echo count(array_filter($members,static fn($m)=>(int)$m['is_active']===1)); ?></strong><span>Active accounts</span></div></div></div></div><?php endif; ?>
<section class="admin-panel-card"><div class="admin-panel-heading d-flex justify-content-between align-items-center"><h2><i class="fas fa-users"></i> Teachers and Learners</h2><span class="text-secondary small"><?php echo number_format(count($members)); ?> total</span></div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Registered</th><th class="text-end">Actions</th></tr></thead><tbody><?php foreach($members as $member): ?><tr><td><strong><?php echo htmlspecialchars(trim($member['first_name'].' '.$member['last_name']),ENT_QUOTES,'UTF-8'); ?></strong><div class="small text-secondary"><?php echo htmlspecialchars($member['email']??'',ENT_QUOTES,'UTF-8'); ?></div></td><td><?php echo htmlspecialchars($member['username'],ENT_QUOTES,'UTF-8'); ?></td><td><span class="role-chip"><?php echo htmlspecialchars(ucfirst($member['role']),ENT_QUOTES,'UTF-8'); ?></span></td><td><span class="school-status-badge status-<?php echo $member['is_active']?'active':'suspended'; ?>"><?php echo $member['is_active']?'Active':'Inactive'; ?></span></td><td><?php echo htmlspecialchars(date('d M Y',strtotime($member['created_at'])),ENT_QUOTES,'UTF-8'); ?></td><td class="text-end text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary" data-member-action="reset_password" data-user-id="<?php echo (int)$member['user_id']; ?>" data-member-name="<?php echo htmlspecialchars(trim($member['first_name'].' '.$member['last_name']),ENT_QUOTES,'UTF-8'); ?>" data-bs-toggle="modal" data-bs-target="#memberActionModal"><i class="fas fa-key"></i><span class="visually-hidden">Reset password</span></button> <button type="button" class="btn btn-sm <?php echo $member['is_active']?'btn-outline-danger':'btn-outline-success'; ?>" data-member-action="toggle" data-user-id="<?php echo (int)$member['user_id']; ?>" data-member-name="<?php echo htmlspecialchars(trim($member['first_name'].' '.$member['last_name']),ENT_QUOTES,'UTF-8'); ?>" data-bs-toggle="modal" data-bs-target="#memberActionModal"><i class="fas <?php echo $member['is_active']?'fa-user-slash':'fa-user-check'; ?>"></i><span class="visually-hidden"><?php echo $member['is_active']?'Deactivate':'Activate'; ?></span></button></td></tr><?php endforeach; ?><?php if(!$members): ?><tr><td colspan="6"><div class="admin-empty-state"><span><i class="fas fa-user-group"></i></span><strong>No school users yet</strong><p>Add a teacher or learner to get started.</p><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createMemberModal">Add first user</button></div></td></tr><?php endif; ?></tbody></table></div></section>
<div class="modal fade" id="createMemberModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content admin-modal"><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="create"><div class="modal-header"><div><h2 class="modal-title h5">Add a School User</h2><p class="text-secondary mb-0 small">Create a teacher or learner account.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Full name</label><input class="form-control mb-3" name="name" maxlength="120" required><label class="form-label">Username</label><input class="form-control mb-3" name="username" minlength="3" maxlength="50" required><label class="form-label">Account type</label><select class="form-select mb-3" name="role"><option value="learner">Learner</option><option value="teacher">Teacher</option></select><label class="form-label">Temporary password</label><input class="form-control" name="password" minlength="10" required><div class="form-text">Use at least 10 characters.</div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="fas fa-user-plus me-2"></i>Create Account</button></div></form></div></div></div>
<div class="modal fade" id="memberActionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content admin-modal"><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" id="memberActionType"><input type="hidden" name="user_id" id="memberActionUser"><div class="modal-header"><h2 class="modal-title h5" id="memberActionTitle">Confirm account action</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p class="mb-0" id="memberActionMessage"></p></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="memberActionSubmit">Continue</button></div></form></div></div></div>
<script>document.getElementById('memberActionModal')?.addEventListener('show.bs.modal',function(e){const b=e.relatedTarget,a=b.dataset.memberAction,n=b.dataset.memberName;document.getElementById('memberActionType').value=a;document.getElementById('memberActionUser').value=b.dataset.userId;const reset=a==='reset_password';document.getElementById('memberActionTitle').textContent=reset?'Reset password':'Change account status';document.getElementById('memberActionMessage').textContent=reset?'Generate a temporary password for '+n+'?':((b.classList.contains('btn-outline-danger')?'Deactivate ':'Activate ')+n+"'s account?");document.getElementById('memberActionSubmit').textContent=reset?'Reset Password':'Confirm';});<?php if($error): ?>document.addEventListener('DOMContentLoaded',()=>bootstrap.Modal.getOrCreateInstance(document.getElementById('createMemberModal')).show());<?php endif; ?></script>
<?php include __DIR__.'/layout-end.php'; ?>
