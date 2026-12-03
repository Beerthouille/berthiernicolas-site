<?php
/**
 * « Mon compte » : obligatoire la première fois (avant de réserver), puis modifiable.
 * @var QNH\View $v @var string $email @var bool $first compte à créer @var array $form @var array $errors @var string $next
 * @var bool $needCurrent l'ancien mot de passe est demandé pour en choisir un nouveau @var string $done @var string $csrf
 */
$err = fn(string $k) => isset($errors[$k]) ? '<p class="field-err">' . $v->t('account.perr.' . $errors[$k]) . '</p>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true"' : '';
$field = function (string $k, string $auto, int $max, bool $required = true, string $type = 'text') use ($v, $form, $err, $inv) {
    return '<div class="field"><label for="p_' . $k . '">' . $v->t('account.f.' . $k) . ($required ? '' : ' <span class="opt">' . $v->t('book.goal_opt') . '</span>') . '</label>'
        . '<input class="input" id="p_' . $k . '" name="' . $k . '" type="' . $type . '" maxlength="' . $max . '" autocomplete="' . $auto . '"' . ($required ? ' required' : '')
        . ' value="' . $v->e((string)($form[$k] ?? '')) . '"' . $inv($k) . '>' . $err($k) . '</div>';
};
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t($first ? 'account.create_title' : 'account.profile_title') ?></h1>
    <p class="lead"><?= $v->t($first ? 'account.create_lead' : 'account.profile_lead', ['email' => $v->e($email)]) ?></p>
  </div>
</section>
<section class="book-page">
  <div class="wrap">
    <?php if ($done === 'profile'): ?><p class="result-box show success account-alert" role="status"><?= $v->t('account.profile_saved') ?></p><?php endif; ?>
    <?php if ($errors): ?><p class="result-box show error account-alert" role="alert"><?= $v->t('account.perr.summary') ?></p><?php endif; ?>
    <form method="post" action="<?= $v->url('account_profile') ?>" class="panel profile-form">
      <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
      <input type="hidden" name="action" value="profile">
      <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= $v->e($next) ?>"><?php endif; ?>
      <fieldset>
        <legend><?= $v->t('account.f.who') ?></legend>
        <div class="form-grid">
          <?= $field('first', 'given-name', 60) ?>
          <?= $field('last', 'family-name', 60) ?>
        </div>
        <p class="field-note"><?= $v->t('account.f.email_note', ['email' => $v->e($email)]) ?></p>
      </fieldset>
      <fieldset>
        <legend><?= $v->t('account.f.address') ?></legend>
        <p class="field-note"><?= $v->t('account.f.address_note') ?></p>
        <div class="form-grid">
          <div class="full"><?= $field('line1', 'address-line1', 120) ?></div>
          <div class="full"><?= $field('line2', 'address-line2', 120, false) ?></div>
          <?= $field('postcode', 'postal-code', 12) ?>
          <?= $field('city', 'address-level2', 80) ?>
          <div class="full"><?= $field('country', 'country-name', 60) ?></div>
        </div>
      </fieldset>
      <fieldset>
        <legend><?= $v->t($first ? 'account.f.password_choose' : 'account.f.password_change') ?></legend>
        <?php if ($needCurrent): ?>
        <div class="field">
          <label for="p_current"><?= $v->t('account.f.current') ?></label>
          <input class="input" id="p_current" name="current" type="password" maxlength="200" autocomplete="current-password"<?= $inv('current') ?>>
          <?= $err('current') ?>
        </div>
        <?php endif; ?>
        <div class="field">
          <label for="p_password"><?= $v->t('account.f.password') ?><?= $first ? '' : ' <span class="opt">' . $v->t('account.f.password_keep') . '</span>' ?></label>
          <input class="input" id="p_password" name="password" type="password" minlength="<?= QNH\Accounts::PASSWORD_MIN ?>" maxlength="200" autocomplete="new-password"<?= $first ? ' required' : '' ?><?= $inv('password') ?>>
          <p class="field-note"><?= $v->t('account.f.password_note', ['min' => (string)QNH\Accounts::PASSWORD_MIN]) ?></p>
          <?= $err('password') ?>
        </div>
      </fieldset>
      <fieldset>
        <legend><?= $v->t('account.f.news_legend') ?></legend>
        <?php // Case jamais cochée d'office (accord préalable, CNIL) : seulement si l'élève l'a cochée lui-même ?>
        <label class="check"><input type="checkbox" name="news" value="1"<?= !empty($form['news_on']) ? ' checked' : '' ?>> <span><?= $v->t('account.f.news') ?></span></label>
        <p class="field-note"><?= $v->t('account.f.news_note') ?></p>
      </fieldset>
      <div class="move-actions">
        <button type="submit" class="btn btn-primary btn-lg"><?= $v->t($first ? 'account.create_submit' : 'account.profile_submit') ?></button>
        <?php if (!$first): ?><a class="link-arrow" href="<?= $v->url('account') ?>"><?= $v->t('account.back') ?></a><?php endif; ?>
      </div>
    </form>
  </div>
</section>
