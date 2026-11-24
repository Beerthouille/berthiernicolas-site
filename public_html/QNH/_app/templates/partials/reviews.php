<?php
/** Cartes d'avis publiés (accueil et page des avis). @var QNH\View $v @var list<array> $reviews */
$months = $v->list('cal.months');
?>
<div class="reviews">
  <?php foreach ($reviews as $r): $n = (int)$r['rating']; ?>
  <figure class="review-card">
    <span class="stars" role="img" aria-label="<?= $v->e(strip_tags($v->t('reviews.stars', ['n' => (string)$n]))) ?>"><span aria-hidden="true"><?= str_repeat('★', $n) . str_repeat('☆', 5 - $n) ?></span></span>
    <blockquote><p><?= nl2br($v->e($r['text'])) ?></p></blockquote>
    <figcaption>
      <strong><?= $v->e($r['first']) ?></strong><?= $r['school'] !== '' ? ', ' . $v->e($r['school']) : '' ?>
      <span class="review-meta"><?= $v->e($months[(int)substr($r['at'], 5, 2) - 1] . ' ' . substr($r['at'], 0, 4)) ?><?php if ($r['verified']): ?> · <span class="verified"><?= $v->t('reviews.verified') ?></span><?php endif; ?></span>
    </figcaption>
  </figure>
  <?php endforeach; ?>
</div>
