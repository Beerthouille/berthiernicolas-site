<?php /** Après l'achat d'un pack. @var QNH\View $v @var array $order @var ?string $state @var ?int $balance */
$o = $order;
[$title, $lead] = match (true) {
    $o['status'] === 'paid' => [$v->t('packs.paid_title'), $v->t('packs.paid_lead', ['hours' => $o['hours'], 'email' => $v->e($o['email']), 'balance' => (string)$balance])],
    $state === 'abandoned' || $o['status'] === 'expired' => [$v->t('packs.abandoned'), ''],
    default => [$v->t('packs.eyebrow'), $v->t('packs.pending')],
};
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $title ?></h1>
    <?php if ($lead !== ''): ?><p class="lead"><?= $lead ?></p><?php endif; ?>
    <?php if ($o['status'] === 'paid'): ?>
    <a class="btn btn-primary btn-lg" href="<?= $v->url('book') ?>?type=lesson"><?= $v->t('packs.book_now') ?></a>
    <?php else: ?>
    <a class="link-arrow" href="<?= $v->url('packs') ?>"><?= $v->t('packs.retry') ?></a>
    <?php endif; ?>
  </div>
</section>
