<?php /** Mentions légales, CGV, confidentialité. @var QNH\View $v */
// Date of the last change of each text: update it with the text
$updated = ['legal' => '2026-11-24', 'terms' => '2026-11-24', 'privacy' => '2026-11-24'][$v->page];
$d = new DateTimeImmutable($updated);
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('legalpages.' . $v->page) ?></h1>
    <p class="updated"><?= $v->t('legalpages.updated') ?> <time datetime="<?= $updated ?>"><?= $d->format('j') . ' ' . $v->list('cal.months')[(int)$d->format('n') - 1] . ' ' . $d->format('Y') ?></time></p>
  </div>
</section>
<section class="legal-body">
  <div class="wrap">
    <div class="prose">
      <?php require __DIR__ . "/../legal/{$v->lang}/{$v->page}.php"; ?>
    </div>
  </div>
</section>
