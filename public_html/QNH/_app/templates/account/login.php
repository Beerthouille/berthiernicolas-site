<?php
/**
 * Connexion à l'espace élève : e-mail + mot de passe ; ou code par e-mail (première fois, mot de passe oublié).
 * @var QNH\View $v @var string $step password|email|code @var ?string $error @var string $email @var string $next
 */
$next ??= '';
$hiddenNext = $next !== '' ? '<input type="hidden" name="next" value="' . $v->e($next) . '">' : '';
$withNext = fn(array $q) => $v->url('account') . '?' . http_build_query($q + ($next !== '' ? ['next' => $next] : []));
$errKey = $step === 'password' && $error === 'wrong' ? 'password_wrong' : $error;
$titles = ['password' => ['account.login_title', 'account.login_lead'], 'email' => ['account.code_request_title', 'account.code_request_lead'], 'code' => ['account.code_title', 'account.code_lead']];
?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t($titles[$step][0]) ?></h1>
    <p class="lead"><?= $v->t($titles[$step][1], ['email' => $v->e($email)]) ?></p>
    <?php if ($next !== ''): ?><p class="field-note"><?= $v->t('account.login_needed') ?></p><?php endif; ?>
  </div>
</section>
<section class="book-page">
  <div class="wrap">
    <div class="panel account-login">
      <?php if ($error !== null): ?><p class="result-box show error" role="alert"><?= $v->t('account.err.' . $errKey) ?></p><?php endif; ?>
      <?php if ($step === 'password'): ?>
      <form method="post" action="<?= $v->url('account') ?>">
        <input type="hidden" name="action" value="password"><?= $hiddenNext ?>
        <div class="field">
          <label for="aEmail"><?= $v->t('account.email') ?></label>
          <input class="input" id="aEmail" name="email" type="email" maxlength="120" autocomplete="username" required autofocus value="<?= $v->e($email) ?>">
        </div>
        <div class="field">
          <label for="aPassword"><?= $v->t('account.password') ?></label>
          <input class="input" id="aPassword" name="password" type="password" maxlength="200" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= $v->t('account.sign_in') ?></button>
      </form>
      <div class="account-alt">
        <p><?= $v->t('account.first_time') ?></p>
        <a class="btn btn-secondary btn-block" href="<?= $v->e($withNext(['code' => '1'])) ?>"><?= $v->t('account.get_code') ?></a>
      </div>
      <?php elseif ($step === 'email'): ?>
      <form method="post" action="<?= $v->url('account') ?>">
        <input type="hidden" name="action" value="request"><?= $hiddenNext ?>
        <div class="field">
          <label for="aEmail"><?= $v->t('account.email') ?></label>
          <input class="input" id="aEmail" name="email" type="email" maxlength="120" autocomplete="email" required autofocus value="<?= $v->e($email) ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= $v->t('account.send_code') ?></button>
      </form>
      <p class="account-switch"><a href="<?= $v->e($next !== '' ? $withNext([]) : $v->url('account')) ?>"><?= $v->t('account.have_password') ?></a></p>
      <?php else: ?>
      <form method="post" action="<?= $v->url('account') ?>">
        <input type="hidden" name="action" value="login"><?= $hiddenNext ?>
        <div class="field">
          <label for="aCode"><?= $v->t('account.code') ?></label>
          <input class="input code-input" id="aCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= $v->t('account.sign_in') ?></button>
      </form>
      <form method="post" action="<?= $v->url('account') ?>" class="account-restart">
        <input type="hidden" name="action" value="restart"><?= $hiddenNext ?>
        <button type="submit" class="link-button"><?= $v->t('account.other_email') ?></button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</section>
