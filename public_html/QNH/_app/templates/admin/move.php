<?php /** Déplacer une réservation (admin). @var QNH\View $v @var array $booking @var array $slots @var ?string $error @var string $csrf */ ?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Bookings</p>
    <h1>Move the session of <?= $v->e($booking['first'] . ' ' . $booking['last']) ?></h1>
    <p class="field-note">Now: <?= $v->e($v->when($booking['start'])) ?> (<?= (int)$booking['minutes'] ?> min). Only free slots in your availability are offered.</p>
  </div>
</div>
<?php if ($error): ?><p class="result-box show error" role="alert"><?= $v->e($error) ?></p><?php endif; ?>
<?php if ($slots === []): ?>
<div class="panel admin-empty"><p>No free slot. Add availability, then come back here.</p></div>
<?php else: ?>
<form method="post" action="<?= $v->url('admin_move') ?>" class="panel move-form">
  <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
  <input type="hidden" name="id" value="<?= $v->e($booking['id']) ?>">
  <?= $v->render('partials/move-slots', ['slots' => $slots, 'day' => $day, 'booking' => $booking, 'dayUrl' => $v->url('admin_move') . '?id=' . $booking['id']]) ?>
  <label class="check"><input type="checkbox" name="notify" value="1" checked> <span>Tell the student by email</span></label>
  <div class="move-actions">
    <button type="submit" class="btn btn-primary btn-lg">Move</button>
    <a class="link-arrow" href="<?= $v->url('admin') ?>">Back</a>
  </div>
</form>
<?php endif; ?>
