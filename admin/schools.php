<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';

tenant_require_super_admin();
sec_require_rate_limit();
sec_send_headers();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $schoolId = filter_var($_POST['school_id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    if (!$schoolId || !in_array($action, ['approve', 'suspend', 'reject', 'reactivate'], true)) {
        $error = 'Invalid school action.';
    } else {
        try {
            $pdo = $database->getPdo();
            $pdo->beginTransaction();
            $school = $database->fetchOne(
                'SELECT school_id, status FROM schools WHERE school_id = ? FOR UPDATE',
                [$schoolId]
            );
            if (!$school) {
                throw new RuntimeException('School not found.');
            }

            // Resolve the administrator accounts from the school's own user
            // records. Older applications may be missing their membership row;
            // approval must still activate the account that registered them.
            $adminUsers = $database->fetchAll(
                "SELECT user_id FROM users WHERE school_id = ? AND role = 'school_admin'",
                [$schoolId]
            );
            $targetStatus = in_array($action, ['approve', 'reactivate'], true)
                ? 'active'
                : ($action === 'suspend' ? 'suspended' : 'rejected');
            $membershipStatus = $targetStatus === 'active' ? 'active' : 'suspended';

            $database->execute('UPDATE schools SET status = ? WHERE school_id = ?', [$targetStatus, $schoolId]);
            foreach ($adminUsers as $adminUser) {
                $userId = (int)$adminUser['user_id'];
                $database->execute(
                    'UPDATE users SET is_active = ? WHERE user_id = ? AND school_id = ?',
                    [$targetStatus === 'active' ? 1 : 0, $userId, $schoolId]
                );
                $membership = $database->fetchOne(
                    "SELECT membership_id FROM school_memberships WHERE school_id = ? AND user_id = ? AND membership_role = 'school_admin' LIMIT 1",
                    [$schoolId, $userId]
                );
                if ($membership) {
                    $database->execute(
                        'UPDATE school_memberships SET status = ? WHERE membership_id = ?',
                        [$membershipStatus, (int)$membership['membership_id']]
                    );
                } else {
                    $database->execute(
                        "INSERT INTO school_memberships (school_id, user_id, membership_role, status) VALUES (?, ?, 'school_admin', ?)",
                        [$schoolId, $userId, $membershipStatus]
                    );
                }
            }

            tenant_audit_log('school.' . $targetStatus, 'school', (int)$schoolId, (int)$schoolId, [
                'previous_status' => $school['status'],
            ]);
            $pdo->commit();
            $message = 'School status updated.';
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('School status change failed: ' . $e->getMessage());
            $error = 'The school status could not be updated.';
        }
    }
}

$schools = $database->fetchAll(
    "SELECT s.*,
        (SELECT COUNT(*) FROM users u WHERE u.school_id=s.school_id AND u.role='teacher') AS teachers,
        (SELECT COUNT(*) FROM users u WHERE u.school_id=s.school_id AND u.role='learner') AS learners,
        (SELECT u.first_name FROM school_memberships m JOIN users u ON u.user_id=m.user_id
            WHERE m.school_id=s.school_id AND m.membership_role='school_admin' ORDER BY m.membership_id LIMIT 1) AS admin_first_name,
        (SELECT u.last_name FROM school_memberships m JOIN users u ON u.user_id=m.user_id
            WHERE m.school_id=s.school_id AND m.membership_role='school_admin' ORDER BY m.membership_id LIMIT 1) AS admin_last_name
     FROM schools s
     ORDER BY FIELD(s.status,'pending','active','suspended','rejected'), s.created_at DESC"
);

$schoolCounts = ['pending' => 0, 'active' => 0, 'suspended' => 0, 'rejected' => 0];
foreach ($schools as $school) {
    if (isset($schoolCounts[$school['status']])) {
        $schoolCounts[$school['status']]++;
    }
}

require_once __DIR__ . '/../php/includes/lang.php';
$base_path = '../';
$dashboard_role = 'admin';
$sidebar_active = 'schools';
$dashboard_page_title = 'Manage Schools';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Schools - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="dashboard-body admin-dashboard-theme">
<?php include '../php/includes/dashboard-start.php'; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1 text-gray-800" style="font-family:'Poppins',sans-serif;font-weight:700;">School Management</h1>
        <p class="text-muted mb-0">Review applications and manage access for every registered school.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="import-schools.php"><i class="fas fa-file-import me-2"></i>Bulk Register Schools</a>
        <a class="btn btn-outline-primary" href="dashboard.php"><i class="fas fa-arrow-left me-2"></i>Platform Dashboard</a>
    </div>
</div>

<?php if ($message): ?><div class="alert alert-success" role="status"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

<div class="row g-3 mb-4">
    <?php foreach ([['Pending applications', 'pending', 'fa-hourglass-half', 'warning'], ['Active schools', 'active', 'fa-school', 'success'], ['Suspended schools', 'suspended', 'fa-pause-circle', 'danger'], ['Rejected applications', 'rejected', 'fa-times-circle', 'secondary']] as [$label, $key, $icon, $color]): ?>
    <div class="col-6 col-xl-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div><div class="small text-muted"><?php echo htmlspecialchars($label); ?></div><div class="h3 mb-0 fw-bold text-<?php echo $color; ?>"><?php echo number_format($schoolCounts[$key]); ?></div></div>
                <i class="fas <?php echo $icon; ?> fa-2x text-<?php echo $color; ?> opacity-75" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3"><h2 class="h6 mb-0 fw-bold">Registered schools and applications</h2></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>School</th><th>Contact</th><th>School admin</th><th>People</th><th>Status</th><th>Registered</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($schools as $school): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($school['school_name']); ?></strong><div class="small text-muted"><?php echo htmlspecialchars($school['school_code']); ?><?php if (!empty($school['region'])): ?> · <?php echo htmlspecialchars($school['region']); ?><?php endif; ?></div></td>
                        <td><?php echo htmlspecialchars($school['email'] ?? ''); ?><div class="small text-muted"><?php echo htmlspecialchars($school['phone'] ?? ''); ?></div></td>
                        <td><?php echo htmlspecialchars(trim(($school['admin_first_name'] ?? '') . ' ' . ($school['admin_last_name'] ?? '')) ?: '—'); ?></td>
                        <td><?php echo (int)$school['teachers']; ?> teachers<div class="small text-muted"><?php echo (int)$school['learners']; ?> learners</div></td>
                        <td><span class="school-status-badge status-<?php echo htmlspecialchars($school['status'], ENT_QUOTES, 'UTF-8'); ?>"><i class="fas <?php echo $school['status'] === 'active' ? 'fa-check-circle' : ($school['status'] === 'pending' ? 'fa-clock' : ($school['status'] === 'suspended' ? 'fa-pause-circle' : 'fa-times-circle')); ?>" aria-hidden="true"></i><?php echo htmlspecialchars(ucfirst($school['status'])); ?></span></td>
                        <td><?php echo htmlspecialchars(date('d M Y', strtotime($school['created_at']))); ?></td>
                        <td class="text-end text-nowrap">
                            <?php if (in_array($school['status'], ['pending', 'suspended', 'rejected'], true)): ?>
                            <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#schoolActionModal" data-school-id="<?php echo (int)$school['school_id']; ?>" data-school-name="<?php echo htmlspecialchars($school['school_name'], ENT_QUOTES, 'UTF-8'); ?>" data-school-action="<?php echo $school['status'] === 'pending' ? 'approve' : 'reactivate'; ?>"><i class="fas fa-check me-1"></i><?php echo $school['status'] === 'pending' ? 'Approve' : 'Reactivate'; ?></button>
                            <?php endif; ?>
                            <?php if ($school['status'] === 'active'): ?>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#schoolActionModal" data-school-id="<?php echo (int)$school['school_id']; ?>" data-school-name="<?php echo htmlspecialchars($school['school_name'], ENT_QUOTES, 'UTF-8'); ?>" data-school-action="suspend"><i class="fas fa-pause me-1"></i>Suspend</button>
                            <?php endif; ?>
                            <?php if ($school['status'] === 'pending'): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#schoolActionModal" data-school-id="<?php echo (int)$school['school_id']; ?>" data-school-name="<?php echo htmlspecialchars($school['school_name'], ENT_QUOTES, 'UTF-8'); ?>" data-school-action="reject">Reject</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$schools): ?><tr><td colspan="7" class="text-center text-muted py-5">No school applications yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="schoolActionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content admin-modal"><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="school_id" id="schoolActionId"><input type="hidden" name="action" id="schoolActionType"><div class="modal-header"><h2 class="modal-title h5" id="schoolActionTitle">Confirm school action</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p class="mb-0" id="schoolActionMessage"></p></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="schoolActionSubmit">Continue</button></div></form></div></div></div>
<script>document.getElementById('schoolActionModal')?.addEventListener('show.bs.modal',function(e){const b=e.relatedTarget,a=b.dataset.schoolAction,n=b.dataset.schoolName;document.getElementById('schoolActionId').value=b.dataset.schoolId;document.getElementById('schoolActionType').value=a;const labels={approve:['Approve school','Approve '+n+' and activate its school administrator?','Approve'],reactivate:['Reactivate school','Reactivate '+n+' and restore administrator access?','Reactivate'],suspend:['Suspend school','Suspend '+n+' and its administrator account?','Suspend'],reject:['Reject application','Reject the application from '+n+'?','Reject application']};const v=labels[a]||['Confirm action','Continue with this school action?','Continue'];document.getElementById('schoolActionTitle').textContent=v[0];document.getElementById('schoolActionMessage').textContent=v[1];document.getElementById('schoolActionSubmit').textContent=v[2];document.getElementById('schoolActionSubmit').className='btn '+(['suspend','reject'].includes(a)?'btn-outline-danger':'btn-primary');});</script>

<?php include '../php/includes/dashboard-end.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.js"></script>
<script src="../js/dashboard.js"></script>
</body>
</html>
