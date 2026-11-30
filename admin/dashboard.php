<?php
session_start();
require_once __DIR__ . '/../php/db_connection.php';

// Only a Super Admin may access platform-wide administration.
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['super_admin'], true)) {
    header('Location: index');
    exit;
}

$dashboardValue = static function (string $key, string $sql) use ($database) {
    try {
        $row = $database->fetchOne($sql);
        return $row[$key] ?? 0;
    } catch (Throwable $e) {
        error_log('Platform dashboard query failed: ' . $e->getMessage());
        return 0;
    }
};

// Use the table names in the current live export (MCA content and tenant billing schema).
$stats = [
    'users' => $dashboardValue('count', 'SELECT COUNT(*) AS count FROM users'),
    'learners' => $dashboardValue('count', "SELECT COUNT(*) AS count FROM users WHERE role = 'learner'"),
    'teachers' => $dashboardValue('count', "SELECT COUNT(*) AS count FROM users WHERE role = 'teacher'"),
    'parents' => $dashboardValue('count', "SELECT COUNT(*) AS count FROM users WHERE role = 'parent'"),
    'modules' => $dashboardValue('count', 'SELECT COUNT(*) AS count FROM mca_domains'),
    'activities' => $dashboardValue('count', 'SELECT COUNT(*) AS count FROM mca_activities'),
    'completed' => $dashboardValue('count', 'SELECT COUNT(*) AS count FROM activity_progress WHERE completed = 1'),
    'revenue' => $dashboardValue('value', "SELECT COALESCE(SUM(amount), 0) AS value FROM payments WHERE status = 'completed'"),
    'active_subs' => $dashboardValue('count', "SELECT (SELECT COUNT(*) FROM parent_subscriptions WHERE status = 'active') + (SELECT COUNT(*) FROM tenant_subscriptions WHERE status = 'active') AS count"),
    'pending_payments' => $dashboardValue('count', "SELECT COUNT(*) AS count FROM payments WHERE status IN ('pending','manual_review')"),
    'schools' => $dashboardValue('count', 'SELECT COUNT(*) AS count FROM schools'),
    'pending_schools' => $dashboardValue('count', "SELECT COUNT(*) AS count FROM schools WHERE status = 'pending'"),
];

require_once __DIR__ . '/../php/includes/lang.php';
$base_path = '../';
$dashboard_role = 'admin';
$sidebar_active = 'dashboard';
$dashboard_page_title = 'Super Admin Dashboard';
$lang_page = 'dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="dashboard-body admin-dashboard-theme"><?php include '../php/includes/dashboard-start.php'; ?>

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <h1 class="h3 mb-0 text-gray-800" style="font-family:'Poppins',sans-serif;font-weight:700;">Dashboard</h1>
            <a href="users" class="btn btn-primary" style="background:var(--primary-blue);border:none;border-radius:50px;padding:8px 22px;font-family:'Poppins',sans-serif;font-weight:600;font-size:0.85rem;text-decoration:none;">
                <i class="fas fa-user-plus me-2"></i>Manage Users
            </a>
            <a href="../super-admin/reports.php" class="btn btn-outline-primary" style="border-radius:50px;padding:8px 22px;font-family:'Poppins',sans-serif;font-weight:600;font-size:0.85rem;text-decoration:none;">
                <i class="fas fa-chart-bar me-2"></i>Platform Reports
            </a>
            <a href="schools.php" class="btn btn-outline-primary" style="border-radius:50px;padding:8px 22px;font-family:'Poppins',sans-serif;font-weight:600;font-size:0.85rem;text-decoration:none;">
                <i class="fas fa-school me-2"></i>Manage Schools<?php if ($stats['pending_schools']): ?> <span class="badge bg-warning text-dark ms-1"><?php echo (int)$stats['pending_schools']; ?> pending</span><?php endif; ?>
            </a>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid var(--primary-blue);">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:var(--primary-blue);">Total Users</div>
                                <div class="h3 mb-0 fw-bold" style="color:var(--primary-blue);"><?php echo $stats['users']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:var(--primary-blue);"><i class="fas fa-users text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid var(--primary-green);">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:var(--primary-green);">Learners</div>
                                <div class="h3 mb-0 fw-bold" style="color:var(--primary-green);"><?php echo $stats['learners']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:var(--primary-green);"><i class="fas fa-child text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid #e6a800;">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:#e6a800;">Teachers</div>
                                <div class="h3 mb-0 fw-bold" style="color:#e6a800;"><?php echo $stats['teachers']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:#e6a800;"><i class="fas fa-chalkboard-teacher text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid var(--primary-purple);">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:var(--primary-purple);">Parents</div>
                                <div class="h3 mb-0 fw-bold" style="color:var(--primary-purple);"><?php echo $stats['parents']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:var(--primary-purple);"><i class="fas fa-user-friends text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid var(--primary-orange);">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:var(--primary-orange);">Modules</div>
                                <div class="h3 mb-0 fw-bold" style="color:var(--primary-orange);"><?php echo $stats['modules']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:var(--primary-orange);"><i class="fas fa-cubes text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid var(--primary-red);">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:var(--primary-red);">Activities</div>
                                <div class="h3 mb-0 fw-bold" style="color:var(--primary-red);"><?php echo $stats['activities']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:var(--primary-red);"><i class="fas fa-tasks text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid var(--primary-green);">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:var(--primary-green);">Completed</div>
                                <div class="h3 mb-0 fw-bold" style="color:var(--primary-green);"><?php echo $stats['completed']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:var(--primary-green);"><i class="fas fa-check-circle text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid var(--primary-blue);">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:var(--primary-blue);">Schools</div>
                                <div class="h3 mb-0 fw-bold" style="color:var(--primary-blue);"><?php echo number_format((int)$stats['schools']); ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:var(--primary-blue);"><i class="fas fa-school text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid #1cc88a;">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:#1cc88a;">Total Revenue</div>
                                <div class="h3 mb-0 fw-bold" style="color:#1cc88a;"><?php echo number_format($stats['revenue']); ?> TZS</div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:#1cc88a;"><i class="fas fa-money-bill-wave text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid #36b9cc;">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:#36b9cc;">Active Subscriptions</div>
                                <div class="h3 mb-0 fw-bold" style="color:#36b9cc;"><?php echo $stats['active_subs']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:#36b9cc;"><i class="fas fa-credit-card text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-md-6">
                <div class="card h-100 py-2" style="border-left:4px solid #f6c23e;">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="text-xs fw-bold text-uppercase mb-1" style="color:#f6c23e;">Pending Payments</div>
                                <div class="h3 mb-0 fw-bold" style="color:#f6c23e;"><?php echo $stats['pending_payments']; ?></div>
                            </div>
                            <div class="col-auto">
                                <div class="icon-circle" style="background:#f6c23e;"><i class="fas fa-clock text-white"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <section class="admin-panel-card mb-4">
            <div class="admin-panel-heading"><h2><i class="fas fa-bolt"></i> Quick Actions</h2></div>
            <div class="admin-quick-actions">
                <a href="schools.php"><i class="fas fa-school"></i> Manage Schools</a>
                <a href="users"><i class="fas fa-users"></i> Manage Users</a>
                <a href="announcements"><i class="fas fa-bullhorn"></i> Announcements</a>
                <a href="payments"><i class="fas fa-credit-card"></i> Payments</a>
                <a href="../super-admin/reports.php"><i class="fas fa-chart-bar"></i> Platform Reports</a>
            </div>
        </section>

<?php include '../php/includes/dashboard-end.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js"></script>
    <script src="../js/dashboard.js"></script>
</body>
</html>





