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
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>School announcements</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f4f7fb;color:#1c2d48}.wrap{max-width:900px;margin:32px auto;padding:0 16px}.panel{background:#fff;padding:26px;border-radius:18px;box-shadow:0 12px 35px #1636580b}</style>
</head><body><main class="wrap"><a href="dashboard.php">Back to school dashboard</a>
<section class="panel mt-3 mb-4"><h1 class="h3">School announcements</h1>
<p class="text-secondary">Messages are delivered only to people in this school.</p>
<?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
<form method="post"><?php echo csrf_field(); ?>
<label class="form-label">Title</label><input class="form-control mb-3" name="title" maxlength="180" required>
<label class="form-label">Message</label><textarea class="form-control mb-3" name="message" rows="4" required></textarea>
<label class="form-label">Audience</label><select class="form-select mb-3" name="audience">
<option value="all">Everyone in this school</option><option value="staff">Teachers</option><option value="learners">Learners</option></select>
<button class="btn btn-primary">Publish announcement</button></form></section>
<section class="panel"><h2 class="h5">Published announcements</h2>
<?php foreach ($announcements as $item): ?><article class="border-bottom py-3">
<div class="d-flex justify-content-between"><strong><?php echo htmlspecialchars($item['title']); ?></strong><span class="badge text-bg-light"><?php echo htmlspecialchars(ucfirst($item['audience'])); ?></span></div>
<p class="my-2"><?php echo nl2br(htmlspecialchars($item['message'])); ?></p><small class="text-secondary"><?php echo htmlspecialchars(date('d M Y H:i', strtotime($item['created_at']))); ?></small>
</article><?php endforeach; ?>
<?php if (!$announcements): ?><p class="text-secondary mb-0">No announcements published.</p><?php endif; ?>
</section></main></body></html>
