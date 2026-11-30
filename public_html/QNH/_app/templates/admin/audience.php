<?php
/**
 * Audience : visiteurs ayant accepté la mesure, provenances avec réservations et chiffre d'affaires, parcours.
 * @var QNH\View $v @var int $days @var array $daily @var array $pages @var array $sources @var array $recent
 * @var ?array $journey @var array $choices @var array $totals @var string $csrf
 */
use QNH\Tracker;

$url = fn(array $q) => $v->url('admin_audience') . '?' . http_build_query($q);
$when = fn(string $t) => substr($t, 8, 2) . '/' . substr($t, 5, 2) . ' ' . substr($t, 11, 5);
$euros = fn(int $cents) => $v->money($cents / 100);
$asked = $choices['yes'] + $choices['no'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Audience</h1>
    <p class="field-note">Visitors who accepted audience measurement (banner). The others are only counted, with nothing about them. Data kept 13 months.</p>
  </div>
  <div class="audience-period">
    <?php foreach ([7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => '1 year'] as $d => $label): ?>
    <a class="btn btn-sm <?= $d === $days ? 'btn-primary' : 'btn-secondary' ?>" href="<?= $v->e($url(['days' => $d])) ?>"<?= $d === $days ? ' aria-current="true"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
    <a class="btn btn-sm btn-ghost" href="<?= $v->e($url(['days' => $days, 'export' => 'csv'])) ?>">Export CSV</a>
  </div>
</div>

<div class="audience-tiles">
  <div class="panel tile"><span class="k">Measured visitors</span><strong><?= $totals['visitors'] ?></strong><span class="s"><?= $totals['views'] ?> page views</span></div>
  <div class="panel tile"><span class="k">Page views not measured</span><strong><?= $totals['anon'] ?></strong><span class="s">anonymous count</span></div>
  <div class="panel tile"><span class="k">Accept measurement</span><strong><?= $asked ? round(100 * $choices['yes'] / $asked) . ' %' : '—' ?></strong><span class="s"><?= $choices['yes'] ?> yes · <?= $choices['no'] ?> no</span></div>
  <div class="panel tile"><span class="k">Bookings · purchases</span><strong><?= $totals['bookings'] ?> · <?= $totals['orders'] ?></strong><span class="s">by measured visitors</span></div>
  <div class="panel tile"><span class="k">Linked revenue</span><strong><?= $euros($totals['revenue']) ?></strong><span class="s">card payments, refunds excluded</span></div>
</div>

<?php if ($journey !== null): ?>
<section class="panel" id="journey">
  <h2>Visitor journey <span class="mono"><?= $v->e(substr($journey['vid'], 0, 8)) ?></span></h2>
  <p class="field-note">Source: <strong><?= $v->e($journey['source']) ?></strong>
    <?php if ($journey['accounts']): ?> · account: <?php foreach ($journey['accounts'] as $mail): ?><a href="<?= $v->url('admin_students') ?>?email=<?= rawurlencode($mail) ?>"><?= $v->e($mail) ?></a> <?php endforeach; ?><?php endif; ?></p>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>When</th><th>Page</th><th>Source</th><th>IP</th><th>Device</th></tr></thead>
      <tbody>
      <?php foreach ($journey['views'] as $p): $d = Tracker::device($p['ua'] ?? ''); ?>
        <tr><td class="mono"><?= $v->e($when($p['t'])) ?></td><td class="mono"><?= $v->e($p['path']) ?></td><td><?= $v->e(Tracker::source($p)) ?><?= isset($p['utm_campaign']) ? ' · ' . $v->e($p['utm_campaign']) : '' ?></td>
          <td class="mono"><?= $v->e($p['ip']) ?></td><td><?= $v->e($d['kind'] . ' · ' . $d['browser'] . ($d['os'] !== '' ? ' · ' . $d['os'] : '')) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php foreach ($journey['bookings'] as $b): ?><p class="flight-chip audience-conv">Booking: <?= $v->e($v->when($b['start'])) ?> · <?= $v->e($b['first'] . ' ' . $b['last']) ?> · <?= $v->e($b['status']) ?></p><?php endforeach; ?>
  <?php foreach ($journey['orders'] as $o): ?><p class="flight-chip audience-conv">Purchase: <?= (int)$o['hours'] ?> h · <?= $euros((int)$o['price_cents']) ?> · <?= $v->e($o['status']) ?></p><?php endforeach; ?>
</section>
<?php endif; ?>

<section class="panel">
  <h2>Sources and campaigns</h2>
  <p class="field-note">To track an ad, add to its link <code>?utm_source=instagram&amp;utm_medium=ad&amp;utm_campaign=atpl-december</code> (Google Ads and Meta clicks are recognised too).</p>
  <?php if ($sources === []): ?><p class="lesson-empty">No measured visitor in this period yet.</p><?php else: ?>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Source</th><th>Campaign</th><th class="num">Visitors</th><th class="num">Bookings</th><th class="num">Purchases</th><th class="num">Revenue</th></tr></thead>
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
    <h2>By day</h2>
    <?php if ($daily === []): ?><p class="lesson-empty">Nothing in this period.</p><?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Day</th><th class="num">Visitors</th><th class="num">Pages</th><th class="num">Not measured</th></tr></thead>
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
    <h2>Most viewed pages</h2>
    <?php if ($pages === []): ?><p class="lesson-empty">Nothing in this period.</p><?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Address</th><th class="num">Views</th></tr></thead>
        <tbody><?php foreach ($pages as $path => $n): ?><tr><td class="mono"><?= $v->e($path) ?></td><td class="num"><?= $n ?></td></tr><?php endforeach; ?></tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
</div>

<section class="panel">
  <h2>Recent visitors</h2>
  <?php if ($recent === []): ?><p class="lesson-empty">No measured visitor yet.</p><?php else: ?>
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Last visit</th><th>Visitor</th><th>IP</th><th>Source</th><th class="num">Pages</th><th>Device</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $x): ?>
        <tr><td class="mono"><?= $v->e($when($x['last'])) ?></td>
          <td><a class="mono" href="<?= $v->e($url(['days' => $days, 'vid' => $x['vid']])) ?>#journey"><?= $v->e(substr($x['vid'], 0, 8)) ?></a></td>
          <td class="mono"><?= $v->e($x['ip']) ?></td><td><?= $v->e($x['source']) ?><?= $x['campaign'] !== '' ? ' · ' . $v->e($x['campaign']) : '' ?></td>
          <td class="num"><?= $x['pages'] ?></td><td><?= $v->e($x['device']['kind'] . ' · ' . $x['device']['browser']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
