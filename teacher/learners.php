<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/db_connection.php';
require_once __DIR__ . '/../php/includes/migrate.php';
require_once __DIR__ . '/../php/claim_code_generator.php';
require_once __DIR__ . '/../php/sms_service.php';

// Check if user is logged in and is a teacher
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header('Location: login');
    exit;
}

sec_require_rate_limit();
try {
    ensure_schema_v2($database);
    ensure_schema_v4_number_groups($database);
} catch (Throwable $e) {
    error_log('Teacher learners page migration failed: ' . $e->getMessage());
}
$newLearnerCredentials = $_SESSION['new_learner_credentials'] ?? null;
unset($_SESSION['new_learner_credentials']);

$teacher_id = $_SESSION['user_id'];
$school_id = !empty($_SESSION['school_id']) ? (int)$_SESSION['school_id'] : null;

$classes = $database->fetchAll(
    "SELECT * FROM classes WHERE teacher_id = ? AND is_active = 1 AND (school_id = ? OR (school_id IS NULL AND ? IS NULL)) ORDER BY class_name",
    [$teacher_id, $school_id, $school_id]
);

// Handle regenerate code action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'regenerate_code') {
    csrf_require();
    $student_id = intval($_POST['student_id']);
    $codeGenerator = new ClaimCodeGenerator();

    try {
        $ownedStudent = $database->fetchOne("SELECT u.user_id FROM users u WHERE u.user_id=? AND u.role='learner' AND ((u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR (u.school_id=? AND (EXISTS (SELECT 1 FROM class_enrollments ce JOIN classes c ON c.class_id=ce.class_id WHERE ce.student_id=u.user_id AND c.teacher_id=? AND c.school_id=u.school_id AND ce.school_id=u.school_id) OR EXISTS (SELECT 1 FROM student_access_codes sac WHERE sac.student_id=u.user_id AND sac.teacher_id=? AND sac.is_active=1))))", [$student_id,$school_id,$school_id,$teacher_id,$teacher_id]);
        if (!$ownedStudent) throw new RuntimeException('Learner is outside this school.');
        $new_code = $codeGenerator->regenerateCode($student_id);
        $success = "Claim code regenerated successfully: $new_code";
    } catch (Exception $e) {
        $error = "Failed to regenerate claim code: " . $e->getMessage();
    }
}

// Handle update learner action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_learner') {
    csrf_require();
    $student_id = intval($_POST['student_id']);
    $fullname = trim($_POST['fullname'] ?? '');
    $age = intval($_POST['age'] ?? 0);
    $gender = trim($_POST['gender'] ?? '');
    $parent_phone = trim($_POST['parent_phone'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    $assignedStudent = $database->fetchOne("SELECT u.user_id FROM users u WHERE u.user_id=? AND u.role='learner' AND ((u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR (u.school_id=? AND (EXISTS (SELECT 1 FROM class_enrollments ce JOIN classes c ON c.class_id=ce.class_id WHERE ce.student_id=u.user_id AND c.teacher_id=? AND c.school_id=u.school_id AND ce.school_id=u.school_id) OR EXISTS (SELECT 1 FROM student_access_codes sac WHERE sac.student_id=u.user_id AND sac.teacher_id=? AND sac.is_active=1))))", [$student_id,$school_id,$school_id,$teacher_id,$teacher_id]);
    if (!$assignedStudent) {
        $error = 'This learner is not assigned to your classes.';
    } elseif (!empty($fullname)) {
        $nameParts = explode(' ', $fullname, 2);
        $first_name = $nameParts[0];
        $last_name = $nameParts[1] ?? '';
        $sql = "UPDATE users SET first_name = ?, last_name = ?, age = ?, gender = ?, parent_phone = ?, is_active = ? WHERE user_id = ? AND (school_id = ? OR (school_id IS NULL AND ? IS NULL))";
        $params = [$first_name, $last_name, $age, $gender, $parent_phone, $is_active, $student_id, $school_id, $school_id];

        if ($database->execute($sql, $params)) {
            $success = "Learner information updated successfully!";
        } else {
            $error = "Failed to update learner information.";
        }
    } else {
            $error = "Full name is required.";
    }
}

// Handle resend SMS action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'resend_sms') {
    csrf_require();
    $student_id = intval($_POST['student_id']);

    $student = $database->fetchOne("SELECT u.claim_code,u.parent_phone,u.first_name FROM users u WHERE u.user_id=? AND u.role='learner' AND ((u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR (u.school_id=? AND (EXISTS (SELECT 1 FROM class_enrollments ce JOIN classes c ON c.class_id=ce.class_id WHERE ce.student_id=u.user_id AND c.teacher_id=? AND c.school_id=u.school_id AND ce.school_id=u.school_id) OR EXISTS (SELECT 1 FROM student_access_codes sac WHERE sac.student_id=u.user_id AND sac.teacher_id=? AND sac.is_active=1))))", [$student_id,$school_id,$school_id,$teacher_id,$teacher_id]);

    if ($student && $student['claim_code'] && $student['parent_phone']) {
        try {
            $smsService = new SmsService();
            $message = "Kona Ya Hisabati: Your child account has been created. Use this claim code to connect your child to your parent dashboard: " . $student['claim_code'];
            $smsResult = $smsService->sendSMS($student['parent_phone'], $message, 'parent_link', 'parent', $student_id);

            if ($smsResult['success']) {
                $response = ['ok' => true, 'message' => 'Message sent'];
            } else {
                $errMsg = $smsResult['message'] ?? 'Unknown error';
                $response = ['ok' => false, 'message' => 'Message not sent: ' . $errMsg];
            }
        } catch (Exception $e) {
            $response = ['ok' => false, 'message' => 'Message not sent: ' . $e->getMessage()];
        }
    } else {
        $response = ['ok' => false, 'message' => 'Student has no claim code or parent phone number'];
    }

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }

    if ($response['ok']) {
        $success = $response['message'];
    } else {
        $error = $response['message'];
    }
}

// Pagination
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$totalLearners = $database->fetchOne("SELECT COUNT(*) as c FROM users u WHERE role = 'learner' AND ((u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR (u.school_id=? AND (EXISTS (SELECT 1 FROM class_enrollments ce JOIN classes c ON c.class_id=ce.class_id WHERE ce.student_id=u.user_id AND c.teacher_id=? AND c.school_id=? AND ce.school_id=u.school_id) OR EXISTS (SELECT 1 FROM student_access_codes sac WHERE sac.student_id=u.user_id AND sac.teacher_id=? AND sac.is_active=1))))", [$school_id,$school_id,$teacher_id,$school_id,$teacher_id]);
$totalRows = (int)($totalLearners['c'] ?? 0);
$totalPages = max(1, ceil($totalRows / $perPage));

// Fetch teacher's assigned learners (paginated, optimized with LEFT JOINs)
$learners = $database->fetchAll("
    SELECT u.*,
           COALESCE(p.completed_count, 0) as completed_activities,
           COALESCE(p.total_stars, 0) as total_stars,
           COALESCE(sa.avg_score, 0) as avg_assignment_score,
           COALESCE(sa.completed_count, 0) as completed_assignments,
           COALESCE(sa.total_count, 0) as total_assignments
    FROM users u
    LEFT JOIN (
        SELECT user_id, COUNT(*) as completed_count, SUM(stars_earned) as total_stars
        FROM progress WHERE completed = 1 GROUP BY user_id
    ) p ON p.user_id = u.user_id
    LEFT JOIN (
        SELECT student_id,
               ROUND(AVG(CASE WHEN score IS NOT NULL THEN score END), 0) as avg_score,
               SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count,
               COUNT(*) as total_count
        FROM student_assignments GROUP BY student_id
    ) sa ON sa.student_id = u.user_id
    WHERE u.role = 'learner' AND ((u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR (u.school_id=? AND (EXISTS (SELECT 1 FROM class_enrollments ce JOIN classes c ON c.class_id=ce.class_id WHERE ce.student_id=u.user_id AND c.teacher_id=? AND c.school_id=? AND ce.school_id=u.school_id) OR EXISTS (SELECT 1 FROM student_access_codes sac WHERE sac.student_id=u.user_id AND sac.teacher_id=? AND sac.is_active=1))))
    ORDER BY u.created_at DESC
    LIMIT $perPage OFFSET $offset
", [$school_id,$school_id,$teacher_id,$school_id,$teacher_id]);

// Fetch learner details if editing
$editing_learner = null;
if (isset($_GET['edit'])) {
    $learner_id = intval($_GET['edit']);
    $editing_learner = $database->fetchOne("
        SELECT u.* FROM users u WHERE u.user_id = ? AND role = 'learner' AND ((u.school_id IS NULL AND u.account_origin='legacy' AND ? IS NULL) OR (u.school_id=? AND (EXISTS (SELECT 1 FROM class_enrollments ce JOIN classes c ON c.class_id=ce.class_id WHERE ce.student_id=u.user_id AND c.teacher_id=? AND c.school_id=? AND ce.school_id=u.school_id) OR EXISTS (SELECT 1 FROM student_access_codes sac WHERE sac.student_id=u.user_id AND sac.teacher_id=? AND sac.is_active=1))))
    ", [$learner_id,$school_id,$school_id,$teacher_id,$school_id,$teacher_id]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Learners Progress - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="dashboard-body admin-dashboard-theme">
    <?php
    require_once __DIR__ . '/../php/includes/lang.php';
    $base_path = '../';
    $dashboard_role = 'teacher';
    $sidebar_active = 'learners';
    $lang_page = 'learners.php';
    include '../php/includes/dashboard-start.php';
    ?>


    <div class="d-flex flex-wrap justify-content-between align-items-center mb-30 gap-3">
        <div>
            <h1 class="activity-title mb-0">Learners Progress</h1>
            <p class="activity-instruction mb-0">Monitor learner performance and manage students</p>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="import-students" class="btn-child btn-child-secondary">
                <i class="fas fa-file-import me-2"></i>Import
            </a>
            <button type="button" class="btn-child btn-child-primary" onclick="openModal('addStudentModal')">
                <i class="fas fa-user-plus me-2"></i>Add Student
            </button>
        </div>
    </div>

    <?php if (isset($_GET['success']) && !$newLearnerCredentials): ?>
        <script>
            Swal.fire({
                icon: 'success',
                title: 'Student Created',
                text: 'Student created successfully.',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 5000,
                timerProgressBar: true
            });
        </script>
    <?php endif; ?>
    <?php if ($newLearnerCredentials): ?>
        <section class="dashboard-card mb-30" aria-labelledby="learnerCredentialsHeading">
            <div class="dashboard-card-header">
                <div class="dashboard-card-icon" style="background:var(--primary-green);"><i class="fas fa-key"></i></div>
                <h2 class="dashboard-card-title" id="learnerCredentialsHeading">Learner login details</h2>
            </div>
            <div style="padding:20px;">
                <p>Give these details to the learner or their parent now. The temporary password is shown only once.</p>
                <p><strong>Learner:</strong> <?php echo htmlspecialchars($newLearnerCredentials['name'], ENT_QUOTES, 'UTF-8'); ?></p>
                <p><strong>Username:</strong> <code><?php echo htmlspecialchars($newLearnerCredentials['username'], ENT_QUOTES, 'UTF-8'); ?></code></p>
                <p><strong>Initial password:</strong> <code><?php echo htmlspecialchars($newLearnerCredentials['password'], ENT_QUOTES, 'UTF-8'); ?></code></p>
                <p><strong>Parent claim code:</strong> <code><?php echo htmlspecialchars($newLearnerCredentials['claim_code'], ENT_QUOTES, 'UTF-8'); ?></code></p>
                <a class="btn-child btn-child-primary" href="../learner/login.php">Open learner login</a>
            </div>
        </section>
    <?php endif; ?>
    <?php if (isset($_GET['error'])): ?>
        <?php $errs = ['missing_fields' => 'Enter a valid name, age, and gender. Check that each name is no more than 50 characters.', 'username_exists' => 'Username already exists.', 'duplicate_name' => 'A learner with that name already exists. Username: ' . ($_GET['existing'] ?? ''), 'invalid_class' => 'Choose a class assigned to your account.', 'create_failed' => 'Student could not be created. Check the form and try again.']; ?>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: <?php echo json_encode($errs[$_GET['error']] ?? 'An error occurred.'); ?>,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 5000,
                timerProgressBar: true
            });
        </script>
    <?php endif; ?>

    <?php if (isset($_GET['sms_error'])): ?>
        <script>
            Swal.fire({
                icon: 'warning',
                title: 'Notice',
                text: <?php echo json_encode($_GET['sms_error']); ?>,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 7000,
                timerProgressBar: true
            });
        </script>
    <?php endif; ?>

    <?php if (isset($success)): ?>
        <script>
            Swal.fire({
                icon: 'success',
                title: 'Message Sent',
                text: <?php echo json_encode($success); ?>,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 5000,
                timerProgressBar: true
            });
        </script>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Message Not Sent',
                text: <?php echo json_encode($error); ?>,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 7000,
                timerProgressBar: true
            });
        </script>
    <?php endif; ?>


    <!-- Learners List -->
    <div class="dashboard-card mb-30">
        <div class="dashboard-card-header">
            <div class="dashboard-card-icon" style="background: var(--primary-green);">
                <i class="fas fa-child"></i>
            </div>
            <h3 class="dashboard-card-title">All Learners</h3>
        </div>
        <?php if (empty($learners)): ?>
            <p class="text-center activity-instruction">No learners registered yet.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--background-light);">
                            <th style="padding: 15px; text-align: left; border-bottom: 2px solid var(--primary-blue);">Name</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Claim Code</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Parent Status</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Activities</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Stars</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Assignments</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Avg Score</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Joined</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid var(--primary-blue);">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($learners as $learner): ?>
                            <tr style="border-bottom: 1px solid #eee;">
                                <td style="padding: 15px;">
                                    <strong><?php echo htmlspecialchars($learner['first_name'] . ' ' . $learner['last_name']); ?></strong>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <?php if ($learner['claim_code']): ?>
                                        <code style="background: var(--background-light); padding: 5px 10px; border-radius: 5px; font-weight: 600; color: var(--primary-blue);">
                                            <?php echo htmlspecialchars($learner['claim_code']); ?>
                                        </code>
                                    <?php else: ?>
                                        <span style="color: var(--text-light);">No code</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <?php if ($learner['parent_claimed']): ?>
                                        <span style="font-weight:600;color:var(--primary-green);">
                                            <i class="fas fa-check-circle me-1"></i>Claimed
                                        </span>
                                    <?php else: ?>
                                        <span style="font-weight:600;color:var(--primary-orange);">
                                            <i class="fas fa-clock me-1"></i>Not Claimed
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <span style="font-weight:600;"><?php echo $learner['completed_activities']; ?></span>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <span style="font-weight:600;">
                                        <i class="fas fa-star me-1" style="color:var(--primary-yellow-dark);"></i><?php echo $learner['total_stars']; ?>
                                    </span>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <span style="font-weight:600;">
                                        <?php echo $learner['completed_assignments'] ?? 0; ?>/<?php echo $learner['total_assignments'] ?? 0; ?>
                                    </span>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <span style="font-weight:600;color:<?php echo ($learner['avg_assignment_score'] ?? 0) >= 70 ? 'var(--primary-green)' : (($learner['avg_assignment_score'] ?? 0) >= 40 ? 'var(--primary-orange)' : 'var(--primary-red)'); ?>;">
                                        <?php echo $learner['avg_assignment_score'] ?? '&mdash;'; ?>%
                                    </span>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <?php echo date('M d, Y', strtotime($learner['created_at'])); ?>
                                </td>
                                <td style="padding: 15px; text-align: center;">
                                    <div style="display: flex; gap: 5px; justify-content: center; flex-wrap: wrap;">
                                        <button type="button" class="btn-child btn-child-warning" style="min-height: 35px; min-width: 35px; font-size: 0.85rem;"
                                                onclick="openEditLearnerModal(<?php echo $learner['user_id']; ?>,
                                                    '<?php echo htmlspecialchars($learner['first_name'], ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($learner['last_name'], ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($learner['username'], ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($learner['parent_phone'] ?? '', ENT_QUOTES); ?>',
                                                    <?php echo $learner['is_active'] ? 'true' : 'false'; ?>,
                                                    <?php echo (int)($learner['age'] ?? 0); ?>,
                                                    '<?php echo htmlspecialchars($learner['gender'] ?? '', ENT_QUOTES); ?>')"
                                                title="Edit Learner">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <?php if ($learner['claim_code']): ?>
                                            <button class="btn-child btn-child-info" style="min-height: 35px; min-width: 35px; font-size: 0.85rem;" onclick="copyCode('<?php echo htmlspecialchars($learner['claim_code']); ?>')" title="Copy Code">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                            <form method="POST" style="display: inline;" class="regenerate-code-form">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="regenerate_code">
                                                <input type="hidden" name="student_id" value="<?php echo $learner['user_id']; ?>">
                                                <button type="button" class="btn-child btn-child-warning btn-regenerate-code" style="min-height: 35px; min-width: 35px; font-size: 0.85rem;" title="Regenerate Code">
                                                    <i class="fas fa-sync-alt"></i>
                                                </button>
                                            </form>
                                            <?php if ($learner['parent_phone']): ?>
                                                <form method="POST" style="display: inline;" class="resend-sms-form">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="resend_sms">
                                                    <input type="hidden" name="student_id" value="<?php echo $learner['user_id']; ?>">
                                                    <button type="button" class="btn-child btn-child-primary btn-resend-sms" style="min-height: 35px; min-width: 35px; font-size: 0.85rem;" title="Send SMS Again">
                                                        <i class="fas fa-sms"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <button class="btn-child btn-child-primary" style="min-height: 35px; min-width: 35px; font-size: 0.85rem;" onclick="viewLearnerDetails(<?php echo $learner['user_id']; ?>)" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; padding:15px 0; flex-wrap:wrap; gap:10px;">
                <span style="color:var(--text-light); font-size:0.9rem;">Showing <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalRows); ?> of <?php echo $totalRows; ?> learners</span>
                <div style="display:flex; gap:5px; flex-wrap:wrap;">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>" class="btn-child btn-child-secondary" style="padding:6px 14px; font-size:0.85rem;"><i class="fas fa-chevron-left me-1"></i>Prev</a>
                    <?php endif; ?>
                    <?php
                    $startPage = max(1, $page - 3);
                    $endPage = min($totalPages, $page + 3);
                    for ($p = $startPage; $p <= $endPage; $p++): ?>
                        <a href="?page=<?php echo $p; ?>" class="btn-child <?php echo $p === $page ? 'btn-child-primary' : 'btn-child-secondary'; ?>" style="padding:6px 12px; font-size:0.85rem;"><?php echo $p; ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page + 1; ?>" class="btn-child btn-child-secondary" style="padding:6px 14px; font-size:0.85rem;">Next<i class="fas fa-chevron-right ms-1"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Add Student Modal -->
    <div id="addStudentModal" class="kona-modal-overlay" aria-hidden="true">
        <div class="kona-modal" role="dialog" aria-labelledby="addStudentTitle">
            <div class="kona-modal-header">
                <h3 id="addStudentTitle"><i class="fas fa-user-plus me-2"></i>Add Student</h3>
                <button type="button" class="kona-modal-close" data-modal-close aria-label="Close">&times;</button>
            </div>
            <form method="POST" action="student-actions">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_student">
                <input type="hidden" name="redirect" value="learners">
                <div class="kona-modal-body">
                    <?php if (!empty($classes)): ?>
                    <div class="form-group-child">
                        <label class="form-label-child">Class (optional)</label>
                        <select class="form-control-child" name="class_id">
                            <option value="">-- No class --</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo (int)$class['class_id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <div class="form-group-child">
                        <label class="form-label-child">FULLNAME *</label>
                        <input type="text" class="form-control-child" name="fullname" required placeholder="e.g. John Doe" autocomplete="off">
                    </div>
                    <div class="row-child">
                        <div class="col-child-2">
                            <div class="form-group-child">
                                <label class="form-label-child">AGE *</label>
                                <input type="number" class="form-control-child" name="age" required min="1" max="120">
                            </div>
                        </div>
                        <div class="col-child-2">
                            <div class="form-group-child">
                                <label class="form-label-child">GENDER *</label>
                                <select class="form-control-child" name="gender" required>
                                    <option value="">-- Select --</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="form-group-child">
                        <label class="form-label-child">Parent Phone Number</label>
                        <input type="text" class="form-control-child" name="parent_phone" placeholder="+255XXXXXXXXX">
                        <small style="color:var(--text-light);">Parent will receive SMS with claim code to link their child</small>
                    </div>
                </div>
                <div class="kona-modal-footer">
                    <button type="button" class="btn-child btn-child-secondary" data-modal-close>Cancel</button>
                    <button type="submit" class="btn-child btn-child-primary"><i class="fas fa-save me-2"></i>Create Student</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Learner Modal -->
    <div id="editLearnerModal" class="kona-modal-overlay" aria-hidden="true">
        <div class="kona-modal" role="dialog" aria-labelledby="editLearnerTitle">
            <div class="kona-modal-header">
                <h3 id="editLearnerTitle"><i class="fas fa-edit me-2"></i>Edit Learner</h3>
                <button type="button" class="kona-modal-close" data-modal-close aria-label="Close">&times;</button>
            </div>
            <form method="POST" action="">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update_learner">
                <input type="hidden" name="student_id" id="edit_student_id">
                <div class="kona-modal-body">
                    <div class="form-group-child">
                        <label class="form-label-child">FULLNAME</label>
                        <input type="text" class="form-control-child" name="fullname" id="edit_fullname" required placeholder="e.g. John Doe">
                    </div>
                    <div class="row-child">
                        <div class="col-child-2">
                            <div class="form-group-child">
                                <label class="form-label-child">AGE</label>
                                <input type="number" class="form-control-child" name="age" id="edit_age" min="1" max="120">
                            </div>
                        </div>
                        <div class="col-child-2">
                            <div class="form-group-child">
                                <label class="form-label-child">GENDER</label>
                                <select class="form-control-child" name="gender" id="edit_gender">
                                    <option value="">-- Select --</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="form-group-child">
                        <label class="form-label-child">Parent Phone Number</label>
                        <input type="text" class="form-control-child" name="parent_phone" id="edit_parent_phone" placeholder="+255XXXXXXXXX">
                    </div>
                    <div class="form-group-child">
                        <label class="form-label-child">
                            <input type="checkbox" name="is_active" id="edit_is_active">
                            Active Account
                        </label>
                    </div>
                </div>
                <div class="kona-modal-footer">
                    <button type="button" class="btn-child btn-child-secondary" data-modal-close>Cancel</button>
                    <button type="submit" class="btn-child btn-child-primary"><i class="fas fa-save me-2"></i>Update Learner</button>
                </div>
            </form>
        </div>
    </div>

    <?php include '../php/includes/dashboard-end.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js"></script>
    <script src="../js/modals.js"></script>
    <script src="../js/dashboard.js"></script>
    <script>
        <?php if (!empty($_GET['add'])): ?>document.addEventListener('DOMContentLoaded', function(){ openModal('addStudentModal'); });<?php endif; ?>
        function viewLearnerDetails(learnerId) {
            fetch('../api/check-student-subscription.php?student_id=' + learnerId)
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.active) {
                        window.location.href = '../parent/child-progress?child_id=' + learnerId;
                    } else {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Subscription Required',
                            html: data.message + '<br><br><a href="../payment" class="btn-child btn-child-primary" style="display:inline-flex;padding:8px 25px;">Go to Payment</a>',
                            showConfirmButton: true,
                            confirmButtonText: 'OK',
                            confirmButtonColor: 'var(--primary-blue)'
                        });
                    }
                })
                .catch(function() {
                    window.location.href = '../parent/child-progress?child_id=' + learnerId;
                });
        }

        function copyCode(code) {
            navigator.clipboard.writeText(code).then(function() {
                alert('Claim code copied to clipboard: ' + code);
            }, function(err) {
                alert('Failed to copy code: ' + err);
            });
        }

        function openEditLearnerModal(studentId, firstName, lastName, username, parentPhone, isActive, age, gender) {
            document.getElementById('edit_student_id').value = studentId;
            document.getElementById('edit_fullname').value = (firstName + ' ' + lastName).trim();
            document.getElementById('edit_age').value = age || '';
            document.getElementById('edit_gender').value = gender || '';
            document.getElementById('edit_parent_phone').value = parentPhone;
            document.getElementById('edit_is_active').checked = isActive;
            openModal('editLearnerModal');
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.btn-resend-sms').forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    var form = this.closest('.resend-sms-form');
                    Swal.fire({
                        title: 'Send SMS?',
                        text: 'Send claim code to parent again?',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: 'var(--primary-blue)',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="fas fa-sms me-1"></i> Yes, send SMS',
                        cancelButtonText: 'Cancel',
                        showLoaderOnConfirm: true,
                        preConfirm: function() {
                            return fetch(window.location.href, {
                                method: 'POST',
                                headers: {'X-Requested-With': 'XMLHttpRequest'},
                                body: new FormData(form)
                            }).then(function(res) {
                                return res.json();
                            }).then(function(data) {
                                if (!data.ok) {
                                    Swal.showValidationMessage(data.message);
                                }
                                return data;
                            }).catch(function() {
                                Swal.showValidationMessage('Request failed');
                            });
                        },
                        allowOutsideClick: function() { return !Swal.isLoading(); }
                    }).then(function(result) {
                        if (result.value) {
                            Swal.fire({
                                icon: result.value.ok ? 'success' : 'error',
                                title: result.value.ok ? 'Message Sent' : 'Message Not Sent',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 4000,
                                timerProgressBar: true
                            });
                        }
                    });
                });
            });
            document.querySelectorAll('.btn-regenerate-code').forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    var form = this.closest('.regenerate-code-form');
                    Swal.fire({
                        title: 'Regenerate Code?',
                        text: 'The old claim code will no longer work. Are you sure?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#e6a800',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="fas fa-sync-alt me-1"></i> Yes, regenerate',
                        cancelButtonText: 'Cancel'
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                });
            });
        });
    </script>
</body>
</html>




