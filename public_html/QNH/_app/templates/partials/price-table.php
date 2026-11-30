<?php
/**
 * Tous les tarifs (accueil et page Tarifs) : les options principales en cartes (la recommandée mise en avant),
 * les autres dans un tableau en dessous, puis les éléments de réassurance. @var QNH\View $v
 */
$o = $v->offer;
$packs = $o->packs();
$best = $packs ? max(array_column($packs, 'saving')) : null;
$bestPack = null;
foreach ($packs as $p) if ($p['saving'] === $best) $bestPack = $p;
$tiers = $o->tiers();
$rates = array_column($tiers, 'rate');
$none = '<span class="muted">' . $v->t('pricing.none') . '</span>';
$hTag = $v->page === 'pricing' ? 'h2' : 'h3';   // under the page's h1, or under the home section's h2
$cardsList = fn(array $points) => '<ul class="plan-points">' . implode('', array_map(fn($p) => "<li>$p</li>", $points)) . '</ul>';

// Cards: the free call (until the student has had it), a single session, the recommended pack
$cards = [];
if (!$v->introUsed) {
    $cards[] = ['name' => $v->t('offer.intro_name'), 'amount' => $v->t('offer.intro_price'), 'unit' => '', 'was' => '', 'sub' => $v->t('pricing.card_intro_sub'),
        'href' => $v->url('book') . '?type=intro', 'cta' => $v->t('pricing.card_intro_cta'), 'points' => $v->list('pricing.card_intro_points'), 'best' => false];
}
$cards[] = ['name' => $v->t('pricing.card_session'), 'amount' => $v->money($o->hourly()), 'unit' => $v->t('pricing.per_h'), 'was' => '',
    'sub' => $v->t('pricing.card_session_sub', ['one' => $v->money($o->hourly()), 'two' => $v->money($o->hourly() * 2)]),
    'href' => $v->url('book') . '?type=lesson', 'cta' => $v->t('pricing.card_session_cta'), 'points' => $v->list('pricing.card_session_points'), 'best' => false];
if ($bestPack !== null) {
    $hours = (string)$bestPack['hours'];
    $cards[] = ['name' => $v->t('pricing.row_pack', ['hours' => $hours]), 'amount' => $v->money($bestPack['price']), 'unit' => '',
        'was' => $v->money($o->hourly() * $bestPack['hours']),
        'sub' => $v->t('pricing.card_pack_sub', ['rate' => $v->money($bestPack['per_hour']), 'saving' => $v->money($bestPack['saving'])]),
        'href' => $v->url('packs'), 'cta' => $v->t('pricing.card_pack_cta', ['hours' => $hours]),
        'points' => str_replace('{hours}', $hours, $v->list('pricing.card_pack_points')), 'best' => true];
}

// Table: everything the cards do not show
$rows = [];
foreach ($packs as $p) {
    if ($p === $bestPack) continue;
    $rows[] = [$v->t('pricing.row_pack', ['hours' => $p['hours']]), $v->money($p['price']), $v->t('pricing.per_hour', ['price' => $v->money($p['per_hour'])]),
        $v->money($p['saving']), $v->url('packs'), $v->t('pricing.cta_pack')];
}
$rows[] = [$v->t('pricing.row_custom', ['min' => (string)$o->customMin(), 'max' => (string)$o->customMax()]), $v->t('pricing.row_custom_price'),
    $v->t('pricing.row_custom_hour', ['high' => $v->money(max($rates)), 'low' => $v->money(min($rates))]), $none, $v->url('packs'), $v->t('pricing.cta_custom')];

$icon = fn(string $d) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $d . '</svg>';
$trust = array_filter([
    $v->card ? [$icon('<rect x="5" y="11" width="14" height="10" rx="1"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>'), $v->t('pricing.trust_pay')] : null,
    [$icon('<path d="M5 12l5 5L20 7"/>'), $v->t('pricing.trust_free')],
    [$icon('<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>'), $v->t('pricing.trust_cancel')],
    $v->card ? [$icon('<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 7l9 6 9-6"/>'), $v->t('pricing.trust_receipt')] : null,
]);
?>
<?php if ($start = $v->lessonsStart()): ?><p class="opening-note"><?= $v->t('home.lessons_from', ['date' => $start]) ?></p><?php endif; ?>
<div class="plan-cards">
  <?php foreach ($cards as $c): ?>
  <article class="plan-card<?= $c['best'] ? ' is-best' : '' ?>">
    <?php if ($c['best']): ?><p class="plan-badge"><?= $v->t('pricing.row_best') ?></p><?php endif; ?>
    <<?= $hTag ?> class="plan-name"><?= $c['name'] ?></<?= $hTag ?>>
    <p class="plan-price">
      <?php if ($c['was'] !== ''): ?><s class="plan-was"><span class="sr-only"><?= $v->t('pricing.was') ?> </span><?= $c['was'] ?></s><?php endif; ?>
      <span class="plan-amount"><?= $c['amount'] ?></span><?php if ($c['unit'] !== ''): ?><span class="plan-unit"><?= $c['unit'] ?></span><?php endif; ?>
    </p>
    <p class="plan-sub"><?= $c['sub'] ?></p>
    <a class="btn btn-block <?= $c['best'] ? 'btn-primary' : 'btn-secondary' ?>" href="<?= $c['href'] ?>"><?= $c['cta'] ?></a>
    <?= $cardsList($c['points']) ?>
  </article>
  <?php endforeach; ?>
</div>
<div class="price-table-wrap plan-extras">
  <table class="price-table">
    <caption><?= $v->t('pricing.extras') ?></caption>
    <thead>
      <tr>
        <th scope="col"><?= $v->t('pricing.col_offer') ?></th>
        <th scope="col" class="num"><?= $v->t('pricing.col_price') ?></th>
        <th scope="col" class="num"><?= $v->t('pricing.col_hour') ?></th>
        <th scope="col" class="num"><?= $v->t('pricing.col_saving') ?></th>
        <td></td>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as [$name, $price, $hour, $saving, $href, $cta]): ?>
      <tr>
        <th scope="row"><?= $name ?></th>
        <td class="num price-cell" data-label="<?= $v->e(strip_tags($v->t('pricing.col_price'))) ?>"><?= $price ?></td>
        <td class="num" data-label="<?= $v->e(strip_tags($v->t('pricing.col_hour'))) ?>"><?= $hour ?></td>
        <td class="num" data-label="<?= $v->e(strip_tags($v->t('pricing.col_saving'))) ?>"><?= $saving ?></td>
        <td class="act"><a class="btn btn-sm btn-secondary" href="<?= $href ?>"><?= $cta ?></a></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<ul class="trust">
  <?php foreach ($trust as [$svg, $text]): ?><li><?= $svg ?><?= $text ?></li><?php endforeach; ?>
</ul>
<?php if (!$v->card): ?><p class="pay-line"><?= $v->t('pricing.pay_methods_off') ?></p><?php endif; ?>
