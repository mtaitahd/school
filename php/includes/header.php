<?php
require_once __DIR__ . '/security.php';
sec_send_headers();

$base = $base_path ?? '';
$active = $active_nav ?? 'home';
$lang = $current_lang ?? 'en';
$lang_page = preg_replace('/\.php($|\?)/', '$1', $lang_page ?? basename($_SERVER['SCRIPT_NAME']));
$logo_src = $base . 'assets/images/logo.png';

if (session_status() === PHP_SESSION_NONE) {
    sec_session_start();
}

if (($layout ?? '') === 'dashboard') {
    return;
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/url_helpers.php';
require_once __DIR__ . '/nav-items.php';
include __DIR__ . '/paths-script.php';

$logged_role = auth_role();
$logged_name = auth_display_name();
$home_href = $nav_items[0]['href'] ?? app_web_path('index.php?lang=' . urlencode($lang));
$logout_href = ($logged_role && app_in_role_folder($logged_role)) ? '../logout.php' : app_web_path('logout.php');
$is_guest = ($logged_role === '');
$is_homepage = ($active === 'home' && ($layout ?? '') !== 'dashboard');
?>
<?php if ($is_homepage || !empty($show_public_utility)): ?>
<div class="kyh-utility-bar">
    <div class="kyh-utility-inner">
        <span><i class="fas fa-shapes" aria-hidden="true"></i> <?php echo $lang === 'sw' ? 'Hisabati ya furaha kwa watoto wa Tanzania' : 'Joyful mathematics for Tanzania’s young learners'; ?></span>
        <div><a href="<?php echo app_web_path('learner/login'); ?>"><?php echo $lang === 'sw' ? 'Ingia kama mwanafunzi' : 'Learner login'; ?></a><a href="<?php echo app_web_path('teacher/login'); ?>"><?php echo $lang === 'sw' ? 'Ingia kama mwalimu' : 'Teacher login'; ?></a><a href="<?php echo app_web_path('parent/login'); ?>"><?php echo $lang === 'sw' ? 'Ingia kama mzazi' : 'Parent login'; ?></a></div>
    </div>
</div>
<?php endif; ?>
<header class="kyh-brand-header">
    <div class="kyh-brand-inner">
        <a class="kyh-brand" href="<?php echo htmlspecialchars($home_href); ?>" aria-label="Kona Ya Hisabati home">
            <img src="<?php echo htmlspecialchars($logo_src); ?>" alt="" width="76" height="76">
            <span class="kyh-brand-copy">
                <strong>Kona Ya Hisabati</strong>
                <small><?php echo $lang === 'sw' ? 'Jifunze · Furahia · Fanikiwa' : 'Learn · Enjoy · Succeed'; ?></small>
            </span>
        </a>
        <div class="kyh-brand-promise">
            <span class="kyh-brand-promise-icon"><i class="fas fa-shapes" aria-hidden="true"></i></span>
            <span><strong><?php echo $lang === 'sw' ? 'Hisabati inakuwa rahisi' : 'Making maths joyful'; ?></strong><small><?php echo $lang === 'sw' ? 'Kwa watoto wa awali Tanzania' : 'For Tanzania’s early learners'; ?></small></span>
        </div>
    </div>
</header>

<nav class="navbar-modern kyh-navbar" role="navigation" aria-label="Main navigation">
    <div class="kyh-nav-inner">
        <?php if ($is_homepage || !empty($show_public_utility)): ?>
        <a class="kyh-nav-brand" href="<?php echo htmlspecialchars($home_href); ?>" aria-label="Kona Ya Hisabati home"><img src="<?php echo htmlspecialchars($logo_src); ?>" alt="Kona Ya Hisabati" width="58" height="58"><span><strong>Kona Ya Hisabati</strong><small><?php echo $lang === 'sw' ? 'Jifunze · Furahia · Fanikiwa' : 'Learn · Enjoy · Succeed'; ?></small></span></a>
        <?php endif; ?>
        <button type="button" class="hamburger-btn" id="hamburgerBtn" aria-label="Open menu" aria-expanded="false" aria-controls="navbarMenu">
            <span></span><span></span><span></span>
        </button>
        <ul class="navbar-menu" id="navbarMenu">
            <?php foreach ($nav_items as $item): ?>
            <li class="navbar-item<?php echo $active === $item['id'] ? ' active' : ''; ?>">
                <a href="<?php echo htmlspecialchars($item['href']); ?>" class="navbar-link">
                    <i class="fas <?php echo htmlspecialchars($item['icon']); ?>" aria-hidden="true"></i>
                    <span><?php echo htmlspecialchars($item['label']); ?></span>
                </a>
            </li>
            <?php endforeach; ?>
            <?php if ($is_homepage && $is_guest): ?>
            <li class="navbar-item kyh-mobile-register"><a href="<?php echo app_web_path('school-register.php'); ?>" class="navbar-link"><i class="fas fa-user-plus" aria-hidden="true"></i><span><?php echo $lang === 'sw' ? 'Sajili Sasa' : 'Register Now'; ?></span></a></li>
            <li class="navbar-item"><a href="<?php echo app_web_path('about?lang=' . urlencode($lang)); ?>" class="navbar-link"><i class="fas fa-circle-info" aria-hidden="true"></i><span><?php echo $lang === 'sw' ? 'Kuhusu Sisi' : 'About Us'; ?></span></a></li>
            <li class="navbar-item"><a href="<?php echo app_web_path('notes'); ?>" class="navbar-link"><i class="fas fa-book-open" aria-hidden="true"></i><span><?php echo $lang === 'sw' ? 'Maelezo' : 'Notes'; ?></span></a></li>
            <li class="navbar-item"><a href="<?php echo app_web_path('events'); ?>" class="navbar-link"><i class="fas fa-calendar-days" aria-hidden="true"></i><span><?php echo $lang === 'sw' ? 'Matukio' : 'News & Events'; ?></span></a></li>
            <li class="navbar-item"><a href="<?php echo app_web_path('contact'); ?>" class="navbar-link"><i class="fas fa-envelope" aria-hidden="true"></i><span><?php echo $lang === 'sw' ? 'Wasiliana Nasi' : 'Contact Us'; ?></span></a></li>
            <?php endif; ?>
            <?php if ($is_guest): ?>
            <li class="navbar-item"><a href="<?php echo app_web_path('school-register.php'); ?>" class="navbar-link"><i class="fas fa-school" aria-hidden="true"></i><span><?php echo $lang === 'sw' ? 'Sajili Shule' : 'Register a school'; ?></span></a></li>
            <li class="navbar-item"><a href="<?php echo app_web_path('independent-register.php'); ?>" class="navbar-link"><i class="fas fa-child" aria-hidden="true"></i><span><?php echo $lang === 'sw' ? 'Kujifunza Binafsi' : 'Independent learning'; ?></span></a></li>
            <li class="navbar-item navbar-login-group-mobile">
                <a href="<?php echo app_web_path('learner/login'); ?>" class="nav-login-pill learner"><i class="fas fa-child" aria-hidden="true"></i> <?php echo htmlspecialchars($t['nav_learner_login'] ?? 'Learner Login'); ?></a>
                <a href="<?php echo app_web_path('teacher/login'); ?>" class="nav-login-pill teacher"><i class="fas fa-chalkboard-teacher" aria-hidden="true"></i> <?php echo htmlspecialchars($t['nav_teacher_login'] ?? 'Teacher Login'); ?></a>
                <a href="<?php echo app_web_path('parent/login'); ?>" class="nav-login-pill parent"><i class="fas fa-user-friends" aria-hidden="true"></i> <?php echo htmlspecialchars($t['nav_parent_login'] ?? 'Parent Login'); ?></a>
            </li>
            <?php endif; ?>
        </ul>

        <div class="kyh-nav-tools">
            <?php if ($logged_name !== '' && $logged_role !== ''): ?>
                <?php if ($logged_role === 'parent'): ?>
                <a href="<?php echo app_web_path('payment'); ?>" class="nav-topup-btn"><i class="fas fa-wallet" aria-hidden="true"></i><span>Top up</span></a>
                <?php endif; ?>
                <span class="navbar-user-name"><?php echo htmlspecialchars($logged_name); ?></span>
                <a href="<?php echo htmlspecialchars($logout_href); ?>" class="nav-login-pill teacher"><i class="fas fa-sign-out-alt" aria-hidden="true"></i><span><?php echo htmlspecialchars($t['nav_logout'] ?? 'Logout'); ?></span></a>
            <?php elseif ($is_guest): ?>
            <div class="navbar-login-group">
                <a href="<?php echo app_web_path('learner/login'); ?>" class="nav-login-pill learner" title="<?php echo htmlspecialchars($t['nav_learner_login'] ?? 'Learner Login'); ?>"><i class="fas fa-child" aria-hidden="true"></i><span class="nav-pill-label"><?php echo htmlspecialchars($lang === 'sw' ? 'Mwanafunzi' : 'Learner'); ?></span></a>
                <a href="<?php echo app_web_path('teacher/login'); ?>" class="nav-login-pill teacher" title="<?php echo htmlspecialchars($t['nav_teacher_login'] ?? 'Teacher Login'); ?>"><i class="fas fa-chalkboard-teacher" aria-hidden="true"></i><span class="nav-pill-label"><?php echo htmlspecialchars($lang === 'sw' ? 'Mwalimu' : 'Teacher'); ?></span></a>
                <a href="<?php echo app_web_path('parent/login'); ?>" class="nav-login-pill parent" title="<?php echo htmlspecialchars($t['nav_parent_login'] ?? 'Parent Login'); ?>"><i class="fas fa-user-friends" aria-hidden="true"></i><span class="nav-pill-label"><?php echo htmlspecialchars($lang === 'sw' ? 'Mzazi' : 'Parent'); ?></span></a>
            </div>
            <?php endif; ?>
            <?php if ($is_homepage && $is_guest): ?><a class="kyh-register-cta" href="<?php echo app_web_path('school-register.php'); ?>"><?php echo $lang === 'sw' ? 'Sajili Sasa' : 'Register Now'; ?></a><?php endif; ?>
            <div class="language-dropdown">
                <button type="button" class="language-btn" aria-haspopup="true" aria-expanded="false"><i class="fas fa-globe" aria-hidden="true"></i><span><?php echo strtoupper($lang); ?></span><i class="fas fa-chevron-down" aria-hidden="true"></i></button>
                <div class="language-menu" role="menu">
                    <a href="<?php echo ui_lang_url($lang_page, 'en'); ?>" class="language-option" role="menuitem">English</a>
                    <a href="<?php echo ui_lang_url($lang_page, 'sw'); ?>" class="language-option" role="menuitem">Kiswahili</a>
                </div>
            </div>
        </div>
    </div>
</nav>
