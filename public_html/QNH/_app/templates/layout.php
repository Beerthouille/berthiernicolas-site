<?php
/** @var QNH\View $v @var string $content */
$titles = ['home' => 'home_title', 'pricing' => 'pricing_title', 'book' => 'book_title', 'book_done' => 'book_title', 'packs' => 'packs_title', 'pack_done' => 'packs_title', 'account' => 'account_title', 'account_move' => 'account_title', 'account_receipt' => 'account_title', 'account_flight' => 'account_title', 'account_profile' => 'account_title', 'legal' => 'legal_title', 'legal_fr' => 'legal_fr_title',
    'terms' => 'terms_title', 'privacy' => 'privacy_title', 'notfound' => 'notfound_title', 'review' => 'reviews_title', 'news_unsubscribe' => 'unsubscribe_title'];
$title = strip_tags($v->t('meta.' . $titles[$v->page]));
$descKey = 'meta.' . str_replace('_title', '_desc', $titles[$v->page]);   // one description per page; private pages: the home one
$desc = strip_tags($v->t($v->t($descKey) === $descKey ? 'meta.home_desc' : $descKey));
// Not in Google: 404, student area, booking and pack confirmations, pages marked by the app (reviews while empty)
$indexed = !$v->noindex && !in_array($v->page, ['notfound', 'book_done', 'pack_done'], true) && !str_starts_with($v->page, 'account');
$ldFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
$og = rtrim($v->config['app_url'] ?? $v->config['site_url'], '/') . '/assets/img/og-image.jpg';
?><!DOCTYPE html>
<html lang="<?= $v->page === 'legal_fr' ? 'fr' : $v->lang ?>"<?= $v->theme ? ' data-theme="' . $v->theme . '"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $v->e($title) ?></title>
<meta name="description" content="<?= $v->e($desc) ?>">
<?php if ($indexed): ?>
<link rel="canonical" href="<?= $v->e($v->absolute($v->page)) ?>">
<?php else: ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<meta name="color-scheme" content="<?= $v->theme ?? 'dark light' ?>">
<meta name="theme-color" content="<?= $v->theme === 'light' ? '#F6F1E7' : '#05080C' ?>">
<?php if ($v->theme === null): // no saved choice: follow the system before the first paint ?>
<script src="<?= $v->asset('js/theme.js') ?>"></script>
<?php endif; ?>
<link rel="icon" href="<?= $v->asset('img/favicon.svg') ?>" type="image/svg+xml">
<link rel="icon" href="<?= $v->asset('img/favicon.png') ?>" sizes="256x256" type="image/png">
<link rel="apple-touch-icon" href="<?= $v->asset('img/favicon.png') ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= $v->e($v->config['name']) ?>">
<meta property="og:title" content="<?= $v->e($title) ?>">
<meta property="og:description" content="<?= $v->e($desc) ?>">
<meta property="og:image" content="<?= $v->e($og) ?>">
<meta property="og:locale" content="en_GB">
<meta name="twitter:card" content="summary_large_image">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Anton&family=B612:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $v->asset('css/qnh.css') ?>">
<script src="<?= $v->asset('js/lenis.min.js') ?>" defer></script>
<script src="<?= $v->asset('js/site.js') ?>" defer></script>
<?php if ($indexed && $v->page !== 'home'): // breadcrumb for Google only (flat site: no visible bar) ?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => $v->config['name'], 'item' => $v->absolute('home')],
    ['@type' => 'ListItem', 'position' => 2, 'name' => explode(' | ', $title)[0], 'item' => $v->absolute($v->page)],
]], $ldFlags) ?></script>
<?php endif; ?>
</head>
<body data-page="<?= $v->page ?>"<?= str_starts_with($v->page, 'account') ? ' class="app"' : '' ?>>
<a class="skip" href="#main"><?= $v->t('nav.skip') ?></a>
<?= $v->render('partials/header') ?>
<main id="main">
<?= $content ?>
</main>
<?= $v->render('partials/footer') ?>
<a href="#main" class="to-top" id="toTop" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg><span class="sr-only"><?= $v->t('nav.top') ?></span></a>
<?php if ($v->consent === null): ?><?= $v->render('partials/consent') ?><?php endif; ?>
</body>
</html>
