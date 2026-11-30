<?php /** Connexion admin en deux étapes. @var QNH\View $v @var string $step password|code @var ?string $error @var string $csrf */ ?>
<form method="post" action="<?= $v->url('admin') ?>" class="panel login-card">
  <p class="eyebrow">Administration</p>
  <h1><?= $step === 'code' ? 'Sign-in code' : 'Sign in' ?></h1>
  <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
  <?php if ($step === 'code'): ?>
  <p class="field-note">A 6-digit code was just sent to your address (valid for 15 minutes).</p>
  <input type="hidden" name="action" value="code">
  <div class="field">
    <label for="code">Code from the email</label>
    <input class="input code-input" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus>
  </div>
  <button type="submit" class="btn btn-primary btn-lg btn-block">Confirm</button>
  <?php else: ?>
  <input type="hidden" name="action" value="login">
  <p class="field-note">Your Firebase account, the same as for the site admin.</p>
  <div class="field">
    <label for="email">Email</label>
    <input class="input" type="email" id="email" name="email" autocomplete="username" maxlength="254" required autofocus>
  </div>
  <div class="field">
    <label for="password">Password</label>
    <input class="input" type="password" id="password" name="password" autocomplete="current-password" required>
  </div>
  <button type="submit" class="btn btn-primary btn-lg btn-block">Continue</button>
  <?php endif; ?>
  <p class="err" role="alert"><?= $v->e($error ?? '') ?></p>
</form>
