<?php
/** Tenant context helpers. School identity is always taken from the authenticated session. */
require_once __DIR__ . '/auth.php';

function tenant_school_id(): ?int
{
    $id = $_SESSION['school_id'] ?? null;
    return is_numeric($id) && (int)$id > 0 ? (int)$id : null;
}

function tenant_require_school_admin(): array
{
    global $database;

    if (!auth_is_logged_in() || auth_role() !== 'school_admin' || !tenant_school_id()) {
        header('Location: ../login.php');
        exit;
    }

    $school = $database->fetchOne(
        "SELECT * FROM schools WHERE school_id = ? AND status = 'active'",
        [tenant_school_id()]
    );
    if (!$school) {
        sec_session_destroy();
        header('Location: ../login.php?school=inactive');
        exit;
    }
    return $school;
}

function tenant_require_super_admin(): void
{
    if (!auth_is_logged_in() || !in_array(auth_role(), ['super_admin', 'admin'], true)) {
        http_response_code(403);
        exit('Access denied.');
    }
}

function tenant_user_scope(string $alias = 'u', string $column = 'school_id'): array
{
    // Callers must use the returned predicate and bind value in their SQL.
    $schoolId = tenant_school_id();
    if (!$schoolId || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) {
        throw new RuntimeException('A valid authenticated school context is required.');
    }
    return [$alias . '.' . $column . ' = ?', $schoolId];
}

function tenant_audit_log(string $event, string $entityType, ?int $entityId = null, ?int $schoolId = null, array $details = []): void
{
    global $database;
    $database->execute(
        'INSERT INTO platform_audit_logs (actor_user_id,school_id,event_key,entity_type,entity_id,details_json) VALUES (?,?,?,?,?,?)',
        [auth_user_id(), $schoolId, $event, $entityType, $entityId, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
    );
}
