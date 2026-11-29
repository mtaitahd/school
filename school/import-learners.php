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
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Import learners</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f4f7fb;color:#1c2d48}.wrap{max-width:850px;margin:32px auto;padding:0 16px}.panel{background:white;border-radius:18px;padding:28px;box-shadow:0 12px 35px #1636580b}</style></head><body><main class="wrap"><a href="dashboard.php">Back to school dashboard</a><section class="panel mt-3"><h1 class="h3">Import learners</h1><p class="text-secondary">Upload .xlsx, .xls, or .csv with these columns: username (optional; blank values receive a SMART/chil/NNN username), first_name, last_name, password, phone, parent_phone. Every imported account is attached only to your school and must use its password to sign in.</p><a class="btn btn-outline-primary mb-3" href="?template=1">Download Excel template</a><?php if($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?><?php if($result): ?><div class="alert alert-success"><?php echo htmlspecialchars($result); ?> Use the learner's listed username and the password from your roster at <a href="../learner/login.php">Learner Login</a>.</div><h2 class="h5 mt-3">Learner usernames</h2><ul><?php foreach($createdAccounts as $account): ?><li><?php echo htmlspecialchars($account['name'].' — '.$account['username']); ?></li><?php endforeach; ?></ul><?php endif; ?><form method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><label class="form-label">Optional class</label><select class="form-select mb-3" name="class_id"><option value="">Do not assign yet</option><?php foreach($classes as $c): ?><option value="<?php echo (int)$c['class_id']; ?>"><?php echo htmlspecialchars($c['class_name']); ?></option><?php endforeach; ?></select><label class="form-label">Roster file</label><input class="form-control mb-4" type="file" name="roster" accept=".xlsx,.xls,.csv" required><button class="btn btn-primary">Validate and import</button></form><div class="small text-secondary mt-4">Passwords in the roster are hashed before storage. Keep the source file private and remove it from shared computers after the import.</div></section></main></body></html>
