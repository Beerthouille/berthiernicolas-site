<?php
/**
 * Se désabonner des actualités QNH (lien en bas de chaque newsletter).
 * @var QNH\View $v @var string $state ask | done | already | invalid @var string $email @var string $token
 */
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('unsubscribe.title') ?></h1>
  </div>
</section>
<section class="book-page">
  <div class="wrap">
    <div class="panel unsubscribe">
      <?php if ($state === 'ask'): ?>
      <p><?= $v->t('unsubscribe.ask', ['email' => '<strong>' . $v->e($email) . '</strong>']) ?></p>
      <form method="post" action="<?= $v->url('news_unsubscribe') ?>">
        <input type="hidden" name="t" value="<?= $v->e($token) ?>">
        <button type="submit" class="btn btn-primary"><?= $v->t('unsubscribe.button') ?></button>
      </form>
      <?php else: ?>
      <p class="result-box show <?= $state === 'invalid' ? 'error' : 'success' ?>" role="status"><?= $v->t('unsubscribe.' . $state) ?></p>
      <?php if ($state !== 'invalid'): ?><p class="field-note"><?= $v->t('unsubscribe.again') ?></p><?php endif; ?>
      <a class="link-arrow" href="<?= $v->url('home') ?>"><?= $v->t('unsubscribe.back') ?></a>
      <?php endif; ?>
    </div>
  </div>
</section>
