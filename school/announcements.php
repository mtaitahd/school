<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';

$school = tenant_require_school_admin();
$schoolId = (int)$school['school_id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $title = trim((string)($_POST['title'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));
    $audience = $_POST['audience'] ?? 'all';

    if ($title === '' || strlen($title) > 180 || $message === '') {
        $error = 'Enter a title and message.';
    } elseif (!in_array($audience, ['all', 'staff', 'learners'], true)) {
        $error = 'Choose a valid audience.';
    } else {
        try {
            $pdo = $database->getPdo();
            $pdo->beginTransaction();
            $announcementId = $database->insert(
                'INSERT INTO school_announcements (school_id,author_user_id,title,message,audience) VALUES (?,?,?,?,?)',
                [$schoolId, auth_user_id(), $title, $message, $audience]
            );
            $roles = $audience === 'staff'
                ? "'teacher'"
                : ($audience === 'learners' ? "'learner'" : "'school_admin','teacher','parent','learner'");
            $database->execute(
                "INSERT INTO school_notifications (school_id,user_id,title,message,created_by)
                 SELECT school_id,user_id,?,?,? FROM users
                 WHERE school_id=? AND is_active=1 AND role IN ($roles)",
                [$title, $message, auth_user_id(), $schoolId]
            );
            tenant_audit_log('school_announcement.created', 'announcement', (int)$announcementId, $schoolId, ['audience' => $audience]);
            $pdo->commit();
            $success = 'Announcement published to ' . $audience . '.';
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            error_log('School announcement failed: ' . $e->getMessage());
            $error = 'Could not publish the announcement.';
        }
    }
}

$announcements = $database->fetchAll(
    'SELECT announcement_id,title,message,audience,created_at FROM school_announcements WHERE school_id=? ORDER BY created_at DESC LIMIT 50',
    [$schoolId]
);
?>
<?php $pageTitle='Announcements'; $sidebar_active='announcements'; include __DIR__.'/layout-start.php'; ?>
<div class="admin-page-heading"><div><h1>School Announcements</h1><p>Send updates to people in <?php echo htmlspecialchars($school['school_name'],ENT_QUOTES,'UTF-8'); ?>.</p></div><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#announcementModal"><i class="fas fa-plus me-2"></i>Create Announcement</button></div>
<?php if($error): ?><div class="alert alert-danger admin-alert"><i class="fas fa-circle-exclamation me-2"></i><?php echo htmlspecialchars($error,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?><?php if($success): ?><div class="alert alert-success admin-alert"><i class="fas fa-circle-check me-2"></i><?php echo htmlspecialchars($success,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?>
<section class="admin-panel-card"><div class="admin-panel-heading d-flex justify-content-between align-items-center"><h2><i class="fas fa-bullhorn"></i> Published Announcements</h2><span class="text-secondary small"><?php echo number_format(count($announcements)); ?> total</span></div><div class="d-grid gap-3"><?php foreach($announcements as $item): ?><article class="notification-item"><div class="notification-item-icon"><i class="fas fa-bullhorn"></i></div><div class="flex-grow-1"><div class="d-flex flex-wrap justify-content-between gap-2"><h3><?php echo htmlspecialchars($item['title'],ENT_QUOTES,'UTF-8'); ?></h3><span class="role-chip"><?php echo htmlspecialchars(ucfirst($item['audience']),ENT_QUOTES,'UTF-8'); ?></span></div><p><?php echo nl2br(htmlspecialchars($item['message'],ENT_QUOTES,'UTF-8')); ?></p><small class="text-secondary"><?php echo htmlspecialchars(date('d M Y, H:i',strtotime($item['created_at'])),ENT_QUOTES,'UTF-8'); ?></small></div></article><?php endforeach; ?><?php if(!$announcements): ?><div class="admin-empty-state"><span><i class="fas fa-bullhorn"></i></span><strong>No announcements yet</strong><p>Publish your first update for your school community.</p><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#announcementModal">Create Announcement</button></div><?php endif; ?></div></section>
<div class="modal fade" id="announcementModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content admin-modal"><form method="post"><?php echo csrf_field(); ?><div class="modal-header"><div><h2 class="modal-title h5">Create Announcement</h2><p class="text-secondary small mb-0">Choose which school members should receive it.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Title</label><input class="form-control mb-3" name="title" maxlength="180" required><label class="form-label">Message</label><textarea class="form-control mb-3" name="message" rows="5" required></textarea><label class="form-label">Audience</label><select class="form-select" name="audience"><option value="all">Everyone in this school</option><option value="staff">Teachers</option><option value="learners">Learners</option></select></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="fas fa-paper-plane me-2"></i>Publish Announcement</button></div></form></div></div></div>
<?php if($error): ?><script>document.addEventListener('DOMContentLoaded',()=>bootstrap.Modal.getOrCreateInstance(document.getElementById('announcementModal')).show());</script><?php endif; ?>
<?php include __DIR__.'/layout-end.php'; ?>
