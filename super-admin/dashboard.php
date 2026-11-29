<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/tenant.php';

// Keep the established, full administration dashboard as the Super Admin
// landing page. School approvals are available from its Manage Schools link.
tenant_require_super_admin();
header('Location: ../admin/dashboard.php');
exit;
