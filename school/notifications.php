<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';

$schoolId = tenant_school_id();
if (!auth_is_logged_in() || !in_array(auth_role(), ['school_admin', 'teacher', 'learner', 'parent'], true) || !$schoolId) {
    http_response_code(403);
    exit('Access denied.');
}
$school = $database->fetchOne("SELECT school_id,school_name FROM schools WHERE school_id=? AND status='active'", [$schoolId]);
$membership = $database->fetchOne("SELECT membership_id FROM school_memberships WHERE school_id=? AND user_id=? AND membership_role=? AND status='active'", [$schoolId, auth_user_id(), auth_role()]);
if (!$school || !$membership) { http_response_code(403); exit('School membership is inactive.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
    if ($notificationId) {
        $database->execute('UPDATE school_notifications SET read_at=COALESCE(read_at,NOW()) WHERE notification_id=? AND school_id=? AND user_id=?', [$notificationId,$schoolId,auth_user_id()]);
    } elseif (($_POST['action'] ?? '') === 'read_all') {
        $database->execute('UPDATE school_notifications SET read_at=NOW() WHERE school_id=? AND user_id=? AND read_at IS NULL', [$schoolId,auth_user_id()]);
    }
    header('Location: notifications.php');
    exit;
}
$notifications=$database->fetchAll('SELECT notification_id,title,message,read_at,created_at FROM school_notifications WHERE school_id=? AND user_id=? ORDER BY created_at DESC LIMIT 100',[$schoolId,auth_user_id()]);
?>
<?php if(auth_role()==='school_admin'): $pageTitle='Notifications'; $sidebar_active='notifications'; include __DIR__.'/layout-start.php'; ?>
<div class="admin-page-heading"><div><h1>Notifications</h1><p>Updates and announcements for <?php echo htmlspecialchars($school['school_name'],ENT_QUOTES,'UTF-8'); ?>.</p></div><?php if(array_filter($notifications,static fn($n)=>empty($n['read_at']))): ?><button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#readAllModal"><i class="fas fa-check-double me-2"></i>Mark All Read</button><?php endif; ?></div>
<div class="row g-3 mb-4"><div class="col-sm-6 col-xl-3"><div class="admin-stat-card"><div class="admin-stat-icon purple"><i class="fas fa-bell"></i></div><div class="admin-stat-copy"><strong><?php echo count($notifications); ?></strong><span>Total notifications</span></div></div></div><div class="col-sm-6 col-xl-3"><div class="admin-stat-card"><div class="admin-stat-icon orange"><i class="fas fa-envelope"></i></div><div class="admin-stat-copy"><strong><?php echo count(array_filter($notifications,static fn($n)=>empty($n['read_at']))); ?></strong><span>Unread</span></div></div></div></div>
<section class="admin-panel-card"><div class="admin-panel-heading"><h2><i class="fas fa-inbox"></i> Recent Notifications</h2></div><div class="d-grid gap-3"><?php foreach($notifications as $n): ?><article class="notification-item <?php echo empty($n['read_at'])?'unread':''; ?>"><div class="notification-item-icon"><i class="fas <?php echo empty($n['read_at'])?'fa-bell':'fa-envelope-open'; ?>"></i></div><div class="flex-grow-1"><div class="d-flex flex-wrap align-items-start justify-content-between gap-2"><div><h3><?php echo htmlspecialchars($n['title'],ENT_QUOTES,'UTF-8'); ?><?php if(empty($n['read_at'])): ?> <span class="school-status-badge status-pending">New</span><?php endif; ?></h3><p><?php echo nl2br(htmlspecialchars($n['message'],ENT_QUOTES,'UTF-8')); ?></p><small class="text-secondary"><?php echo htmlspecialchars(date('d M Y, H:i',strtotime($n['created_at'])),ENT_QUOTES,'UTF-8'); ?></small></div><?php if(empty($n['read_at'])): ?><button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#readNotification<?php echo (int)$n['notification_id']; ?>">Mark Read</button><div class="modal fade" id="readNotification<?php echo (int)$n['notification_id']; ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content admin-modal"><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="notification_id" value="<?php echo (int)$n['notification_id']; ?>"><div class="modal-header"><h2 class="modal-title h5">Mark notification as read?</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">Mark “<?php echo htmlspecialchars($n['title'],ENT_QUOTES,'UTF-8'); ?>” as read?</div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Mark as Read</button></div></form></div></div></div><?php endif; ?></div></div></article><?php endforeach; ?><?php if(!$notifications): ?><div class="admin-empty-state"><span><i class="fas fa-bell-slash"></i></span><strong>No notifications yet</strong><p>School announcements and updates will appear here.</p></div><?php endif; ?></div></section>
<div class="modal fade" id="readAllModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content admin-modal"><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="read_all"><div class="modal-header"><h2 class="modal-title h5">Mark all as read?</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">All unread notifications will be marked as read.</div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Mark All Read</button></div></form></div></div></div>
<?php include __DIR__.'/layout-end.php'; else: ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>School notifications</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light"><main class="container py-5"><div class="d-flex justify-content-between align-items-center mb-4"><h1 class="h3">Notifications</h1><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="read_all"><button class="btn btn-outline-primary btn-sm">Mark all read</button></form></div><?php foreach($notifications as $n): ?><article class="card mb-3 p-3 <?php echo $n['read_at']?'':'border-start border-4 border-primary'; ?>"><div class="d-flex justify-content-between"><strong><?php echo htmlspecialchars($n['title']); ?></strong><?php if(!$n['read_at']): ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="notification_id" value="<?php echo (int)$n['notification_id']; ?>"><button class="btn btn-link btn-sm">Mark read</button></form><?php endif; ?></div><p><?php echo nl2br(htmlspecialchars($n['message'])); ?></p><small><?php echo htmlspecialchars(date('d M Y H:i',strtotime($n['created_at']))); ?></small></article><?php endforeach; ?></main></body></html>
<?php endif; ?>
