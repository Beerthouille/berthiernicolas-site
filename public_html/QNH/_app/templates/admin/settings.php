<?php
/** Réglages de l'offre + journal. @var QNH\View $v @var array $offer @var ?array $form @var array $errors @var bool $saved @var array $audit @var string $csrf */
use QNH\Settings;
$val = fn(string $key) => $form !== null ? (string)($form['numbers'][$key] ?? '') : (string)Settings::get($offer, $key);
$step = $form !== null ? (int)($form['step'] ?? 0) : (int)$offer['booking']['step'];
$packs = $form !== null
    ? array_map(null, (array)($form['pack_hours'] ?? []), (array)($form['pack_price'] ?? []))
    : array_map(fn($p) => [(string)$p['hours'], (string)$p['price']], $offer['packs']);
$packs = array_merge($packs, array_fill(0, 2, ['', '']));
$tiers = $form !== null
    ? array_map(null, (array)($form['tier_from'] ?? []), (array)($form['tier_rate'] ?? []))
    : array_map(fn($t) => [(string)$t['from'], (string)$t['rate']], $offer['custom']['tiers']);
$tiers = array_merge($tiers, array_fill(0, 2, ['', '']));
$labels = ['login_password' => 'Password', 'login_code' => 'Code', 'logout' => 'Sign out', 'cancel' => 'Cancellation', 'move' => 'Move',
    'credits' => 'Pack hours', 'availability' => 'Availability', 'message' => 'Message', 'settings' => 'Settings', 'flight' => 'Flight',
    'audience' => 'Audience', 'review_publish' => 'Review published', 'review_remove' => 'Review removed'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Settings</h1>
  </div>
</div>
<?php if ($saved): ?><p class="result-box show success">Settings saved: the site, Stripe prices and the terms of sale use them right away. Existing bookings keep their price.</p><?php endif; ?>
<?php if ($errors): ?><div class="result-box show error" role="alert">Nothing was saved:<ul><?php foreach ($errors as $e): ?><li><?= $v->e($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<form method="post" action="<?= $v->url('admin_settings') ?>" class="admin-form">
  <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
  <section class="panel">
    <h2>Offer and rules</h2>
    <div class="week-grid">
      <?php foreach (Settings::NUMBERS as $key => [$min, $max, $label]): ?>
      <div class="field">
        <label for="n-<?= $v->e($key) ?>"><?= $v->e($label) ?></label>
        <input class="input mono" id="n-<?= $v->e($key) ?>" name="numbers[<?= $v->e($key) ?>]" type="number" min="<?= $min ?>" max="<?= $max ?>" required value="<?= $v->e($val($key)) ?>"<?= isset($errors[$key]) ? ' aria-invalid="true"' : '' ?>>
      </div>
      <?php endforeach; ?>
      <div class="field">
        <label for="step">Start times every</label>
        <div class="select-wrap"><select id="step" name="step"><?php foreach (Settings::STEPS as $s): ?><option value="<?= $s ?>"<?= $s === $step ? ' selected' : '' ?>><?= $s ?> minutes</option><?php endforeach; ?></select></div>
      </div>
    </div>
  </section>
  <section class="panel">
    <h2>Hour packs</h2>
    <p class="field-note">Leave a row empty to remove a pack. Hours students already bought don't change.</p>
    <div class="ex-table">
      <div class="ex-row ex-headrow"><span>Hours</span><span>Total price (€)</span><span></span></div>
      <?php foreach ($packs as $i => [$h, $p]): ?>
      <div class="ex-row">
        <input class="input mono" name="pack_hours[<?= $i ?>]" type="number" min="2" max="50" value="<?= $v->e((string)$h) ?>" aria-label="Pack hours">
        <input class="input mono" name="pack_price[<?= $i ?>]" type="number" min="1" max="5000" value="<?= $v->e((string)$p) ?>" aria-label="Pack price">
        <span></span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="panel">
    <h2>Hours à la carte</h2>
    <p class="field-note">The student picks from 1 to <?= (int)$offer['custom']['max'] ?> hours. Price per hour by quantity: “from 10 h: €27” means €27 an hour from 10 hours. The first tier starts at 1 h; more hours never cost more per hour.</p>
    <div class="ex-table">
      <div class="ex-row ex-headrow"><span>From (hours)</span><span>Price per hour (€)</span><span></span></div>
      <?php foreach ($tiers as $i => [$f, $rate]): ?>
      <div class="ex-row">
        <input class="input mono" name="tier_from[<?= $i ?>]" type="number" min="1" max="<?= (int)$offer['custom']['max'] ?>" value="<?= $v->e((string)$f) ?>" aria-label="From how many hours">
        <input class="input mono" name="tier_rate[<?= $i ?>]" type="number" min="1" max="200" value="<?= $v->e((string)$rate) ?>" aria-label="Price per hour">
        <span></span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <div class="admin-actions"><button type="submit" class="btn btn-primary btn-lg">Save the settings</button></div>
</form>

<section class="panel admin-audit">
  <h2 class="account-h">Action log</h2>
  <?php if ($audit === []): ?><p class="lesson-empty">Nothing yet.</p><?php else: ?>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th scope="col">When</th><th scope="col">Action</th><th scope="col">Detail</th></tr></thead>
      <tbody>
        <?php foreach ($audit as $a): ?>
        <tr><td class="mono"><?= $v->e(str_replace('T', ' ', substr($a['at'], 0, 16))) ?></td><td><?= $v->e($labels[$a['action']] ?? $a['action']) ?></td><td class="audit-detail"><?= $v->e($a['detail']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
