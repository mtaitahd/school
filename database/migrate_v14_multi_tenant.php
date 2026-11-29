<?php
/**
 * Additive, repeatable multi-tenant schema migration.
 * Run from CLI only after providing a destination for a full SQL backup:
 * php migrate_v14_multi_tenant.php --backup-file="C:\\safe\\kona-before-tenants.sql"
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../php/db_connection.php';
$options = getopt('', ['backup-file:']);
$backupPath = $options['backup-file'] ?? '';
if ($backupPath === '') {
    fwrite(STDERR, "A --backup-file path is required. The migration writes a complete database backup there before changing the schema.\n");
    exit(2);
}
$backupDir = dirname($backupPath);
if (!is_dir($backupDir) || !is_writable($backupDir)) {
    fwrite(STDERR, "Backup directory does not exist or is not writable.\n");
    exit(2);
}
$pdo = $database->getPdo();
if (!$pdo) {
    fwrite(STDERR, "Database connection failed.\n");
    exit(2);
}

// Create a complete schema and data backup first. Write atomically so a failed dump is never mistaken for a backup.
$temporary = $backupPath . '.partial';
$handle = fopen($temporary, 'wb');
if (!$handle) {
    fwrite(STDERR, "Could not create backup file.\n");
    exit(2);
}
fwrite($handle, "-- Kona Ya Hisabati database backup\nSET FOREIGN_KEY_CHECKS=0;\n");
$tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_NUM);
foreach ($tables as $tableRow) {
    $table = $tableRow[0];
    $quotedTable = '`' . str_replace('`', '``', $table) . '`';
    $create = $pdo->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_NUM);
    fwrite($handle, "\nDROP TABLE IF EXISTS {$quotedTable};\n" . $create[1] . ";\n");
    $rows = $pdo->query('SELECT * FROM ' . $quotedTable, PDO::FETCH_ASSOC);
    $columns = [];
    for ($i = 0; $i < $rows->columnCount(); $i++) {
        $meta = $rows->getColumnMeta($i);
        $columns[] = '`' . str_replace('`', '``', $meta['name']) . '`';
    }
    $prefix = 'INSERT INTO ' . $quotedTable . ' (' . implode(',', $columns) . ") VALUES\n";
    $chunk = [];
    while ($row = $rows->fetch(PDO::FETCH_NUM)) {
        $values = array_map(static function ($value) use ($pdo) {
            return $value === null ? 'NULL' : $pdo->quote((string)$value);
        }, $row);
        $chunk[] = '(' . implode(',', $values) . ')';
        if (count($chunk) >= 250) {
            fwrite($handle, $prefix . implode(",\n", $chunk) . ";\n");
            $chunk = [];
        }
    }
    if ($chunk) fwrite($handle, $prefix . implode(",\n", $chunk) . ";\n");
}
fwrite($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");
fclose($handle);
if (!rename($temporary, $backupPath)) {
    @unlink($temporary);
    fwrite(STDERR, "Could not finalize database backup. No migration was run.\n");
    exit(2);
}
fwrite(STDOUT, "Database backup created: {$backupPath}\n");

$tableExists = static function (PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->execute([$table]);
    return (bool)$stmt->fetchColumn();
};
$columnExists = static function (PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (bool)$stmt->fetchColumn();
};
$indexExists = static function (PDO $pdo, string $table, string $index): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $stmt->execute([$table, $index]);
    return (bool)$stmt->fetchColumn();
};

$pdo->exec("CREATE TABLE IF NOT EXISTS schools (
    school_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    school_code VARCHAR(24) NOT NULL UNIQUE,
    school_name VARCHAR(180) NOT NULL,
    registration_number VARCHAR(100) NULL,
    region VARCHAR(100) NULL,
    district VARCHAR(100) NULL,
    address VARCHAR(255) NULL,
    phone VARCHAR(40) NULL,
    email VARCHAR(150) NULL,
    logo_path VARCHAR(255) NULL,
    status ENUM('pending','active','suspended','rejected') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_schools_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

if (!$columnExists($pdo, 'users', 'school_id')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN school_id INT NULL AFTER role');
}
if (!$columnExists($pdo, 'users', 'learning_level')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN learning_level VARCHAR(40) NULL AFTER school_id");
}
if (!$columnExists($pdo, 'users', 'preferred_language')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN preferred_language VARCHAR(8) NOT NULL DEFAULT 'en' AFTER learning_level");
}
if (!$columnExists($pdo, 'users', 'require_password_login')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN require_password_login TINYINT(1) NOT NULL DEFAULT 0 AFTER preferred_language");
}
if (!$columnExists($pdo, 'users', 'account_origin')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN account_origin ENUM('legacy','school','independent') NOT NULL DEFAULT 'legacy' AFTER require_password_login");
}
if (!$indexExists($pdo, 'users', 'idx_users_school_role_active')) {
    $pdo->exec('ALTER TABLE users ADD INDEX idx_users_school_role_active (school_id, role, is_active)');
}
$pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','super_admin','school_admin','teacher','parent','learner') NOT NULL");

if (!$tableExists($pdo, 'school_memberships')) {
    $pdo->exec("CREATE TABLE school_memberships (
        membership_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        school_id INT NOT NULL,
        user_id INT NOT NULL,
        membership_role ENUM('school_admin','teacher','parent','learner') NOT NULL,
        status ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_school_user_role (school_id,user_id,membership_role),
        INDEX idx_membership_user_status (user_id,status),
        CONSTRAINT fk_membership_school FOREIGN KEY (school_id) REFERENCES schools(school_id) ON DELETE CASCADE,
        CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

if (!$tableExists($pdo, 'parental_consents')) {
    $pdo->exec("CREATE TABLE parental_consents (
        consent_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        learner_id INT NOT NULL,
        guardian_name VARCHAR(120) NOT NULL,
        guardian_phone VARCHAR(30) NOT NULL,
        consent_version VARCHAR(30) NOT NULL DEFAULT '2026-11',
        consented_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        revoked_at TIMESTAMP NULL,
        UNIQUE KEY uq_parental_consent_learner (learner_id),
        CONSTRAINT fk_parental_consent_learner FOREIGN KEY (learner_id) REFERENCES users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

if (!$tableExists($pdo, 'platform_audit_logs')) {
    $pdo->exec("CREATE TABLE platform_audit_logs (
        audit_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        actor_user_id INT NULL,
        school_id INT NULL,
        event_key VARCHAR(80) NOT NULL,
        entity_type VARCHAR(40) NOT NULL,
        entity_id INT NULL,
        details_json JSON NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_platform_audit_created (created_at),
        INDEX idx_platform_audit_school (school_id,created_at),
        CONSTRAINT fk_platform_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
        CONSTRAINT fk_platform_audit_school FOREIGN KEY (school_id) REFERENCES schools(school_id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

if (!$tableExists($pdo, 'school_announcements')) {
    $pdo->exec("CREATE TABLE school_announcements (
        announcement_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        school_id INT NOT NULL,
        author_user_id INT NOT NULL,
        title VARCHAR(180) NOT NULL,
        message TEXT NOT NULL,
        audience ENUM('all','staff','learners') NOT NULL DEFAULT 'all',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_school_announcements_date (school_id,created_at),
        CONSTRAINT fk_school_announcement_school FOREIGN KEY (school_id) REFERENCES schools(school_id) ON DELETE CASCADE,
        CONSTRAINT fk_school_announcement_author FOREIGN KEY (author_user_id) REFERENCES users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
if (!$tableExists($pdo, 'school_notifications')) {
    $pdo->exec("CREATE TABLE school_notifications (
        notification_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        school_id INT NOT NULL,
        user_id INT NOT NULL,
        title VARCHAR(180) NOT NULL,
        message TEXT NOT NULL,
        created_by INT NULL,
        read_at TIMESTAMP NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_school_notifications_user (school_id,user_id,read_at,created_at),
        CONSTRAINT fk_school_notification_school FOREIGN KEY (school_id) REFERENCES schools(school_id) ON DELETE CASCADE,
        CONSTRAINT fk_school_notification_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
        CONSTRAINT fk_school_notification_creator FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// Add tenant keys only where these historical tables exist. Existing rows remain NULL and untouched.
$tenantTables = [
    'classes', 'class_enrollments', 'assignments', 'activity_assignments', 'student_assignments',
    'assignment_submissions', 'progress', 'student_answers', 'learning_sessions', 'notifications',
    'announcements', 'payments', 'subscriptions', 'monthly_reports', 'attendance', 'lesson_plans',
    'student_access_codes', 'parent_student_links', 'content_uploads', 'sms_logs', 'audit_logs'
];
foreach ($tenantTables as $table) {
    if (!$tableExists($pdo, $table)) continue;
    if (!$columnExists($pdo, $table, 'school_id')) {
        $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN school_id INT NULL');
    }
    $index = 'idx_' . substr($table, 0, 30) . '_school';
    if (!$indexExists($pdo, $table, $index)) {
        $pdo->exec('ALTER TABLE `' . $table . '` ADD INDEX `' . $index . '` (school_id)');
    }
}

fwrite(STDOUT, "Multi-tenant schema migration completed. Existing rows were preserved with NULL school_id; assign records deliberately after reviewing ownership.\n");
