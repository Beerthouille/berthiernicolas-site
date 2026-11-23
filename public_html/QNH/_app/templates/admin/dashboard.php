<?php
/** Réservations à venir ou passées. @var QNH\View $v @var string $view upcoming|past @var array $upcoming @var array $conflicts @var int $unread @var ?string $done @var string $csrf */
$status = ['confirmed' => ['Confirmée', 'paid'], 'held' => ['En attente de paiement', ''], 'conflict' => ['Payée, créneau repris', ''], 'cancelled' => ['Annulée', '']];
$payLabel = fn(array $b) => match ($b['payment']['method'] ?? $b['pay'] ?? null) {
    'card' => 'carte ' . number_format(($b['price_cents'] ?? 0) / 100, 0, ',', ' ') . ' €',
    'credits' => $b['hours'] . ' h de pack',
    default => 'gratuit',
};
$days = [];
foreach ($upcoming as $b) $days[substr($b['start'], 0, 10)][] = $b;
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Réservations</h1>
  </div>
  <a class="btn btn-secondary" href="<?= $v->url('admin_availability', 'fr') ?>">Modifier mes disponibilités</a>
</div>
<nav class="seg admin-tabs" aria-label="Période">
  <a class="seg-btn<?= $view === 'upcoming' ? ' active' : '' ?>" href="<?= $v->url('admin', 'fr') ?>"<?= $view === 'upcoming' ? ' aria-current="page"' : '' ?>>À venir</a>
  <a class="seg-btn<?= $view === 'past' ? ' active' : '' ?>" href="<?= $v->url('admin', 'fr') ?>?view=past"<?= $view === 'past' ? ' aria-current="page"' : '' ?>>Passées et annulées</a>
</nav>
<?php if ($unread): ?><p class="result-box show info"><a href="<?= $v->url('admin_messages', 'fr') ?>"><?= $unread ?> message<?= $unread > 1 ? 's' : '' ?> d'élève non lu<?= $unread > 1 ? 's' : '' ?></a></p><?php endif; ?>
<?php if ($done === 'moved'): ?><p class="result-box show success">Séance déplacée.</p><?php endif; ?>

<?php if ($done === 'cancelled'): ?><p class="result-box show success">Réservation annulée : le créneau est de nouveau libre.</p><?php endif; ?>
<?php if ($done === 'cancelled_credits'): ?><p class="result-box show success">Réservation annulée, créneau libéré, heures de pack rendues à l'élève automatiquement.</p><?php endif; ?>
<?php if ($done === 'cancelled_card_refunded'): ?><p class="result-box show success">Réservation annulée, créneau libéré, paiement par carte remboursé automatiquement par Stripe.</p><?php endif; ?>
<?php if ($done === 'cancelled_card'): ?><p class="result-box show info">Réservation annulée et créneau libéré, mais le remboursement automatique Stripe a échoué : rembourse l'élève à la main dans Stripe (Paiements &gt; Rembourser).</p><?php endif; ?>

<?php if ($conflicts): ?>
<section class="admin-day">
  <h2 class="admin-day-title">À traiter : payées alors que le créneau avait été repris</h2>
  <ul class="booking-list">
    <?php foreach ($conflicts as $b): ?>
    <li class="booking-item">
      <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
      <div class="booking-main">
        <strong><?= $v->e($b['first'] . ' ' . $b['last']) ?></strong>
        <span class="booking-meta"><?= $v->e($v->when($b['start'])) ?> · <?= $v->e($payLabel($b)) ?></span>
        <a class="booking-mail" href="mailto:<?= $v->e($b['email']) ?>"><?= $v->e($b['email']) ?></a>
        <p class="booking-goal">Propose un autre créneau, ou rembourse (Stripe pour une carte). Puis retire-la de la liste.</p>
      </div>
      <span class="badge">À traiter</span>
      <form method="post" action="<?= $v->url('admin', 'fr') ?>" class="booking-cancel" data-confirm="Retirer cette réservation de la liste ? (Une carte doit être remboursée dans Stripe.)">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>">
        <button type="submit" class="btn btn-danger btn-sm">Retirer</button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php if ($done === 'missing'): ?><p class="result-box show error">Cette réservation n'existe plus ou était déjà annulée.</p><?php endif; ?>

<?php if ($upcoming === []): ?>
<div class="panel admin-empty">
  <p><?= $view === 'past' ? 'Aucune réservation passée ou annulée.' : 'Aucune réservation à venir.' ?></p>
  <p class="field-note">Les créneaux proposés aux élèves viennent de tes <a href="<?= $v->url('admin_availability', 'fr') ?>">disponibilités</a>.</p>
</div>
<?php endif; ?>

<?php foreach ($days as $day => $list): ?>
<section class="admin-day">
  <h2 class="admin-day-title"><?= $v->e(preg_replace('/ à .*$/', '', $v->when($day . 'T00:00'))) ?></h2>
  <ul class="booking-list">
    <?php foreach ($list as $b): [$label, $cls] = $status[$b['status']] ?? [$b['status'], '']; ?>
    <li class="booking-item">
      <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
      <div class="booking-main">
        <strong><?= $v->e($b['first'] . ' ' . $b['last']) ?></strong>
        <span class="booking-meta"><?= $b['type'] === 'intro' ? 'Appel découverte' : 'Séance ' . (int)$b['hours'] . ' h' ?> · <?= $v->e($b['subject_label'] ?? 'sans matière') ?> · <?= $v->e($payLabel($b)) ?></span>
        <a class="booking-mail" href="mailto:<?= $v->e($b['email']) ?>"><?= $v->e($b['email']) ?></a>
        <?php if ($b['goal'] !== ''): ?><p class="booking-goal"><?= nl2br($v->e($b['goal'])) ?></p><?php endif; ?>
      </div>
      <span class="badge <?= $cls ?>"><?= $v->e($label) ?></span>
      <?php if ($view === 'upcoming'): ?>
      <div class="booking-actions">
      <?php if ($b['status'] === 'confirmed'): ?><a class="btn btn-secondary btn-sm" href="<?= $v->url('admin_move', 'fr') ?>?id=<?= $v->e($b['id']) ?>">Déplacer</a><?php endif; ?>
      <form method="post" action="<?= $v->url('admin', 'fr') ?>" class="booking-cancel" data-confirm="Annuler la réservation de <?= $v->e($b['first']) ?>, libérer le créneau et rembourser l'élève ?">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>">
        <button type="submit" class="btn btn-danger btn-sm">Annuler</button>
      </form>
      </div>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
