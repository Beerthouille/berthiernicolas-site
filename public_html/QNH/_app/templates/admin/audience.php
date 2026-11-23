<?php
/**
 * Audience : visiteurs ayant accepté la mesure, provenances avec réservations et chiffre d'affaires, parcours.
 * @var QNH\View $v @var int $days @var array $daily @var array $pages @var array $sources @var array $recent
 * @var ?array $journey @var array $choices @var array $totals @var string $csrf
 */
use QNH\Tracker;

$url = fn(array $q) => $v->url('admin_audience', 'fr') . '?' . http_build_query($q);
$when = fn(string $t) => substr($t, 8, 2) . '/' . substr($t, 5, 2) . ' ' . substr($t, 11, 5);
$euros = fn(int $cents) => $v->money($cents / 100);
$asked = $choices['yes'] + $choices['no'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Audience</h1>
    <p class="field-note">Visiteurs qui ont accepté la mesure d'audience (bandeau). Les autres sont seulement comptés, sans rien sur eux. Données gardées 13 mois.</p>
  </div>
  <div class="audience-period">
    <?php foreach ([7 => '7 jours', 30 => '30 jours', 90 => '90 jours', 365 => '1 an'] as $d => $label): ?>
    <a class="btn btn-sm <?= $d === $days ? 'btn-primary' : 'btn-secondary' ?>" href="<?= $v->e($url(['days' => $d])) ?>"<?= $d === $days ? ' aria-current="true"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
    <a class="btn btn-sm btn-ghost" href="<?= $v->e($url(['days' => $days, 'export' => 'csv'])) ?>">Export CSV</a>
  </div>
</div>

<div class="audience-tiles">
  <div class="panel tile"><span class="k">Visiteurs mesurés</span><strong><?= $totals['visitors'] ?></strong><span class="s"><?= $totals['views'] ?> pages vues</span></div>
  <div class="panel tile"><span class="k">Pages vues sans mesure</span><strong><?= $totals['anon'] ?></strong><span class="s">compteur anonyme</span></div>
  <div class="panel tile"><span class="k">Acceptent la mesure</span><strong><?= $asked ? round(100 * $choices['yes'] / $asked) . ' %' : '—' ?></strong><span class="s"><?= $choices['yes'] ?> oui · <?= $choices['no'] ?> non</span></div>
  <div class="panel tile"><span class="k">Réservations · achats</span><strong><?= $totals['bookings'] ?> · <?= $totals['orders'] ?></strong><span class="s">par des visiteurs mesurés</span></div>
  <div class="panel tile"><span class="k">Chiffre d'affaires lié</span><strong><?= $euros($totals['revenue']) ?></strong><span class="s">cartes payées, hors remboursements</span></div>
</div>

<?php if ($journey !== null): ?>
<section class="panel" id="parcours">
  <h2>Parcours du visiteur <span class="mono"><?= $v->e(substr($journey['vid'], 0, 8)) ?></span></h2>
  <p class="field-note">Provenance : <strong><?= $v->e($journey['source']) ?></strong>
    <?php if ($journey['accounts']): ?> · compte : <?php foreach ($journey['accounts'] as $mail): ?><a href="<?= $v->url('admin_students', 'fr') ?>?email=<?= rawurlencode($mail) ?>"><?= $v->e($mail) ?></a> <?php endforeach; ?><?php endif; ?></p>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Quand</th><th>Page</th><th>Provenance</th><th>IP</th><th>Appareil</th></tr></thead>
      <tbody>
      <?php foreach ($journey['views'] as $p): $d = Tracker::device($p['ua'] ?? ''); ?>
        <tr><td class="mono"><?= $v->e($when($p['t'])) ?></td><td class="mono"><?= $v->e($p['path']) ?></td><td><?= $v->e(Tracker::source($p)) ?><?= isset($p['utm_campaign']) ? ' · ' . $v->e($p['utm_campaign']) : '' ?></td>
          <td class="mono"><?= $v->e($p['ip']) ?></td><td><?= $v->e($d['kind'] . ' · ' . $d['browser'] . ($d['os'] !== '' ? ' · ' . $d['os'] : '')) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php foreach ($journey['bookings'] as $b): ?><p class="flight-chip audience-conv">Réservation : <?= $v->e($v->when($b['start'])) ?> · <?= $v->e($b['first'] . ' ' . $b['last']) ?> · <?= $v->e($b['status']) ?></p><?php endforeach; ?>
  <?php foreach ($journey['orders'] as $o): ?><p class="flight-chip audience-conv">Achat : <?= (int)$o['hours'] ?> h · <?= $euros((int)$o['price_cents']) ?> · <?= $v->e($o['status']) ?></p><?php endforeach; ?>
</section>
<?php endif; ?>

<section class="panel">
  <h2>Provenances et campagnes</h2>
  <p class="field-note">Pour suivre une publicité, ajoute à son lien <code>?utm_source=instagram&amp;utm_medium=pub&amp;utm_campaign=atpl-decembre</code> (les clics Google Ads et Meta sont aussi reconnus).</p>
  <?php if ($sources === []): ?><p class="lesson-empty">Pas encore de visiteur mesuré sur cette période.</p><?php else: ?>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Provenance</th><th>Campagne</th><th class="num">Visiteurs</th><th class="num">Réservations</th><th class="num">Achats</th><th class="num">Chiffre d'affaires</th></tr></thead>
      <tbody>
      <?php foreach ($sources as $key => $s): [$src, $camp] = explode('|', $key, 2); ?>
        <tr><td><?= $v->e($src) ?></td><td><?= $v->e($camp !== '' ? $camp : '—') ?></td><td class="num"><?= (int)($s['visitors'] ?? 0) ?></td>
          <td class="num"><?= (int)($s['bookings'] ?? 0) ?></td><td class="num"><?= (int)($s['orders'] ?? 0) ?></td><td class="num"><?= $euros((int)($s['revenue'] ?? 0)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<div class="audience-grid">
  <section class="panel">
    <h2>Par jour</h2>
    <?php if ($daily === []): ?><p class="lesson-empty">Rien sur cette période.</p><?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Jour</th><th class="num">Visiteurs</th><th class="num">Pages</th><th class="num">Sans mesure</th></tr></thead>
        <tbody>
        <?php foreach ($daily as $day => $d): ?>
          <tr><td class="mono"><?= $v->e($day) ?></td><td class="num"><?= count($d['visitors'] ?? []) ?></td><td class="num"><?= (int)($d['views'] ?? 0) ?></td><td class="num"><?= (int)($d['anon'] ?? 0) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
  <section class="panel">
    <h2>Pages les plus vues</h2>
    <?php if ($pages === []): ?><p class="lesson-empty">Rien sur cette période.</p><?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Adresse</th><th class="num">Vues</th></tr></thead>
        <tbody><?php foreach ($pages as $path => $n): ?><tr><td class="mono"><?= $v->e($path) ?></td><td class="num"><?= $n ?></td></tr><?php endforeach; ?></tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
</div>

<section class="panel">
  <h2>Visiteurs récents</h2>
  <?php if ($recent === []): ?><p class="lesson-empty">Pas encore de visiteur mesuré.</p><?php else: ?>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Dernière visite</th><th>Visiteur</th><th>IP</th><th>Provenance</th><th class="num">Pages</th><th>Appareil</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $x): ?>
        <tr><td class="mono"><?= $v->e($when($x['last'])) ?></td>
          <td><a class="mono" href="<?= $v->e($url(['days' => $days, 'vid' => $x['vid']])) ?>#parcours"><?= $v->e(substr($x['vid'], 0, 8)) ?></a></td>
          <td class="mono"><?= $v->e($x['ip']) ?></td><td><?= $v->e($x['source']) ?><?= $x['campaign'] !== '' ? ' · ' . $v->e($x['campaign']) : '' ?></td>
          <td class="num"><?= $x['pages'] ?></td><td><?= $v->e($x['device']['kind'] . ' · ' . $x['device']['browser']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
