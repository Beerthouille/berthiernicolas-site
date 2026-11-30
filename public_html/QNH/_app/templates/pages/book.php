<?php
/**
 * Réservation : formule, matière, créneau, coordonnées. Le calendrier est rempli par assets/js/book.js
 * depuis api/creneaux ; le serveur revérifie tout à l'envoi.
 * @var QNH\View $v @var array $form @var array $errors @var ?array $student compte de l'élève connecté (null : il doit se connecter)
 */
$o = $v->offer;
$student ??= null;
$introUsed ??= false;   // appel découverte déjà pris : plus proposé
$balance ??= 0;         // heures de pack disponibles (élève connecté)
if ($introUsed && $form['type'] === 'intro') $form['type'] = '';
$subjects = $v->subjects();
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-err" role="alert">' . $v->t('book.err.' . $errors[$k]) . '</span>' : '';
$choice = $form['type'] === 'intro' ? 'intro' : ($form['type'] === 'lesson' ? 'lesson-' . $form['hours'] : '');
$choices = $introUsed ? [] : [
    'intro' => [$v->t('book.type_intro'), $v->t('book.type_intro_d'), 'intro', 0],
];
foreach ($o->durations() as $h) {
    $choices["lesson-$h"] = [$v->t('book.type_lesson' . $h), $v->money($o->hourly() * $h), 'lesson', $h];
}
$data = [
    'api' => $v->url('slots'),
    'months' => $v->list('cal.months'),
    'days' => $v->list('cal.days'),
    'dows' => $v->list('cal.dows'),
    'when' => $v->t('cal.when'),
    'tz' => $v->config['timezone'],
    'old' => ['choice' => $choice, 'date' => $form['date'], 'time' => $form['time']],
    'text' => [
        'loading' => $v->t('book.cal_loading'), 'error' => $v->t('book.cal_error'), 'noneMonth' => $v->t('book.cal_none_month'),
        'jump' => $v->t('book.cal_jump'), 'noneAll' => $v->t('book.cal_none_all'), 'pickType' => $v->t('book.cal_pick_type'),
        'timesPick' => $v->t('book.times_pick'), 'free' => $v->t('book.price_free'),
        'submitIntro' => $v->t('book.submit_intro'), 'submitLesson' => $v->t('book.submit_lesson'), 'submitSignin' => $v->t('book.submit_signin'),
        'noteIntro' => $v->t('book.note_intro'), 'noteLesson' => $v->t('book.note_lesson'), 'noteCredits' => $v->t('book.note_credits'),
        'missing' => $v->t('book.err.slot_required'), 'missingType' => $v->t('book.err.type'), 'missingSubject' => $v->t('book.err.subject_required'),
        'submitCredits' => $v->t('book.submit_credits'), 'missingTerms' => $v->t('book.err.terms'), 'priceCredits' => $v->t('book.price_credits'),
        'needType' => $v->t('book.need_type'), 'needSubject' => $v->t('book.need_subject'), 'needSlot' => $v->t('book.need_slot'), 'needTerms' => $v->t('book.need_terms'),
        'hour' => $v->t('book.wheel_hour'), 'minute' => $v->t('book.wheel_minute'),
        'tzLocal' => $v->t('book.tz_local'), 'full' => $v->t('book.day_full'), 'nextTitle' => $v->t('book.next_title'), 'taken' => $v->t('book.err.taken'),
    ],
];
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t($introUsed ? 'book.title_lesson' : 'book.title') ?></h1>
    <p class="lead"><?= $v->t('book.lead') ?></p>
  </div>
</section>

<section class="book-page">
  <div class="wrap">
    <?php if ($errors): ?>
    <div class="result-box show error book-alert" role="alert">
      <?= $v->t('book.err.summary') ?>
      <?php if (isset($errors['form'])): ?><br><?= $v->t('book.err.' . $errors['form']) ?><?php endif; ?>
      <?php if (isset($errors['terms'])): ?><br><?= $v->t('book.err.terms') ?><?php endif; ?>
    </div>
    <?php endif; ?>

    <form method="post" action="<?= $v->url('book') ?>" class="book-grid" id="bookForm" novalidate<?= $student === null ? ' data-signin="1"' : '' ?>>
      <input type="hidden" name="type" id="fType" value="<?= $v->e($form['type']) ?>">
      <input type="hidden" name="hours" id="fHours" value="<?= $v->e((string)$form['hours']) ?>">
      <input type="hidden" name="date" id="fDate" value="<?= $v->e($form['date']) ?>">
      <input type="hidden" name="time" id="fTime" value="<?= $v->e($form['time']) ?>">

      <div class="book-steps">
        <fieldset class="panel step-panel" id="step1">
          <legend class="step-head"><span class="step-num">1</span><span class="step-title"><?= $v->t('book.s1') ?></span></legend>
          <div class="step-body">
          <div class="choices">
            <?php foreach ($choices as $value => [$title, $desc, $type, $hours]): ?>
            <label class="choice">
              <input type="radio" name="choice" value="<?= $value ?>" data-type="<?= $type ?>" data-hours="<?= $hours ?>" data-price="<?= $v->e($type === 'intro' ? $v->t('book.price_free') : $desc) ?>"<?= $choice === $value ? ' checked' : '' ?>>
              <span class="choice-body"><span class="choice-title"><?= $title ?></span><span class="choice-desc"><?= $desc ?></span></span>
            </label>
            <?php endforeach; ?>
          </div>
          <?php if ($start = $v->lessonsStart()): ?><p class="opening-note"><?= $v->t('book.lessons_from', ['date' => $start]) ?></p><?php endif; ?>
          <div class="next-slots" id="nextSlots" hidden></div>
          <?= $err('type') ?>
          </div>
        </fieldset>

        <fieldset class="panel step-panel" id="step2">
          <legend class="step-head"><span class="step-num">2</span><span class="step-title" id="step2Title"><?= $v->t('book.s2') ?></span></legend>
          <div class="step-body">
          <div class="select-wrap">
            <select id="fSubject" name="subject" aria-labelledby="step2Title">
              <option value=""><?= $v->t('book.subject_ph') ?></option>
              <?php foreach (['atpl' => 'ATPL', 'ppl' => 'PPL'] as $track => $label): ?>
              <optgroup label="<?= $label ?>">
                <?php foreach ($subjects[$track] as $s): $key = "$track-{$s['code']}"; ?>
                <option value="<?= $key ?>"<?= $form['subject'] === $key ? ' selected' : '' ?>><?= $v->e($s['code'] . ' — ' . $s['title']) ?></option>
                <?php endforeach; ?>
              </optgroup>
              <?php endforeach; ?>
            </select>
          </div>
          <?= $err('subject') ?>
          </div>
        </fieldset>

        <fieldset class="panel step-panel" id="step3">
          <legend class="step-head"><span class="step-num">3</span><span class="step-title"><?= $v->t('book.s3') ?></span><span class="hint"><?= $v->t('book.tz_note') ?></span></legend>
          <div class="step-body">
          <noscript><p class="field-note"><?= $v->t('book.noscript') ?></p></noscript>
          <div class="slot-picker" id="picker" hidden>
            <div>
              <div class="cal-head">
                <div class="m" id="calMonth" aria-live="polite"></div>
                <div class="cal-nav">
                  <button type="button" class="icon-btn" id="calPrev" aria-label="<?= $v->t('book.cal_prev') ?>">‹</button>
                  <button type="button" class="icon-btn" id="calNext" aria-label="<?= $v->t('book.cal_next') ?>">›</button>
                </div>
              </div>
              <div class="cal-grid" id="calGrid"></div>
              <div class="cal-empty" id="calMsg" aria-live="polite"></div>
            </div>
            <div class="slots-col">
              <span class="field-label"><?= $v->t('book.times_title') ?></span>
              <div class="time-wheel" id="slotGrid"></div>
            </div>
          </div>
          <?= $err('slot') ?>
          </div>
        </fieldset>

        <fieldset class="panel step-panel" id="step4">
          <legend class="step-head"><span class="step-num">4</span><span class="step-title"><?= $v->t('book.s4') ?></span></legend>
          <div class="step-body">
          <?php if ($student === null): ?>
          <div class="signin-box">
            <p><?= $v->t('book.account_needed') ?></p>
            <p class="field-note"><?= $v->t('book.account_keep') ?></p>
          </div>
          <?php else: ?>
          <p class="who-box"><?= $v->t('book.booking_as', ['name' => $v->e($student['first'] . ' ' . $student['last']), 'email' => $v->e($student['email'])]) ?>
            <a href="<?= $v->url('account_profile') ?>"><?= $v->t('book.edit_details') ?></a></p>
          <?php if (!($verified ?? true)): ?><?= $v->render('partials/verify-box', ['student' => $student, 'studentCsrf' => $studentCsrf ?? '']) ?><?php endif; ?>
          <?php endif; ?>
          <div class="form-grid">
            <div class="field full">
              <label for="fGoal"><?= $v->t('book.goal') ?> <span class="opt"><?= $v->t('book.goal_opt') ?></span></label>
              <textarea class="input" id="fGoal" name="goal" maxlength="1000" rows="3" placeholder="<?= $v->e(strip_tags($v->t('book.goal_ph'))) ?>"><?= $v->e($form['goal']) ?></textarea>
              <?= $err('goal') ?>
            </div>
            <div class="hp" aria-hidden="true"><label for="fWebsite">Website</label><input id="fWebsite" name="website" tabindex="-1" autocomplete="off"></div>
          </div>
          <fieldset class="pay-box" id="payBox"<?= $form['type'] === 'lesson' ? '' : ' hidden' ?>>
          <legend class="field-label"><?= $v->t('book.pay_title') ?></legend>
          <?php $pay = $cardEnabled ? $form['pay'] : 'credits'; ?>
          <?php ob_start(); ?>
          <label class="choice compact">
            <input type="radio" name="pay" value="card"<?= $pay === 'card' ? ' checked' : '' ?><?= $cardEnabled ? '' : ' disabled' ?>>
            <span class="choice-body"><span class="choice-title"><?= $v->t('book.pay_card') ?></span><span class="choice-desc"><?= $cardEnabled ? $v->t('book.pay_card_d') : $v->t('book.pay_card_off') ?></span></span>
          </label>
          <?php $cardChoice = ob_get_clean(); ob_start(); ?>
          <label class="choice compact">
            <input type="radio" name="pay" value="credits"<?= $pay === 'credits' ? ' checked' : '' ?>>
            <span class="choice-body"><span class="choice-title"><?= $v->t('book.pay_credits') ?></span><span class="choice-desc"><?= $balance > 0 ? $v->t('book.pay_credits_left', ['n' => (string)$balance]) : $v->t('book.pay_credits_d') ?></span></span>
          </label>
          <?php $creditsChoice = ob_get_clean(); ?>
          <?= $balance > 0 ? $creditsChoice . $cardChoice : $cardChoice . $creditsChoice   // hours already paid for come first ?>
          <label class="check">
            <input type="checkbox" name="terms" value="1"<?= $form['terms'] ? ' checked' : '' ?><?= isset($errors['terms']) ? ' aria-invalid="true"' : '' ?>>
            <span><?= $v->t('book.terms_session', ['terms_url' => $v->url('terms')]) ?></span>
          </label>
          <?= $err('terms') ?>
        </fieldset>
          </div>
        </fieldset>
      </div>

      <aside class="panel summary" aria-labelledby="sumTitle">
        <details class="summary-details" id="sumDetails" open>
        <summary class="summary-title" id="sumTitle"><span><?= $v->t('book.summary') ?></span><span class="summary-total" id="sumTotal" aria-hidden="true"></span></summary>
        <div class="confirm-summary">
          <div class="confirm-row"><span class="k"><?= $v->t('book.sum_type') ?></span><span class="v empty" id="sumType">—</span></div>
          <div class="confirm-row"><span class="k"><?= $v->t('book.sum_subject') ?></span><span class="v empty" id="sumSubject">—</span></div>
          <div class="confirm-row"><span class="k"><?= $v->t('book.sum_when') ?></span><span class="v empty" id="sumWhen">—</span></div>
          <div class="confirm-row total"><span class="k"><?= $v->t('book.sum_price') ?></span><span class="v" id="sumPrice">—</span></div>
        </div>
        </details>
        <p class="form-msg" id="formMsg" role="alert" hidden></p>
        <button type="submit" class="btn btn-primary btn-lg btn-block" id="submitBtn"><?= $v->t('book.submit_intro') ?></button>
        <p class="summary-note" id="sumNote"><?= $v->t('book.note_intro') ?></p>
      </aside>
    </form>
  </div>
</section>
<script type="application/json" id="bookData"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= $v->asset('js/wheel.js') ?>" defer></script>
<script src="<?= $v->asset('js/book.js') ?>" defer></script>
