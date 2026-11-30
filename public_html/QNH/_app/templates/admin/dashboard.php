<?php
/** Réservations à venir ou passées. @var QNH\View $v @var string $view upcoming|past @var array $upcoming @var array $conflicts @var int $unread @var ?string $done @var string $csrf */
$status = ['confirmed' => ['Confirmed', 'paid'], 'held' => ['Awaiting payment', ''], 'conflict' => ['Paid, slot taken', ''], 'cancelled' => ['Cancelled', '']];
$payLabel = fn(array $b) => match ($b['payment']['method'] ?? $b['pay'] ?? null) {
    'card' => 'card €' . number_format(($b['price_cents'] ?? 0) / 100, 0, '.', ','),
    'credits' => $b['hours'] . ' h from pack',
    default => 'free',
};
$days = [];
foreach ($upcoming as $b) $days[substr($b['start'], 0, 10)][] = $b;
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Bookings</h1>
  </div>
  <a class="btn btn-secondary" href="<?= $v->url('admin_availability') ?>">Edit my availability</a>
</div>
<nav class="seg admin-tabs" aria-label="Period">
  <a class="seg-btn<?= $view === 'upcoming' ? ' active' : '' ?>" href="<?= $v->url('admin') ?>"<?= $view === 'upcoming' ? ' aria-current="page"' : '' ?>>Upcoming</a>
  <a class="seg-btn<?= $view === 'past' ? ' active' : '' ?>" href="<?= $v->url('admin') ?>?view=past"<?= $view === 'past' ? ' aria-current="page"' : '' ?>>Past and cancelled</a>
</nav>
<?php if ($unread): ?><p class="result-box show info"><a href="<?= $v->url('admin_messages') ?>"><?= $unread ?> unread student message<?= $unread > 1 ? 's' : '' ?></a></p><?php endif; ?>
<?php if ($done === 'moved'): ?><p class="result-box show success">Session moved.</p><?php endif; ?>

<?php if ($done === 'cancelled'): ?><p class="result-box show success">Booking cancelled: the slot is free again.</p><?php endif; ?>
<?php if ($done === 'cancelled_credits'): ?><p class="result-box show success">Booking cancelled, slot freed, pack hours given back to the student automatically.</p><?php endif; ?>
<?php if ($done === 'cancelled_card_refunded'): ?><p class="result-box show success">Booking cancelled, slot freed, card payment refunded automatically by Stripe.</p><?php endif; ?>
<?php if ($done === 'cancelled_card'): ?><p class="result-box show info">Booking cancelled and slot freed, but the automatic Stripe refund failed: refund the student by hand in Stripe (Payments &gt; Refund).</p><?php endif; ?>

<?php if ($conflicts): ?>
<section class="admin-day">
  <h2 class="admin-day-title">To handle: paid after the slot was taken</h2>
  <ul class="booking-list">
    <?php foreach ($conflicts as $b): ?>
    <li class="booking-item">
      <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
      <div class="booking-main">
        <strong><?= $v->e($b['first'] . ' ' . $b['last']) ?></strong>
        <span class="booking-meta"><?= $v->e($v->when($b['start'])) ?> · <?= $v->e($payLabel($b)) ?></span>
        <a class="booking-mail" href="mailto:<?= $v->e($b['email']) ?>"><?= $v->e($b['email']) ?></a>
        <p class="booking-goal">Offer another slot, or refund (in Stripe for a card). Then remove it from the list.</p>
      </div>
      <span class="badge">To handle</span>
      <form method="post" action="<?= $v->url('admin') ?>" class="booking-cancel" data-confirm="Remove this booking from the list? (A card payment must be refunded in Stripe.)">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>">
        <button type="submit" class="btn btn-danger btn-sm">Remove</button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php if ($done === 'missing'): ?><p class="result-box show error">This booking no longer exists or was already cancelled.</p><?php endif; ?>

<?php if ($upcoming === []): ?>
<div class="panel admin-empty">
  <p><?= $view === 'past' ? 'No past or cancelled bookings.' : 'No upcoming bookings.' ?></p>
  <p class="field-note">The slots offered to students come from your <a href="<?= $v->url('admin_availability') ?>">availability</a>.</p>
</div>
<?php endif; ?>

<?php foreach ($days as $day => $list): ?>
<section class="admin-day">
  <h2 class="admin-day-title"><?= $v->e(preg_replace('/ at .*$/', '', $v->when($day . 'T00:00'))) ?></h2>
  <ul class="booking-list">
    <?php foreach ($list as $b): [$label, $cls] = $status[$b['status']] ?? [$b['status'], '']; ?>
    <li class="booking-item">
      <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
      <div class="booking-main">
        <strong><?= $v->e($b['first'] . ' ' . $b['last']) ?></strong>
        <span class="booking-meta"><?= $b['type'] === 'intro' ? 'Setup call' : (int)$b['hours'] . ' h session' ?> · <?= $v->e($b['subject_label'] ?? 'no subject') ?> · <?= $v->e($payLabel($b)) ?></span>
        <a class="booking-mail" href="mailto:<?= $v->e($b['email']) ?>"><?= $v->e($b['email']) ?></a>
        <?php if ($b['goal'] !== ''): ?><p class="booking-goal"><?= nl2br($v->e($b['goal'])) ?></p><?php endif; ?>
      </div>
      <span class="badge <?= $cls ?>"><?= $v->e($label) ?></span>
      <?php if ($view === 'upcoming'): ?>
      <div class="booking-actions">
      <?php if ($b['status'] === 'confirmed'): ?><a class="btn btn-secondary btn-sm" href="<?= $v->url('admin_move') ?>?id=<?= $v->e($b['id']) ?>">Move</a><?php endif; ?>
      <form method="post" action="<?= $v->url('admin') ?>" class="booking-cancel" data-confirm="Cancel <?= $v->e($b['first']) ?>'s booking, free the slot and refund the student?">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>">
        <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
      </form>
      </div>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
