<?php
session_start();
require_once __DIR__ . '/../php/db_connection.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/payment.php';

auth_require_role(['super_admin'], '../index.php');

// Handle manual payment approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    csrf_require();
    $paymentId = (int) ($_POST['payment_id'] ?? 0);

    try {
        if ($_POST['action'] === 'approve' && $paymentId) {
            $pmt = $database->fetchOne("SELECT * FROM `payments` WHERE id = ?", [$paymentId]);
            $smsText = '';
            if ($pmt) {
                $user = $database->fetchOne("SELECT first_name, last_name FROM `users` WHERE user_id = ?", [(int) $pmt['parent_id']]);
                $name = $user ? htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) : '';
                $amount = number_format((float) $pmt['amount']);
                $smsText = "Smart Math Corner: Malipo yako ya $amount TZS yamethibitishwa. Uanachama wako umeanzishwa kwa siku 30. Karibu $name!";
            }
            $result = pay_verify_manual($paymentId, 'approve');
            if ($result) {
                $_SESSION['flash_message'] = 'Payment approved and subscription activated.';
                if ($smsText) {
                    $_SESSION['flash_sms'] = $smsText;
                }
            } else {
                $_SESSION['flash_error'] = 'Approval failed — payment not in manual_review status or not found.';
            }
        } elseif ($_POST['action'] === 'reject' && $paymentId) {
            $pmt = $database->fetchOne("SELECT * FROM `payments` WHERE id = ?", [$paymentId]);
            $smsText = '';
            if ($pmt) {
                $amount = number_format((float) $pmt['amount']);
                $smsText = "Smart Math Corner: Samahani, malipo yako ya $amount TZS hayakukubaliwa. Tafadhali wasiliana na usaidizi kwa maelezo zaidi.";
            }
            $result = pay_verify_manual($paymentId, 'reject');
            if ($result) {
                $_SESSION['flash_message'] = 'Payment rejected.';
                if ($smsText) {
                    $_SESSION['flash_sms'] = $smsText;
                }
            } else {
                $_SESSION['flash_error'] = 'Rejection failed — payment not in manual_review status or not found.';
            }
        }
        header('Location: payments');
        exit;
    } catch (\Throwable $e) {
        error_log('Payment approve/reject error: ' . $e->getMessage());
        $_SESSION['flash_error'] = 'System error: ' . $e->getMessage();
        header('Location: payments');
        exit;
    }
}

$stats = [
    'active_subs' => $database->fetchOne("SELECT COUNT(*) as c FROM `subscriptions` WHERE status = 'active'")['c'] ?? 0,
    'trial_subs' => $database->fetchOne("SELECT COUNT(*) as c FROM `subscriptions` WHERE status = 'trial'")['c'] ?? 0,
    'expired_subs' => $database->fetchOne("SELECT COUNT(*) as c FROM `subscriptions` WHERE status = 'expired'")['c'] ?? 0,
    'pending_payments' => $database->fetchOne("SELECT COUNT(*) as c FROM `payments` WHERE status = 'pending'")['c'] ?? 0,
    'manual_review' => $database->fetchOne("SELECT COUNT(*) as c FROM `payments` WHERE status = 'manual_review'")['c'] ?? 0,
    'total_revenue' => $database->fetchOne("SELECT COALESCE(SUM(amount), 0) as c FROM `payments` WHERE status = 'completed'")['c'] ?? 0,
];

$payments = $database->fetchAll("
    SELECT p.*, u.first_name, u.last_name, u.username
    FROM `payments` p
    JOIN `users` u ON p.parent_id = u.user_id
    ORDER BY p.created_at DESC
    LIMIT 100
");

$subscriptions = $database->fetchAll("
    SELECT s.*, u.first_name, u.last_name, u.username
    FROM `subscriptions` s
    JOIN `users` u ON s.parent_id = u.user_id
    ORDER BY s.created_at DESC
    LIMIT 100
");

$flash = $_SESSION['flash_message'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);

$base_path = '../';
$dashboard_role = 'admin';
$sidebar_active = 'payments';
$dashboard_page_title = 'Payments';
$lang_page = 'payments.php';
require_once __DIR__ . '/../php/includes/lang.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments & Subscriptions - Admin</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .stat-card { border-radius: 12px; border: none; transition: transform 0.15s; }
        .stat-card:hover { transform: translateY(-2px); }
        .stat-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .status-badge { font-weight: 600; }
    </style>
</head>
<body class="dashboard-body admin-dashboard-theme><?php include '../php/includes/dashboard-start.php'; ?>

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <h1 class="h3 mb-0 text-gray-800" style="font-family:'Poppins',sans-serif;font-weight:700;">Payments & Subscriptions</h1>
            <button type="button" class="btn btn-primary" style="background:var(--primary-blue);border:none;border-radius:50px;padding:8px 22px;font-family:'Poppins',sans-serif;font-weight:600;font-size:0.85rem;" onclick="verifyPayments()">
                <i class="fas fa-sync me-2"></i>Verify & Remind All
            </button>
        </div>

    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius:12px;border:none;">
            <strong><i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($flashError) ?></strong>
            <p class="mb-0 mt-1 small">Angalia error log kwa maelezo zaidi.</p>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($flash):
        $flashSms = $_SESSION['flash_sms'] ?? '';
        unset($_SESSION['flash_sms']);
    ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius:12px;border:none;">
            <strong><i class="fas fa-check-circle me-1"></i><?= htmlspecialchars($flash) ?></strong>
            <?php if ($flashSms): ?>
            <div class="mt-2 p-3 bg-white rounded-3" style="border:1px solid #d1d5db;font-size:0.9rem;">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <small class="text-muted fw-bold">SMS sent to parent:</small>
                        <p class="mb-0 mt-1" id="smsText" style="font-family:monospace;"><?= htmlspecialchars($flashSms) ?></p>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" style="border-radius:50px;flex-shrink:0;" onclick="copySms()">
                        <i class="fas fa-copy me-1"></i> Copy
                    </button>
                </div>
            </div>
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-xl-2 col-md-4 col-6">
            <div class="card shadow-sm h-100 py-2" style="border-left:4px solid #198754;">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:#d1fae5;"><i class="fas fa-check-circle text-success"></i></div>
                    <div><div class="text-uppercase small fw-bold text-muted">Active</div><div class="h5 mb-0 fw-bold"><?= $stats['active_subs'] ?></div></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6">
            <div class="card shadow-sm h-100 py-2" style="border-left:4px solid #0dcaf0;">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:#cff4fc;"><i class="fas fa-clock text-info"></i></div>
                    <div><div class="text-uppercase small fw-bold text-muted">Trial</div><div class="h5 mb-0 fw-bold"><?= $stats['trial_subs'] ?></div></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6">
            <div class="card shadow-sm h-100 py-2" style="border-left:4px solid #dc3545;">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:#fce4ec;"><i class="fas fa-times-circle text-danger"></i></div>
                    <div><div class="text-uppercase small fw-bold text-muted">Expired</div><div class="h5 mb-0 fw-bold"><?= $stats['expired_subs'] ?></div></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6">
            <div class="card shadow-sm h-100 py-2" style="border-left:4px solid #ffc107;">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:#fff3cd;"><i class="fas fa-hourglass-half text-warning"></i></div>
                    <div><div class="text-uppercase small fw-bold text-muted">Pending</div><div class="h5 mb-0 fw-bold"><?= $stats['pending_payments'] ?></div></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6">
            <div class="card shadow-sm h-100 py-2" style="border-left:4px solid #6f42c1;">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:#e8d5f5;"><i class="fas fa-search text-purple"></i></div>
                    <div><div class="text-uppercase small fw-bold text-muted">Review</div><div class="h5 mb-0 fw-bold"><?= $stats['manual_review'] ?></div></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6">
            <div class="card shadow-sm h-100 py-2" style="border-left:4px solid #198754;">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon" style="background:#d1fae5;"><i class="fas fa-money-bill-wave text-success"></i></div>
                    <div><div class="text-uppercase small fw-bold text-muted">Revenue</div><div class="h6 mb-0 fw-bold"><?= number_format((float) $stats['total_revenue']) ?> TZS</div></div>
                </div>
            </div>
        </div>
    </div>

    <?php
    $manualPending = array_filter($payments, fn($p) => $p['status'] === 'manual_review');
    if (!empty($manualPending)):
    ?>
    <div class="card shadow-sm mb-4" style="border-radius:12px;border:none;">
        <div class="card-header bg-warning text-dark fw-bold py-3" style="border-radius:12px 12px 0 0;">
            <i class="fas fa-clock me-2"></i> Manual Payments Pending Approval (<?= count($manualPending) ?>)
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Parent</th>
                            <th>Amount</th>
                            <th>Phone</th>
                            <th>Payment SMS</th>
                            <th>Date</th>
                            <th style="width:180px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($manualPending as $pmt): ?>
                        <tr>
                            <td>#<?= $pmt['id'] ?></td>
                            <td><strong style="text-transform:lowercase"><?= htmlspecialchars($pmt['first_name'] . ' ' . $pmt['last_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($pmt['username']) ?></small></td>
                            <td><strong><?= number_format((float) $pmt['amount']) ?></strong> TZS</td>
                            <td><?= htmlspecialchars($pmt['phone'] ?? '-') ?></td>
                            <td>
                                <?php $sms = $pmt['transaction_id'] ?? '-'; $smsPreview = mb_strlen($sms) > 40 ? htmlspecialchars(mb_substr($sms, 0, 40)) . '...' : htmlspecialchars($sms); ?>
                                <span style="font-size:0.8rem;"><?= $smsPreview ?></span>
                                <?php if (mb_strlen($sms) > 40): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-1 view-sms-btn" style="border-radius:50px;padding:0 8px;font-size:0.7rem;" data-sms="<?= htmlspecialchars($sms, ENT_QUOTES) ?>"><i class="fas fa-eye"></i></button>
                                <?php endif; ?>
                            </td>
                            <td><small><?= date('d M Y H:i', strtotime($pmt['created_at'])) ?></small></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="payment_id" value="<?= $pmt['id'] ?>">
                                    <button type="submit" name="action" value="approve" class="btn btn-success btn-sm" data-confirm="Approve this payment and activate subscription?" data-confirm-title="Approve Payment" data-confirm-ok="Approve" data-confirm-action="submit">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm" data-confirm="Reject this payment?" data-confirm-title="Reject Payment" data-confirm-ok="Reject" data-confirm-action="submit">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- All Payments -->
    <div class="card shadow-sm mb-4" style="border-radius:12px;border:none;">
        <div class="card-header bg-white fw-bold py-3" style="border-radius:12px 12px 0 0;border-bottom:2px solid #e2e8f0;">
            <i class="fas fa-credit-card me-2"></i> All Payments
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Parent</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Phone</th>
                            <th>Payment SMS / Ref</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th style="width:140px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $pmt):
                            $statusClass = match ($pmt['status']) {
                                'completed' => 'badge-completed',
                                'pending' => 'badge-pending',
                                'failed' => 'badge-failed',
                                'manual_review' => 'badge-review',
                                'refunded' => 'badge-refunded',
                                default => 'badge-pending'
                            };
                        ?>
                        <tr>
                            <td>#<?= $pmt['id'] ?></td>
                            <td><strong style="text-transform:lowercase"><?= htmlspecialchars($pmt['first_name'] . ' ' . $pmt['last_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($pmt['username']) ?></small></td>
                            <td><strong><?= number_format((float) $pmt['amount']) ?></strong> TZS</td>
                            <td>
                                <?= $pmt['method'] === 'snippe' ? 'Instant Pay (USSD)' : 'Manual' ?>
                            </td>
                            <td><small><?= htmlspecialchars($pmt['phone'] ?? '-') ?></small></td>
                            <td>
                                <?php $sms = $pmt['transaction_id'] ?? '-'; $smsPreview = mb_strlen($sms) > 40 ? htmlspecialchars(mb_substr($sms, 0, 40)) . '...' : htmlspecialchars($sms); ?>
                                <span style="font-size:0.8rem;"><?= $smsPreview ?></span>
                                <?php if (mb_strlen($sms) > 40): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-1 view-sms-btn" style="border-radius:50px;padding:0 8px;font-size:0.7rem;" data-sms="<?= htmlspecialchars($sms, ENT_QUOTES) ?>"><i class="fas fa-eye"></i></button>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge <?= $statusClass ?>"><?= ucfirst(str_replace('_', ' ', $pmt['status'])) ?></span>
                            </td>
                            <td><small><?= date('d M Y H:i', strtotime($pmt['created_at'])) ?></small></td>
                            <td>
                                <?php if ($pmt['method'] === 'snippe' && $pmt['status'] === 'pending' && $pmt['transaction_id']): ?>
                                    <button type="button" class="btn btn-outline-primary btn-sm" style="border-radius:50px;font-size:0.75rem;padding:3px 12px;" onclick="verifySinglePayment(<?= (int)$pmt['id'] ?>, this)">
                                        <i class="fas fa-sync me-1"></i> Verify
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:0.8rem;">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($payments)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">No payments yet</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow-sm" style="border-radius:12px;border:none;">
        <div class="card-header bg-white fw-bold py-3" style="border-radius:12px 12px 0 0;border-bottom:2px solid #e2e8f0;">
            <i class="fas fa-calendar-alt me-2"></i> Subscriptions
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Parent</th>
                            <th>Status</th>
                            <th>Period Start</th>
                            <th>Period End</th>
                            <th>Payment Method</th>
                            <th>Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subscriptions as $sub): ?>
                        <tr>
                            <td>#<?= $sub['id'] ?></td>
                            <td><strong style="text-transform:lowercase"><?= htmlspecialchars($sub['first_name'] . ' ' . $sub['last_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($sub['username']) ?></small></td>
                            <td>
                                <?php
                                $subClass = match ($sub['status']) {
                                    'active' => 'badge-completed',
                                    'trial' => 'badge-pending',
                                    'expired' => 'badge-failed',
                                    default => 'badge-pending'
                                };
                                ?>
                                <span class="status-badge <?= $subClass ?>"><?= ucfirst($sub['status']) ?></span>
                            </td>
                            <td><small><?= $sub['current_period_start'] ? date('d M Y', strtotime($sub['current_period_start'])) : '-' ?></small></td>
                            <td><small><?= $sub['current_period_end'] ? date('d M Y', strtotime($sub['current_period_end'])) : '-' ?></small></td>
                            <td><small><?= ($sub['payment_method'] ?? 'none') === 'snippe' ? 'Instant Pay (USSD)' : ucfirst($sub['payment_method'] ?? 'none') ?></small></td>
                            <td><small><?= date('d M Y', strtotime($sub['created_at'])) ?></small></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($subscriptions)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">No subscriptions yet</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

<?php include '../php/includes/dashboard-end.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="../js/main.js"></script>
    <script src="../js/dashboard.js"></script>
    <script>
    function copySms() {
        var el = document.getElementById('smsText');
        if (el) {
            navigator.clipboard.writeText(el.textContent).then(function() {
                Swal.fire({ icon: 'success', title: 'Copied!', text: 'SMS text copied to clipboard', timer: 1500, showConfirmButton: false, customClass: { popup: 'rounded-4' } });
            }).catch(function() {
                alert(el.textContent);
            });
        }
    }
    var API_BASE = <?php echo json_encode($base_path . 'api/'); ?>;

    function verifyPayments() {
        Swal.fire({
            title: 'Verify Payments & Send Reminders?',
            text: 'Itaangalia malipo yote yanayosubiri na kutuma ukumbusho kwa wazazi.',
            icon: 'question',
            iconColor: '#f59e0b',
            showCancelButton: true,
            confirmButtonText: 'Ndiyo, Endelea',
            cancelButtonText: 'Ghairi',
            confirmButtonColor: '#2563eb',
            cancelButtonColor: '#64748b',
            customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold', cancelButton: 'rounded-pill px-3' }
        }).then(function(result) {
            if (!result.isConfirmed) return;
            Swal.fire({
                title: 'Inasindika...',
                text: 'Tafadhali subiri',
                allowOutsideClick: false,
                didOpen: function() { Swal.showLoading(); }
            });
            fetch(API_BASE + 'admin-verify-payments.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: '_csrf_token=' + encodeURIComponent('<?= csrf_token() ?>')
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    var html = '<div style="text-align:left;font-size:0.9rem;">';
                    html += '<p class="mb-2"><strong>Jumla:</strong> ' + data.total + '</p>';
                    html += '<p class="mb-2 text-success"><strong>Zimesasishwa:</strong> ' + data.updated + '</p>';
                    html += '<p class="mb-2 text-warning"><strong>Ukumbusho zimetumwa:</strong> ' + data.reminded + '</p>';
                    if (data.errors > 0) html += '<p class="mb-2 text-danger"><strong>Hitilafu:</strong> ' + data.errors + '</p>';
                    html += '</div>';
                    Swal.fire({
                        title: 'Imekamilika',
                        html: html,
                        icon: 'success',
                        confirmButtonColor: '#2563eb',
                        confirmButtonText: 'Sawa',
                        customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold' }
                    }).then(function() { location.reload(); });
                } else {
                    Swal.fire({ icon: 'error', title: 'Hitilafu', text: data.error || 'Something went wrong', confirmButtonColor: '#2563eb', customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold' } });
                }
            })
            .catch(function() {
                Swal.fire({ icon: 'error', title: 'Network Error', confirmButtonColor: '#2563eb', customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold' } });
            });
        });
    }

    function verifySinglePayment(paymentId, btn) {
        Swal.fire({
            title: 'Verify This Payment?',
            text: 'Itaangalia malipo haya na kutuma ukumbusho ikiwa bado hajakamilika.',
            icon: 'question',
            iconColor: '#f59e0b',
            showCancelButton: true,
            confirmButtonText: 'Ndiyo, Endelea',
            cancelButtonText: 'Ghairi',
            confirmButtonColor: '#2563eb',
            cancelButtonColor: '#64748b',
            customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold', cancelButton: 'rounded-pill px-3' }
        }).then(function(result) {
            if (!result.isConfirmed) return;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>...';
            fetch(API_BASE + 'admin-verify-payments.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: '_csrf_token=' + encodeURIComponent('<?= csrf_token() ?>') + '&payment_id=' + paymentId
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    var msg = '';
                    if (data.updated > 0) msg += '<p class="text-success mb-1"><i class="fas fa-check-circle me-1"></i> Imekamilika</p>';
                    if (data.reminded > 0) msg += '<p class="text-warning mb-1"><i class="fas fa-bell me-1"></i> Ukumbusho umetumwa</p>';
                    if (data.errors > 0) msg += '<p class="text-danger mb-1"><i class="fas fa-exclamation-triangle me-1"></i> Hitilafu: ' + data.error_detail + '</p>';
                    Swal.fire({
                        title: 'Imekamilika',
                        html: msg || '<p>Hakuna mabadiliko.</p>',
                        icon: data.errors > 0 ? 'warning' : 'success',
                        confirmButtonColor: '#2563eb',
                        confirmButtonText: 'Sawa',
                        customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold' }
                    }).then(function() { location.reload(); });
                } else {
                    Swal.fire({ icon: 'error', title: 'Hitilafu', text: data.error || 'Something went wrong', confirmButtonColor: '#2563eb', customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold' } });
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-sync me-1"></i> Verify';
                }
            })
            .catch(function() {
                Swal.fire({ icon: 'error', title: 'Network Error', confirmButtonColor: '#2563eb', customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold' } });
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-sync me-1"></i> Verify';
            });
        });
    }
    // View full SMS message
    document.querySelectorAll('.view-sms-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var sms = this.getAttribute('data-sms');
            var div = document.createElement('div');
            div.textContent = sms;
            div.style.cssText = 'font-family:monospace;font-size:0.85rem;white-space:pre-wrap;word-break:break-word;text-align:start;';
            Swal.fire({
                html: div.outerHTML,
                confirmButtonText: 'Close',
                confirmButtonColor: '#2563eb',
                customClass: { popup: 'rounded-4', confirmButton: 'rounded-pill px-4 fw-bold' }
            });
        });
    });
    </script>
</body>
</html>
