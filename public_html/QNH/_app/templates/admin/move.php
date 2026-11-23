<?php /** Déplacer une réservation (admin). @var QNH\View $v @var array $booking @var array $slots @var ?string $error @var string $csrf */ ?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Réservations</p>
    <h1>Déplacer la séance de <?= $v->e($booking['first'] . ' ' . $booking['last']) ?></h1>
    <p class="field-note">Actuellement : <?= $v->e($v->when($booking['start'])) ?> (<?= (int)$booking['minutes'] ?> min). Seuls les créneaux libres dans tes disponibilités sont proposés.</p>
  </div>
</div>
<?php if ($error): ?><p class="result-box show error" role="alert"><?= $v->e($error) ?></p><?php endif; ?>
<?php if ($slots === []): ?>
<div class="panel admin-empty"><p>Aucun créneau libre. Ajoute des disponibilités, puis reviens ici.</p></div>
<?php else: ?>
<form method="post" action="<?= $v->url('admin_move', 'fr') ?>" class="panel move-form">
  <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
  <input type="hidden" name="id" value="<?= $v->e($booking['id']) ?>">
  <?= $v->render('partials/move-slots', ['slots' => $slots, 'day' => $day, 'booking' => $booking, 'dayUrl' => $v->url('admin_move', 'fr') . '?id=' . $booking['id']]) ?>
  <label class="check"><input type="checkbox" name="notify" value="1" checked> <span>Prévenir l'élève par email</span></label>
  <div class="move-actions">
    <button type="submit" class="btn btn-primary btn-lg">Déplacer</button>
    <a class="link-arrow" href="<?= $v->url('admin', 'fr') ?>">Retour</a>
  </div>
</form>
<?php endif; ?>
