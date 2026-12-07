<?php
require_once __DIR__ . '/../php/includes/session.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header('Location: login');
    exit;
}

header('Location: learners?add=1');
exit;
