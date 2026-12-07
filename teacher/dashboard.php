<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/db_connection.php';
require_once __DIR__ . '/../php/includes/migrate.php';

// Check if user is logged in and is a teacher
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header('Location: login');
    exit;
}

// Some teacher-dashboard queries use tables created by the shared schema
// migrations. Run them before querying, not later when the page shell loads.
try {
    ensure_schema_v2($database);
    ensure_schema_v4_number_groups($database);
} catch (Throwable $e) {
    error_log('Teacher dashboard migration failed: ' . $e->getMessage());
}

$safeFetchAll = static function (string $sql, array $params = []) use ($database): array {
    try {
        return $database->fetchAll($sql, $params);
    } catch (Throwable $e) {
        error_log('Teacher dashboard data query failed: ' . $e->getMessage());
        return [];
    }
};

// Fetch teacher's assigned learners (children whose parent_id is linked to this teacher)
// For now, we'll show all learners
$learners = $safeFetchAll("
    SELECT u.*,
           (SELECT COUNT(*) FROM progress p WHERE p.user_id = u.user_id AND p.completed = 1) as completed_activities,
           (SELECT SUM(p.stars_earned) FROM progress p WHERE p.user_id = u.user_id) as total_stars,
           (SELECT COUNT(*) FROM student_assignments sa JOIN assignments a ON sa.assignment_id = a.assignment_id WHERE sa.student_id = u.user_id AND a.teacher_id = ? AND sa.status = 'completed') as completed_assignments,
           (SELECT COUNT(*) FROM student_assignments sa JOIN assignments a ON sa.assignment_id = a.assignment_id WHERE sa.student_id = u.user_id AND a.teacher_id = ? AND sa.status IN ('pending','in_progress')) as pending_assignments
    FROM users u
    WHERE u.role = 'learner' AND (
        (u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR
        (u.school_id = ? AND EXISTS (
            SELECT 1 FROM class_enrollments ce JOIN classes tc ON tc.class_id = ce.class_id
            WHERE ce.student_id = u.user_id AND tc.teacher_id = ? AND tc.school_id = ? AND ce.school_id = ?
        ) OR (u.school_id = ? AND EXISTS (
            SELECT 1 FROM student_access_codes sac WHERE sac.student_id = u.user_id AND sac.teacher_id = ? AND sac.is_active = 1
        )))
    )
    ORDER BY u.created_at DESC
", [$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['school_id'] ?? null, $_SESSION['school_id'] ?? null, $_SESSION['user_id'], $_SESSION['school_id'] ?? null, $_SESSION['school_id'] ?? null, $_SESSION['school_id'] ?? null, $_SESSION['user_id']]);

// Fetch module statistics
$module_stats = $safeFetchAll("
    SELECT m.module_name,
           COUNT(DISTINCT p.user_id) as active_learners,
           AVG(p.score) as avg_score
    FROM modules m
    LEFT JOIN activities a ON m.module_id = a.module_id
    LEFT JOIN progress p ON a.activity_id = p.activity_id
    LEFT JOIN users pu ON pu.user_id = p.user_id
    WHERE m.is_active = 1 AND (
        (pu.school_id IS NULL AND pu.account_origin='legacy' AND ? IS NULL) OR
        (pu.school_id = ? AND EXISTS (
            SELECT 1 FROM class_enrollments ce JOIN classes tc ON tc.class_id=ce.class_id
            WHERE ce.student_id=pu.user_id AND tc.teacher_id=? AND tc.school_id=?
        ) OR (pu.school_id = ? AND EXISTS (
            SELECT 1 FROM student_access_codes sac WHERE sac.student_id=pu.user_id AND sac.teacher_id=? AND sac.is_active=1
        )))
    )
    GROUP BY m.module_id, m.module_name
", [$_SESSION['school_id'] ?? null, $_SESSION['school_id'] ?? null, $_SESSION['user_id'], $_SESSION['school_id'] ?? null, $_SESSION['school_id'] ?? null, $_SESSION['user_id']]);

// Fetch recent activity
$recent_activity = $safeFetchAll("
    SELECT p.*, u.first_name, u.last_name, a.activity_name, m.module_name
    FROM progress p
    JOIN users u ON p.user_id = u.user_id
    JOIN activities a ON p.activity_id = a.activity_id
    JOIN modules m ON a.module_id = m.module_id
    WHERE (u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR (
        u.school_id = ? AND EXISTS (
            SELECT 1 FROM class_enrollments ce JOIN classes tc ON tc.class_id=ce.class_id
            WHERE ce.student_id=u.user_id AND tc.teacher_id=? AND tc.school_id=?
        ) OR (u.school_id = ? AND EXISTS (
            SELECT 1 FROM student_access_codes sac WHERE sac.student_id=u.user_id AND sac.teacher_id=? AND sac.is_active=1
        ))
    )
    ORDER BY p.last_attempt_at DESC
    LIMIT 10
", [$_SESSION['school_id'] ?? null, $_SESSION['school_id'] ?? null, $_SESSION['user_id'], $_SESSION['school_id'] ?? null, $_SESSION['school_id'] ?? null, $_SESSION['user_id']]);

require_once __DIR__ . '/../php/includes/lang.php';
$base_path = '../';
$dashboard_role = 'teacher';
$sidebar_active = 'dashboard';
$dashboard_page_title = 'Teacher Dashboard';
$lang_page = 'dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="dashboard-body admin-dashboard-theme">
<?php include '../php/includes/dashboard-start.php'; ?>

        <div class="admin-page-heading">
            <div>
                <h1>Teacher Dashboard</h1>
                <p>Overview of your learners and classroom activity.</p>
            </div>
            <div class="admin-quick-actions">
                <a href="learners?add=1">
                    <i class="fas fa-user-plus me-2"></i>Add Student
                </a>
                <a href="learners">
                    <i class="fas fa-users me-2"></i>Manage Learners
                </a>
                <a href="#createClassModal" data-bs-toggle="modal" data-bs-target="#createClassModal">
                    <i class="fas fa-plus-circle me-2"></i>Create Class
                </a>
                <?php if (!empty($_SESSION['school_id'])): ?>
                <a href="../school/notifications.php"><i class="fas fa-bell me-2"></i>Notifications</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (isset($_GET['success']) && $_GET['success'] === 'class_created'): ?>
            <div class="alert alert-success py-2 px-3 mb-4 text-center" style="border-radius:10px;font-size:0.9rem;border:none;max-width:700px;margin:0 auto;">
                Class created successfully.
            </div>
        <?php elseif (isset($_GET['success']) && $_GET['success'] === 'assignment_created'): ?>
            <div class="alert alert-success py-2 px-3 mb-4 text-center" style="border-radius:10px;font-size:0.9rem;border:none;max-width:700px;margin:0 auto;">
                <i class="fas fa-check-circle me-1"></i> Assignment created successfully and assigned to students.
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="admin-stat-card">
                    <span class="admin-stat-icon blue"><i class="fas fa-users"></i></span>
                    <span class="admin-stat-copy"><strong><?php echo count($learners); ?></strong><span>Total Learners</span></span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="admin-stat-card">
                    <span class="admin-stat-icon green"><i class="fas fa-check-circle"></i></span>
                    <span class="admin-stat-copy"><strong><?php
                        $from_progress = array_sum(array_column($learners, 'completed_activities'));
                        $from_assignments = array_sum(array_column($learners, 'completed_assignments'));
                        echo max($from_progress, $from_assignments);
                    ?></strong><span>Completed Activities</span></span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="admin-stat-card">
                    <span class="admin-stat-icon orange"><i class="fas fa-star"></i></span>
                    <span class="admin-stat-copy"><strong><?php echo (int) array_sum(array_column($learners, 'total_stars')); ?></strong><span>Total Stars Earned</span></span>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="admin-stat-card">
                    <span class="admin-stat-icon pink"><i class="fas fa-tasks"></i></span>
                    <span class="admin-stat-copy"><strong><?php echo count($module_stats); ?></strong><span>Active Modules</span></span>
                </div>
            </div>
        </div>

        <!-- Create Class Modal -->
        <div class="modal fade" id="createClassModal" tabindex="-1" aria-labelledby="createClassModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content admin-modal">
                    <div class="modal-header">
                        <h5 class="modal-title" id="createClassModalLabel">Create a New Class</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="POST" action="create-class">
                        <?php echo csrf_field(); ?>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="class_name" class="form-label fw-semibold" style="font-size:0.85rem;color:var(--text-dark);">Class Name</label>
                                <input type="text" class="form-control" id="class_name" name="class_name" placeholder="e.g. Standard One A" required style="border-radius:10px;">
                            </div>
                            <div class="mb-3">
                                <label for="grade_level" class="form-label fw-semibold" style="font-size:0.85rem;color:var(--text-dark);">Grade Level</label>
                                <select class="form-control" id="grade_level" name="grade_level" required style="border-radius:10px;">
                                    <option value="">-- Select Grade Level --</option>
                                    <option value="Pre-Primary 1">Pre-Primary 1</option>
                                    <option value="Pre-Primary 2">Pre-Primary 2</option>
                                    <option value="Standard 1">Standard 1</option>
                                    <option value="Standard 2">Standard 2</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="academic_year" class="form-label fw-semibold" style="font-size:0.85rem;color:var(--text-dark);">Academic Year</label>
                                <input type="number" class="form-control" id="academic_year" name="academic_year" value="2026" min="2024" max="2030" required style="border-radius:10px;">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius:50px;padding:8px 20px;font-size:0.85rem;">Cancel</button>
                            <button type="submit" class="btn btn-primary" style="background:var(--primary-blue);border:none;border-radius:50px;padding:8px 24px;font-size:0.85rem;font-weight:600;">
                                <i class="fas fa-plus-circle me-2"></i>Create Class
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

<?php include '../php/includes/dashboard-end.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js"></script>
    <script src="../js/dashboard.js"></script>
</body>
</html>
