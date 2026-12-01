<?php /** Mentions légales, CGV, confidentialité. @var QNH\View $v */
// Date of the last change of each text: update it with the text
$updated = ['legal' => '2026-12-01', 'legal_fr' => '2026-12-01', 'terms' => '2026-11-24', 'privacy' => '2026-11-24'][$v->page];
$d = new DateTimeImmutable($updated);
$fr = $v->page === 'legal_fr';   // the French legal notice, the only French page
$months = $fr ? ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'] : $v->list('cal.months');
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('legalpages.' . $v->page) ?></h1>
    <p class="updated"><?= $fr ? 'Dernière mise à jour :' : $v->t('legalpages.updated') ?> <time datetime="<?= $updated ?>"><?= $d->format('j') . ' ' . $months[(int)$d->format('n') - 1] . ' ' . $d->format('Y') ?></time></p>
  </div>
</section>
<section class="legal-body">
  <div class="wrap">
    <div class="prose">
      <?php require __DIR__ . '/../legal/' . ($fr ? 'fr/legal' : "{$v->lang}/{$v->page}") . '.php'; ?>
    </div>
  </div>
</section>
