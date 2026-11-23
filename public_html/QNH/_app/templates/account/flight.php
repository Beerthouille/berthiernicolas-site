<?php
/**
 * Séance annulée par un vol de Nicolas : confirmer le nouveau créneau proposé, ou le remboursement.
 * @var QNH\View $v @var ?array $b @var string $action rebook|refund @var string $slot @var string $token
 * @var ?string $result null (proposition) | confirmed | refunded | taken | used | failed | gone | invalid
 * @var ?array $new nouvelle réservation @var list<array{start: string, query: string}> $others
 */
$action ??= ''; $slot ??= ''; $token ??= ''; $new ??= null; $others ??= [];
$f = $b['flight'] ?? [];
$vars = $b === null ? [] : [
    'old' => $v->e($v->when($b['start'])),
    'when' => $v->e($slot !== '' ? $v->when($slot) : ''),
    'hours' => (string)($f['hours'] ?? 0),
    'amount' => $v->money(($f['card_cents'] ?? 0) / 100),
    'new' => $v->e($new ? $v->when($new['start']) : ''),
];
$box = fn(string $kind, string $key) => '<p class="result-box show ' . $kind . '" role="' . ($kind === 'error' ? 'alert' : 'status') . '">' . $v->t("account.flight.$key", $vars) . '</p>';
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('account.flight.title') ?></h1>
    <?php if ($b !== null): ?><p class="lead"><?= $v->t('account.flight.lead', $vars) ?></p><?php endif; ?>
  </div>
</section>
<section class="book-page">
  <div class="wrap flight-page">
    <?php if ($result === 'invalid'): ?>
      <?= $box('error', 'invalid') ?>
    <?php elseif ($result === 'confirmed'): ?>
      <?= $box('success', 'done_rebook') ?>
    <?php elseif ($result === 'refunded'): ?>
      <?= $box('success', 'done_refund') ?>
    <?php elseif ($result === 'gone'): ?>
      <?= $box('info', $new ? 'gone_rebooked' : (($f['state'] ?? '') === 'refunded' ? 'gone_refunded' : 'gone')) ?>
    <?php elseif (in_array($result, ['used', 'failed'], true)): ?>
      <?= $box('error', $result) ?>
    <?php elseif ($result === 'taken'): ?>
      <?= $box('info', 'taken') ?>
    <?php else: ?>
    <form method="post" action="<?= $v->url('account_flight') ?>" class="panel flight-card">
      <input type="hidden" name="b" value="<?= $v->e($b['id']) ?>">
      <input type="hidden" name="a" value="<?= $v->e($action) ?>">
      <input type="hidden" name="slot" value="<?= $v->e($slot) ?>">
      <input type="hidden" name="t" value="<?= $v->e($token) ?>">
      <?php if ($action === 'rebook'): ?>
      <p class="flight-when"><?= $v->e($v->when($slot)) ?></p>
      <p class="field-note"><?= $v->t(($f['hours'] ?? 0) > 0 ? 'account.flight.rebook_paid' : 'account.flight.rebook_free', $vars) ?></p>
      <button type="submit" class="btn btn-primary btn-lg"><?= $v->t('account.flight.rebook_button') ?></button>
      <?php else: ?>
      <p class="flight-when"><?= $vars['amount'] ?></p>
      <p class="field-note"><?= $v->t('account.flight.refund_note', $vars) ?></p>
      <button type="submit" class="btn btn-primary btn-lg"><?= $v->t('account.flight.refund_button') ?></button>
      <?php endif; ?>
    </form>
    <?php endif; ?>

    <?php if ($others): ?>
    <div class="panel flight-others">
      <h2><?= $v->t('account.flight.others') ?></h2>
      <ul>
        <?php foreach ($others as $o): ?>
        <li><a href="<?= $v->e($v->url('account_flight') . $o['query']) ?>"><?= $v->e($v->when($o['start'])) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <p class="flight-links">
      <?php if ($b !== null && !in_array($result, ['confirmed', 'refunded'], true)): ?><a class="link-arrow" href="<?= $v->url('book') ?>?type=<?= $v->e($b['type']) ?>"><?= $v->t('account.flight.all') ?></a><?php endif; ?>
      <a class="link-arrow" href="<?= $v->url('account') ?>"><?= $v->t('account.flight.account') ?></a>
    </p>
  </div>
</section>
