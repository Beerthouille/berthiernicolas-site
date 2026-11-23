<?php /** Déplacer une séance (sans JavaScript : liste des créneaux libres). @var QNH\View $v @var array $booking @var array $slots @var ?string $error @var string $csrf */ ?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('account.move_title') ?></h1>
    <p class="lead"><?= $v->t('account.move_lead', ['when' => $v->e($v->when($booking['start']))]) ?></p>
  </div>
</section>
<section class="book-page">
  <div class="wrap">
    <?php if ($error !== null): ?><p class="result-box show error book-alert" role="alert"><?= $v->t('account.move_' . ($error === 'taken' ? 'taken' : 'error')) ?></p><?php endif; ?>
    <?php if ($slots === []): ?>
    <div class="panel account-empty"><p><?= $v->t('account.move_none') ?></p></div>
    <?php else: ?>
    <form method="post" action="<?= $v->url('account_move') ?>" class="panel move-form">
      <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
      <input type="hidden" name="id" value="<?= $v->e($booking['id']) ?>">
      <?= $v->render('partials/move-slots', ['slots' => $slots, 'day' => $day, 'booking' => $booking, 'dayUrl' => $v->url('account_move') . '?id=' . $booking['id']]) ?>
      <div class="move-actions">
        <button type="submit" class="btn btn-primary btn-lg"><?= $v->t('account.move_submit') ?></button>
        <a class="link-arrow" href="<?= $v->url('account') ?>"><?= $v->t('account.back') ?></a>
      </div>
    </form>
    <?php endif; ?>
  </div>
</section>
