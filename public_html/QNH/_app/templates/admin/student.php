<?php
/** Fiche élève. @var QNH\View $v @var string $email @var string $name @var array $bookings @var array $orders @var int $balance @var array $history @var int $unread @var ?string $done @var string $csrf @var ?array $account */
$status = ['confirmed' => 'Confirmée', 'held' => 'En attente', 'cancelled' => 'Annulée', 'conflict' => 'À traiter'];
$reason = ['pack' => 'Achat de pack', 'booking' => 'Séance', 'refund' => 'Rendues', 'admin' => 'Ajustement'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow"><a href="<?= $v->url('admin_students', 'fr') ?>">Élèves</a></p>
    <h1><?= $v->e($name) ?></h1>
    <p class="booking-mail"><a href="mailto:<?= $v->e($email) ?>"><?= $v->e($email) ?></a></p>
    <?php if ($account !== null): ?>
    <p class="field-note">Compte créé le <?= $v->e(substr($account['created'] ?? '', 0, 10)) ?><?= QNH\Accounts::address($account) !== '' ? ' · ' . $v->e(QNH\Accounts::address($account)) : '' ?><?= is_string($account['password_hash'] ?? null) ? '' : ' · compte pas encore complété' ?></p>
    <?php else: ?>
    <p class="field-note">Pas encore de compte (élève d'avant les comptes : il le complétera à sa prochaine connexion).</p>
    <?php endif; ?>
  </div>
  <a class="btn btn-secondary" href="<?= $v->url('admin_messages', 'fr') ?>?email=<?= rawurlencode($email) ?>">Messages<?= $unread ? " ($unread)" : '' ?></a>
</div>
<?php if ($done === 'credits'): ?><p class="result-box show success">Heures de pack mises à jour.</p><?php endif; ?>
<?php if ($done === 'credits_invalid'): ?><p class="result-box show error">Ajustement refusé : entre −50 et +50 heures, différent de 0, et sans rendre le solde négatif.</p><?php endif; ?>

<div class="account-grid">
  <div class="account-main">
    <section class="account-block">
      <h2 class="account-h">Réservations</h2>
      <?php if ($bookings === []): ?><p class="lesson-empty">Aucune réservation.</p><?php else: ?>
      <ul class="booking-list">
        <?php foreach ($bookings as $b): ?>
        <li class="booking-item">
          <span class="booking-time mono"><?= $v->e(substr($b['start'], 11, 5)) ?></span>
          <div class="booking-main">
            <strong><?= $v->e(preg_replace('/ à \d\d:\d\d$/', '', $v->when($b['start']))) ?></strong>
            <span class="booking-meta"><?= $b['type'] === 'intro' ? 'Appel découverte' : 'Séance ' . (int)$b['hours'] . ' h' ?> · <?= $v->e($b['subject_label'] ?? 'sans matière') ?></span>
            <?php if (!empty($b['moves'])): ?><span class="booking-meta">Déplacée <?= count($b['moves']) ?> fois</span><?php endif; ?>
            <?php if (isset($b['refund'])): ?><span class="booking-meta">Remboursée <?= $v->money($b['refund']['amount'] / 100) ?></span><?php endif; ?>
          </div>
          <span class="badge<?= $b['status'] === 'confirmed' ? ' paid' : '' ?>"><?= $v->e($status[$b['status']] ?? $b['status']) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <?php if ($orders): ?>
    <section class="account-block">
      <h2 class="account-h">Packs achetés</h2>
      <ul class="ledger">
        <?php foreach ($orders as $o): ?><li><span>Pack de <?= (int)$o['hours'] ?> h<small><?= $v->e(substr($o['payment']['at'], 0, 10)) ?></small></span><span class="mono"><?= $v->money($o['payment']['amount'] / 100) ?></span></li><?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
  </div>
  <aside class="account-side">
    <section class="panel">
      <h2 class="account-h">Heures de pack</h2>
      <p class="hours-balance"><span class="mono"><?= $balance ?></span> <span>h disponibles</span></p>
      <form method="post" action="<?= $v->url('admin_students', 'fr') ?>" class="credit-form">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="credits">
        <input type="hidden" name="email" value="<?= $v->e($email) ?>">
        <div class="field"><label for="delta">Ajouter ou retirer (h)</label><input class="input mono" id="delta" name="delta" type="number" min="-50" max="50" step="1" required placeholder="ex. 2 ou -1"></div>
        <div class="field"><label for="note">Raison <span class="opt">(visible dans le journal)</span></label><input class="input" id="note" name="note" maxlength="80" placeholder="Geste commercial, correction…"></div>
        <button type="submit" class="btn btn-secondary btn-block">Enregistrer</button>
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
