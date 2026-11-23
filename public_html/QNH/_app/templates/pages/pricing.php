<?php
/** @var QNH\View $v */
$o = $v->offer;
$rules = $v->list('pricing.rules');
array_splice($rules, 1, 0, [$v->list($v->card ? 'pricing.rules_pay' : 'pricing.rules_pay_off')]);
?>
<section class="page-head">
  <div class="wrap">
    <h1><?= $v->t('pricing.title') ?></h1>
    <p class="lead"><?= $v->t('pricing.lead') ?></p>
  </div>
</section>

<section class="plans-section">
  <div class="wrap">
    <?= $v->render('partials/price-table') ?>
  </div>
</section>

<section class="tinted">
  <div class="wrap pricing-detail">
    <div>
      <h2><?= $v->t('pricing.custom_title') ?></h2>
      <p><?= $v->t('pricing.custom_line', ['min' => (string)$o->customMin(), 'max' => (string)$o->customMax()]) ?></p>
      <table class="tier-table">
        <caption class="sr-only"><?= $v->t('packs.custom_tiers') ?></caption>
        <tbody>
        <?php foreach ($o->tiers() as $t): ?>
          <tr><th scope="row"><?= $t['from'] === $t['to'] ? $t['from'] . ' h' : $t['from'] . '–' . $t['to'] . ' h' ?></th><td><?= $v->t('pricing.per_hour', ['price' => $v->money($t['rate'])]) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p><a class="btn btn-secondary" href="<?= $v->url('packs') ?>"><?= $v->t('pricing.cta_custom') ?></a></p>
    </div>
    <div>
      <h2><?= $v->t('pricing.rules_title') ?></h2>
      <dl class="rules">
        <?php foreach ($rules as [$k, $text]): ?>
        <div><dt><?= $k ?></dt><dd><?= $text ?></dd></div>
        <?php endforeach; ?>
      </dl>
      <p class="more-link"><a href="<?= $v->url('terms') ?>"><?= $v->t('pricing.terms_link') ?></a></p>
    </div>
  </div>
</section>

<?= $v->render('partials/cta') ?>
