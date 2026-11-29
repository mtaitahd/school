<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';
$school = tenant_require_school_admin(); $sid = (int)$school['school_id']; $error = ''; $success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require(); $action = $_POST['action'] ?? '';
    try {
        $pdo = $database->getPdo(); $pdo->beginTransaction();
        if ($action === 'create') {
            $name = trim((string)($_POST['class_name'] ?? '')); $grade = trim((string)($_POST['grade_level'] ?? '')); $year = trim((string)($_POST['academic_year'] ?? '')); $teacherId = filter_var($_POST['teacher_id'] ?? null, FILTER_VALIDATE_INT);
            $teacher = $teacherId ? $database->fetchOne("SELECT user_id FROM users WHERE user_id=? AND school_id=? AND role='teacher' AND is_active=1", [$teacherId,$sid]) : null;
            if ($name === '' || strlen($name)>100 || !$teacher) throw new InvalidArgumentException('Choose a class name and an active teacher from this school.');
            $database->insert('INSERT INTO classes (teacher_id,class_name,grade_level,academic_year,is_active,school_id) VALUES (?,?,?,?,1,?)', [$teacherId,$name,$grade ?: null,$year ?: date('Y'),$sid]);
            tenant_audit_log('school_class.created', 'class', (int)$pdo->lastInsertId(), $sid);
            $success = 'Class created and assigned to its teacher.';
        } elseif ($action === 'enroll') {
            $classId = filter_var($_POST['class_id'] ?? null, FILTER_VALIDATE_INT); $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
            $class = $classId ? $database->fetchOne('SELECT class_id FROM classes WHERE class_id=? AND school_id=? AND is_active=1', [$classId,$sid]) : null;
            $student = $studentId ? $database->fetchOne("SELECT user_id FROM users WHERE user_id=? AND school_id=? AND role='learner' AND is_active=1", [$studentId,$sid]) : null;
            if (!$class || !$student) throw new InvalidArgumentException('Choose a class and learner from this school.');
            $exists = $database->fetchOne('SELECT enrollment_id FROM class_enrollments WHERE class_id=? AND student_id=?', [$classId,$studentId]);
            if (!$exists) $database->insert('INSERT INTO class_enrollments (class_id,student_id,school_id) VALUES (?,?,?)', [$classId,$studentId,$sid]);
            if (!$exists) tenant_audit_log('school_learner.enrolled', 'class', (int)$classId, $sid, ['learner_id'=>(int)$studentId]);
            $success = $exists ? 'Learner is already in that class.' : 'Learner enrolled.';
        } elseif ($action === 'deactivate') {
            $classId = filter_var($_POST['class_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$classId || !$database->execute('UPDATE classes SET is_active=0 WHERE class_id=? AND school_id=?', [$classId,$sid])) throw new InvalidArgumentException('Class could not be updated.');
            tenant_audit_log('school_class.deactivated', 'class', (int)$classId, $sid);
            $success = 'Class deactivated.';
        } else throw new InvalidArgumentException('Invalid request.');
        $pdo->commit();
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof InvalidArgumentException) $error = $e->getMessage(); else { error_log('School class operation failed: '.$e->getMessage()); $error = 'The class operation failed. Check the database migration and try again.'; }
    }
}
$teachers = $database->fetchAll("SELECT user_id,first_name,last_name FROM users WHERE school_id=? AND role='teacher' AND is_active=1 ORDER BY first_name,last_name", [$sid]);
$learners = $database->fetchAll("SELECT user_id,first_name,last_name FROM users WHERE school_id=? AND role='learner' AND is_active=1 ORDER BY first_name,last_name", [$sid]);
$classes = $database->fetchAll("SELECT c.class_id,c.class_name,c.grade_level,c.academic_year,c.is_active,t.first_name teacher_first,t.last_name teacher_last,(SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id=c.class_id AND ce.school_id=c.school_id) learner_count FROM classes c JOIN users t ON t.user_id=c.teacher_id AND t.school_id=c.school_id WHERE c.school_id=? ORDER BY c.is_active DESC,c.class_name", [$sid]);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>School classes</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f4f7fb;color:#1b2c46}.wrap{max-width:1100px;margin:32px auto;padding:0 16px}.panel{background:#fff;border-radius:18px;padding:24px;box-shadow:0 12px 35px #1636580c}</style></head><body><main class="wrap"><div class="mb-4"><a href="dashboard.php">← School dashboard</a><h1 class="h3 mt-2">Classes and enrollment</h1><div class="text-secondary"><?php echo htmlspecialchars($school['school_name']); ?></div></div><?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?><?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?><div class="row g-3 mb-4"><div class="col-lg-6"><section class="panel h-100"><h2 class="h5">Create class</h2><?php if (!$teachers): ?><div class="alert alert-warning">Add a teacher account before creating a class.</div><?php else: ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="create"><label class="form-label">Class name</label><input class="form-control mb-3" name="class_name" maxlength="100" required><div class="row"><div class="col"><label class="form-label">Learning level</label><input class="form-control mb-3" name="grade_level" placeholder="e.g. Standard 1"></div><div class="col"><label class="form-label">Academic year</label><input class="form-control mb-3" name="academic_year" value="<?php echo date('Y'); ?>"></div></div><label class="form-label">Teacher</label><select name="teacher_id" class="form-select mb-3" required><option value="">Select teacher</option><?php foreach ($teachers as $teacher): ?><option value="<?php echo (int)$teacher['user_id']; ?>"><?php echo htmlspecialchars(trim($teacher['first_name'].' '.$teacher['last_name'])); ?></option><?php endforeach; ?></select><button class="btn btn-primary">Create class</button></form><?php endif; ?></section></div><div class="col-lg-6"><section class="panel h-100"><h2 class="h5">Enroll learner</h2><?php if (!$classes || !$learners): ?><div class="alert alert-info">Create an active class and add a learner first.</div><?php else: ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="enroll"><label class="form-label">Class</label><select name="class_id" class="form-select mb-3" required><option value="">Select class</option><?php foreach ($classes as $class): if (!$class['is_active']) continue; ?><option value="<?php echo (int)$class['class_id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option><?php endforeach; ?></select><label class="form-label">Learner</label><select name="student_id" class="form-select mb-3" required><option value="">Select learner</option><?php foreach ($learners as $learner): ?><option value="<?php echo (int)$learner['user_id']; ?>"><?php echo htmlspecialchars(trim($learner['first_name'].' '.$learner['last_name'])); ?></option><?php endforeach; ?></select><button class="btn btn-outline-primary">Enroll learner</button></form><?php endif; ?></section></div></div><section class="panel"><h2 class="h5 mb-3">School classes</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Class</th><th>Level / Year</th><th>Teacher</th><th>Learners</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($classes as $class): ?><tr><td><?php echo htmlspecialchars($class['class_name']); ?></td><td><?php echo htmlspecialchars(($class['grade_level']??'—').' / '.($class['academic_year']??'—')); ?></td><td><?php echo htmlspecialchars(trim($class['teacher_first'].' '.$class['teacher_last'])); ?></td><td><?php echo (int)$class['learner_count']; ?></td><td><?php echo $class['is_active'] ? 'Active' : 'Inactive'; ?></td><td><?php if ($class['is_active']): ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="class_id" value="<?php echo (int)$class['class_id']; ?>"><button class="btn btn-sm btn-outline-danger">Deactivate</button></form><?php endif; ?></td></tr><?php endforeach; ?><?php if (!$classes): ?><tr><td colspan="6" class="text-center text-secondary">No classes created.</td></tr><?php endif; ?></tbody></table></div></section></main></body></html>
