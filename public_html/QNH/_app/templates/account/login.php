<?php
/**
 * Espace élève : se connecter (e-mail + mot de passe), s'inscrire (e-mail + mot de passe, adresse vérifiée ensuite par lien),
 * ou mot de passe oublié (code par e-mail).
* @var QNH\View $v @var string $step password|signup|email|code @var string $done @var ?string $error @var string $email @var string $next
 */
$next ??= '';
$hiddenNext = $next !== '' ? '<input type="hidden" name="next" value="' . $v->e($next) . '">' : '';
$withNext = fn(array $q) => $v->url('account') . '?' . http_build_query($q + ($next !== '' ? ['next' => $next] : []));
$errKey = $step === 'password' && $error === 'wrong' ? 'password_wrong' : $error;
$reset ??= false;   // « mot de passe oublié » (code par e-mail)
$done ??= '';
$titles = ['password' => ['account.login_title', 'account.login_lead'], 'signup' => ['account.signup_title', 'account.signup_lead'],
    'email' => $reset ? ['account.reset_title', 'account.reset_lead'] : ['account.code_title_first', 'account.reset_lead'], 'code' => ['account.code_title', 'account.code_lead']];
$signinUrl = $next !== '' ? $withNext([]) : $v->url('account');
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
      <?php if ($step !== 'code'): // deux choix de même poids : se connecter, ou première fois ?>
      <nav class="auth-tabs" aria-label="<?= $v->e(strip_tags($v->t('account.tabs'))) ?>">
        <a class="auth-tab" href="<?= $v->e($signinUrl) ?>"<?= $step === 'password' ? ' aria-current="page"' : '' ?>><?= $v->t('account.tab_signin') ?></a>
        <a class="auth-tab" href="<?= $v->e($withNext(['signup' => '1'])) ?>"<?= $step === 'signup' ? ' aria-current="page"' : '' ?>><?= $v->t('account.tab_signup') ?></a>
      </nav>
      <?php endif; ?>
      <?php if (in_array($done, ['verified', 'verify_invalid'], true)): ?><p class="result-box show <?= $done === 'verified' ? 'success' : 'info' ?>" role="status"><?= $v->t('account.' . $done) ?></p><?php endif; ?>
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
          <p class="account-forgot"><a href="<?= $v->e($withNext(['code' => '1', 'reset' => '1'])) ?>"><?= $v->t('account.forgot') ?></a></p>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= $v->t('account.sign_in') ?></button>
      </form>
      <?php elseif ($step === 'signup'): ?>
      <form method="post" action="<?= $v->url('account') ?>">
        <input type="hidden" name="action" value="signup"><?= $hiddenNext ?>
        <div class="field">
          <label for="sEmail"><?= $v->t('account.email') ?></label>
          <input class="input" id="sEmail" name="email" type="email" maxlength="120" autocomplete="email" required autofocus value="<?= $v->e($email) ?>">
        </div>
        <div class="field">
          <label for="sPassword"><?= $v->t('account.password') ?></label>
          <input class="input" id="sPassword" name="password" type="password" minlength="10" maxlength="200" autocomplete="new-password" required aria-describedby="sPasswordHint">
          <p class="field-note" id="sPasswordHint"><?= $v->t('account.signup_password_hint') ?></p>
        </div>
        <?php // Case jamais cochée d'office (accord préalable) ; modifiable ensuite dans « Account details » ?>
        <div class="field">
          <label class="check"><input type="checkbox" name="news" value="1"<?= !empty($news) ? ' checked' : '' ?> aria-describedby="sNewsNote"> <span><?= $v->t('account.f.news') ?></span></label>
          <p class="field-note" id="sNewsNote"><?= $v->t('account.f.news_note') ?></p>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= $v->t('account.signup_submit') ?></button>
      </form>
      <?php elseif ($step === 'email'): ?>
      <form method="post" action="<?= $v->url('account') ?>">
        <input type="hidden" name="action" value="request"><?= $hiddenNext ?>
        <div class="field">
          <label for="aEmail"><?= $v->t('account.email') ?></label>
          <input class="input" id="aEmail" name="email" type="email" maxlength="120" autocomplete="email" required autofocus value="<?= $v->e($email) ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= $v->t('account.send_code') ?></button>
      </form>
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
