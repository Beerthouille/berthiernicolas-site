<?php
/** Fiche élève. @var QNH\View $v @var string $email @var string $name @var array $bookings @var array $orders @var int $balance @var array $history @var int $unread @var ?string $done @var string $csrf @var ?array $account */
$status = ['confirmed' => 'Confirmed', 'held' => 'Pending', 'cancelled' => 'Cancelled', 'conflict' => 'To handle'];
$reason = ['pack' => 'Pack purchase', 'booking' => 'Session', 'refund' => 'Given back', 'admin' => 'Adjustment'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow"><a href="<?= $v->url('admin_students') ?>">Students</a></p>
    <h1><?= $v->e($name) ?></h1>
    <p class="booking-mail"><a href="mailto:<?= $v->e($email) ?>"><?= $v->e($email) ?></a></p>
    <?php if ($account !== null): ?>
    <p class="field-note">Account created <?= $v->e(substr($account['created'] ?? '', 0, 10)) ?><?= QNH\Accounts::address($account) !== '' ? ' · ' . $v->e(QNH\Accounts::address($account)) : '' ?><?= is_string($account['password_hash'] ?? null) ? '' : ' · account not completed yet' ?></p>
    <?php else: ?>
    <p class="field-note">No account yet (a student from before accounts: they will complete it at their next sign-in).</p>
    <?php endif; ?>
  </div>
  <a class="btn btn-secondary" href="<?= $v->url('admin_messages') ?>?email=<?= rawurlencode($email) ?>">Messages<?= $unread ? " ($unread)" : '' ?></a>
</div>
<?php if ($done === 'credits'): ?><p class="result-box show success">Pack hours updated.</p><?php endif; ?>
<?php if ($done === 'credits_invalid'): ?><p class="result-box show error">Adjustment refused: between −50 and +50 hours, not 0, and the balance cannot go below zero.</p><?php endif; ?>

<div class="account-grid">
  <div class="account-main">
    <section class="account-block">
      <h2 class="account-h">Bookings</h2>
      <?php $noshows = count(array_filter($bookings, fn($b) => isset($b['noshow']))); if ($noshows): ?><p class="result-box show error">No-show<?= $noshows > 1 ? 's' : '' ?>: <?= $noshows ?> session<?= $noshows > 1 ? 's' : '' ?> missed without notice.</p><?php endif; ?>
      <?php if ($bookings === []): ?><p class="lesson-empty">No bookings.</p><?php else: ?>
      <ul class="booking-list">
        <?php foreach ($bookings as $b): ?>
        <li class="booking-item">
          <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
          <div class="booking-main">
            <strong><?= $v->e(preg_replace('/ at \d\d:\d\d$/', '', $v->when($b['start']))) ?></strong>
            <span class="booking-meta"><?= $b['type'] === 'intro' ? 'Setup call' : (int)$b['hours'] . ' h session' ?> · <?= $v->e($b['subject_label'] ?? 'no subject') ?></span>
            <?php if (!empty($b['moves'])): ?><span class="booking-meta">Moved <?= count($b['moves']) ?> time(s)</span><?php endif; ?>
            <?php if (isset($b['noshow'])): ?><span class="booking-meta">No-show</span><?php elseif (isset($b['recap'])): ?><span class="booking-meta">✓ Message after the session sent</span><?php endif; ?>
            <?php if (isset($b['refund'])): ?><span class="booking-meta">Refunded <?= $v->money($b['refund']['amount'] / 100) ?></span><?php endif; ?>
          </div>
          <span class="badge<?= $b['status'] === 'confirmed' ? ' paid' : '' ?>"><?= $v->e($status[$b['status']] ?? $b['status']) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <?php if ($orders): ?>
    <section class="account-block">
      <h2 class="account-h">Packs bought</h2>
      <ul class="ledger">
        <?php foreach ($orders as $o): ?><li><span><?= (int)$o['hours'] ?>-hour pack<small><?= $v->e(substr($o['payment']['at'], 0, 10)) ?></small></span><span class="mono"><?= $v->money($o['payment']['amount'] / 100) ?></span></li><?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
  </div>
  <aside class="account-side">
    <section class="panel">
      <h2 class="account-h">Pack hours</h2>
      <p class="hours-balance"><span class="mono"><?= $balance ?></span> <span>h available</span></p>
      <form method="post" action="<?= $v->url('admin_students') ?>" class="credit-form">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="credits">
        <input type="hidden" name="email" value="<?= $v->e($email) ?>">
        <div class="field"><label for="delta">Add or remove (h)</label><input class="input mono" id="delta" name="delta" type="number" min="-50" max="50" step="1" required placeholder="e.g. 2 or -1"></div>
        <div class="field"><label for="note">Reason <span class="opt">(shown in the log)</span></label><input class="input" id="note" name="note" maxlength="80" placeholder="Goodwill, correction…"></div>
        <button type="submit" class="btn btn-secondary btn-block">Save</button>
      </form>
      <?php if ($history): ?>
      <ul class="ledger">
        <?php foreach ($history as $h): ?>
        <li><span><?= $v->e($reason[$h['reason']] ?? $h['reason']) ?><small><?= $v->e(substr($h['at'], 0, 10)) ?><?= $h['reason'] === 'admin' && str_contains($h['ref'], ' ') ? ' · ' . $v->e(substr($h['ref'], strpos($h['ref'], ' ') + 1)) : '' ?></small></span><span class="mono <?= $h['delta'] > 0 ? 'plus' : 'minus' ?>"><?= $h['delta'] > 0 ? '+' : '−' ?><?= abs($h['delta']) ?> h</span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </aside>
</div>
