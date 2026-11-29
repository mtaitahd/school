<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';
tenant_require_super_admin();
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $schoolId = filter_var($_POST['school_id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    if (!$schoolId || !in_array($action, ['approve','suspend','reject','reactivate'], true)) {
        $error = 'Invalid school action.';
    } else {
        try {
            $pdo = $database->getPdo();
            $pdo->beginTransaction();
            $school = $database->fetchOne('SELECT school_id, status FROM schools WHERE school_id = ? FOR UPDATE', [$schoolId]);
            $adminMemberships = $database->fetchAll("SELECT user_id FROM school_memberships WHERE school_id = ? AND membership_role = 'school_admin'", [$schoolId]);
            if (!$school) throw new RuntimeException('School not found.');
            $targetStatus = in_array($action, ['approve','reactivate'], true) ? 'active' : ($action === 'suspend' ? 'suspended' : 'rejected');
            $membershipStatus = $targetStatus === 'active' ? 'active' : 'suspended';
            $database->execute('UPDATE schools SET status = ? WHERE school_id = ?', [$targetStatus, $schoolId]);
            $database->execute("UPDATE school_memberships SET status = ? WHERE school_id = ? AND membership_role = 'school_admin'", [$membershipStatus, $schoolId]);
            foreach ($adminMemberships as $membership) {
                $database->execute('UPDATE users SET is_active = ? WHERE user_id = ? AND school_id = ?', [$targetStatus === 'active' ? 1 : 0, $membership['user_id'], $schoolId]);
            }
            tenant_audit_log('school.' . $targetStatus, 'school', (int)$schoolId, (int)$schoolId, ['previous_status'=>$school['status']]);
            $pdo->commit();
            $message = 'School status updated.';
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            error_log('School status change failed: ' . $e->getMessage());
            $error = 'The school status could not be updated.';
        }
    }
}
$schools = $database->fetchAll("SELECT s.*, (SELECT COUNT(*) FROM users u WHERE u.school_id=s.school_id AND u.role='teacher') teachers, (SELECT COUNT(*) FROM users u WHERE u.school_id=s.school_id AND u.role='learner') learners, (SELECT u.first_name FROM school_memberships m JOIN users u ON u.user_id=m.user_id WHERE m.school_id=s.school_id AND m.membership_role='school_admin' ORDER BY m.membership_id LIMIT 1) admin_first_name, (SELECT u.last_name FROM school_memberships m JOIN users u ON u.user_id=m.user_id WHERE m.school_id=s.school_id AND m.membership_role='school_admin' ORDER BY m.membership_id LIMIT 1) admin_last_name FROM schools s ORDER BY FIELD(s.status,'pending','active','suspended','rejected'), s.created_at DESC");
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>School Management</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f4f7fb;color:#172842}.page{max-width:1200px;margin:36px auto;padding:0 16px}.panel{background:#fff;border-radius:18px;padding:28px;box-shadow:0 14px 40px #1637610d}.badge{font-size:.78rem}</style></head><body><main class="page"><div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="h3 mb-1">School management</h1><p class="text-secondary mb-0">Review applications and control school access.</p></div><a class="btn btn-outline-primary" href="../super-admin/dashboard.php">Platform overview</a></div><section class="panel"><?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?><?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>School</th><th>Contact</th><th>Admin</th><th>People</th><th>Status</th><th>Registered</th><th>Action</th></tr></thead><tbody><?php foreach ($schools as $school): ?><tr><td><strong><?php echo htmlspecialchars($school['school_name']); ?></strong><div class="small text-secondary"><?php echo htmlspecialchars($school['school_code']); ?><?php if ($school['region']): ?> · <?php echo htmlspecialchars($school['region']); ?><?php endif; ?></div></td><td><?php echo htmlspecialchars($school['email'] ?? ''); ?><div class="small text-secondary"><?php echo htmlspecialchars($school['phone'] ?? ''); ?></div></td><td><?php echo htmlspecialchars(trim(($school['admin_first_name'] ?? '') . ' ' . ($school['admin_last_name'] ?? ''))); ?></td><td><?php echo (int)$school['teachers']; ?> teachers · <?php echo (int)$school['learners']; ?> learners</td><td><span class="badge rounded-pill text-bg-<?php echo $school['status'] === 'active' ? 'success' : ($school['status'] === 'pending' ? 'warning' : 'secondary'); ?>"><?php echo htmlspecialchars(ucfirst($school['status'])); ?></span></td><td><?php echo htmlspecialchars(date('d M Y', strtotime($school['created_at']))); ?></td><td><?php if (in_array($school['status'], ['pending','suspended','rejected'], true)): ?><form method="post" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="school_id" value="<?php echo (int)$school['school_id']; ?>"><input type="hidden" name="action" value="<?php echo $school['status'] === 'pending' ? 'approve' : 'reactivate'; ?>"><button class="btn btn-sm btn-success"><?php echo $school['status'] === 'pending' ? 'Approve' : 'Reactivate'; ?></button></form><?php endif; ?><?php if ($school['status'] === 'active'): ?><form method="post" class="d-inline" onsubmit="return confirm('Suspend this school and its school administrator?')"><?php echo csrf_field(); ?><input type="hidden" name="school_id" value="<?php echo (int)$school['school_id']; ?>"><input type="hidden" name="action" value="suspend"><button class="btn btn-sm btn-outline-danger">Suspend</button></form><?php endif; ?><?php if ($school['status'] === 'pending'): ?><form method="post" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="school_id" value="<?php echo (int)$school['school_id']; ?>"><input type="hidden" name="action" value="reject"><button class="btn btn-sm btn-outline-secondary">Reject</button></form><?php endif; ?></td></tr><?php endforeach; ?><?php if (!$schools): ?><tr><td colspan="7" class="text-center text-secondary py-5">No school applications yet.</td></tr><?php endif; ?></tbody></table></div></section></main></body></html>
