<?php
$current_lang = isset($_GET['lang']) && $_GET['lang'] === 'sw' ? 'sw' : 'en';
$page_title = 'Kona Ya Hisabati | Pre-Primary Mathematics Learning';
$page_description = 'Kona Ya Hisabati is a joyful, bilingual mathematics learning platform for pre-primary children in Tanzania.';
$base_path = '';
$active_nav = 'home';
$lang_page = 'index.php';

require_once __DIR__ . '/php/db_connection.php';
require_once __DIR__ . '/php/includes/lang.php';
require_once __DIR__ . '/php/includes/settings.php';

$kyh_notes = $kyh_events = $kyh_ticker_items = $kyh_governance = $benefit_cards = [];
$total_students = 0;
$total_schools = 0;
try {
    require_once __DIR__ . '/php/includes/announcements-data.php';
    $kyh_notes = $database->fetchAll("SELECT id, title, slug, featured_image, short_description, publish_date, created_at FROM notes WHERE status = 'published' ORDER BY COALESCE(publish_date, created_at) DESC LIMIT 3");
    $kyh_events = $database->fetchAll("SELECT id, event_title, event_date, event_time FROM events WHERE status = 'published' AND event_date >= CURDATE() ORDER BY event_date ASC LIMIT 4");
    $studentRow = $database->fetchOne("SELECT COUNT(*) AS count FROM users WHERE role = 'learner'");
    $total_students = (int) ($studentRow['count'] ?? 0);
    $schoolRow = $database->fetchOne("SELECT COUNT(*) AS count FROM schools WHERE status = 'active'");
    $total_schools = (int) ($schoolRow['count'] ?? 0);
    $benefit_cards = $database->fetchAll("SELECT * FROM benefit_cards WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
} catch (Exception $e) {
    error_log('Homepage data load error: ' . $e->getMessage());
}
$titleParts = preg_split('/\s+/', trim($t['hero_title']));
$heroLeadTitle = implode(' ', array_slice($titleParts, 0, 2));
$heroAccentTitle = implode(' ', array_slice($titleParts, 2));
?>
<!doctype html>
<html lang="<?php echo $current_lang === 'sw' ? 'sw' : 'en'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b4775">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <?php include __DIR__ . '/php/includes/seo-head.php'; ?>
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css?v=20261130-footer1">
    <link rel="stylesheet" href="css/homepage.css?v=20261130-5">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="page-child page-home-redesign">
    <a class="kyh-skip-link" href="#main-content"><?php echo $current_lang === 'sw' ? 'Ruka kwenda kwenye maudhui' : 'Skip to content'; ?></a>
    <?php include __DIR__ . '/php/includes/header.php'; ?>

    <?php if (!empty($kyh_ticker_items)): ?>
    <div class="kyh-announcement" aria-label="Announcements">
        <span class="kyh-announcement-label"><i class="fas fa-bullhorn" aria-hidden="true"></i> <?php echo $current_lang === 'sw' ? 'TANGAZO' : 'NOTICE'; ?></span>
        <div class="kyh-announcement-track">
            <?php foreach ($kyh_ticker_items as $ticker): ?>
                <span><?php if (!empty($ticker['url'])): ?><a href="<?php echo htmlspecialchars($ticker['url']); ?>" target="_blank" rel="noopener"><?php endif; ?><?php echo htmlspecialchars($ticker['message']); ?><?php if (!empty($ticker['url'])): ?></a><?php endif; ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <main id="main-content">
        <section class="kyh-hero" id="home" aria-labelledby="kyh-hero-title">
            <img class="kyh-hero-image" src="assets/images/1.jpeg" alt="Pre-primary learners practising numbers with colourful mathematics materials" fetchpriority="high">
            <div class="kyh-hero-veil" aria-hidden="true"></div>
            <div class="kyh-container kyh-hero-inner">
                <div class="kyh-hero-copy">
                    <p class="kyh-eyebrow kyh-eyebrow-light"><span></span><?php echo $current_lang === 'sw' ? 'JIFUNZE · FURAHIA · FANIKIWA' : 'LEARN · ENJOY · SUCCEED'; ?></p>
                    <h1 id="kyh-hero-title"><?php echo htmlspecialchars($heroLeadTitle); ?><em><?php echo htmlspecialchars($heroAccentTitle); ?></em></h1>
                    <p class="kyh-hero-lead"><?php echo htmlspecialchars($t['hero_sub']); ?></p>
                    <div class="kyh-hero-actions">
                        <button type="button" onclick="handleStartLearning()" class="kyh-button kyh-button-primary"><i class="fas fa-play" aria-hidden="true"></i><?php echo htmlspecialchars($t['btn_start']); ?></button>
                        <a href="#why-kyh" class="kyh-button kyh-button-outline"><?php echo $current_lang === 'sw' ? 'Gundua jukwaa' : 'Explore the platform'; ?><i class="fas fa-arrow-down" aria-hidden="true"></i></a>
                    </div>
                    <div class="kyh-hero-stats" aria-label="Platform highlights">
                        <div><strong><?php echo number_format($total_schools); ?></strong><span><?php echo $current_lang === 'sw' ? 'Shule' : 'Schools'; ?></span></div>
                        <div><strong><?php echo number_format($total_students); ?></strong><span><?php echo $current_lang === 'sw' ? 'Wanafunzi' : 'Learners'; ?></span></div>
                    </div>
                </div>
                <div class="kyh-hero-note"><span><i class="fas fa-shapes" aria-hidden="true"></i></span><div><strong><?php echo $current_lang === 'sw' ? 'Hisabati kwa vitendo' : 'Maths through play'; ?></strong></div></div>
            </div>
            <div class="kyh-hero-indicators" role="group" aria-label="Choose a hero photograph">
                <?php foreach (['1.jpeg', '2.jpeg', '3.jpeg', '4.jpeg'] as $slideIndex => $slideImage): ?>
                <button type="button" class="<?php echo $slideIndex === 0 ? 'active' : ''; ?>" data-hero-image="assets/images/<?php echo $slideImage; ?>" aria-label="<?php echo $current_lang === 'sw' ? 'Picha ' : 'Photo '; ?><?php echo $slideIndex + 1; ?>" aria-pressed="<?php echo $slideIndex === 0 ? 'true' : 'false'; ?>"></button>
                <?php endforeach; ?>
            </div>
            <div class="kyh-hero-accent" aria-hidden="true"><i></i><i></i><i></i></div>
        </section>

        <div class="kyh-reference-below-hero">
        <div class="kyh-reference-feature-column">
        <section class="kyh-benefits" id="why-kyh" aria-labelledby="benefits-title">
            <div class="kyh-container">
                <div class="kyh-section-heading">
                    <p class="kyh-eyebrow"><span></span><?php echo $current_lang === 'sw' ? 'KWANINI SISI' : 'WHY US'; ?></p>
                    <h2 id="benefits-title"><?php echo $current_lang === 'sw' ? 'Mwanzo mzuri wa kujifunza hisabati.' : 'A brighter beginning with maths.'; ?></h2>
                    <p><?php echo $current_lang === 'sw' ? 'Shughuli rahisi, za kuvutia na zinazowasaidia watoto kujenga uelewa hatua kwa hatua.' : 'Simple, engaging activities help children build confidence with numbers one step at a time.'; ?></p>
                </div>
                <div class="kyh-benefit-grid">
                    <?php
                    $defaultBenefits = $current_lang === 'sw' ? [
                        ['fa-shield-heart', 'Salama kwa watoto', 'Wanafunzi wanaweza kujifunza bila kuhitaji barua pepe.'],
                        ['fa-hand-pointer', 'Rahisi kuanza', 'Picha na vitufe vikubwa vinawasaidia watoto kutumia jukwaa.'],
                        ['fa-mobile-screen-button', 'Kwenye kifaa chochote', 'Tumia simu, kompyuta kibao au kompyuta.'],
                        ['fa-book-open-reader', 'Mtaala wa Tanzania', 'Shughuli zinaendana na msingi wa hisabati wa elimu ya awali.'],
                    ] : [
                        ['fa-shield-heart', 'Safe for children', 'Learners can get started without needing an email address.'],
                        ['fa-hand-pointer', 'Easy to use', 'Clear visuals and simple activities help children learn independently.'],
                        ['fa-mobile-screen-button', 'Works on any device', 'Learn on a phone, tablet or computer.'],
                        ['fa-book-open-reader', 'Made for Tanzania', 'Numeracy activities support the local pre-primary curriculum.'],
                    ];
                    if (empty($benefit_cards)):
                        foreach ($defaultBenefits as $i => $benefit): ?>
                    <article class="kyh-benefit-card kyh-benefit-card-<?php echo $i + 1; ?>">
                        <span class="kyh-benefit-icon"><i class="fas <?php echo $benefit[0]; ?>" aria-hidden="true"></i></span>
                        <h3><?php echo htmlspecialchars($benefit[1]); ?></h3><p><?php echo htmlspecialchars($benefit[2]); ?></p>
                    </article>
                        <?php endforeach;
                    else:
                        foreach ($benefit_cards as $i => $card): ?>
                    <article class="kyh-benefit-card kyh-benefit-card-<?php echo ($i % 4) + 1; ?>">
                        <span class="kyh-benefit-icon"><i class="fas <?php echo htmlspecialchars($card['icon'] ?: 'fa-star'); ?>" aria-hidden="true"></i></span>
                        <h3><?php echo htmlspecialchars($current_lang === 'sw' ? $card['title_sw'] : $card['title_en']); ?></h3>
                        <p><?php echo htmlspecialchars($current_lang === 'sw' ? $card['description_sw'] : $card['description_en']); ?></p>
                    </article>
                        <?php endforeach;
                    endif; ?>
                </div>
            </div>
        </section>
        </div>

        <aside class="kyh-updates" id="updates" aria-labelledby="updates-title">
                <div class="kyh-updates-heading"><p class="kyh-eyebrow"><span></span><?php echo $current_lang === 'sw' ? 'TAARIFA' : 'LATEST UPDATES'; ?></p><h2 id="updates-title"><?php echo $current_lang === 'sw' ? 'Habari na matukio' : 'Notes & events'; ?></h2><span class="kyh-updates-rule"></span></div>
                <div class="kyh-updates-grid">
                    <div class="kyh-notes-area">
                        <?php if ($kyh_notes): ?><div class="kyh-note-grid">
                            <?php foreach ($kyh_notes as $note): ?>
                            <a class="kyh-note-card" href="notes?id=<?php echo (int) $note['id']; ?>">
                                <?php if (!empty($note['featured_image'])): ?><img src="<?php echo htmlspecialchars($note['featured_image']); ?>" alt="" loading="lazy"><?php else: ?><div class="kyh-note-placeholder"><i class="fas fa-book-open" aria-hidden="true"></i></div><?php endif; ?>
                                <div class="kyh-note-body"><small><?php echo date('M j, Y', strtotime($note['publish_date'] ?: $note['created_at'])); ?></small><h3><?php echo htmlspecialchars($note['title']); ?></h3><?php if (!empty($note['short_description'])): ?><p><?php echo htmlspecialchars($note['short_description']); ?></p><?php endif; ?><span><?php echo $current_lang === 'sw' ? 'Soma zaidi' : 'Read note'; ?><i class="fas fa-arrow-right" aria-hidden="true"></i></span></div>
                            </a>
                            <?php endforeach; ?>
                        </div><?php else: ?>
                            <div class="kyh-empty"><i class="fas fa-book-open" aria-hidden="true"></i><strong><?php echo $current_lang === 'sw' ? 'Maelezo mapya yataonekana hapa.' : 'New learning notes will appear here.'; ?></strong></div>
                        <?php endif; ?>
                        <a class="kyh-text-link" href="notes"><?php echo $current_lang === 'sw' ? 'Angalia maelezo yote' : 'View all notes'; ?><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <aside class="kyh-events-card" aria-labelledby="events-title">
                        <div class="kyh-events-heading"><span><i class="fas fa-calendar-days" aria-hidden="true"></i></span><h3 id="events-title"><?php echo $current_lang === 'sw' ? 'Matukio yajayo' : 'Upcoming events'; ?></h3></div>
                        <?php if ($kyh_events): ?>
                            <?php foreach ($kyh_events as $event): $eventDate = new DateTime($event['event_date']); ?>
                            <div class="kyh-event"><time datetime="<?php echo htmlspecialchars($eventDate->format('Y-m-d')); ?>"><strong><?php echo $eventDate->format('d'); ?></strong><span><?php echo htmlspecialchars($eventDate->format('M')); ?></span></time><div><h4><?php echo htmlspecialchars($event['event_title']); ?></h4><?php if (!empty($event['event_time'])): ?><small><i class="far fa-clock" aria-hidden="true"></i> <?php echo htmlspecialchars($event['event_time']); ?></small><?php endif; ?></div></div>
                            <?php endforeach; ?>
                        <?php else: ?><div class="kyh-no-events"><i class="far fa-calendar-xmark" aria-hidden="true"></i><p><?php echo $current_lang === 'sw' ? 'Hakuna matukio yaliyoratibiwa kwa sasa.' : 'No upcoming events are scheduled right now.'; ?></p></div><?php endif; ?>
                        <a class="kyh-events-link" href="events"><?php echo $current_lang === 'sw' ? 'Matukio yote' : 'All events'; ?><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                    </aside>
                </div>
        </aside>
        </div>

        <section class="kyh-about-preview" aria-labelledby="about-preview-title">
            <div class="kyh-container kyh-about-preview-inner">
                <div class="kyh-about-preview-photo"><img src="assets/images/1.jpeg" alt="Children learning mathematics together with colourful abacuses" loading="lazy"><span class="kyh-about-years"><strong>480+</strong><small><?php echo $current_lang === 'sw' ? 'Shughuli za kujifunza' : 'Learning activities'; ?></small></span></div>
                <div class="kyh-about-preview-copy"><p class="kyh-eyebrow"><span></span><?php echo $current_lang === 'sw' ? 'KUHUSU SISI' : 'ABOUT US'; ?></p><h2 id="about-preview-title"><?php echo $current_lang === 'sw' ? 'Kujifunza hisabati kwa furaha na vitendo.' : 'Making mathematics joyful and practical.'; ?></h2><p><?php echo $current_lang === 'sw' ? 'Kona Ya Hisabati ni jukwaa la kidijitali linalowasaidia watoto wa Tanzania kujifunza hisabati ya elimu ya awali kupitia shughuli shirikishi na rafiki kwa mtoto.' : 'Kona Ya Hisabati helps Tanzanian early learners discover the joy of mathematics through interactive, child-friendly digital activities designed for Pre-Primary education.'; ?></p><a class="kyh-about-link" href="about?lang=<?php echo urlencode($current_lang); ?>"><?php echo $current_lang === 'sw' ? 'Kuhusu Kona Ya Hisabati' : 'Learn more about us'; ?><i class="fas fa-arrow-right" aria-hidden="true"></i></a></div>
            </div>
        </section>

        <?php if (!empty($kyh_governance)): ?>
        <section class="kyh-team" id="team" aria-labelledby="team-title">
            <div class="kyh-container">
                <div class="kyh-section-heading"><p class="kyh-eyebrow"><span></span><?php echo $current_lang === 'sw' ? 'WATU WETU' : 'OUR PEOPLE'; ?></p><h2 id="team-title"><?php echo $current_lang === 'sw' ? 'Timu ya Kona Ya Hisabati.' : 'Meet our team.'; ?></h2><p><?php echo $current_lang === 'sw' ? 'Walimu na wasimamizi wanaosaidia watoto kufurahia kujifunza.' : 'The educators and leaders helping children enjoy learning.'; ?></p></div>
                <div class="kyh-team-grid">
                    <?php foreach (array_slice($kyh_governance, 0, 5) as $person): ?>
                    <article class="kyh-person-card">
                        <?php if (!empty($person['image_path'])): ?><img src="<?php echo htmlspecialchars($person['image_path']); ?>" alt="<?php echo htmlspecialchars($person['name']); ?>" loading="lazy"><?php else: ?><div class="kyh-person-placeholder"><i class="fas fa-user" aria-hidden="true"></i></div><?php endif; ?>
                        <div><h3><?php echo htmlspecialchars($person['name']); ?></h3><p><?php echo htmlspecialchars($person['title']); ?></p></div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <?php include __DIR__ . '/php/includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js?v=20261129-2"></script>
    <script>
    (function () {
        var hero = document.querySelector('.kyh-hero');
        if (!hero) return;
        var image = hero.querySelector('.kyh-hero-image');
        var buttons = Array.prototype.slice.call(hero.querySelectorAll('[data-hero-image]'));
        if (!image || !buttons.length) return;
        var current = 0;
        function showSlide(index) {
            current = (index + buttons.length) % buttons.length;
            image.classList.add('is-changing');
            window.setTimeout(function () {
                image.src = buttons[current].getAttribute('data-hero-image');
                image.classList.remove('is-changing');
            }, 180);
            buttons.forEach(function (button, i) {
                var active = i === current;
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }
        buttons.forEach(function (button, i) { button.addEventListener('click', function () { showSlide(i); }); });
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            window.setInterval(function () { showSlide(current + 1); }, 6500);
        }
    }());
    </script>
    <script>
    var startLearningRestricted = <?php echo is_start_learning_restricted() ? 'true' : 'false'; ?>;
    function handleStartLearning() {
        if (!startLearningRestricted) {
            window.location.href = 'learner/categories?lang=<?php echo $current_lang; ?>';
            return;
        }
        Swal.fire({
            title: '<?php echo $current_lang === 'sw' ? 'Ingiza Jina Lako la Mtumiaji' : 'Enter Your Username'; ?>',
            text: '<?php echo $current_lang === 'sw' ? 'Tumia jina ulilopewa na mwalimu au mzazi wako.' : 'Use the username given to you by your teacher or parent.'; ?>',
            input: 'text', inputPlaceholder: '<?php echo $current_lang === 'sw' ? 'Jina la mtumiaji' : 'Username'; ?>',
            showCancelButton: true, confirmButtonText: '<?php echo $current_lang === 'sw' ? 'Anza kujifunza' : 'Start learning'; ?>',
            preConfirm: function(username) {
                if (!username || !username.trim()) { Swal.showValidationMessage('<?php echo $current_lang === 'sw' ? 'Tafadhali ingiza jina lako.' : 'Please enter your username.'; ?>'); return false; }
                return fetch('api/check-learner.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'username='+encodeURIComponent(username.trim())})
                    .then(function(response){return response.json();})
                    .then(function(data){if(data.error){Swal.showValidationMessage(data.error);return false;}return data;})
                    .catch(function(){Swal.showValidationMessage('<?php echo $current_lang === 'sw' ? 'Hitilafu ya mtandao. Jaribu tena.' : 'Network error. Please try again.'; ?>');return false;});
            }
        }).then(function(result){
            if (!result.value) return;
            var data = result.value;
            if (!data.exists || !data.can_access) {
                Swal.fire({icon:data.exists?'warning':'error', title:data.exists?'<?php echo $current_lang === 'sw' ? 'Malipo Yanahitajika' : 'Access required'; ?>':'<?php echo $current_lang === 'sw' ? 'Jina Halijulikani' : 'Username not found'; ?>', text:data.message || '<?php echo $current_lang === 'sw' ? 'Muulize mwalimu au mzazi wako akusaidie.' : 'Ask your teacher or parent for help.'; ?>'});
            } else if (data.redirect) { window.location.href = data.redirect; }
        });
    }
    </script>
</body>
</html>
