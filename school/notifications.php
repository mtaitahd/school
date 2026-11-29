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
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>School notifications</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f4f7fb;color:#1d2d46}.wrap{max-width:850px;margin:32px auto;padding:0 16px}.panel{background:#fff;border-radius:18px;padding:26px;box-shadow:0 12px 35px #1636580b}.unread{border-left:4px solid #2468b4!important}</style></head><body><main class="wrap"><a href="<?php echo auth_role()==='school_admin'?'dashboard.php':'../'.(auth_role()==='teacher'?'teacher/dashboard.php':(auth_role()==='learner'?'learner/dashboard.php':'parent/dashboard.php')); ?>">Back to dashboard</a><section class="panel mt-3"><div class="d-flex justify-content-between align-items-center mb-3"><div><h1 class="h3 mb-1">Notifications</h1><p class="text-secondary mb-0"><?php echo htmlspecialchars($school['school_name']); ?></p></div><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="read_all"><button class="btn btn-sm btn-outline-primary">Mark all read</button></form></div><?php foreach($notifications as $n): ?><article class="border rounded-3 p-3 mb-3 <?php echo $n['read_at']?'':'unread'; ?>"><div class="d-flex justify-content-between gap-3"><strong><?php echo htmlspecialchars($n['title']); ?></strong><?php if(!$n['read_at']): ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="notification_id" value="<?php echo (int)$n['notification_id']; ?>"><button class="btn btn-sm btn-link">Mark read</button></form><?php endif; ?></div><p class="my-2"><?php echo nl2br(htmlspecialchars($n['message'])); ?></p><small class="text-secondary"><?php echo htmlspecialchars(date('d M Y H:i',strtotime($n['created_at']))); ?></small></article><?php endforeach; ?><?php if(!$notifications): ?><p class="text-secondary">You have no school notifications.</p><?php endif; ?></section></main></body></html>
