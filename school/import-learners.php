<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';
require_once __DIR__ . '/../php/includes/SpreadsheetReader.php';
require_once __DIR__ . '/../php/learner_credentials.php';
$school=tenant_require_school_admin(); $sid=(int)$school['school_id']; $error=''; $result=''; $createdAccounts=[];
if(isset($_GET['template'])){
    $xlsx=SpreadsheetReader::generateXLSX(['username','first_name','last_name','password','phone','parent_phone'],[['','Asha','Musa','ChangeMe1234','+255700000001','+255700000002']]);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('Content-Disposition: attachment; filename="school-learners-template.xlsx"'); echo $xlsx; exit;
}
$classes=$database->fetchAll('SELECT class_id,class_name FROM classes WHERE school_id=? AND is_active=1 ORDER BY class_name',[$sid]);
if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf_require();
    $classId=filter_var($_POST['class_id']??null,FILTER_VALIDATE_INT) ?: null;
    if($classId && !$database->fetchOne('SELECT class_id FROM classes WHERE class_id=? AND school_id=? AND is_active=1',[$classId,$sid])) $error='Select an active class from this school.';
    elseif(($_FILES['roster']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || ($_FILES['roster']['size']??0)>5*1024*1024) $error='Choose an Excel or CSV roster no larger than 5 MB.';
    else {
        try{
            $name=strtolower((string)($_FILES['roster']['name']??'')); $rows=[];
            if(str_ends_with($name,'.csv')){
                $fh=fopen($_FILES['roster']['tmp_name'],'rb'); $headers=fgetcsv($fh);
                if(!$headers) throw new RuntimeException('The CSV file is empty.');
                $headers=array_map(static fn($v)=>strtolower(trim((string)$v)), $headers);
                while(($values=fgetcsv($fh))!==false){$row=[]; foreach($headers as $i=>$h)$row[$h]=trim((string)($values[$i]??'')); if(array_filter($row,static fn($v)=>$v!==''))$rows[]=$row;}
                fclose($fh);
            } elseif(str_ends_with($name,'.xlsx') || str_ends_with($name,'.xls')) $rows=SpreadsheetReader::parseFile($_FILES['roster']['tmp_name']);
            else throw new RuntimeException('Only Excel .xlsx/.xls and CSV files are supported.');
            if(!$rows) throw new RuntimeException('The roster has no learner rows.');
            if(count($rows)>500) throw new RuntimeException('Import up to 500 learners at a time.');
            $errors=[]; $seen=[];
            foreach($rows as $index=>$row){
                $rowNo=$index+2; $username=strtolower(trim((string)($row['username']??''))); $first=trim((string)($row['first_name']??'')); $last=trim((string)($row['last_name']??'')); $pass=(string)($row['password']??'');
                if($username!==''&&!preg_match('/^[a-z0-9._\/-]{3,50}$/i',$username))$errors[]="Row {$rowNo}: invalid username.";
                if($first===''||$last==='')$errors[]="Row {$rowNo}: first and last names are required.";
                if(strlen($pass)<10||!preg_match('/[A-Za-z]/',$pass)||!preg_match('/[0-9]/',$pass))$errors[]="Row {$rowNo}: password must have at least 10 characters, including a letter and a number.";
                if($username!==''&&isset($seen[$username]))$errors[]="Row {$rowNo}: duplicate username in this file.";
                if($username!=='')$seen[$username]=true;
                if($username!=='' && $database->fetchOne('SELECT user_id FROM users WHERE LOWER(username)=?',[$username]))$errors[]="Row {$rowNo}: username already exists.";
            }
            if($errors) $error=implode(' ',$errors);
            else{
                $pdo=$database->getPdo(); $pdo->beginTransaction();
                foreach($rows as $row){
                    $username=strtolower(trim((string)($row['username']??''))); if($username==='')$username=learner_next_username($database); $first=trim((string)$row['first_name']); $last=trim((string)$row['last_name']); $phone=trim((string)($row['phone']??'')); $parentPhone=trim((string)($row['parent_phone']??''));
                    $userId=$database->insert("INSERT INTO users (username,password,role,school_id,account_origin,require_password_login,first_name,last_name,phone,parent_phone,is_active) VALUES (?,?,'learner',?,'school',1,?,?,?, ?,1)",[$username,password_hash((string)$row['password'],PASSWORD_DEFAULT),$sid,$first,$last,$phone?:null,$parentPhone?:null]);
                    $database->execute("INSERT INTO school_memberships (school_id,user_id,membership_role,status) VALUES (?,?,'learner','active')",[$sid,$userId]);
                    if($classId)$database->execute('INSERT INTO class_enrollments (class_id,student_id,school_id) VALUES (?,?,?)',[$classId,$userId,$sid]);
                    tenant_audit_log('school_learners.imported','user',(int)$userId,$sid,['class_id'=>$classId]);
                    $createdAccounts[]=['name'=>$first.' '.$last,'username'=>$username];
                }
                $pdo->commit(); $result=count($rows).' learner accounts imported successfully.';
            }
        }catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack(); error_log('Learner roster import failed: '.$e->getMessage()); if(!$error)$error=$e instanceof RuntimeException?$e->getMessage():'Import failed. No learner accounts were added.';}
    }
}
?>
<?php $pageTitle='Import Learners'; $sidebar_active='members'; include __DIR__.'/layout-start.php'; ?>
<div class="admin-page-heading"><div><h1>Import Learners</h1><p>Upload a roster to create learner accounts for <?php echo htmlspecialchars($school['school_name'],ENT_QUOTES,'UTF-8'); ?>.</p></div><div class="d-flex gap-2"><a class="btn btn-outline-primary" href="?template=1"><i class="fas fa-download me-2"></i>Download Template</a><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#importLearnersModal"><i class="fas fa-file-import me-2"></i>Choose Roster</button></div></div>
<?php if($error): ?><div class="alert alert-danger admin-alert"><i class="fas fa-circle-exclamation me-2"></i><?php echo htmlspecialchars($error,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?><?php if($result): ?><div class="alert alert-success admin-alert"><i class="fas fa-circle-check me-2"></i><?php echo htmlspecialchars($result,ENT_QUOTES,'UTF-8'); ?> Learners can sign in at <a href="../learner/login.php">Learner Login</a>.</div><section class="admin-panel-card mb-4"><div class="admin-panel-heading"><h2><i class="fas fa-user-check"></i> Imported Learner Usernames</h2></div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Learner</th><th>Username</th></tr></thead><tbody><?php foreach($createdAccounts as $account): ?><tr><td><?php echo htmlspecialchars($account['name'],ENT_QUOTES,'UTF-8'); ?></td><td><span class="role-chip"><?php echo htmlspecialchars($account['username'],ENT_QUOTES,'UTF-8'); ?></span></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<div class="row g-4"><div class="col-xl-7"><section class="admin-panel-card h-100"><div class="admin-panel-heading"><h2><i class="fas fa-file-circle-check"></i> Roster Requirements</h2></div><p class="text-secondary">Upload an Excel or CSV file with these columns:</p><div class="d-flex flex-wrap gap-2 mb-3"><?php foreach(['first_name','last_name','password','username (optional)','phone','parent_phone'] as $column): ?><span class="role-chip"><?php echo htmlspecialchars($column,ENT_QUOTES,'UTF-8'); ?></span><?php endforeach; ?></div><ul class="admin-help-list"><li>Usernames must be unique; blank username cells receive an automatic username.</li><li>Passwords need at least 10 characters, including a letter and a number.</li><li>Each account is attached only to your school.</li><li>Import up to 500 learner rows at a time; file limit is 5 MB.</li></ul><div class="alert alert-light border mb-0"><i class="fas fa-lock me-2 text-primary"></i>Passwords are hashed before storage. Keep roster files private and remove them from shared computers after import.</div></section></div><div class="col-xl-5"><section class="admin-panel-card h-100"><div class="admin-panel-heading"><h2><i class="fas fa-list-check"></i> Import Process</h2></div><div class="import-step"><b>1</b><div><strong>Download template</strong><span>Use the provided Excel file to prepare learner information.</span></div></div><div class="import-step"><b>2</b><div><strong>Choose optional class</strong><span>Assign imported learners to one active class.</span></div></div><div class="import-step"><b>3</b><div><strong>Validate and import</strong><span>Review the roster and add the accounts to your school.</span></div></div></section></div></div>
<div class="modal fade" id="importLearnersModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content admin-modal"><form method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><div class="modal-header"><div><h2 class="modal-title h5">Import Learner Roster</h2><p class="text-secondary small mb-0">Accepted formats: XLSX, XLS and CSV (maximum 5 MB).</p></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Optional class assignment</label><select class="form-select mb-3" name="class_id"><option value="">Do not assign yet</option><?php foreach($classes as $c): ?><option value="<?php echo (int)$c['class_id']; ?>"><?php echo htmlspecialchars($c['class_name'],ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?></select><label class="form-label">Roster file</label><input class="form-control" type="file" name="roster" accept=".xlsx,.xls,.csv" required></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="fas fa-file-import me-2"></i>Validate and Import</button></div></form></div></div></div>
<?php if($error): ?><script>document.addEventListener('DOMContentLoaded',()=>bootstrap.Modal.getOrCreateInstance(document.getElementById('importLearnersModal')).show());</script><?php endif; ?>
<?php include __DIR__.'/layout-end.php'; ?>
