<?php
/** @var QNH\View $v */
// Espace élève : cadre d'application (pas le menu du site vitrine)
$app = str_starts_with($v->page, 'account');
$appLinks = [['account', 'account.tab_sessions'], ['book', 'account.tab_book'], ['packs', 'account.tab_hours'], ['account_profile', 'account.tab_profile']];
?>
<header<?= $app ? ' class="app-header"' : '' ?>>
  <div class="headbar">
    <a href="<?= $v->url('home') ?>" class="logo" aria-label="QNH Formation"><?= $v->render('partials/mark') ?><span class="logo-word">Formation</span></a>
    <div class="head-menu" id="headMenu">
      <nav aria-label="<?= $app ? $v->e(strip_tags($v->t('nav.app'))) : 'Navigation' ?>">
        <?php if ($app): ?>
        <?php foreach ($appLinks as [$page, $label]): ?>
        <a href="<?= $v->url($page) ?>"<?= $v->page === $page ? ' aria-current="page"' : '' ?>><?= $v->t($label) ?></a>
        <?php endforeach; ?>
        <a href="<?= $v->url('home') ?>" class="nav-site"><?= $v->t('nav.site') ?></a>
        <button type="button" class="theme-item" data-theme-toggle hidden><svg class="theme-ic-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg><svg class="theme-ic-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/></svg><span class="theme-to-light"><?= $v->t('nav.theme_light') ?></span><span class="theme-to-dark"><?= $v->t('nav.theme_dark') ?></span></button>
        <?php else: ?>
        <a href="<?= $v->section('method') ?>"><?= $v->t('nav.method') ?></a>
        <a href="<?= $v->section('band') ?>"><?= $v->t('nav.subjects') ?></a>
        <a href="<?= $v->section('about') ?>"><?= $v->t('nav.about') ?></a>
        <a href="<?= $v->url('pricing') ?>"<?= $v->page === 'pricing' ? ' aria-current="page"' : '' ?>><?= $v->t('nav.pricing') ?></a>
        <a href="<?= $v->section('faq') ?>"><?= $v->t('nav.faq') ?></a>
        <a href="<?= $v->url('account') ?>" class="menu-only"<?= $v->student ? '' : ' data-auth' ?>><?= $v->student ? $v->t('nav.account_signed', ['first' => $v->e($v->student['first'])]) : $v->t('nav.account') ?></a>
        <button type="button" class="theme-item" data-theme-toggle hidden><svg class="theme-ic-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg><svg class="theme-ic-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/></svg><span class="theme-to-light"><?= $v->t('nav.theme_light') ?></span><span class="theme-to-dark"><?= $v->t('nav.theme_dark') ?></span></button>
        <?php endif; ?>
      </nav>
    </div>
    <?php if (!$app): ?>
    <?php if ($v->student): $first = $v->e($v->student['first']); ?>
    <a href="<?= $v->url('account') ?>" class="btn btn-ghost head-portal signed-in" aria-label="<?= $v->e(strip_tags($v->t('nav.account_signed', ['first' => $first]))) ?>" title="<?= $v->e(strip_tags($v->t('nav.account_signed', ['first' => $first]))) ?>">
      <span class="avatar" aria-hidden="true"><?= $v->e(mb_strtoupper(mb_substr($v->student['first'], 0, 1))) ?></span><span class="who"><?= $v->t('nav.student_area') ?></span>
    </a>
    <?php else: ?>
    <a href="<?= $v->url('account') ?>" class="btn btn-ghost head-portal" data-auth><?= $v->t('nav.account') ?></a>
    <?php endif; ?>
    <a href="<?= $v->url('book') ?>?type=<?= $v->introUsed ? 'lesson' : 'intro' ?>" class="btn btn-primary head-book"><?= $v->t('nav.book') ?></a>
    <?php endif; ?>
    <!-- Light / dark: hidden until site.js wires it (no JS: the system setting applies) -->
    <button type="button" class="icon-btn theme-btn" data-theme-toggle hidden><svg class="theme-ic-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg><svg class="theme-ic-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/></svg><span class="sr-only"><span class="theme-to-light"><?= $v->t('nav.theme_light') ?></span><span class="theme-to-dark"><?= $v->t('nav.theme_dark') ?></span></span></button>
    <button type="button" class="icon-btn menu-btn" id="menuBtn" aria-expanded="false" aria-controls="headMenu" aria-label="<?= $v->t('nav.menu') ?>">
      <svg class="ic-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      <svg class="ic-close" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>
</header>
<?php if (!$app && !$v->student): // Sign up / Log in opens over the page (site.js); without JS the links lead to the full page ?>
<dialog class="auth-dialog" id="authDialog" aria-labelledby="authTitle">
  <button type="button" class="icon-btn auth-close" aria-label="<?= $v->t('nav.close') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
  <div class="auth-body" data-loading="<?= $v->e(strip_tags($v->t('book.cal_loading'))) ?>"></div>
</dialog>
<?php endif; ?>
<?php if ($app): ?>
<nav class="tabbar" aria-label="<?= $v->e(strip_tags($v->t('nav.app'))) ?>">
  <?php foreach ($appLinks as [$page, $label]): ?>
  <a href="<?= $v->url($page) ?>"<?= $v->page === $page ? ' aria-current="page"' : '' ?>><?= $v->t($label) ?></a>
  <?php endforeach; ?>
</nav>
<?php elseif (!in_array($v->page, ['book', 'book_done', 'packs', 'pack_done'], true)): ?>
<?php [$url, $text] = $v->startCta('nav.sticky'); ?>
<div class="sticky-cta"><a href="<?= $url ?>" class="btn btn-primary btn-block"><?= $text ?></a></div>
<?php endif; ?>
