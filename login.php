<?php
require_once __DIR__ . '/php/includes/session.php';
require_once __DIR__ . '/php/includes/security.php';
require_once __DIR__ . '/php/includes/csrf.php';
require_once __DIR__ . '/php/includes/auth.php';
require_once __DIR__ . '/php/db_connection.php';

sec_require_rate_limit();
sec_send_headers();

// Get role from URL parameter
$requested_role = isset($_GET['role']) ? $_GET['role'] : '';

if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin') {
    sec_session_destroy();
    header('Location: login.php?access=admin-role-disabled');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $requested_role === 'parent') {
    header('Location: parent/login');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $requested_role === 'teacher') {
    header('Location: teacher/login');
    exit;
}

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];
    if ($role === 'teacher') {
        header('Location: teacher/dashboard');
    } elseif ($role === 'parent') {
        header('Location: parent/dashboard');
    } elseif ($role === 'super_admin') {
        header('Location: super-admin/dashboard');
    } elseif ($role === 'school_admin') {
        header('Location: school/dashboard');
    } elseif ($role === 'learner') {
        header('Location: learner/dashboard');
    } else {
        header('Location: index');
    }
    exit;
}

$error = ($_GET['access'] ?? '') === 'admin-role-disabled'
    ? 'The legacy Admin role no longer has platform access. Please use a Super Admin account.'
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $username = strtolower(trim($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } elseif (!sec_login_rate_limit($username)) {
        $error = 'Too many login attempts. Please try again in 15 minutes.';
    } else {
        // Check database for user
        $user = $database->fetchOne(
            "SELECT * FROM users WHERE LOWER(username) = LOWER(?) AND is_active = 1",
            [$username]
        );

        $schoolReady = true;
        if ($user && !empty($user['school_id'])) {
            $school = $database->fetchOne("SELECT school_id FROM schools WHERE school_id = ? AND status = 'active'", [(int)$user['school_id']]);
            $membership = $school ? $database->fetchOne("SELECT membership_id FROM school_memberships WHERE school_id = ? AND user_id = ? AND membership_role = ? AND status = 'active'", [$school['school_id'], $user['user_id'], $user['role']]) : null;
            $schoolReady = (bool)($school && $membership);
        }

        if ($user && $schoolReady && password_verify($password, $user['password'])) {
            if ($user['role'] === 'admin') {
                $error = 'This legacy Admin account no longer has platform access. Please use a Super Admin account.';
            } else {
                sec_clear_login_rate_limit($username);
                auth_login($user);

                // Redirect based on role
                if ($user['role'] === 'teacher') {
                    header('Location: teacher/dashboard');
                } elseif ($user['role'] === 'parent') {
                    header('Location: parent/dashboard');
                } elseif ($user['role'] === 'super_admin') {
                    header('Location: super-admin/dashboard');
                } elseif ($user['role'] === 'school_admin') {
                    header('Location: school/dashboard');
                } elseif ($user['role'] === 'learner') {
                    header('Location: learner/dashboard');
                } else {
                    header('Location: index');
                }
                exit;
            }
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="auth-page auth-split-page">
<?php
$auth_base = '';
include 'php/includes/auth-split-start.php';
?>
            <header class="auth-form-header">
                <h1 class="auth-form-title">Login</h1>
                <?php if ($requested_role === 'teacher'): ?>
                    <p class="auth-form-subtitle">Teacher account &mdash; enter your credentials to access your dashboard</p>
                <?php elseif ($requested_role === 'parent'): ?>
                    <p class="auth-form-subtitle">Parent account &mdash; enter your credentials to access your dashboard</p>
                <?php else: ?>
                    <p class="auth-form-subtitle">Teacher &amp; parent sign in to Kona Ya Hisabati</p>
                <?php endif; ?>
            </header>

            <?php if ($error): ?>
                <div class="alert-child alert-child-error text-center">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="auth-form">
                <?php echo csrf_field(); ?>
                <div class="form-group-child">
                    <label class="form-label-child" for="username">Username</label>
                    <div class="auth-input-wrap">
                        <span class="auth-input-icon" aria-hidden="true"><i class="fas fa-user"></i></span>
                        <input type="text"
                               class="form-control-child auth-input"
                               id="username"
                               name="username"
                               placeholder="Enter your username"
                               required
                               autocomplete="username"
                               value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group-child">
                    <label class="form-label-child" for="password">Password</label>
                    <div class="auth-input-wrap">
                        <span class="auth-input-icon" aria-hidden="true"><i class="fas fa-lock"></i></span>
                        <input type="password"
                               class="form-control-child auth-input"
                               id="password"
                               name="password"
                               placeholder="Enter your password"
                               required
                               autocomplete="current-password">
                        <button type="button" class="auth-password-toggle" data-target="password" aria-label="Show password" aria-pressed="false">
                            <i class="fas fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <div style="text-align:right;margin-bottom:15px;">
                    <a href="forgot-password.php" style="color:var(--primary-color,#4f46e5);font-size:0.875rem;text-decoration:none;">Forgot password?</a>
                </div>

                <button type="submit" class="btn-child btn-child-primary auth-submit-btn">
                    <span class="auth-btn-text"><i class="fas fa-sign-in-alt me-2"></i>Login</span>
                </button>
            </form>

            <footer class="auth-form-footer">
                <p>Don't have an account? <a href="register">Register here</a></p>
                <a href="index" class="auth-link-muted"><i class="fas fa-arrow-left"></i> Back to Home</a>
            </footer>
<?php include 'php/includes/auth-split-end.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/auth-ui.js"></script>
</body>
</html>
