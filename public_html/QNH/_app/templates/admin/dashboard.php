<?php
/**
 * Réservations : semaine en grille horaire (heures à gauche, 7 jours), détail de la séance choisie à droite.
 * Les blocs sont placés par site.js (data-start / data-min, minutes) : la CSP interdit les attributs style.
 * @var QNH\View $v @var string $week lundi @var list<array> $days @var int $from @var int $to minutes affichées
 * @var string $focus jour montré sur téléphone @var string $prev @var ?string $next @var bool $thisWeek @var ?int $nowMinute
 * @var ?array $flight vol choisi (proposé par SIEPA ou bloqué) @var ?array $siepa état de la lecture SIEPA (null : pas de lien)
 * @var string $nowIso @var ?array $selected @var list<array> $cancelled @var array $conflicts @var list<array> $toWrite séances passées sans message
 * @var int $unread @var ?string $done @var string $csrf
 */
use QNH\AdminPages;

$status = ['confirmed' => ['Confirmed', 'paid'], 'held' => ['Awaiting payment', ''], 'conflict' => ['Paid, slot taken', 'danger'], 'cancelled' => ['Cancelled', '']];
$payLabel = fn(array $b) => match ($b['payment']['method'] ?? $b['pay'] ?? null) {
    'card' => 'card €' . number_format(($b['price_cents'] ?? 0) / 100, 0, '.', ','),
    'credits' => $b['hours'] . ' h from pack',
    default => 'free',
};
$hm = fn(int $m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
$min = fn(string $iso) => (int)substr($iso, 11, 2) * 60 + (int)substr($iso, 14, 2);
$end = fn(array $b) => $hm($min($b['start']) + (int)$b['minutes']);
$isPast = fn(array $b) => substr($b['start'], 0, 11) . $end($b) <= $nowIso;
$hours = fn(int $m) => $m < 60 ? "$m min" : intdiv($m, 60) . ' h' . ($m % 60 ? sprintf(' %02d', $m % 60) : '');   // « 3 h 20 »
$code = fn(array $b) => $b['type'] === 'intro' ? 'Setup call' : (preg_match('/^(ppl|atpl)-(\d+)$/', (string)($b['subject'] ?? ''), $m) ? ($m[1] === 'ppl' ? 'PPL ' : '') . $m[2] : 'Lesson');
$url = fn(array $q) => $v->url('admin') . '?' . http_build_query($q);
$d0 = new DateTimeImmutable($week);
$d6 = $d0->modify('+6 days');
$title = $d0->format('M') === $d6->format('M') ? $d0->format('j') . ' – ' . $d6->format('j M Y') : $d0->format('j M') . ' – ' . $d6->format('j M Y');
$legend = [];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Bookings</h1>
  </div>
  <a class="btn btn-secondary" href="<?= $v->url('admin_availability') ?>">Edit my availability</a>
</div>
<?php if ($unread): ?><p class="result-box show info"><a href="<?= $v->url('admin_messages') ?>"><?= $unread ?> unread student message<?= $unread > 1 ? 's' : '' ?></a></p><?php endif; ?>
<?php if ($done === 'moved'): ?><p class="result-box show success">Session moved.</p><?php endif; ?>
<?php if ($done === 'cancelled'): ?><p class="result-box show success">Booking cancelled: the slot is free again.</p><?php endif; ?>
<?php if ($done === 'cancelled_credits'): ?><p class="result-box show success">Booking cancelled, slot freed, pack hours given back to the student automatically.</p><?php endif; ?>
<?php if ($done === 'cancelled_card_refunded'): ?><p class="result-box show success">Booking cancelled, slot freed, card payment refunded automatically by Stripe.</p><?php endif; ?>
<?php if ($done === 'cancelled_card'): ?><p class="result-box show info">Booking cancelled and slot freed, but the automatic Stripe refund failed: refund the student by hand in Stripe (Payments &gt; Refund).</p><?php endif; ?>
<?php if ($done === 'flight_confirmed'): $n = (int)($_GET['n'] ?? 0); ?><p class="result-box show success">Flight confirmed. <?= $n ? "$n student" . ($n > 1 ? 's were' : ' was') . ' emailed with new times.' : 'No session was planned in that time.' ?></p><?php endif; ?>
<?php if ($done === 'flight_freed'): ?><p class="result-box show success">Flight removed: this time is free again.</p><?php endif; ?>
<?php if ($done === 'flight_gone'): ?><p class="result-box show error">This flight is no longer on the schedule (SIEPA changed it). Nothing was sent.</p><?php endif; ?>
<?php if ($done === 'siepa_checked'): ?><p class="result-box show success" role="status">SIEPA schedule checked.</p><?php endif; ?>
<?php if ($siepa && $siepa['error']): ?><p class="result-box show error"><?= $v->e($siepa['error']) ?></p><?php endif; ?>
<?php $after = ['noshow' => ['success', 'Marked as a no-show. The session stays used.'], 'noshow_undo' => ['success', 'No-show removed.'],
    'noshow_no' => ['error', 'Only a confirmed session that has started can be marked as a no-show.'],
    'recap_sent' => ['success', 'Message sent: the student got it by email and in their student area.'],
    'recap_empty' => ['error', 'Write a message first (up to 2,000 characters).'], 'recap_no' => ['error', 'This session cannot get a message (not finished, no-show, or already sent).']];
if (isset($after[$done])): ?><p class="result-box show <?= $after[$done][0] ?>" role="status"><?= $after[$done][1] ?></p><?php endif; ?>
<?php if ($done === 'missing'): ?><p class="result-box show error">This booking no longer exists or was already cancelled.</p><?php endif; ?>

<?php if ($toWrite): ?>
<section class="admin-day">
  <h2 class="admin-day-title">To write: your message after the session</h2>
  <ul class="to-write">
    <?php foreach ($toWrite as $b): ?>
    <li><a href="<?= $v->e($url(['week' => substr($b['start'], 0, 10), 'day' => substr($b['start'], 0, 10), 'b' => $b['id']])) ?>#detail"><span class="mono"><?= $v->e((new DateTimeImmutable($b['start']))->format('D j M · H:i')) ?></span> <?= $v->e($b['first'] . ' ' . $b['last']) ?> · <?= $v->e($code($b)) ?></a></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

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

<div class="cal<?= $selected || $flight ? ' has-detail' : '' ?>">
  <section class="panel cal-main" aria-labelledby="calTitle">
    <div class="cal-bar">
      <h2 id="calTitle" class="cal-title"><?= $v->e($title) ?></h2>
      <a class="icon-btn" href="<?= $v->e($url(['week' => $prev])) ?>" aria-label="Previous week">‹</a>
      <a class="btn btn-secondary btn-sm<?= $thisWeek ? ' is-current' : '' ?>" href="<?= $v->url('admin') ?>"<?= $thisWeek ? ' aria-current="date"' : '' ?>>Today</a>
      <?php if ($next): ?><a class="icon-btn" href="<?= $v->e($url(['week' => $next])) ?>" aria-label="Next week">›</a><?php else: ?><span class="icon-btn is-off" aria-hidden="true">›</span><?php endif; ?>
    </div>
    <nav class="cal-daytabs" aria-label="Day">
      <?php foreach ($days as $day): $dt = new DateTimeImmutable($day['date']); ?>
      <a href="<?= $v->e($url(['week' => $week, 'day' => $day['date']])) ?>" class="<?= $day['date'] === $focus ? 'is-focus' : '' ?><?= $day['today'] ? ' is-today' : '' ?>"<?= $day['date'] === $focus ? ' aria-current="date"' : '' ?>><?= $dt->format('D') ?><b><?= $dt->format('j') ?></b></a>
      <?php endforeach; ?>
    </nav>
    <div class="cal-grid" data-from="<?= $from ?>" data-to="<?= $to ?>">
      <div class="cal-corner" aria-hidden="true"></div>
      <?php foreach ($days as $day): $dt = new DateTimeImmutable($day['date']); $n = count(array_filter($day['bookings'], fn($b) => $b['status'] !== 'cancelled')); ?>
      <div class="cal-dayhead<?= $day['today'] ? ' is-today' : '' ?><?= $day['date'] === $focus ? ' is-focus' : '' ?>">
        <?= $dt->format('D') ?><b><?= $dt->format('j') ?></b>
        <span><?= $n ? $n . ' · ' . $hours($day['booked']) : ($day['ranges'] ? 'free' : 'closed') ?></span>
      </div>
      <?php endforeach; ?>
      <div class="cal-hours" aria-hidden="true">
        <?php for ($m = $from + 60; $m < $to; $m += 60): ?><span data-start="<?= $m - $from ?>"><?= $hm($m) ?></span><?php endfor; ?>
      </div>
      <?php foreach ($days as $day): $dt = new DateTimeImmutable($day['date']); ?>
      <div class="cal-col<?= $day['today'] ? ' is-today' : '' ?><?= $day['date'] === $focus ? ' is-focus' : '' ?>" aria-label="<?= $v->e($dt->format('l j F')) ?>">
        <?php foreach ($day['closed'] as [$a, $c]): ?><span class="cal-closed" data-start="<?= $a - $from ?>" data-min="<?= $c - $a ?>" aria-hidden="true"></span><?php endforeach; ?>
        <?php foreach ($day['flights'] as $f): ?><a class="cal-flight<?= $f['kind'] === 'proposed' ? ' is-proposed' : '' ?><?= $f['changed'] ? ' is-changed' : '' ?><?= $flight && $flight['id'] === $f['id'] ? ' is-selected' : '' ?>" data-start="<?= $f['start'] - $from ?>" data-min="<?= $f['end'] - $f['start'] ?>" href="<?= $v->e($url(['week' => $week, 'day' => $day['date'], 'f' => $f['id']])) ?>#detail" title="<?= $v->e($f['note']) ?>">✈ <?= $f['kind'] === 'proposed' ? 'SIEPA flight · to confirm' : ($f['changed'] ? 'Changed in SIEPA' : 'Flight') ?><?= $f['note'] !== '' ? ' · ' . $v->e(preg_replace('/^SIEPA: /', '', $f['note'])) : '' ?></a><?php endforeach; ?>
        <?php foreach ($day['bookings'] as $b): if ($b['status'] === 'cancelled') continue;
            $colour = AdminPages::subjectColour((string)($b['subject'] ?? ''));
            if ($colour) $legend[$b['subject']] = [$colour, $b['subject_label'] ?? $code($b)];
            $cls = 'cal-ev s-' . $b['status'] . ($colour ? ' subj-' . $colour[0] . ($colour[1] ? ' is-ppl' : '') : ' is-intro') . ($isPast($b) ? ' is-past' : '') . (isset($b['noshow']) ? ' is-noshow' : '') . ($b['lane'] ? ' lane-' . $b['lane'] : '') . ($selected && $selected['id'] === $b['id'] ? ' is-selected' : '');
            $s = $min($b['start']);
        ?>
        <a class="<?= $cls ?>" data-start="<?= $s - $from ?>" data-min="<?= (int)$b['minutes'] ?>" href="<?= $v->e($url(['week' => $week, 'day' => $day['date'], 'b' => $b['id']])) ?>#detail"
           title="<?= $v->e(substr($b['start'], 11, 5) . '–' . $end($b) . ' · ' . $b['first'] . ' ' . $b['last'] . ' · ' . $code($b) . ' · ' . $status[$b['status']][0]) ?>"<?= $selected && $selected['id'] === $b['id'] ? ' aria-current="true"' : '' ?>>
          <b><?= $b['status'] === 'conflict' ? '⚠ ' : '' ?><?= $v->e(substr($b['start'], 11, 5)) ?><?php if ($colour && $colour[1]): ?> <i class="cal-tag">PPL</i><?php endif; ?></b>
          <span class="cal-name"><?= $v->e($b['first'] . ' ' . $b['last']) ?></span>
          <span class="cal-sub"><?= $v->e($code($b)) ?><?= $b['status'] === 'held' ? ' · awaiting payment' : '' ?><?= isset($b['noshow']) ? ' · no-show' : (isset($b['recap']) ? ' · ✓ message' : '') ?></span>
        </a>
        <?php endforeach; ?>
        <?php if ($day['today'] && $nowMinute !== null && $nowMinute >= $from && $nowMinute <= $to): ?><span class="cal-now" data-start="<?= $nowMinute - $from ?>" aria-hidden="true"></span><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="cal-legend">
      <?php ksort($legend); foreach ($legend as [$c, $label]): ?><span><i class="subj-<?= $v->e($c[0]) ?><?= $c[1] ? ' is-ppl' : '' ?>"></i><?= $v->e($label) ?></span><?php endforeach; ?>
      <span><i class="is-intro"></i>Setup call</span>
      <span><i class="lg-ppl"></i>PPL (outlined)</span>
      <span><i class="lg-held"></i>Awaiting payment</span>
      <span><i class="lg-conflict"></i>⚠ Paid, slot taken</span>
      <span><i class="lg-flight"></i>Flight</span>
      <?php if ($siepa): ?><span><i class="lg-proposed"></i>SIEPA flight to confirm</span><?php endif; ?>
      <span><i class="lg-closed"></i>Closed</span>
    </div>
    <?php if ($siepa): ?>
    <form method="post" action="<?= $v->url('admin') ?>" class="cal-siepa">
      <span>SIEPA schedule <?= $siepa['fetched'] ? 'checked ' . $v->e((new DateTimeImmutable('@' . $siepa['fetched']))->setTimezone(new DateTimeZone('Europe/Paris'))->format('j M, H:i')) : 'not read yet' ?> · checked again every 20 min</span>
      <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
      <input type="hidden" name="action" value="siepa_refresh">
      <input type="hidden" name="week" value="<?= $v->e($week) ?>">
      <button type="submit" class="btn btn-secondary btn-sm">Check now</button>
    </form>
    <?php endif; ?>
    <?php if ($cancelled): ?>
    <p class="cal-cancelled"><strong>Cancelled this week:</strong>
      <?php foreach ($cancelled as $i => $b): ?><?= $i ? ' · ' : '' ?><a href="<?= $v->e($url(['week' => $week, 'b' => $b['id']])) ?>#detail"><?= $v->e((new DateTimeImmutable($b['start']))->format('D j') . ' ' . substr($b['start'], 11, 5) . ' ' . $b['first'] . ' ' . $b['last']) ?></a><?php endforeach; ?>
    </p>
    <?php endif; ?>
  </section>

  <aside class="panel cal-detail" id="detail" aria-label="Session details">
    <?php if ($flight): $f = $flight; $paid = array_filter($f['touched'], fn($b) => $b['status'] === 'confirmed'); ?>
    <span class="badge<?= $f['kind'] === 'proposed' || $f['changed'] ? ' danger' : '' ?>"><?= $f['kind'] === 'proposed' ? 'SIEPA flight · to confirm' : ($f['changed'] ? 'Changed in SIEPA' : 'Flight blocked') ?></span>
    <h3 class="cal-detail-name">✈ Flight</h3>
    <p class="cal-detail-when"><?= $v->e((new DateTimeImmutable($f['start']))->format('l j F')) ?> · <?= substr($f['start'], 11) ?>–<?= substr($f['end'], 11) ?><?= substr($f['end'], 0, 10) !== substr($f['start'], 0, 10) ? ' (' . $v->e((new DateTimeImmutable($f['end']))->format('D j')) . ')' : '' ?></p>
    <dl class="cal-detail-list">
      <dt>Schedule</dt><dd><?= $v->e(preg_replace('/^SIEPA: /', '', $f['note']) ?: '—') ?></dd>
      <dt>Bookings</dt><dd><?= $f['kind'] === 'proposed' ? 'closed for this time (margins included)' : 'closed' ?></dd>
    </dl>
    <?php if ($f['kind'] === 'proposed'): ?>
      <?php if ($f['touched']): ?>
      <p class="field-note"><strong><?= count($f['touched']) ?> session<?= count($f['touched']) > 1 ? 's' : '' ?> booked in this time.</strong> If you confirm, <?= $paid ? 'these students get the apology email with 3 new times (paid sessions become credit, or a refund if they prefer):' : 'nobody is emailed:' ?></p>
      <ul class="cal-touched">
        <?php foreach ($f['touched'] as $b): ?><li><a href="<?= $v->e($url(['week' => $week, 'b' => $b['id']])) ?>#detail"><?= $v->e(substr($b['start'], 11, 5) . ' · ' . $b['first'] . ' ' . $b['last']) ?></a> <span class="field-note"><?= $v->e($code($b)) ?><?= $b['status'] === 'held' ? ' · payment in progress: stopped, no email' : '' ?></span></li><?php endforeach; ?>
      </ul>
      <form method="post" action="<?= $v->url('admin') ?>" data-confirm="Confirm this flight and email <?= count($paid) ?> student(s) now?">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="confirm_flight">
        <input type="hidden" name="key" value="<?= $v->e($f['id']) ?>">
        <input type="hidden" name="week" value="<?= $v->e($week) ?>">
        <button type="submit" class="btn btn-primary btn-sm">Confirm · email <?= count($paid) ?> student<?= count($paid) === 1 ? '' : 's' ?></button>
      </form>
      <?php else: ?>
      <p class="field-note">No session booked in this time: nothing to send. Students already can't book it.</p>
      <?php endif; ?>
    <?php elseif ($f['changed']): ?>
      <p class="field-note">This flight is no longer on your SIEPA schedule. The cancelled sessions stay cancelled; you can open this time to bookings again.</p>
    <?php endif; ?>
    <?php if ($f['kind'] === 'block'): ?>
      <form method="post" action="<?= $v->url('admin') ?>" data-confirm="Remove this flight and open the time to bookings again?">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="unblock">
        <input type="hidden" name="id" value="<?= $v->e($f['id']) ?>">
        <input type="hidden" name="week" value="<?= $v->e($week) ?>">
        <button type="submit" class="btn btn-secondary btn-sm">Free this time</button>
      </form>
    <?php endif; ?>
    <a class="cal-detail-close" href="<?= $v->e($url(['week' => $week, 'day' => $focus])) ?>">Close</a>
    <?php elseif (!$selected): ?>
    <p class="field-note">Click a session or a flight to see its details here.</p>
    <?php else: $b = $selected; [$label, $badge] = $status[$b['status']] ?? [$b['status'], '']; $past = $isPast($b); $colour = AdminPages::subjectColour((string)($b['subject'] ?? '')); ?>
    <span class="badge <?= isset($b['noshow']) ? 'danger' : $badge ?>"><?= $v->e(isset($b['noshow']) ? 'No-show' : $label) ?><?= $past && $b['status'] !== 'cancelled' ? ' · past' : '' ?></span>
    <h3 class="cal-detail-name"><?= $v->e($b['first'] . ' ' . $b['last']) ?></h3>
    <p class="cal-detail-when"><?= $v->e((new DateTimeImmutable($b['start']))->format('l j F Y')) ?> · <?= $v->e(substr($b['start'], 11, 5)) ?>–<?= $end($b) ?></p>
    <dl class="cal-detail-list">
      <dt>Session</dt><dd><?= $b['type'] === 'intro' ? 'Setup call, ' . (int)$b['minutes'] . ' min' : (int)$b['hours'] . ' h lesson' ?></dd>
      <?php if ($b['type'] !== 'intro'): ?><dt>Subject</dt><dd><?php if ($colour): ?><i class="cal-dot subj-<?= $v->e($colour[0]) ?>"></i><?php endif; ?><?= $v->e($b['subject_label'] ?? 'no subject') ?></dd><?php endif; ?>
      <dt>Payment</dt><dd><?= $v->e($payLabel($b)) ?></dd>
      <dt>Email</dt><dd><a href="mailto:<?= $v->e($b['email']) ?>"><?= $v->e($b['email']) ?></a></dd>
      <?php if (($b['goal'] ?? '') !== ''): ?><dt>Goal</dt><dd><?= nl2br($v->e($b['goal'])) ?></dd><?php endif; ?>
    </dl>
    <?php if (!$past && in_array($b['status'], ['confirmed', 'held', 'conflict'], true)): ?>
    <div class="booking-actions">
      <?php if ($b['status'] === 'confirmed'): ?><a class="btn btn-secondary btn-sm" href="<?= $v->url('admin_move') ?>?id=<?= $v->e($b['id']) ?>">Move</a><?php endif; ?>
      <form method="post" action="<?= $v->url('admin') ?>" class="booking-cancel" data-confirm="<?= $b['status'] === 'conflict' ? 'Remove this booking from the list? (A card payment must be refunded in Stripe.)' : 'Cancel ' . $v->e($b['first']) . '’s booking, free the slot and refund the student?' ?>">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>">
        <input type="hidden" name="week" value="<?= $v->e($week) ?>">
        <button type="submit" class="btn btn-danger btn-sm"><?= $b['status'] === 'conflict' ? 'Remove' : 'Cancel' ?></button>
      </form>
    </div>
    <?php endif; ?>
    <?php $started = substr($b['start'], 0, 16) <= $nowIso;
    if ($b['status'] === 'confirmed' && $started): // Après la séance : message à l'élève, ou absence ?>
    <div class="cal-after">
      <h4>After the session</h4>
      <?php if (isset($b['noshow'])): ?>
      <p class="field-note"><?= $v->e($b['first']) ?> did not come (marked <?= $v->e((new DateTimeImmutable($b['noshow']))->format('j M')) ?>). The session stays used.</p>
      <form method="post" action="<?= $v->url('admin') ?>">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="action" value="noshow_undo">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>"><input type="hidden" name="week" value="<?= $v->e($week) ?>">
        <button type="submit" class="btn btn-ghost btn-sm">Undo no-show</button>
      </form>
      <?php else: ?>
      <?php if (isset($b['recap'])): ?>
      <p class="field-note">✓ Message sent on <?= $v->e((new DateTimeImmutable($b['recap']))->format('j M, H:i')) ?>. It is in <a href="<?= $v->url('admin_messages') ?>?email=<?= rawurlencode($b['email']) ?>">your messages with <?= $v->e($b['first']) ?></a>.</p>
      <?php elseif ($past): ?>
      <form method="post" action="<?= $v->url('admin') ?>" class="cal-recap">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="action" value="recap">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>"><input type="hidden" name="week" value="<?= $v->e($week) ?>">
        <label for="recapText">Message to <?= $v->e($b['first']) ?>: what you covered, homework, what to revise</label>
        <textarea class="input" id="recapText" name="text" rows="6" maxlength="1800" required placeholder="Today we covered… For next time, please…"></textarea>
        <p class="field-note">Sent by email and shown in <?= $v->e($b['first']) ?>’s student area. It starts with “After our session of …”.</p>
        <button type="submit" class="btn btn-primary btn-sm">Send to <?= $v->e($b['first']) ?></button>
      </form>
      <?php endif; ?>
      <form method="post" action="<?= $v->url('admin') ?>" data-confirm="Mark <?= $v->e($b['first']) ?> as a no-show? The session stays used (nothing is refunded).">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="action" value="noshow">
        <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>"><input type="hidden" name="week" value="<?= $v->e($week) ?>">
        <button type="submit" class="btn btn-ghost btn-sm"><?= $v->e($b['first']) ?> didn’t come (no-show)</button>
      </form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <a class="cal-detail-close" href="<?= $v->e($url(['week' => $week, 'day' => $focus])) ?>">Close</a>
    <?php endif; ?>
  </aside>
</div>
