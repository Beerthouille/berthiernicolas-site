<?php
/**
 * Avis : tous les avis publiés, le formulaire (validation de Nicolas avant publication) et les conditions de publication.
 * @var QNH\View $v @var list<array> $reviews @var array $form @var array<string, string> $errors @var bool $sent
 */
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-err" role="alert">' . $v->t('reviews.err.' . $errors[$k]) . '</span>' : '';
$bad = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true"' : '';
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('reviews.page_title') ?></h1>
    <p class="lead"><?= $v->t('reviews.page_lead') ?></p>
    <?= $v->render('partials/reviews-summary', ['reviews' => $reviews]) ?>
  </div>
</section>

<section class="reviews-page">
  <div class="wrap">
    <?php if ($reviews): ?>
    <?= $v->render('partials/reviews', ['reviews' => $reviews]) ?>
    <?php else: ?>
    <p class="reviews-empty"><?= $v->t('reviews.empty') ?></p>
    <?php endif; ?>
  </div>
</section>

<section id="add" class="tinted">
  <div class="wrap review-form-wrap">
    <h2><?= $v->t('reviews.form_title') ?></h2>
    <?php if ($sent): ?>
    <p class="result-box show success" role="status"><?= $v->t('reviews.sent') ?></p>
    <?php else: ?>
    <?php if ($errors): ?>
    <div class="result-box show error" role="alert"><?= $v->t('reviews.err.summary') ?><?php if (isset($errors['form'])): ?><br><?= $v->t('reviews.err.' . $errors['form']) ?><?php endif; ?></div>
    <?php endif; ?>
    <form method="post" action="<?= $v->url('review') ?>#add" class="panel review-form" novalidate>
      <fieldset class="stars-field">
        <legend><?= $v->t('reviews.f_rating') ?></legend>
        <div class="stars-input">
          <?php for ($i = 5; $i >= 1; $i--): ?>
          <input type="radio" id="rating<?= $i ?>" name="rating" value="<?= $i ?>"<?= (int)$form['rating'] === $i ? ' checked' : '' ?> required>
          <label for="rating<?= $i ?>"><span aria-hidden="true">★</span><span class="sr-only"><?= $v->t('reviews.stars', ['n' => (string)$i]) ?></span></label>
          <?php endfor; ?>
        </div>
        <?= $err('rating') ?>
      </fieldset>
      <div class="form-grid">
        <div class="field">
          <label for="rFirst"><?= $v->t('reviews.f_first') ?></label>
          <input class="input" id="rFirst" name="first" maxlength="40" autocomplete="given-name" required value="<?= $v->e($form['first']) ?>"<?= $bad('first') ?>>
          <?= $err('first') ?>
        </div>
        <div class="field">
          <label for="rSchool"><?= $v->t('reviews.f_school') ?> <span class="opt"><?= $v->t('reviews.f_opt') ?></span></label>
          <input class="input" id="rSchool" name="school" maxlength="60" placeholder="<?= $v->e(strip_tags($v->t('reviews.f_school_ph'))) ?>" value="<?= $v->e($form['school']) ?>"<?= $bad('school') ?>>
          <?= $err('school') ?>
        </div>
        <div class="field full">
          <label for="rText"><?= $v->t('reviews.f_text') ?></label>
          <textarea class="input" id="rText" name="text" rows="5" minlength="<?= QNH\Reviews::TEXT_MIN ?>" maxlength="<?= QNH\Reviews::TEXT_MAX ?>" required placeholder="<?= $v->e(strip_tags($v->t('reviews.f_text_ph'))) ?>"<?= $bad('text') ?>><?= $v->e($form['text']) ?></textarea>
          <span class="field-note"><?= $v->t('reviews.f_text_note', ['min' => (string)QNH\Reviews::TEXT_MIN, 'max' => (string)QNH\Reviews::TEXT_MAX]) ?></span>
          <?= $err('text') ?>
        </div>
        <div class="field full">
          <label for="rEmail"><?= $v->t('reviews.f_email') ?></label>
          <input class="input" id="rEmail" type="email" name="email" maxlength="254" autocomplete="email" required value="<?= $v->e($form['email']) ?>"<?= $bad('email') ?>>
          <span class="field-note"><?= $v->t('reviews.f_email_note') ?></span>
          <?= $err('email') ?>
        </div>
      </div>
      <div class="hp" aria-hidden="true"><label for="rWebsite">Website</label><input id="rWebsite" name="website" tabindex="-1" autocomplete="off"></div>
      <label class="check">
        <input type="checkbox" name="conditions" value="1" required<?= $bad('conditions') ?>>
        <span><?= $v->t('reviews.f_conditions') ?></span>
      </label>
      <?= $err('conditions') ?>
      <button type="submit" class="btn btn-primary btn-lg"><?= $v->t('reviews.submit') ?></button>
    </form>
    <?php endif; ?>
  </div>
</section>

<section id="conditions">
  <div class="wrap legal-body">
    <h2><?= $v->t('reviews.cond_title') ?></h2>
    <?php foreach ($v->list('reviews.cond') as $p): ?><p><?= $p ?></p><?php endforeach; ?>
  </div>
</section>
