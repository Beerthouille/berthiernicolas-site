<?php
/** Reçu imprimable. @var QNH\View $v @var array $item @var string $kind booking|pack @var string $address adresse du compte */
$address ??= '';
$label = $kind === 'pack'
    ? strip_tags($v->t(!empty($item['custom']) ? 'packs.item_custom' : 'packs.item', ['hours' => $item['hours']]))
    : strip_tags($v->t('book.type_lesson' . $item['hours'])) . ' — ' . ($item['subject_label'] ?? '') . ' — ' . $v->when($item['start']);
$pay = $item['payment'];
?>
<section class="book-page receipt-page">
  <div class="wrap">
    <article class="panel receipt">
      <header class="receipt-head">
        <div><span class="logo">QNH<span>.</span></span><p><?= $v->e($v->config['name']) ?></p>
          <p class="field-note"><?= $v->e($v->config['company']) ?><br><?= $v->config['address'] ? $v->e($v->config['address']) . '<br>' : '' ?>SIRET: <?= $v->e($v->config['siret'] ?? 'registration in progress') ?></p></div>
        <div class="receipt-title"><h1><?= $v->t('account.receipt_title') ?></h1><p class="mono"><?= $v->e(strtoupper(substr($item['id'], 0, 12))) ?></p></div>
      </header>
      <dl class="receipt-rows">
        <div><dt><?= $v->t('account.receipt_date') ?></dt><dd><?= $v->e(preg_replace('/ (à|at) .*$/', '', $v->when(substr($pay['at'], 0, 16)))) ?></dd></div>
        <div><dt><?= $v->t('account.receipt_client') ?></dt><dd><?= $v->e($item['first'] . ' ' . $item['last']) ?><br><?= $address !== '' ? $v->e($address) . '<br>' : '' ?><?= $v->e($item['email']) ?></dd></div>
        <div><dt><?= $v->t('account.receipt_item') ?></dt><dd><?= $v->e($label) ?></dd></div>
        <div><dt><?= $v->t('account.receipt_method') ?></dt><dd>Stripe, <span class="mono"><?= $v->e($pay['intent'] ?? '') ?></span></dd></div>
        <div class="total"><dt><?= $v->t('account.receipt_amount') ?></dt><dd><?= $v->money($pay['amount'] / 100) ?></dd></div>
        <?php if (isset($item['refund'])): ?>
        <div><dt><?= $v->t('account.refunded') ?></dt><dd><?= $v->money($item['refund']['amount'] / 100) ?>, <?= $v->e(substr($item['refund']['at'], 0, 10)) ?></dd></div>
        <?php endif; ?>
      </dl>
      <p class="field-note"><?= $v->t('account.receipt_vat') ?></p>
      <div class="receipt-actions no-print">
        <button type="button" class="btn btn-primary" data-print><?= $v->t('account.print') ?></button>
        <a class="link-arrow" href="<?= $v->url('account') ?>"><?= $v->t('account.back') ?></a>
      </div>
    </article>
  </div>
</section>
