<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';

$school = tenant_require_school_admin();
$schoolId = (int)$school['school_id'];
$count = static function (string $sql, array $params = []) use ($database): int {
    try {
        return (int)($database->fetchOne($sql, $params)['total'] ?? 0);
    } catch (Throwable $e) {
        error_log('School dashboard query failed: ' . $e->getMessage());
        return 0;
    }
};
$stats = [
    ['Teachers', $count("SELECT COUNT(*) total FROM users WHERE school_id=? AND role='teacher' AND is_active=1", [$schoolId]), 'fa-chalkboard-teacher', 'purple'],
    ['Learners', $count("SELECT COUNT(*) total FROM users WHERE school_id=? AND role='learner' AND is_active=1", [$schoolId]), 'fa-user-graduate', 'blue'],
    ['Classes', $count('SELECT COUNT(*) total FROM classes WHERE school_id=? AND is_active=1', [$schoolId]), 'fa-chalkboard', 'green'],
    ['Completed Activities', $count('SELECT COUNT(*) total FROM progress WHERE school_id=? AND completed=1', [$schoolId]), 'fa-check-circle', 'orange'],
    ['Announcements', $count('SELECT COUNT(*) total FROM announcements WHERE school_id=?', [$schoolId]), 'fa-bullhorn', 'pink'],
    ['School Accounts', $count("SELECT COUNT(*) total FROM users WHERE school_id=? AND role IN ('teacher','learner')", [$schoolId]), 'fa-users', 'teal'],
];
$base_path = '../';
$dashboard_role = 'school_admin';
$sidebar_active = 'dashboard';
$dashboard_page_title = 'School Dashboard';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($school['school_name'], ENT_QUOTES, 'UTF-8'); ?> | School Dashboard</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/admin-dashboard.css">
</head>
<body class="dashboard-body admin-dashboard-theme">
<?php include '../php/includes/dashboard-start.php'; ?>

<div class="admin-page-heading">
    <div>
        <h1>Dashboard</h1>
        <p><?php echo htmlspecialchars($school['school_name'], ENT_QUOTES, 'UTF-8'); ?> <span class="mx-2">/</span> <?php echo htmlspecialchars($school['school_code'], ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
    <span class="admin-status-pill"><i class="fas fa-circle-check"></i> Active School</span>
</div>

<div class="row g-3 admin-stats-grid mb-4">
    <?php foreach ($stats as [$label, $value, $icon, $color]): ?>
    <div class="col-12 col-sm-6 col-xl-2">
        <article class="admin-stat-card">
            <div class="admin-stat-icon <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas <?php echo htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></i></div>
            <div class="admin-stat-copy"><strong><?php echo number_format($value); ?></strong><span><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></span></div>
        </article>
    </div>
    <?php endforeach; ?>
</div>

<section class="admin-panel-card mb-4">
    <div class="admin-panel-heading"><h2><i class="fas fa-bolt"></i> Quick Actions</h2></div>
    <div class="admin-quick-actions">
        <a href="members.php"><i class="fas fa-user-plus"></i> Add Teacher or Learner</a>
        <a href="classes.php"><i class="fas fa-chalkboard"></i> Manage Classes</a>
        <a href="reports.php"><i class="fas fa-chart-line"></i> View Reports</a>
        <a href="announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
        <a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a>
        <a href="profile.php"><i class="fas fa-school"></i> School Profile</a>
    </div>
</section>

<section class="admin-panel-card">
    <div class="admin-panel-heading"><h2><i class="fas fa-shield-alt"></i> School workspace</h2></div>
    <p class="mb-0 text-secondary">This dashboard follows the Super Admin workspace layout. School users, classes, and reports are restricted to <?php echo htmlspecialchars($school['school_name'], ENT_QUOTES, 'UTF-8'); ?>.</p>
</section>

<?php include '../php/includes/dashboard-end.php'; ?>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/ruang-admin.min.js"></script>
<script src="../js/main.js"></script>
<script src="../js/dashboard.js"></script>
</body>
</html>
