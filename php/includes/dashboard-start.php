<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/migrate.php';
sec_send_headers();

if (empty($dashboard_role)) {
    $dashboard_role = auth_role();
}

$allowed = ['teacher', 'parent', 'learner', 'admin', 'super_admin', 'school_admin'];
if (!in_array($dashboard_role, $allowed, true)) {
    header('Location: ' . ($base_path ?? '') . 'index');
    exit;
}

// The shared platform tools still use the legacy Admin layout, but only a
// Super Admin may open those pages now. Normal Admin accounts are not elevated.
$platformToolsAccess = $dashboard_role === 'admin' && auth_role() === 'super_admin';
if (auth_role() !== $dashboard_role && !$platformToolsAccess) {
    $login_map = [
        'teacher' => ($base_path ?? '') . 'teacher/login',
        'parent' => ($base_path ?? '') . 'parent/login',
        'learner' => ($base_path ?? '') . 'learner/login',
        'admin' => ($base_path ?? '') . 'admin/index',
    ];
    header('Location: ' . ($login_map[$dashboard_role] ?? 'index'));
    exit;
}

// Legacy v2/v4 migrations query the old `activities` table. The platform
// administration database uses the MCA schema, so running those migrations
// while rendering the Super Admin dashboard can raise a fatal SQL exception.
// Keep migrations enabled for the learner/teacher/parent dashboards only.
if (isset($database) && in_array($dashboard_role, ['teacher', 'parent', 'learner'], true)) {
    try {
        ensure_schema_v2($database);
        ensure_schema_v4_number_groups($database);
    } catch (Throwable $e) {
        // A legacy schema repair must not take down an otherwise usable dashboard.
        error_log(ucfirst($dashboard_role) . ' dashboard migration failed: ' . $e->getMessage());
    }
}

$layout = 'dashboard';
$base = $base_path ?? '';
$asset_base = $base . 'assets/';
?><div id="wrapper">
<link rel="stylesheet" href="<?php echo $asset_base; ?>css/ruang-admin.min.css">
<link rel="stylesheet" href="<?php echo $base; ?>css/style.css">
<link rel="stylesheet" href="<?php echo $base; ?>css/admin-dashboard.css?v=20261130-3">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">
            <?php include __DIR__ . '/dashboard-topbar.php'; ?>
            <div class="container-fluid" id="container-wrapper">
