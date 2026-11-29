<?php
require_once __DIR__ . '/../php/includes/session.php';
require_once __DIR__ . '/../php/includes/security.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/db_connection.php';

header('Content-Type: application/json');
sec_send_headers();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'learner') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not logged in as learner']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// For JSON requests, verify CSRF via X-CSRF-Token header
if (empty($input['_csrf_token']) && empty($_POST['_csrf_token'])) {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!csrf_verify($token)) {
        http_response_code(419);
        echo json_encode(['ok' => false, 'error' => 'CSRF token validation failed.']);
        exit;
    }
} elseif (!csrf_verify($input['_csrf_token'] ?? $_POST['_csrf_token'] ?? '')) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'CSRF token validation failed.']);
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$activity_id = (int) ($input['activity_id'] ?? 0);
$score = min(100, max(0, (int) ($input['score'] ?? 0)));
$completed = !empty($input['completed']) ? 1 : 0;
$stars = min(3, max(0, (int) ($input['stars'] ?? 0)));

if ($activity_id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid activity']);
    exit;
}

$database->execute(
    "INSERT INTO legacy_progress
        (tenant_id, user_id, activity_id, score, attempts, completed, stars_earned, completed_at, last_attempt_at)
     VALUES (NULL, ?, ?, ?, 1, ?, ?, IF(? = 1, NOW(), NULL), NOW())
     ON DUPLICATE KEY UPDATE
        score = GREATEST(score, VALUES(score)),
        attempts = attempts + 1,
        completed = GREATEST(completed, VALUES(completed)),
        stars_earned = GREATEST(stars_earned, VALUES(stars_earned)),
        completed_at = IF(VALUES(completed) = 1, COALESCE(completed_at, NOW()), completed_at),
        last_attempt_at = NOW()",
    [$user_id, $activity_id, $score, $completed, $stars, $completed]
);

echo json_encode(['ok' => true, 'score' => $score, 'stars' => $stars, 'completed' => (bool) $completed]);
