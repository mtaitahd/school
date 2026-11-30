<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';

tenant_require_super_admin();
$profile = $database->fetchOne('SELECT user_id,username,email,first_name,last_name,profile_image,role FROM users WHERE user_id=?', [auth_user_id()]);
if (!$profile) {
    http_response_code(404);
    exit('Profile not found.');
}
$base_path = '../';
$dashboard_role = 'admin';
$sidebar_active = 'profile';
$dashboard_page_title = 'Profile';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Profile | Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="dashboard-body admin-dashboard-theme">
<?php include '../php/includes/dashboard-start.php'; ?>

<div class="admin-page-heading">
    <div><h1>My Profile</h1><p>Manage your Super Admin account details.</p></div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#editAdminProfile"><i class="fas fa-pen me-2"></i>Edit Profile</button>
</div>

<div class="row g-4">
    <div class="col-xl-4">
        <section class="school-profile-card admin-profile-card">
            <div class="school-profile-logo">
                <?php if (!empty($profile['profile_image'])): ?><img src="../<?php echo htmlspecialchars($profile['profile_image'], ENT_QUOTES, 'UTF-8'); ?>" alt="Profile photo"><?php else: ?><i class="fas fa-user"></i><?php endif; ?>
            </div>
            <h2><?php echo htmlspecialchars(trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')) ?: $profile['username'], ENT_QUOTES, 'UTF-8'); ?></h2>
            <p><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $profile['role'])), ENT_QUOTES, 'UTF-8'); ?></p>
            <span class="admin-profile-username"><i class="fas fa-at me-1"></i><?php echo htmlspecialchars($profile['username'], ENT_QUOTES, 'UTF-8'); ?></span>
        </section>
    </div>
    <div class="col-xl-8">
        <section class="admin-panel-card h-100">
            <div class="admin-panel-heading"><h2><i class="fas fa-address-card"></i> Account Information</h2></div>
            <div class="school-profile-details">
                <div class="school-profile-detail"><span>Username</span><strong><?php echo htmlspecialchars($profile['username'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <div class="school-profile-detail"><span>Account role</span><strong><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $profile['role'])), ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <div class="school-profile-detail"><span>First name</span><strong><?php echo htmlspecialchars($profile['first_name'] ?: 'Not provided', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <div class="school-profile-detail"><span>Last name</span><strong><?php echo htmlspecialchars($profile['last_name'] ?: 'Not provided', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <div class="school-profile-detail"><span>Email address</span><strong><?php echo htmlspecialchars($profile['email'] ?: 'Not provided', ENT_QUOTES, 'UTF-8'); ?></strong></div>
            </div>
            <div class="mt-4"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#editAdminProfile"><i class="fas fa-user-pen me-2"></i>Update Profile</button></div>
        </section>
    </div>
</div>

<div class="modal fade" id="editAdminProfile" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content admin-modal"><form action="../update-profile.php" method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><div class="modal-header"><div><h2 class="modal-title h5">Edit Profile</h2><p class="text-secondary small mb-0">Update your name, email, and profile photo.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">First name</label><input class="form-control mb-3" name="first_name" value="<?php echo htmlspecialchars($profile['first_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required><label class="form-label">Last name</label><input class="form-control mb-3" name="last_name" value="<?php echo htmlspecialchars($profile['last_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required><label class="form-label">Email address</label><input class="form-control mb-3" type="email" name="email" value="<?php echo htmlspecialchars($profile['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><label class="form-label">Profile photo <span class="text-secondary">(PNG, JPG or GIF; max 2 MB)</span></label><input class="form-control" type="file" name="profile_picture" accept="image/png,image/jpeg,image/gif"></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Changes</button></div></form></div></div></div>

<?php include '../php/includes/dashboard-end.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.js"></script>
<script src="../js/dashboard.js"></script>
</body>
</html>
