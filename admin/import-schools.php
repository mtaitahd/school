<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';
require_once __DIR__ . '/../php/db_connection.php';

tenant_require_super_admin();
sec_require_rate_limit();
sec_send_headers();

$headers = [
    'school_name', 'registration_number', 'region', 'district', 'address', 'school_phone', 'school_email',
    'admin_first_name', 'admin_last_name', 'admin_email', 'admin_phone',
];

if (($_GET['download'] ?? '') === 'template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="school_admin_bulk_template.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $output = fopen('php://output', 'wb');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, $headers);
    fclose($output);
    exit;
}

$flashKey = 'bulk_school_import_result';
$flash = $_SESSION[$flashKey] ?? [];
unset($_SESSION[$flashKey]);
$createdAccounts = $flash['created'] ?? [];
$rowErrors = $flash['row_errors'] ?? [];
$error = $flash['error'] ?? '';
$importedCount = (int)($flash['imported_count'] ?? 0);

$makeSchoolCode = static function ($database): string {
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $code = 'SMC-' . strtoupper(bin2hex(random_bytes(5)));
        if (!$database->fetchOne('SELECT school_id FROM schools WHERE school_code = ? LIMIT 1', [$code])) {
            return $code;
        }
    }
    throw new RuntimeException('Could not generate a unique school code.');
};

$makeUsername = static function ($database, string $schoolName, string $schoolCode): string {
    $base = strtolower((string)preg_replace('/[^a-z0-9]+/i', '', $schoolName));
    $base = substr($base ?: 'school', 0, 30);
    $base = strlen($base) >= 3 ? $base : str_pad($base, 3, 'x');
    $suffix = strtolower(substr(preg_replace('/[^a-f0-9]/i', '', $schoolCode), -6));

    for ($attempt = 1; $attempt <= 50; $attempt++) {
        $candidate = $base . '-' . $suffix . ($attempt === 1 ? '' : '-' . $attempt);
        if (!$database->fetchOne('SELECT user_id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1', [$candidate])) {
            return $candidate;
        }
    }
    throw new RuntimeException('Could not generate a unique school administrator username.');
};

$makeTemporaryPassword = static function (): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $password = '';
    for ($i = 0; $i < 14; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $upload = $_FILES['school_file'] ?? null;

    if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = 'Choose a CSV file to import.';
    } elseif (($upload['size'] ?? 0) > 2 * 1024 * 1024) {
        $error = 'The CSV file must be smaller than 2 MB.';
    } elseif (strtolower(pathinfo($upload['name'] ?? '', PATHINFO_EXTENSION)) !== 'csv') {
        $error = 'Upload the downloaded CSV template. Excel files should be saved as CSV first.';
    } else {
        $handle = fopen($upload['tmp_name'], 'rb');
        if (!$handle) {
            $error = 'The uploaded file could not be read.';
        } else {
            $fileHeaders = fgetcsv($handle);
            if (!is_array($fileHeaders)) {
                $error = 'The CSV file is empty.';
            } else {
                $fileHeaders[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$fileHeaders[0]);
                $fileHeaders = array_map(static fn($value) => strtolower(trim((string)$value)), $fileHeaders);
                $missingHeaders = array_values(array_diff($headers, $fileHeaders));
                if ($missingHeaders) {
                    $error = 'The template is missing these columns: ' . implode(', ', $missingHeaders) . '.';
                } else {
                    $seenAdminEmails = [];
                    $rowNumber = 1;
                    while (($values = fgetcsv($handle)) !== false) {
                        $rowNumber++;
                        if (count($values) === 1 && trim((string)$values[0]) === '') continue;
                        if ($rowNumber > 201) {
                            $rowErrors[] = 'Only the first 200 data rows are allowed. Remaining rows were skipped.';
                            break;
                        }

                        $row = [];
                        foreach ($fileHeaders as $index => $column) {
                            $row[$column] = trim((string)($values[$index] ?? ''));
                        }
                        $schoolName = $row['school_name'] ?? '';
                        $schoolEmail = strtolower($row['school_email'] ?? '');
                        $adminEmail = strtolower($row['admin_email'] ?? '');
                        $firstName = $row['admin_first_name'] ?? '';
                        $lastName = $row['admin_last_name'] ?? '';

                        $problem = '';
                        if ($schoolName === '' || strlen($schoolName) > 180) $problem = 'Enter a school name up to 180 characters.';
                        elseif ($firstName === '' || strlen($firstName) > 50 || $lastName === '' || strlen($lastName) > 50) $problem = 'Enter the administrator first and last names (up to 50 characters each).';
                        elseif (!filter_var($schoolEmail, FILTER_VALIDATE_EMAIL) || strlen($schoolEmail) > 150) $problem = 'Enter a valid school email address.';
                        elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminEmail) > 100) $problem = 'Enter a valid administrator email address up to 100 characters.';
                        elseif (isset($seenAdminEmails[$adminEmail])) $problem = 'This administrator email appears more than once in the file.';
                        elseif (strlen($row['registration_number'] ?? '') > 100 || strlen($row['region'] ?? '') > 100 || strlen($row['district'] ?? '') > 100 || strlen($row['address'] ?? '') > 255 || strlen($row['school_phone'] ?? '') > 40 || strlen($row['admin_phone'] ?? '') > 20) $problem = 'One or more optional fields exceed the allowed length.';

                        if ($problem !== '') {
                            $rowErrors[] = 'Row ' . $rowNumber . ': ' . $problem;
                            continue;
                        }
                        $seenAdminEmails[$adminEmail] = true;

                        $pdo = null;
                        try {
                            if ($database->fetchOne('SELECT user_id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1', [$adminEmail])) {
                                throw new InvalidArgumentException('Administrator email is already registered.');
                            }
                            if ($database->fetchOne('SELECT school_id FROM schools WHERE LOWER(email) = LOWER(?) LIMIT 1', [$schoolEmail])) {
                                throw new InvalidArgumentException('School email is already registered.');
                            }

                            $pdo = $database->getPdo();
                            $pdo->beginTransaction();
                            $schoolCode = $makeSchoolCode($database);
                            $username = $makeUsername($database, $schoolName, $schoolCode);
                            $temporaryPassword = $makeTemporaryPassword();

                            $schoolId = $database->insert(
                                "INSERT INTO schools (school_code, school_name, registration_number, region, district, address, phone, email, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                                [$schoolCode, $schoolName, ($row['registration_number'] ?? '') ?: null, ($row['region'] ?? '') ?: null, ($row['district'] ?? '') ?: null, ($row['address'] ?? '') ?: null, ($row['school_phone'] ?? '') ?: null, $schoolEmail]
                            );
                            if (!$schoolId) throw new RuntimeException('School record could not be created.');

                            $userId = $database->insert(
                                "INSERT INTO users (username, email, password, role, school_id, account_origin, first_name, last_name, phone, is_active) VALUES (?, ?, ?, 'school_admin', ?, 'school', ?, ?, ?, 0)",
                                [$username, $adminEmail, password_hash($temporaryPassword, PASSWORD_DEFAULT), $schoolId, $firstName, $lastName, ($row['admin_phone'] ?? '') ?: null]
                            );
                            if (!$userId) throw new RuntimeException('School administrator account could not be created.');

                            $database->execute(
                                "INSERT INTO school_memberships (school_id, user_id, membership_role, status) VALUES (?, ?, 'school_admin', 'pending')",
                                [$schoolId, $userId]
                            );
                            tenant_audit_log('school.bulk_registered', 'school', (int)$schoolId, (int)$schoolId, ['user_id' => (int)$userId]);
                            $pdo->commit();
                            $importedCount++;
                            $createdAccounts[] = [
                                'school_name' => $schoolName,
                                'school_code' => $schoolCode,
                                'admin_name' => trim($firstName . ' ' . $lastName),
                                'username' => $username,
                                'email' => $adminEmail,
                                'temporary_password' => $temporaryPassword,
                                'status' => 'Pending approval',
                            ];
                        } catch (Throwable $e) {
                            if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
                            error_log('Bulk school admin import row ' . $rowNumber . ' failed: ' . $e->getMessage());
                            $reason = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Could not save this school and administrator.';
                            $rowErrors[] = 'Row ' . $rowNumber . ': ' . $reason;
                        }
                    }
                }
            }
            fclose($handle);
        }
    }

    // Post/Redirect/Get prevents a browser refresh from submitting the same file again.
    $_SESSION[$flashKey] = [
        'created' => $createdAccounts,
        'row_errors' => $rowErrors,
        'error' => $error,
        'imported_count' => $importedCount,
    ];
    header('Location: import-schools.php');
    exit;
}

require_once __DIR__ . '/../php/includes/lang.php';
$base_path = '../';
$dashboard_role = 'admin';
$sidebar_active = 'schools';
$dashboard_page_title = 'Bulk Register Schools';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Register Schools - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="dashboard-body admin-dashboard-theme">
<?php include '../php/includes/dashboard-start.php'; ?>

<div class="admin-page-heading">
    <div><h1>Bulk Register Schools</h1><p>Upload one row per school and its school administrator.</p></div>
    <a class="btn btn-outline-primary" href="schools.php"><i class="fas fa-arrow-left me-2"></i>Back to schools</a>
</div>

<?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
<?php if ($importedCount > 0): ?><div class="alert alert-success" role="status"><?php echo number_format($importedCount); ?> school and administrator account<?php echo $importedCount === 1 ? '' : 's'; ?> imported. All are pending approval.</div><?php endif; ?>
<?php if ($rowErrors): ?><div class="alert alert-warning" role="status"><strong>Rows skipped:</strong><ul class="mb-0 mt-2"><?php foreach ($rowErrors as $rowError): ?><li><?php echo htmlspecialchars($rowError, ENT_QUOTES, 'UTF-8'); ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="row g-4">
    <div class="col-xl-5">
        <section class="admin-panel-card h-100">
            <header class="admin-panel-heading"><h2><i class="fas fa-file-import"></i>Upload school list</h2></header>
            <p class="text-muted">Download the CSV template, fill in one school and administrator per row, then upload it here.</p>
            <a class="btn btn-outline-primary mb-4" href="import-schools.php?download=template"><i class="fas fa-download me-2"></i>Download CSV template</a>
            <form method="post" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <label class="form-label fw-bold" for="school_file">Completed CSV file</label>
                <input class="form-control mb-3" type="file" id="school_file" name="school_file" accept=".csv,text/csv" required>
                <button class="btn btn-primary" type="submit"><i class="fas fa-upload me-2"></i>Import schools and admins</button>
            </form>
            <hr>
            <h3 class="h6 fw-bold">How automatic usernames work</h3>
            <p class="small text-muted mb-0">The username is generated from the school name plus a unique school code, for example <code>moshiprimary-a1b2c3</code>. The CSV does not need a username or password. The system generates a temporary password and shows credentials after import.</p>
            <p class="small text-muted mt-3 mb-0">Schools and admin accounts start as pending. Approve each school on the Manage Schools page before its administrator can log in.</p>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="admin-panel-card h-100">
            <header class="admin-panel-heading"><h2><i class="fas fa-list-check"></i>Template columns</h2></header>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>CSV column</th><th>Required</th><th>Used for</th></tr></thead>
                    <tbody>
                        <?php foreach ([
                            ['school_name', 'Yes', 'School name'], ['registration_number', 'No', 'School registration number'], ['region', 'No', 'Region'], ['district', 'No', 'District'], ['address', 'No', 'School address'], ['school_phone', 'No', 'School phone'], ['school_email', 'Yes', 'School contact email'], ['admin_first_name', 'Yes', 'Administrator first name'], ['admin_last_name', 'Yes', 'Administrator last name'], ['admin_email', 'Yes', 'Administrator login email'], ['admin_phone', 'No', 'Administrator phone'],
                        ] as [$column, $required, $description]): ?>
                        <tr><td><code><?php echo htmlspecialchars($column); ?></code></td><td><?php echo $required; ?></td><td><?php echo htmlspecialchars($description); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php if ($createdAccounts): ?>
<section class="admin-panel-card mt-4">
    <header class="admin-panel-heading d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2><i class="fas fa-key"></i>New administrator credentials</h2>
        <button class="btn btn-outline-primary btn-sm" type="button" id="downloadCredentials"><i class="fas fa-download me-1"></i>Download credentials CSV</button>
    </header>
    <div class="alert alert-warning small">Save these credentials and share them securely with each administrator. Temporary passwords are shown only in this result.</div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>School</th><th>School code</th><th>Administrator</th><th>Username</th><th>Temporary password</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($createdAccounts as $account): ?><tr><td><?php echo htmlspecialchars($account['school_name'], ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($account['school_code'], ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($account['admin_name'], ENT_QUOTES, 'UTF-8'); ?></td><td><code><?php echo htmlspecialchars($account['username'], ENT_QUOTES, 'UTF-8'); ?></code></td><td><code><?php echo htmlspecialchars($account['temporary_password'], ENT_QUOTES, 'UTF-8'); ?></code></td><td><span class="school-status-badge status-pending">Pending approval</span></td></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<script>
const importedCredentials = <?php echo json_encode($createdAccounts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
document.getElementById('downloadCredentials')?.addEventListener('click', () => {
    const columns = ['school_name','school_code','admin_name','email','username','temporary_password','status'];
    const quote = value => {
        let text = String(value ?? '');
        if (/^[\s]*[=+@\-]/.test(text)) text = "'" + text;
        return '"' + text.replace(/"/g, '""') + '"';
    };
    const csv = [columns.join(','), ...importedCredentials.map(row => columns.map(column => quote(row[column])).join(','))].join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'}));
    link.download = 'school_admin_credentials.csv';
    link.click();
    URL.revokeObjectURL(link.href);
});
</script>
<?php endif; ?>

<?php include '../php/includes/dashboard-end.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.js"></script>
<script src="../js/dashboard.js"></script>
</body>
</html>
