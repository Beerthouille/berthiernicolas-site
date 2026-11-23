<?php
/**
 * Après la réservation : confirmée, en attente de paiement (carte),
 * paiement abandonné, annulée, expirée, ou payée trop tard (créneau repris).
 * @var QNH\View $v @var array $booking @var DateTimeImmutable $now @var ?string $state
 */
$b = $booking;
$active = QNH\Bookings::isActive($b, $now);
$typeLabel = $b['type'] === 'intro' ? $v->t('book.type_intro') : $v->t('book.type_lesson' . $b['hours']);
$email = $v->e($b['email']);
[$title, $lead] = match (true) {
    $state === 'abandoned' => [$v->t('book.done_abandoned'), ''],
    $b['status'] === 'cancelled' => [$v->t('book.done_cancelled'), ''],
    $b['status'] === 'conflict' => [$v->t('book.done_conflict_title'), $v->t('book.done_conflict_lead')],
    $b['status'] === 'confirmed' && $b['type'] === 'intro' => [$v->t('book.done_intro_title'), $v->t('book.done_intro_lead', ['email' => $email])],
    $b['status'] === 'confirmed' => [$v->t('book.done_lesson_ok_title'), $v->t('book.done_lesson_ok_lead', ['email' => $email])],
    $state === 'pending' && $active => [$v->t('book.done_lesson_title'), $v->t('book.done_pending')],
    !$active => [$v->t('book.done_expired'), ''],
    default => [$v->t('book.done_lesson_title'), $v->t('book.done_lesson_lead')],
};
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $title ?></h1>
    <?php if ($lead !== ''): ?><p class="lead"><?= $lead ?></p><?php endif; ?>
  </div>
</section>
<section class="book-page">
  <div class="wrap">
    <div class="panel done-card">
      <div class="confirm-summary">
        <div class="confirm-row"><span class="k"><?= $v->t('book.sum_type') ?></span><span class="v"><?= $typeLabel ?></span></div>
        <?php if ($b['subject_label'] !== null): ?><div class="confirm-row"><span class="k"><?= $v->t('book.sum_subject') ?></span><span class="v"><?= $v->e($b['subject_label']) ?></span></div><?php endif; ?>
        <div class="confirm-row"><span class="k"><?= $v->t('book.sum_when') ?></span><span class="v"><?= $v->e($v->when($b['start'])) ?> (<?= $v->t('book.tz_note') ?>)</span></div>
      </div>

      <?php if ($b['status'] === 'confirmed'): ?>
      <div class="prepare">
        <h2><?= $v->t('book.prepare_title') ?></h2>
        <ul><?php foreach ($v->list('book.prepare') as $line): ?><li><?= $line ?></li><?php endforeach; ?></ul>
      </div>
      <a class="btn btn-secondary" href="<?= $v->url('agenda') ?>?ref=<?= $v->e($b['id']) ?>"><?= $v->t('book.ics_add') ?></a>
      <?php endif; ?>
      <a class="link-arrow" href="<?= $v->url('book') ?>"><?= $v->t('book.done_again') ?></a>
    </div>
  </div>
</section>
