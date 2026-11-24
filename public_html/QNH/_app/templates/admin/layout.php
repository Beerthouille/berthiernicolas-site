<?php /** @var QNH\View $v @var string $content @var string $template */ ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<script src="<?= $v->asset('js/theme.js') ?>"></script>
<title>Admin — QNH Formation</title>
<link rel="icon" href="<?= $v->asset('img/favicon.svg') ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $v->asset('css/qnh.css') ?>">
<script src="<?= $v->asset('js/site.js') ?>" defer></script>
</head>
<body class="admin-body-page">
<header>
  <div class="headbar">
    <a href="<?= $v->url('admin', 'fr') ?>" class="logo">QNH<span>.</span><small>admin</small></a>
    <?php if ($template !== 'login'): ?>
    <nav class="admin-nav" aria-label="Administration">
      <a href="<?= $v->url('admin', 'fr') ?>"<?= $template === 'dashboard' ? ' aria-current="page"' : '' ?>>Réservations</a>
      <a href="<?= $v->url('admin_availability', 'fr') ?>"<?= $template === 'availability' ? ' aria-current="page"' : '' ?>>Disponibilités</a>
      <a href="<?= $v->url('admin_students', 'fr') ?>"<?= in_array($template, ['students', 'student'], true) ? ' aria-current="page"' : '' ?>>Élèves</a>
      <a href="<?= $v->url('admin_messages', 'fr') ?>"<?= $template === 'messages' ? ' aria-current="page"' : '' ?>>Messages</a>
      <a href="<?= $v->url('admin_reviews', 'fr') ?>"<?= $template === 'reviews' ? ' aria-current="page"' : '' ?>>Avis<?= ($pendingReviews ?? 0) > 0 ? ' <span class="badge">' . (int)$pendingReviews . '</span>' : '' ?></a>
      <a href="<?= $v->url('admin_audience', 'fr') ?>"<?= $template === 'audience' ? ' aria-current="page"' : '' ?>>Audience</a>
      <a href="<?= $v->url('admin_settings', 'fr') ?>"<?= $template === 'settings' ? ' aria-current="page"' : '' ?>>Réglages</a>
      <a href="<?= $v->url('home', 'fr') ?>">Voir le site</a>
    </nav>
    <form method="post" action="<?= $v->url('admin_logout', 'fr') ?>">
      <input type="hidden" name="_csrf" value="<?= $v->e($csrf ?? '') ?>">
      <button type="submit" class="btn btn-ghost btn-sm">Se déconnecter</button>
    </form>
    <?php endif; ?>
    <button type="button" class="icon-btn" id="themeToggle" aria-label="Changer de thème"><span id="toggleLabel" aria-hidden="true"></span></button>
  </div>
</header>
<main id="main" class="admin-main">
  <div class="wrap">
<?= $content ?>
  </div>
</main>
</body>
</html>
