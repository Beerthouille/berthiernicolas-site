<?php
/** Tous les tarifs dans un seul tableau (accueil et page Tarifs). @var QNH\View $v */
$o = $v->offer;
$packs = $o->packs();
$best = $packs ? max(array_column($packs, 'saving')) : null;
$tiers = $o->tiers();
$rates = array_column($tiers, 'rate');
$none = '<span class="muted">' . $v->t('pricing.none') . '</span>';
// L'appel gratuit n'apparaît plus pour l'élève qui l'a déjà eu
$rows = $v->introUsed ? [] : [
    [$v->t('pricing.row_intro'), '', $v->t('offer.intro_price'), $none, $none, $v->url('book') . '?type=intro', $v->t('pricing.cta_intro')],
];
foreach ($o->durations() as $h) {
    $rows[] = [$v->t('pricing.row_lesson' . $h), '', $v->money($o->hourly() * $h), $v->t('pricing.per_hour', ['price' => $v->money($o->hourly())]), $none, $v->url('book') . '?type=lesson', $v->t('pricing.cta_lesson')];
}
foreach ($packs as $p) {
    $rows[] = [$v->t('pricing.row_pack', ['hours' => $p['hours']]), $p['saving'] === $best ? $v->t('pricing.row_best') : '', $v->money($p['price']),
        $v->t('pricing.per_hour', ['price' => $v->money($p['per_hour'])]), $v->money($p['saving']), $v->url('packs'), $v->t('pricing.cta_pack')];
}
$rows[] = [$v->t('pricing.row_custom', ['min' => (string)$o->customMin(), 'max' => (string)$o->customMax()]), '', $v->t('pricing.row_custom_price'),
    $v->t('pricing.row_custom_hour', ['high' => $v->money(max($rates)), 'low' => $v->money(min($rates))]), $none, $v->url('packs'), $v->t('pricing.cta_custom')];
?>
<?php if ($start = $v->lessonsStart()): ?><p class="opening-note"><?= $v->t('home.lessons_from', ['date' => $start]) ?></p><?php endif; ?>
<div class="price-table-wrap">
  <table class="price-table">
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
      <?php foreach ($rows as [$name, $note, $price, $hour, $saving, $href, $cta]): ?>
      <tr<?= $note !== '' ? ' class="best"' : '' ?>>
        <th scope="row"><?= $name ?><?php if ($note !== ''): ?><span class="best-note"><?= $note ?></span><?php endif; ?></th>
        <td class="num price-cell" data-label="<?= $v->e(strip_tags($v->t('pricing.col_price'))) ?>"><?= $price ?></td>
        <td class="num" data-label="<?= $v->e(strip_tags($v->t('pricing.col_hour'))) ?>"><?= $hour ?></td>
        <td class="num" data-label="<?= $v->e(strip_tags($v->t('pricing.col_saving'))) ?>"><?= $saving ?></td>
        <td class="act"><a class="btn btn-sm <?= $note !== '' ? 'btn-primary' : 'btn-secondary' ?>" href="<?= $href ?>"><?= $cta ?></a></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="pay-line"><?= $v->card ? $v->t('pricing.pay_methods') : $v->t('pricing.pay_methods_off') ?></p>
