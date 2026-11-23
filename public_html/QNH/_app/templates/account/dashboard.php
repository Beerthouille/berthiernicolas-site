<?php
/**
 * Espace élève.
 * @var QNH\View $v @var string $email @var string $first @var array $upcoming @var array $pending @var array $past
 * @var int $balance @var array $history @var array $orders @var array $thread @var int $unread @var string $done
 * @var Closure $changeable @var Closure $flightLink (réservation, rebook|refund) => lien signé @var string $csrf
 */
$typeLabel = fn(array $b) => strip_tags($b['type'] === 'intro' ? $v->t('book.type_intro') : $v->t('book.type_lesson' . $b['hours']));
$doneMsg = $done !== '' ? ($v->list('account.done')[$done] ?? null) : null;
$cardPaid = array_values(array_filter([...$upcoming, ...$past], fn($b) => ($b['payment']['method'] ?? null) === 'card'));
$receipts = [];
foreach ($cardPaid as $b) $receipts[] = ['id' => $b['id'], 'at' => $b['payment']['at'], 'label' => $typeLabel($b) . ', ' . $v->when($b['start']), 'amount' => $b['payment']['amount'], 'refunded' => isset($b['refund']) || ($b['flight']['state'] ?? '') === 'refunded'];
foreach ($orders as $o) $receipts[] = ['id' => $o['id'], 'at' => $o['payment']['at'], 'label' => strip_tags($v->t(!empty($o['custom']) ? 'packs.item_custom' : 'packs.item', ['hours' => $o['hours']])), 'amount' => $o['payment']['amount'], 'refunded' => false];
usort($receipts, fn($a, $b) => strcmp($b['at'], $a['at']));
$lessonRow = function (array $b, bool $actions) use ($v, $typeLabel, $changeable, $csrf, $flightLink) {
    ob_start(); ?>
    <li class="booking-item">
      <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
      <div class="booking-main">
        <strong><?= $v->e(preg_replace('/ (à|at) \d\d:\d\d$/', '', $v->when($b['start']))) ?></strong>
        <span class="booking-meta"><?= $typeLabel($b) ?><?= $b['subject_label'] !== null ? ', ' . $v->e($b['subject_label']) : '' ?></span>
      </div>
      <span class="badge<?= $b['status'] === 'confirmed' ? ' paid' : '' ?>"><?= $v->list('account.status')[$b['status']] ?? $v->e($b['status']) ?></span>
      <?php if ($actions): ?>
        <?php if ($changeable($b)): ?>
        <div class="booking-actions">
          <a class="btn btn-secondary btn-sm" href="<?= $v->url('account_move') ?>?id=<?= $v->e($b['id']) ?>"><?= $v->t('account.move') ?></a>
          <form method="post" action="<?= $v->url('account') ?>" data-confirm="<?= $v->e(strip_tags($v->t($b['type'] === 'intro' ? 'account.cancel_confirm_intro' : 'account.cancel_confirm'))) ?>">
            <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="id" value="<?= $v->e($b['id']) ?>">
            <button type="submit" class="btn btn-danger btn-sm"><?= $v->t('account.cancel') ?></button>
          </form>
          <a class="btn btn-ghost btn-sm" href="<?= $v->url('agenda') ?>?ref=<?= $v->e($b['id']) ?>"><?= $v->t('book.ics_add') ?></a>
        </div>
        <?php elseif ($b['status'] === 'confirmed'): ?>
        <p class="booking-note"><?= $v->t('account.too_late_note') ?></p>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (($b['cancelled']['by'] ?? null) === 'flight'): $f = $b['flight'] ?? []; $state = $f['state'] ?? 'free';
          $note = $state === 'credited' ? (($f['card_cents'] ?? 0) > 0 ? 'credited_card' : 'credited_pack') : $state; ?>
      <p class="booking-note"><?= $v->t('account.flight_note.' . $note, ['hours' => (string)($f['hours'] ?? 0)]) ?></p>
      <?php if (in_array($state, ['credited', 'free'], true)): ?>
      <div class="booking-actions">
        <a class="btn btn-primary btn-sm" href="<?= $v->url('book') ?>?type=<?= $v->e($b['type']) ?>"><?= $v->t('account.flight_rebook') ?></a>
        <?php if ($state === 'credited' && ($f['card_cents'] ?? 0) > 0): ?><a class="btn btn-secondary btn-sm" href="<?= $v->e($flightLink($b, 'refund')) ?>"><?= $v->t('account.flight_refund') ?></a><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    </li>
    <?php return ob_get_clean();
};
?>
<section class="page-head page-head-short">
  <div class="wrap account-head">
    <div>
      <h1><?= $v->t('account.hello', ['first' => $v->e($first)]) ?></h1>
      <p class="lead"><?= $v->t('account.signed_as', ['email' => $v->e($email)]) ?></p>
    </div>
    <div class="account-head-actions">
      <a class="btn btn-primary" href="<?= $v->url('book') ?>?type=lesson"><?= $v->t('account.book') ?></a>
      <a class="btn btn-secondary" href="<?= $v->url('account_profile') ?>"><?= $v->t('account.profile_link') ?></a>
      <form method="post" action="<?= $v->url('account') ?>">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="btn btn-ghost"><?= $v->t('account.logout') ?></button>
      </form>
    </div>
  </div>
</section>

<section class="book-page">
  <div class="wrap account-grid">
    <?php if ($doneMsg !== null): ?>
    <p class="result-box show <?= in_array($done, ['too_late', 'message_invalid', 'expired', 'cancelled_card_refund_needed'], true) ? 'info' : 'success' ?> account-alert" role="status"><?= $doneMsg ?></p>
    <?php endif; ?>

    <div class="account-main">
      <section class="account-block" aria-labelledby="hUpcoming">
        <h2 id="hUpcoming" class="account-h"><?= $v->t('account.upcoming') ?></h2>
        <?php if ($upcoming === [] && $pending === []): ?>
        <div class="panel account-empty"><p><?= $v->t('account.none_upcoming') ?></p><a class="link-arrow" href="<?= $v->url('book') ?>"><?= $v->t('account.book') ?></a></div>
        <?php else: ?>
        <ul class="booking-list">
          <?php foreach ($upcoming as $b) echo $lessonRow($b, true); ?>
          <?php foreach ($pending as $b): ?>
          <li class="booking-item">
            <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
            <div class="booking-main"><strong><?= $v->e($v->when($b['start'])) ?></strong><span class="booking-meta"><?= $typeLabel($b) ?></span></div>
            <a class="badge" href="<?= $v->url('book_done') ?>?ref=<?= $v->e($b['id']) ?>"><?= $v->t('account.status.held') ?></a>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </section>

      <section class="account-block" id="messages" aria-labelledby="hMessages">
        <h2 id="hMessages" class="account-h"><?= $v->t('account.messages') ?><?php if ($unread): ?> <span class="badge"><?= $v->t('account.unread', ['n' => $unread]) ?></span><?php endif; ?></h2>
        <div class="panel">
          <p class="field-note"><?= $v->t('account.messages_lead') ?></p>
          <?php if ($thread === []): ?>
          <p class="lesson-empty"><?= $v->t('account.no_messages') ?></p>
          <?php else: ?>
          <div class="note-thread">
            <?php foreach (array_slice($thread, -30) as $m): ?>
            <div class="note-bubble <?= $m['from'] === 'nicolas' ? 'instructor' : 'student' ?>"><span class="meta"><?= $m['from'] === 'nicolas' ? $v->t('account.nicolas') : $v->t('account.you') ?>, <?= $v->e(substr($m['at'], 0, 10)) ?></span><?= $v->e($m['text']) ?></div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <form method="post" action="<?= $v->url('account') ?>" class="note-form">
            <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
            <input type="hidden" name="action" value="message">
            <label for="msgText" class="sr-only"><?= $v->t('account.messages') ?></label>
            <textarea class="input" id="msgText" name="text" maxlength="2000" required placeholder="<?= $v->e(strip_tags($v->t('account.message_ph'))) ?>"></textarea>
            <button type="submit" class="btn btn-primary"><?= $v->t('account.send') ?></button>
          </form>
        </div>
      </section>

      <section class="account-block" aria-labelledby="hPast">
        <h2 id="hPast" class="account-h"><?= $v->t('account.past') ?></h2>
        <?php if ($past === []): ?>
        <p class="lesson-empty"><?= $v->t('account.none_past') ?></p>
        <?php else: ?>
        <ul class="booking-list"><?php foreach ($past as $b) echo $lessonRow($b, false); ?></ul>
        <?php endif; ?>
      </section>
    </div>

    <aside class="account-side">
      <section class="panel" aria-labelledby="hHours">
        <h2 id="hHours" class="account-h"><?= $v->t('account.hours') ?></h2>
        <p class="hours-balance"><span class="mono"><?= $balance ?></span> <span><?= $v->t('account.hours_unit') ?></span></p>
        <a class="btn btn-secondary btn-block" href="<?= $v->url('packs') ?>"><?= $v->t('account.buy_pack') ?></a>
        <?php if ($history): ?>
        <ul class="ledger">
          <?php foreach ($history as $h): ?>
          <li><span><?= $v->list('account.reason')[$h['reason']] ?? $v->e($h['reason']) ?><small><?= $v->e(substr($h['at'], 0, 10)) ?></small></span><span class="mono <?= $h['delta'] > 0 ? 'plus' : 'minus' ?>"><?= $h['delta'] > 0 ? '+' : '−' ?><?= abs($h['delta']) ?> h</span></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </section>

      <section class="panel" aria-labelledby="hPayments">
        <h2 id="hPayments" class="account-h"><?= $v->t('account.payments') ?></h2>
        <?php if ($receipts === []): ?>
        <p class="lesson-empty"><?= $v->t('account.none_payments') ?></p>
        <?php else: ?>
        <ul class="ledger">
          <?php foreach ($receipts as $p): ?>
          <li><span><?= $v->e($p['label']) ?><small><?= $v->e(substr($p['at'], 0, 10)) ?><?= $p['refunded'] ? ', ' . $v->t('account.refunded') : '' ?></small></span>
            <a class="mono" href="<?= $v->url('account_receipt') ?>?id=<?= $v->e($p['id']) ?>"><?= $v->money($p['amount'] / 100) ?></a></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </section>
    </aside>
  </div>
</section>
