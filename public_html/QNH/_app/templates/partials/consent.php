<?php
/**
 * Bandeau de mesure d'audience : affiché tant que le visiteur n'a pas choisi. Rien n'est mesuré avant son choix
 * (sauf un compteur de pages anonyme). « Accepter » et « Refuser » ont le même poids. Fonctionne sans JavaScript.
 * @var QNH\View $v
 */
?>
<section class="consent" aria-labelledby="consentTitle" role="region">
  <div class="consent-inner">
    <div class="consent-text">
      <h2 id="consentTitle"><?= $v->t('consent.title') ?></h2>
      <p><?= $v->t('consent.text', ['privacy' => $v->url('privacy')]) ?></p>
    </div>
    <form method="post" action="<?= $v->url('consent') ?>" class="consent-actions">
      <input type="hidden" name="back" value="<?= $v->e($v->here) ?>">
      <button type="submit" name="choice" value="no" class="btn btn-secondary"><?= $v->t('consent.refuse') ?></button>
      <button type="submit" name="choice" value="yes" class="btn btn-secondary"><?= $v->t('consent.accept') ?></button>
    </form>
  </div>
</section>
