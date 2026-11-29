<?php
$base = $base_path ?? '';
$lang = $current_lang ?? 'en';
include __DIR__ . '/paths-script.php';

require_once __DIR__ . '/url_helpers.php';
if (!isset($nav_items)) {
    require_once __DIR__ . '/nav-items.php';
}
$footer_notes = $kyh_notes ?? [];
if (empty($footer_notes) && isset($database)) {
    try {
        $footer_notes = $database->fetchAll("SELECT id, title, slug, featured_image, publish_date, created_at FROM notes WHERE status = 'published' ORDER BY COALESCE(publish_date, created_at) DESC LIMIT 3");
    } catch (Throwable $e) {
        error_log('Footer news load error: ' . $e->getMessage());
    }
}
?>
<footer class="site-footer">
    <div class="kyh-footer-contact-strip">
        <div><i class="fas fa-location-dot" aria-hidden="true"></i><span><small><?php echo $lang === 'sw' ? 'Mahali' : 'Location'; ?></small><strong>Tanzania</strong></span></div>
        <div><i class="fas fa-envelope" aria-hidden="true"></i><span><small><?php echo $lang === 'sw' ? 'Wasiliana nasi' : 'Contact us'; ?></small><strong>info@konahisabati.com</strong></span></div>
        <div><i class="fab fa-whatsapp" aria-hidden="true"></i><span><small><?php echo $lang === 'sw' ? 'WhatsApp' : 'WhatsApp'; ?></small><strong>+255 655 879 005</strong></span></div>
    </div>
    <div class="container-child">
        <div class="row-child footer-grid kyh-reference-footer-grid">
            <div class="col-child-3 footer-col">
                <h3 class="footer-heading"><?php echo $lang === 'sw' ? 'Kuhusu Sisi' : 'About Us'; ?></h3>
                <p class="footer-text"><?php echo htmlspecialchars($t['footer_tagline'] ?? 'Interactive numeracy for Tanzanian early grade learners.'); ?></p>
                <div class="footer-social">
                    <a href="#" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="#" aria-label="YouTube"><i class="fab fa-youtube"></i></a>
                    <a href="https://wa.me/255655879005" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                </div>
            </div>
            <div class="col-child-3 footer-col">
                <h3 class="footer-heading"><?php echo $lang === 'sw' ? 'Viungo Muhimu' : 'Quick Links'; ?></h3>
                <ul class="footer-links">
                    <?php foreach ($nav_items as $item): ?><li><a href="<?php echo htmlspecialchars($item['href']); ?>"><?php echo htmlspecialchars($item['label']); ?></a></li><?php endforeach; ?>
                    <li><a href="<?php echo app_web_path('notes'); ?>"><?php echo $lang === 'sw' ? 'Maelezo' : 'Notes'; ?></a></li>
                    <li><a href="<?php echo app_web_path('events'); ?>"><?php echo $lang === 'sw' ? 'Matukio' : 'Events'; ?></a></li>
                    <li><a href="<?php echo app_web_path('about?lang=' . urlencode($lang)); ?>"><?php echo htmlspecialchars($t['footer_about'] ?? 'About'); ?></a></li>
                    <li><a href="<?php echo app_web_path('contact'); ?>"><?php echo htmlspecialchars($t['footer_contact'] ?? 'Contact'); ?></a></li>
                    <li><a href="<?php echo app_web_path('terms'); ?>"><?php echo htmlspecialchars($t['footer_terms'] ?? 'Terms'); ?></a></li>
                </ul>
            </div>
            <div class="col-child-3 footer-col kyh-footer-news">
                <h3 class="footer-heading"><?php echo $lang === 'sw' ? 'Habari' : 'News & Events'; ?></h3>
                <?php if (!empty($footer_notes)): foreach (array_slice($footer_notes, 0, 3) as $note): ?>
                <a class="kyh-footer-news-item" href="<?php echo app_web_path('notes?id=' . (int) $note['id']); ?>">
                    <?php if (!empty($note['featured_image'])): ?><img src="<?php echo htmlspecialchars($note['featured_image']); ?>" alt="" loading="lazy"><?php else: ?><span class="kyh-footer-news-placeholder"><i class="fas fa-book-open" aria-hidden="true"></i></span><?php endif; ?>
                    <span><strong><?php echo htmlspecialchars($note['title']); ?></strong><small><?php echo date('F j, Y', strtotime($note['publish_date'] ?: $note['created_at'])); ?></small></span>
                </a>
                <?php endforeach; else: ?><p class="footer-text"><?php echo $lang === 'sw' ? 'Taarifa mpya zitaonekana hapa.' : 'New learning notes and events will appear here.'; ?></p><?php endif; ?>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; <?php echo date('Y'); ?> Kona Ya Hisabati. All rights reserved.</p>
        </div>
    </div>
</footer>
<div class="a11y-toolbar" role="group" aria-label="Customizer options">
    <span class="whatsapp-label">Need Support?</span>
    <button type="button" class="a11y-btn" id="btnWhatsApp" title="Chat on WhatsApp" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></button>
    <button type="button" class="a11y-btn" id="btnFont" title="Change font" aria-label="Cycle font"><i class="fas fa-font"></i></button>
    <button type="button" class="a11y-btn" id="btnColor" title="Change color theme" aria-label="Cycle color theme"><i class="fas fa-palette"></i></button>
</div>

<script src="<?php echo ($base_path ?? '') . 'js/customizer.js'; ?>"></script>
