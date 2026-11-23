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
$labels = ['login_password' => 'Mot de passe', 'login_code' => 'Code', 'logout' => 'Déconnexion', 'cancel' => 'Annulation', 'move' => 'Déplacement',
    'credits' => 'Heures de pack', 'availability' => 'Disponibilités', 'message' => 'Message', 'settings' => 'Réglages'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Réglages</h1>
  </div>
</div>
<?php if ($saved): ?><p class="result-box show success">Réglages enregistrés : le site, les prix Stripe et les CGV les utilisent tout de suite. Les réservations déjà faites gardent leur prix.</p><?php endif; ?>
<?php if ($errors): ?><div class="result-box show error" role="alert">Rien n'a été enregistré :<ul><?php foreach ($errors as $e): ?><li><?= $v->e($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<form method="post" action="<?= $v->url('admin_settings', 'fr') ?>" class="admin-form">
  <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
  <section class="panel">
    <h2>Offre et règles</h2>
    <div class="week-grid">
      <?php foreach (Settings::NUMBERS as $key => [$min, $max, $label]): ?>
      <div class="field">
        <label for="n-<?= $v->e($key) ?>"><?= $v->e($label) ?></label>
        <input class="input mono" id="n-<?= $v->e($key) ?>" name="numbers[<?= $v->e($key) ?>]" type="number" min="<?= $min ?>" max="<?= $max ?>" required value="<?= $v->e($val($key)) ?>"<?= isset($errors[$key]) ? ' aria-invalid="true"' : '' ?>>
      </div>
      <?php endforeach; ?>
      <div class="field">
        <label for="step">Heures de début toutes les</label>
        <div class="select-wrap"><select id="step" name="step"><?php foreach (Settings::STEPS as $s): ?><option value="<?= $s ?>"<?= $s === $step ? ' selected' : '' ?>><?= $s ?> minutes</option><?php endforeach; ?></select></div>
      </div>
    </div>
  </section>
  <section class="panel">
    <h2>Packs d'heures</h2>
    <p class="field-note">Laisse une ligne vide pour retirer un pack. Les heures déjà achetées par les élèves ne changent pas.</p>
    <div class="ex-table">
      <div class="ex-row ex-headrow"><span>Heures</span><span>Prix total (€)</span><span></span></div>
      <?php foreach ($packs as $i => [$h, $p]): ?>
      <div class="ex-row">
        <input class="input mono" name="pack_hours[<?= $i ?>]" type="number" min="2" max="50" value="<?= $v->e((string)$h) ?>" aria-label="Heures du pack">
        <input class="input mono" name="pack_price[<?= $i ?>]" type="number" min="1" max="5000" value="<?= $v->e((string)$p) ?>" aria-label="Prix du pack">
        <span></span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="panel">
    <h2>Heures à la carte</h2>
    <p class="field-note">L'élève choisit de 1 à <?= (int)$offer['custom']['max'] ?> heures. Prix de l'heure selon la quantité : « dès 10 h : 27 € » veut dire 27 € l'heure à partir de 10 heures. Le premier palier commence à 1 h ; plus d'heures ne coûte jamais plus cher l'heure.</p>
    <div class="ex-table">
      <div class="ex-row ex-headrow"><span>Dès (heures)</span><span>Prix de l'heure (€)</span><span></span></div>
      <?php foreach ($tiers as $i => [$f, $rate]): ?>
      <div class="ex-row">
        <input class="input mono" name="tier_from[<?= $i ?>]" type="number" min="1" max="<?= (int)$offer['custom']['max'] ?>" value="<?= $v->e((string)$f) ?>" aria-label="À partir de combien d'heures">
        <input class="input mono" name="tier_rate[<?= $i ?>]" type="number" min="1" max="200" value="<?= $v->e((string)$rate) ?>" aria-label="Prix de l'heure">
        <span></span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <div class="admin-actions"><button type="submit" class="btn btn-primary btn-lg">Enregistrer les réglages</button></div>
</form>

<section class="panel admin-audit">
  <h2 class="account-h">Journal des actions</h2>
  <?php if ($audit === []): ?><p class="lesson-empty">Rien pour l'instant.</p><?php else: ?>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th scope="col">Quand</th><th scope="col">Action</th><th scope="col">Détail</th></tr></thead>
      <tbody>
        <?php foreach ($audit as $a): ?>
        <tr><td class="mono"><?= $v->e(str_replace('T', ' ', substr($a['at'], 0, 16))) ?></td><td><?= $v->e($labels[$a['action']] ?? $a['action']) ?></td><td class="audit-detail"><?= $v->e($a['detail']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
