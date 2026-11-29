<?php
require_once __DIR__ . '/php/db_connection.php';
require_once __DIR__ . '/php/includes/lang.php';

$current_lang = isset($_GET['lang']) ? $_GET['lang'] : 'en';
$base_path = '';
$active_nav = 'events';
$show_public_utility = true;
$page_title = 'Kona Ya Hisabati | Notes';
$page_description = 'News and updates from Kona Ya Hisabati.';

$slug = trim($_GET['slug'] ?? '');
$note = null;

if ($slug !== '') {
    $note = $database->fetchOne("SELECT * FROM notes WHERE slug = ? AND status = 'published'", [$slug]);
}

$note_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$note && $note_id) {
    $note = $database->fetchOne("SELECT * FROM notes WHERE id = ? AND status = 'published'", [$note_id]);
}

if (!$note) {
    http_response_code(404);
    $not_found = true;
} else {
    $page_title = htmlspecialchars($note['title']) . ' - Kona Ya Hisabati';
    $page_description = htmlspecialchars(mb_strimwidth(strip_tags($note['short_description'] ?: $note['full_content'] ?: ''), 0, 160, '...'));
}

$recent_notes = $database->fetchAll("SELECT id, title, slug, featured_image, short_description, publish_date, created_at FROM notes WHERE status = 'published'" . ($note ? " AND id != " . (int)$note['id'] : "") . " ORDER BY publish_date DESC, created_at DESC LIMIT 5");
$upcoming_events = $database->fetchAll("SELECT id, event_title, event_date, event_time FROM events WHERE status = 'published' AND event_date >= CURDATE() ORDER BY event_date ASC, event_time ASC LIMIT 3");
?>
<!DOCTYPE html>
<html lang="<?php echo $current_lang === 'sw' ? 'sw' : 'en'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($page_description); ?>">
    <?php if ($note): ?>
    <meta property="og:title" content="<?php echo htmlspecialchars($note['title']); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($page_description); ?>">
    <?php if ($note['featured_image']): ?>
    <meta property="og:image" content="<?php echo 'https://' . htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'localhost') . '/' . htmlspecialchars($note['featured_image']); ?>">
    <?php endif; ?>
    <meta property="og:type" content="article">
    <link rel="canonical" href="<?php echo 'https://' . htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'localhost') . '/notes/' . htmlspecialchars($note['slug']); ?>">
    <?php endif; ?>
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css?v=20261130-footer1">
    <link rel="stylesheet" href="css/public-details.css?v=20261130-2">
</head>
<body class="page-child page-story-detail">
    <?php include 'php/includes/header.php'; ?>

    <main>
        <section class="kyh-detail-banner"><h1><?php echo $current_lang === 'sw' ? 'Habari na Matukio' : 'News & Events'; ?></h1></section>
        <div class="kyh-detail-layout">
            <?php if (isset($not_found) && $not_found): ?>
                <section class="kyh-article-card kyh-detail-empty">
                    <i class="fas fa-file-circle-question" aria-hidden="true"></i>
                    <h2><?php echo $current_lang === 'sw' ? 'Taarifa haijapatikana' : 'News not found'; ?></h2>
                    <p><?php echo $current_lang === 'sw' ? 'Taarifa uliyotafuta haipo au haijachapishwa.' : 'The requested story could not be found or is no longer published.'; ?></p>
                    <a class="kyh-detail-back" href="events"><?php echo $current_lang === 'sw' ? 'Rudi kwenye habari' : 'Browse news and events'; ?><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                </section>
            <?php else: ?>
                <article class="kyh-article-card">
                    <p class="kyh-detail-kicker"><span></span><?php echo $current_lang === 'sw' ? 'HABARI ZA KONA YA HISABATI' : 'KONA YA HISABATI UPDATES'; ?></p>
                    <h2 class="kyh-article-title"><?php echo htmlspecialchars($note['title']); ?></h2>
                    <div class="kyh-article-meta"><i class="far fa-calendar-alt" aria-hidden="true"></i><?php echo date('F j, Y', strtotime($note['publish_date'] ?: $note['created_at'])); ?></div>
                    <?php if (!empty($note['featured_image'])): ?>
                        <img class="kyh-article-image" src="<?php echo htmlspecialchars($note['featured_image']); ?>" alt="<?php echo htmlspecialchars($note['title']); ?>">
                    <?php endif; ?>
                    <?php if (!empty($note['short_description'])): ?><p class="kyh-article-lead"><?php echo nl2br(htmlspecialchars($note['short_description'])); ?></p><?php endif; ?>
                    <?php if (!empty($note['full_content'])): ?><div class="kyh-article-content"><?php echo nl2br(htmlspecialchars($note['full_content'])); ?></div><?php endif; ?>
                    <a class="kyh-detail-back" href="events"><i class="fas fa-arrow-left" aria-hidden="true"></i><?php echo $current_lang === 'sw' ? 'Rudi kwenye habari na matukio' : 'Back to news and events'; ?></a>
                </article>
            <?php endif; ?>

            <aside class="kyh-detail-sidebar">
                <section class="kyh-sidebar-section">
                    <div class="kyh-sidebar-heading"><h2><?php echo $current_lang === 'sw' ? 'Habari na Matukio' : 'News & Events'; ?></h2><span></span></div>
                    <?php if (!$recent_notes): ?>
                        <p class="kyh-sidebar-empty"><?php echo $current_lang === 'sw' ? 'Hakuna habari nyingine kwa sasa.' : 'No other stories are available yet.'; ?></p>
                    <?php else: ?>
                        <div class="kyh-sidebar-stories">
                            <?php foreach ($recent_notes as $r): ?>
                                <a class="kyh-sidebar-story" href="notes/<?php echo htmlspecialchars($r['slug']); ?>">
                                    <?php if (!empty($r['featured_image'])): ?><img src="<?php echo htmlspecialchars($r['featured_image']); ?>" alt="" loading="lazy"><?php else: ?><span class="kyh-sidebar-placeholder"><i class="fas fa-book-open" aria-hidden="true"></i></span><?php endif; ?>
                                    <span class="kyh-sidebar-story-copy"><strong><?php echo htmlspecialchars($r['title']); ?></strong><small><?php echo date('F j, Y', strtotime($r['publish_date'] ?: $r['created_at'])); ?></small></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <section class="kyh-sidebar-section kyh-upcoming-section">
                    <div class="kyh-sidebar-heading"><h2><?php echo $current_lang === 'sw' ? 'Matukio Yajayo' : 'Upcoming Events'; ?></h2><span></span></div>
                    <?php if (!$upcoming_events): ?><p class="kyh-sidebar-empty"><?php echo $current_lang === 'sw' ? 'Hakuna tukio lililopangwa kwa sasa.' : 'No upcoming events are scheduled.'; ?></p><?php else: ?>
                        <?php foreach ($upcoming_events as $upcoming): ?><a class="kyh-upcoming-link" href="events?id=<?php echo (int)$upcoming['id']; ?>"><i class="far fa-calendar-check" aria-hidden="true"></i><span><strong><?php echo htmlspecialchars($upcoming['event_title']); ?></strong><small><?php echo date('M j, Y', strtotime($upcoming['event_date'])); ?></small></span></a><?php endforeach; ?>
                    <?php endif; ?>
                </section>
            </aside>
        </div>
    </main>

    <?php include 'php/includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
</body>
</html>
