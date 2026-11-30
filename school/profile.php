<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';
$school = tenant_require_school_admin(); $sid = (int)$school['school_id']; $error = ''; $success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $name = trim((string)($_POST['school_name'] ?? '')); $reg = trim((string)($_POST['registration_number'] ?? '')); $region = trim((string)($_POST['region'] ?? '')); $district = trim((string)($_POST['district'] ?? '')); $address = trim((string)($_POST['address'] ?? '')); $phone = trim((string)($_POST['phone'] ?? '')); $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if ($name === '' || strlen($name)>180 || !filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a school name and a valid contact email.';
    else {
        $logoPath = $school['logo_path'];
        if (!empty($_FILES['logo']['name'])) {
            if ($_FILES['logo']['error'] !== UPLOAD_ERR_OK || $_FILES['logo']['size'] > 2*1024*1024) $error='Logo upload failed or exceeds 2 MB.';
            else {
                $finfo = new finfo(FILEINFO_MIME_TYPE); $mime = $finfo->file($_FILES['logo']['tmp_name']);
                $exts = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
                $image = @getimagesize($_FILES['logo']['tmp_name']);
                if (!isset($exts[$mime]) || !$image || $image[0] > 2500 || $image[1] > 2500) $error='Use a PNG, JPEG, or WebP image no larger than 2500 × 2500 pixels.';
                else {
                    $dir = __DIR__ . '/../uploads/schools/' . $sid;
                    if (!is_dir($dir) && !mkdir($dir,0750,true) && !is_dir($dir)) $error='Could not create the logo folder.';
                    else {
                        $filename = bin2hex(random_bytes(18)) . '.' . $exts[$mime];
                        if (!move_uploaded_file($_FILES['logo']['tmp_name'],$dir.'/'.$filename)) $error='Could not save the uploaded logo.';
                        else { $logoPath = 'uploads/schools/'.$sid.'/'.$filename; if ($school['logo_path'] && strpos($school['logo_path'],'uploads/schools/'.$sid.'/')===0) { $old=__DIR__.'/../'.$school['logo_path']; if (is_file($old)) @unlink($old); } }
                    }
                }
            }
        }
        if (!$error) {
            $database->execute('UPDATE schools SET school_name=?,registration_number=?,region=?,district=?,address=?,phone=?,email=?,logo_path=? WHERE school_id=?',[$name,$reg?:null,$region?:null,$district?:null,$address?:null,$phone?:null,$email,$logoPath,$sid]);
            tenant_audit_log('school.profile_updated', 'school', $sid, $sid);
            $success='School profile updated.';
            $school=$database->fetchOne('SELECT * FROM schools WHERE school_id=?',[$sid]);
        }
    }
}
?>
<?php $pageTitle='School Profile'; $sidebar_active='profile'; include __DIR__.'/layout-start.php'; ?>
<div class="admin-page-heading"><div><h1>School Profile</h1><p>Manage your school's public details and contact information.</p></div><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#editSchoolProfile"><i class="fas fa-pen me-2"></i>Edit Profile</button></div>
<?php if($error): ?><div class="alert alert-danger admin-alert"><i class="fas fa-circle-exclamation me-2"></i><?php echo htmlspecialchars($error,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?>
<?php if($success): ?><div class="alert alert-success admin-alert"><i class="fas fa-circle-check me-2"></i><?php echo htmlspecialchars($success,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?>
<div class="row g-4 profile-layout">
 <div class="col-xl-4"><section class="school-profile-card"><div class="school-profile-logo"><?php if(!empty($school['logo_path'])): ?><img src="../<?php echo htmlspecialchars($school['logo_path'],ENT_QUOTES,'UTF-8'); ?>" alt="School logo"><?php else: ?><i class="fas fa-school"></i><?php endif; ?></div><h2><?php echo htmlspecialchars($school['school_name'],ENT_QUOTES,'UTF-8'); ?></h2><p><?php echo htmlspecialchars($school['region']??'School workspace',ENT_QUOTES,'UTF-8'); ?></p><span class="school-status-badge status-<?php echo htmlspecialchars($school['status'],ENT_QUOTES,'UTF-8'); ?>"><i class="fas fa-circle-check"></i><?php echo htmlspecialchars(ucfirst($school['status']),ENT_QUOTES,'UTF-8'); ?></span><div class="school-code-chip"><span>School code</span><strong><?php echo htmlspecialchars($school['school_code'],ENT_QUOTES,'UTF-8'); ?></strong></div></section></div>
 <div class="col-xl-8"><section class="admin-panel-card h-100"><div class="admin-panel-heading"><h2><i class="fas fa-address-card"></i> School Information</h2></div><div class="school-profile-details">
 <?php foreach([['Registration number',$school['registration_number']??''],['Region',$school['region']??''],['District',$school['district']??''],['Address',$school['address']??''],['Phone',$school['phone']??''],['Email',$school['email']??'']] as [$label,$value]): ?><div class="school-profile-detail"><span><?php echo htmlspecialchars($label,ENT_QUOTES,'UTF-8'); ?></span><strong><?php echo htmlspecialchars($value!==''?$value:'Not provided',ENT_QUOTES,'UTF-8'); ?></strong></div><?php endforeach; ?>
 </div><div class="mt-4"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#editSchoolProfile"><i class="fas fa-pen me-2"></i>Update School Details</button></div></section></div>
</div>
<div class="modal fade" id="editSchoolProfile" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content admin-modal"><form method="post" enctype="multipart/form-data"><div class="modal-header"><div><h2 class="modal-title h5">Edit School Profile</h2><p class="text-secondary mb-0 small">Update your school's identity and contact details.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><?php echo csrf_field(); ?><div class="row g-3">
 <div class="col-md-6"><label class="form-label">School name</label><input class="form-control" name="school_name" maxlength="180" required value="<?php echo htmlspecialchars($_POST['school_name']??$school['school_name'],ENT_QUOTES,'UTF-8'); ?>"></div>
 <div class="col-md-6"><label class="form-label">Registration number</label><input class="form-control" name="registration_number" maxlength="100" value="<?php echo htmlspecialchars($_POST['registration_number']??$school['registration_number']??'',ENT_QUOTES,'UTF-8'); ?>"></div>
 <div class="col-md-6"><label class="form-label">Region</label><input class="form-control" name="region" maxlength="100" value="<?php echo htmlspecialchars($_POST['region']??$school['region']??'',ENT_QUOTES,'UTF-8'); ?>"></div>
 <div class="col-md-6"><label class="form-label">District</label><input class="form-control" name="district" maxlength="100" value="<?php echo htmlspecialchars($_POST['district']??$school['district']??'',ENT_QUOTES,'UTF-8'); ?>"></div>
 <div class="col-12"><label class="form-label">Address</label><input class="form-control" name="address" maxlength="255" value="<?php echo htmlspecialchars($_POST['address']??$school['address']??'',ENT_QUOTES,'UTF-8'); ?>"></div>
 <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone" maxlength="40" value="<?php echo htmlspecialchars($_POST['phone']??$school['phone']??'',ENT_QUOTES,'UTF-8'); ?>"></div>
 <div class="col-md-6"><label class="form-label">Contact email</label><input class="form-control" name="email" type="email" required value="<?php echo htmlspecialchars($_POST['email']??$school['email']??'',ENT_QUOTES,'UTF-8'); ?>"></div>
 <div class="col-12"><label class="form-label">School logo <span class="text-secondary">(PNG, JPEG or WebP, max 2 MB)</span></label><input class="form-control" name="logo" type="file" accept="image/png,image/jpeg,image/webp"></div>
 </div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Changes</button></div></form></div></div></div>
<?php if($error): ?><script>document.addEventListener('DOMContentLoaded',()=>bootstrap.Modal.getOrCreateInstance(document.getElementById('editSchoolProfile')).show());</script><?php endif; ?>
<?php include __DIR__.'/layout-end.php'; ?>
