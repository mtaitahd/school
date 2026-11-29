<?php
require_once __DIR__ . '/../php/db_connection.php';
require_once __DIR__ . '/../php/includes/lang.php';
require_once __DIR__ . '/../php/includes/learner-session.php';
require_once __DIR__ . '/../php/includes/auth.php';
require_once __DIR__ . '/../php/includes/csrf.php';
require_once __DIR__ . '/../php/includes/SubscriptionMiddleware.php';

// Subscription enforcement for logged-in learners
if ($learner_logged_in) {
    SubscriptionMiddleware::requireAccess();
}

if (!empty($_SERVER['REQUEST_URI']) && preg_match('#/learner/learner/#', $_SERVER['REQUEST_URI'])) {
    $fixed = preg_replace('#/learner/learner/#', '/learner/', $_SERVER['REQUEST_URI']);
    header('Location: ' . $fixed, true, 301);
    exit;
}

$current_lang = isset($_GET['lang']) ? $_GET['lang'] : 'en';
$base_path = '../';
$active_nav = 'learning';

$activity_id = isset($_GET['activity_id']) ? intval($_GET['activity_id']) : 0;
$lang_page = 'activity.php?activity_id=' . $activity_id;

if ($activity_id === 0) {
    header('Location: categories?lang=' . $current_lang);
    exit;
}

$activity = $database->fetchOne("
    SELECT a.*, m.module_name, m.module_color, m.module_icon
    FROM legacy_activities a
    JOIN legacy_modules m ON a.module_id = m.module_id
    WHERE a.activity_id = ? AND a.is_active = 1
", [$activity_id]);

if (!$activity) {
    header('Location: categories?lang=' . $current_lang);
    exit;
}

$activity_data = json_decode($activity['activity_data'], true) ?: [];
$back_url = 'activities.php?module_id=' . (int)$activity['module_id'] . '&lang=' . $current_lang;
$home_url = '../index.php';

$activityName = strtolower($activity['activity_name'] ?? '');
if (($activity['activity_type'] ?? '') === 'counting') {
    if (strpos($activityName, 'sequenc') !== false) {
        $activity_data['engine'] = 'number_sequencing';
    } elseif (strpos($activityName, 'missing') !== false) {
        $activity_data['engine'] = 'missing_numbers';
    } elseif (strpos($activityName, 'recognition') !== false || strpos($activityName, 'recognise') !== false) {
        $activity_data['engine'] = 'number_identification';
    } else {
        $activity_data['engine'] = 'mango_counting';
        $activity_data['object'] = $activity_data['object'] ?? 'apple';
    }
} elseif (($activity['activity_type'] ?? '') === 'quiz') {
    $activity_data['engine'] = 'legacy_quiz';
    $activity_data['object'] = $activity_data['object'] ?? 'apple';
} elseif (($activity['activity_type'] ?? '') === 'shapes') {
    if (strpos($activityName, 'pattern') !== false) {
        $activity_data['engine'] = 'complete_pattern';
    } elseif (strpos($activityName, 'spatial') !== false) {
        $activity_data['engine'] = 'legacy_spatial';
    } else {
        $activity_data['engine'] = 'legacy_shapes';
    }
} elseif (($activity['activity_type'] ?? '') === 'addition') {
    $activity_data['engine'] = 'drag_addition';
} elseif (($activity['activity_type'] ?? '') === 'subtraction') {
    $activity_data['engine'] = 'visual_subtraction';
} elseif (($activity['activity_type'] ?? '') === 'matching') {
    $activity_data['engine'] = 'legacy_matching';
} elseif (($activity['activity_type'] ?? '') === 'game') {
    $activity_data['engine'] = 'legacy_game';
} elseif (($activity['activity_type'] ?? '') === 'song') {
    $activity_data['engine'] = 'legacy_song';
}
$activity_data['difficulty'] = $activity_data['difficulty'] ?? ($activity['difficulty_level'] ?? 'easy');

$engine = $activity_data['engine'] ?? $activity['activity_type'];
$isInteractiveEngine = in_array($engine, [
    'mango_counting', 'pattern_counting', 'number_identification', 'number_sequencing', 'number_tracing',
    'missing_numbers', 'match_quantity', 'dot_to_dot', 'identify_shapes',
    'shape_sorting', 'complete_pattern', 'drag_addition', 'visual_subtraction', 'number_line',
    'object_recognition', 'objects', 'sorting', 'math_game',
    'spec_count_objects', 'spec_zero_plate', 'spec_zero_drag', 'spec_zero_tap',
    'spec_ten_tap', 'spec_ten_drag', 'spec_ten_match', 'spec_ten_balloon'
], true);

/* Legacy activities have no active lesson table in the current live schema. */
$lesson_name = '';
$lesson_id = 0;
$activity_position = 0;
$total_in_lesson = 0;
$next_activity_id = 0;
?>
<!DOCTYPE html>
<html lang="<?php echo $current_lang; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity - Kona Ya Hisabati</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/activities.css?v=20261129a">
</head>
<body class="page-child activity-fullscreen">
    <div class="activity-topbar-simple">
        <a href="<?php echo htmlspecialchars($home_url); ?>" class="topbar-simple-btn topbar-home-btn" aria-label="Home" title="Home">
            <i class="fas fa-home"></i>
        </a>
        <a href="<?php echo htmlspecialchars($back_url); ?>" class="topbar-simple-btn" aria-label="Back" title="Back to activities">
            <i class="fas fa-arrow-left"></i>
        </a>
        <?php if ($lesson_name && $total_in_lesson > 0): ?>
        <span class="topbar-simple-progress">
            <?php echo $activity_position; ?> / <?php echo $total_in_lesson; ?>
        </span>
        <?php endif; ?>
        <?php
        $alt_lang = ($current_lang === 'sw') ? 'en' : 'sw';
        $alt_label = ($current_lang === 'sw') ? 'EN' : 'SW';
        $alt_lang_page = 'activity.php?activity_id=' . $activity_id . '&lang=' . $alt_lang;
        ?>
        <a href="<?php echo htmlspecialchars($alt_lang_page); ?>" class="topbar-simple-btn topbar-lang-btn" aria-label="Switch language" title="<?php echo $current_lang === 'sw' ? 'Switch to English' : 'Badili ku Kiswahili'; ?>">
            <i class="fas fa-language"></i>
            <span class="topbar-lang-label"><?php echo $alt_label; ?></span>
        </a>
    </div>

    <?php $instr = $activity_data['instruction'] ?? ''; ?>
    <?php if ($instr): ?>
    <div class="activity-instruction-bar" id="activityInstructionBar">
        <span class="instruction-icon">📋</span>
        <span class="instruction-text"><?php echo htmlspecialchars($instr); ?></span>
    </div>
    <?php endif; ?>

    <div class="activity-display" id="activityDisplay"></div>

    <div class="answer-options" id="answerOptions"></div>

    <div id="legacyQuizStatus" class="legacy-quiz-status" style="display:none;">
        <span><?php echo $current_lang === 'sw' ? 'Alama' : 'Score'; ?>: <strong id="scoreDisplay">0</strong></span>
        <span><?php echo $current_lang === 'sw' ? 'Swali' : 'Question'; ?> <strong id="currentQuestion">1</strong>/<strong id="totalQuestions">5</strong></span>
        <div class="legacy-quiz-progress"><div id="progressBar" role="progressbar" aria-valuemin="0" aria-valuemax="100">0%</div></div>
    </div>

    <div class="activity-footer-bar" id="nextActivityBar" style="display: none;">
        <button type="button" class="btn-child btn-child-green btn-child-large btn-bounce" id="nextActivityBtn">
            <i class="fas fa-arrow-right" aria-hidden="true"></i>
            <?php echo htmlspecialchars($t['activity_next']); ?>
        </button>
    </div>




    <div class="a11y-toolbar">
        <button type="button" class="a11y-btn" id="toggleContrast" title="High contrast"><i class="fas fa-adjust"></i></button>
        <button type="button" class="a11y-btn" id="toggleDyslexia" title="Dyslexia mode"><i class="fas fa-font"></i></button>
    </div>

    <audio id="audioPlayer" preload="auto"></audio>

    <script>
        window.ACTIVITY_CONFIG = {
            activityData: <?php echo json_encode($activity_data); ?>,
            activityType: <?php echo json_encode($activity['activity_type']); ?>,
            activityName: <?php echo json_encode($activity['activity_name']); ?>,
            activityDescription: <?php echo json_encode($activity['activity_description'] ?? ''); ?>,
            csrfToken: <?php echo json_encode(csrf_token()); ?>,
            engine: <?php echo json_encode($engine); ?>,
            audioInstruction: <?php echo json_encode($activity['audio_instruction']); ?>,
            moduleId: <?php echo (int)$activity['module_id']; ?>,
            activityId: <?php echo (int)$activity_id; ?>,
            saveProgressUrl: '../api/save-progress.php',
            lang: <?php echo json_encode($current_lang); ?>,
            totalQuestions: 5,
            lessonName: <?php echo json_encode($lesson_name); ?>,
            activityPosition: <?php echo $activity_position; ?>,
            totalInLesson: <?php echo $total_in_lesson; ?>,
            nextActivityId: <?php echo $next_activity_id; ?>,
            nextActivityUrl: <?php echo $next_activity_id
                ? json_encode('activity?activity_id=' . $next_activity_id . '&lang=' . $current_lang)
                : json_encode('activities?module_id=' . (int)$activity['module_id'] . '&lang=' . $current_lang); ?>
        };
        function goBack() {
            window.location.href = ACTIVITY_CONFIG.nextActivityUrl || 'activities?module_id=' + ACTIVITY_CONFIG.moduleId + '&lang=' + ACTIVITY_CONFIG.lang;
        }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js?v=20260714b"></script>
    <script src="../js/activities/core.js?v=20261129a"></script>
    <script src="../js/activities/engines.js?v=20261129a"></script>
    <script src="../js/activities/registry.js?v=20261129a"></script>
    <script src="../js/activity-runner.js?v=20261129a"></script>
</body>
</html>



