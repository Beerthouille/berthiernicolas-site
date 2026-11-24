<?php
/** @var QNH\View $v @var string $content */
$titles = ['home' => 'home_title', 'pricing' => 'pricing_title', 'book' => 'book_title', 'book_done' => 'book_title', 'packs' => 'packs_title', 'pack_done' => 'packs_title', 'account' => 'account_title', 'account_move' => 'account_title', 'account_receipt' => 'account_title', 'account_flight' => 'account_title', 'account_profile' => 'account_title', 'legal' => 'legal_title',
    'terms' => 'terms_title', 'privacy' => 'privacy_title', 'notfound' => 'notfound_title', 'review' => 'reviews_title'];
$title = strip_tags($v->t('meta.' . $titles[$v->page]));
$desc = strip_tags($v->t($v->page === 'pricing' ? 'meta.pricing_desc' : 'meta.home_desc'));
$indexed = $v->page !== 'notfound';
$og = rtrim($v->config['site_url'], '/') . '/assets/img/og-image.jpg';
?><!DOCTYPE html>
<html lang="<?= $v->lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script src="<?= $v->asset('js/theme.js') ?>"></script>
<title><?= $v->e($title) ?></title>
<meta name="description" content="<?= $v->e($desc) ?>">
<?php if ($indexed): ?>
<link rel="canonical" href="<?= $v->e($v->absolute($v->page)) ?>">
<?php else: ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<meta name="theme-color" content="#FFFFFF" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0C1626" media="(prefers-color-scheme: dark)">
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
<link href="https://fonts.googleapis.com/css2?family=B612:wght@400;700&family=Atkinson+Hyperlegible+Next:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $v->asset('css/qnh.css') ?>">
<script src="<?= $v->asset('js/lenis.min.js') ?>" defer></script>
<script src="<?= $v->asset('js/site.js') ?>" defer></script>
</head>
<body data-page="<?= $v->page ?>"<?= str_starts_with($v->page, 'account') ? ' class="app"' : '' ?>>
<a class="skip" href="#main"><?= $v->t('nav.skip') ?></a>
<?= $v->render('partials/header') ?>
<main id="main">
<?= $content ?>
</main>
<?= $v->render('partials/footer') ?>
<?php if ($v->consent === null): ?><?= $v->render('partials/consent') ?><?php endif; ?>
</body>
</html>
