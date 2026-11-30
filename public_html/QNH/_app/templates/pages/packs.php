<?php
/** Achat d'un pack d'heures. @var QNH\View $v @var array $form @var array $errors @var bool $cardEnabled @var ?array $student */
$student ??= null;
$packs = $v->offer->packs();
$selected = $form['pack'] ?: $packs[count($packs) - 1]['hours'];
$o = $v->offer;
$custom = $o->custom((int)$form['hours']) ?? $o->custom(20);
// Données pour le calcul en direct (assets/js/site.js) ; le serveur recalcule toujours le prix
$calc = ['hourly' => $o->hourly(), 'min' => $o->customMin(), 'max' => $o->customMax(), 'tiers' => $o->tiers(), 'lang' => $v->lang,
    'text' => ['rate' => strip_tags($v->t('packs.custom_rate')), 'saving' => strip_tags($v->t('packs.custom_saving')), 'nosaving' => strip_tags($v->t('packs.custom_nosaving'))]];
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-err" role="alert">' . $v->t('book.err.' . $errors[$k]) . '</span>' : '';
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('packs.title') ?></h1>
    <p class="lead"><?= $v->t('packs.lead') ?></p>
  </div>
</section>

<section class="book-page">
  <div class="wrap">
    <?php if ($errors): ?>
    <div class="result-box show error book-alert" role="alert">
      <?= $v->t('book.err.summary') ?>
      <?php if (isset($errors['form'])): ?><br><?= $v->t('book.err.' . $errors['form']) ?><?php endif; ?>
    </div>
    <?php elseif (!$cardEnabled): ?>
    <p class="result-box show info book-alert"><?= $v->t('book.err.payment_off') ?></p>
    <?php endif; ?>

    <form method="post" action="<?= $v->url('packs') ?>" class="book-grid" novalidate>
      <div class="book-steps">
        <fieldset class="panel step-panel">
          <legend class="step-head"><span class="step-num">1</span><span class="step-title"><?= $v->t('packs.choose') ?></span></legend>
          <div class="choices choices-2">
            <?php foreach ($packs as $p): ?>
            <label class="choice">
              <input type="radio" name="pack" value="<?= $p['hours'] ?>"<?= $selected === $p['hours'] ? ' checked' : '' ?>>
              <span class="choice-body">
                <span class="choice-title"><?= $v->t('packs.item', ['hours' => $p['hours']]) ?> — <?= $v->money($p['price']) ?></span>
                <span class="choice-desc"><?= $v->t('packs.per_hour', ['price' => $v->money($p['per_hour']), 'saving' => $v->money($p['saving'])]) ?></span>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
          <label class="choice choice-custom">
            <input type="radio" name="pack" value="custom"<?= $selected === 'custom' ? ' checked' : '' ?>>
            <span class="choice-body">
              <span class="choice-title"><?= $v->t('packs.custom_title') ?></span>
              <span class="choice-desc"><?= $v->t('packs.custom_desc', ['min' => (string)$o->customMin(), 'max' => (string)$o->customMax()]) ?></span>
            </span>
          </label>
          <div class="custom-hours" id="customHours">
            <div class="custom-row">
              <label for="cHours"><?= $v->t('packs.custom_hours') ?></label>
              <input class="input mono" id="cHours" name="hours" type="number" inputmode="numeric" min="<?= $o->customMin() ?>" max="<?= $o->customMax() ?>" value="<?= (int)$custom['hours'] ?>">
              <input id="cRange" type="range" min="<?= $o->customMin() ?>" max="<?= $o->customMax() ?>" value="<?= (int)$custom['hours'] ?>" aria-label="<?= $v->e(strip_tags($v->t('packs.custom_hours'))) ?>" hidden>
            </div>
            <p class="custom-total" aria-live="polite"><strong id="cTotal"><?= $v->money($custom['total']) ?></strong>
              <span id="cDetail"><?= $v->e(strip_tags($v->t('packs.custom_rate'))) ?> <?= $v->money($custom['rate']) ?><?= $custom['saving'] > 0 ? ', ' . $v->money($custom['saving']) . ' ' . $v->e(strip_tags($v->t('packs.custom_saving'))) : '' ?></span></p>
            <table class="tier-table">
              <caption class="sr-only"><?= $v->t('packs.custom_tiers') ?></caption>
              <tbody>
                <?php foreach ($o->tiers() as $t): ?>
                <tr data-from="<?= $t['from'] ?>" data-to="<?= $t['to'] ?>"<?= $custom['hours'] >= $t['from'] && $custom['hours'] <= $t['to'] ? ' class="on"' : '' ?>>
                  <th scope="row"><?= $t['from'] === $t['to'] ? $t['from'] . ' h' : $t['from'] . '–' . $t['to'] . ' h' ?></th>
                  <td><?= $v->money($t['rate']) ?> / h</td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <?= $err('pack') ?>
          </div>
          <script type="application/json" id="customData"><?= json_encode($calc, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
        </fieldset>

        <fieldset class="panel step-panel">
          <legend class="step-head"><span class="step-num">2</span><span class="step-title"><?= $v->t('packs.details') ?></span></legend>
          <?php if ($student === null): ?>
          <div class="signin-box">
            <p><?= $v->t('packs.account_needed') ?></p>
            <p class="field-note"><?= $v->t('book.account_keep') ?></p>
          </div>
          <?php else: ?>
          <p class="who-box"><?= $v->t('packs.buying_as', ['name' => $v->e($student['first'] . ' ' . $student['last']), 'email' => $v->e($student['email'])]) ?>
            <a href="<?= $v->url('account_profile') ?>"><?= $v->t('book.edit_details') ?></a></p>
          <?php if (!($verified ?? true)): ?><?= $v->render('partials/verify-box', ['student' => $student, 'studentCsrf' => $studentCsrf ?? '']) ?><?php endif; ?>
          <?php endif; ?>
          <div class="form-grid">
            <div class="hp" aria-hidden="true"><label for="pWebsite">Website</label><input id="pWebsite" name="website" tabindex="-1" autocomplete="off"></div>
          </div>
        </fieldset>
      </div>

      <aside class="panel summary">
        <h2 class="summary-title"><?= $v->t('packs.summary') ?></h2>
        <label class="check">
          <input type="checkbox" name="terms" value="1"<?= $form['terms'] ? ' checked' : '' ?><?= isset($errors['terms']) ? ' aria-invalid="true"' : '' ?>>
          <span><?= $v->t('book.terms', ['terms_url' => $v->url('terms')]) ?></span>
        </label>
        <?= $err('terms') ?>
        <button type="submit" class="btn btn-primary btn-lg btn-block"<?= $cardEnabled ? '' : ' disabled' ?>><?= $student === null ? $v->t('book.submit_signin') : $v->t('packs.submit') ?></button>
        <p class="summary-note"><?= $v->t('packs.note') ?></p>
      </aside>
    </form>
  </div>
</section>
