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
            $school=$database->fetchOne('SELECT school_id,school_name,school_code,status,logo_path FROM schools WHERE school_id=?',[$sid]);
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>School profile</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f4f7fb}.wrap{max-width:850px;margin:32px auto;padding:0 16px}.panel{background:#fff;padding:28px;border-radius:18px;box-shadow:0 12px 35px #1636580b}</style></head><body><main class="wrap"><a href="dashboard.php">← School dashboard</a><section class="panel mt-3"><h1 class="h3">School profile</h1><p class="text-secondary">School code: <?php echo htmlspecialchars($school['school_code']); ?></p><?php if($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?><?php if($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?><form method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><label class="form-label">School name</label><input class="form-control mb-3" name="school_name" maxlength="180" required value="<?php echo htmlspecialchars($_POST['school_name']??$school['school_name']); ?>"><label class="form-label">Registration number</label><input class="form-control mb-3" name="registration_number" maxlength="100" value="<?php echo htmlspecialchars($_POST['registration_number']??$school['registration_number']??''); ?>"><div class="row"><div class="col-md-6"><label class="form-label">Region</label><input class="form-control mb-3" name="region" maxlength="100" value="<?php echo htmlspecialchars($_POST['region']??$school['region']??''); ?>"></div><div class="col-md-6"><label class="form-label">District</label><input class="form-control mb-3" name="district" maxlength="100" value="<?php echo htmlspecialchars($_POST['district']??$school['district']??''); ?>"></div></div><label class="form-label">Address</label><input class="form-control mb-3" name="address" maxlength="255" value="<?php echo htmlspecialchars($_POST['address']??$school['address']??''); ?>"><div class="row"><div class="col-md-6"><label class="form-label">Phone</label><input class="form-control mb-3" name="phone" maxlength="40" value="<?php echo htmlspecialchars($_POST['phone']??$school['phone']??''); ?>"></div><div class="col-md-6"><label class="form-label">Email</label><input class="form-control mb-3" name="email" type="email" required value="<?php echo htmlspecialchars($_POST['email']??$school['email']??''); ?>"></div></div><label class="form-label">School logo (PNG, JPEG, WebP; max 2 MB)</label><input class="form-control mb-3" name="logo" type="file" accept="image/png,image/jpeg,image/webp"><?php if($school['logo_path']): ?><img src="../<?php echo htmlspecialchars($school['logo_path']); ?>" alt="School logo" style="max-width:120px;max-height:90px;object-fit:contain" class="mb-3 d-block"><?php endif; ?><button class="btn btn-primary">Save profile</button></form></section></main></body></html>
