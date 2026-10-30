<?php
// Page de connexion (une seule fois) et page des liens de chaque élève : ?t=<jeton>
declare(strict_types=1);

use Calsiepa\SiepaException;
use Calsiepa\SiepaRejected;

['config' => $config, 'accounts' => $accounts, 'sync' => $sync] = require __DIR__ . '/_app/bootstrap.php';

$h = static fn(?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$isToken = static fn(string $t): bool => preg_match('/^[a-f0-9]{64}$/', $t) === 1;
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$error = null;
$notice = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (($_POST['action'] ?? '') === 'disconnect') {
        $token = (string) ($_POST['t'] ?? '');
        if ($isToken($token)) {
            $accounts->delete($token);
        }
        $notice = 'Your SIEPA login and calendar data have been deleted from this server. You can remove the calendars from your app.';
    } elseif ($accounts->tooManyFailures($ip)) {
        http_response_code(429);
        $error = 'Too many failed attempts. Try again in 15 minutes.';
    } elseif (!hash_equals($config['inviteCode'], trim((string) ($_POST['invite'] ?? '')))) {
        $accounts->tooManyFailures($ip, true);
        $error = 'This invite code is not valid.';
    } else {
        $user = trim((string) ($_POST['user'] ?? ''));
        $pass = (string) ($_POST['pass'] ?? '');
        if ($user === '' || $pass === '') {
            $error = 'Fill in your username and password.';
        } else {
            try {
                set_time_limit(120);
                $token = $sync->connect($config['oaci'], $user, $pass);
                header('Location: ' . $config['baseUrl'] . '/?t=' . $token, true, 303);
                exit;
            } catch (SiepaRejected $e) {
                $accounts->tooManyFailures($ip, true);
                $error = $e->getMessage();
            } catch (SiepaException $e) {
                $error = 'Could not read your schedule: ' . $e->getMessage();
            } catch (\Throwable) {
                $error = 'Something went wrong on this server. Your password was not saved. Please try again later.';
            }
        }
    }
}

$token = (string) ($_GET['t'] ?? '');
$account = $notice === null && $isToken($token) ? $accounts->load($token) : null;
$feed = static fn(string $type): string => $config['baseUrl'] . '/feed.php?t=' . $token . '&type=' . $type;
$banner = <<<'HTML'
    <div class="xp-banner">
      <svg class="xp-flag" viewBox="0 0 40 33" aria-hidden="true">
        <path fill="#E8491D" d="M2 6C8 2 13 3 18 6L16 16C11 13 6 12 0 16Z"/>
        <path fill="#7CBB1E" d="M20 7C25 10 31 10 37 6L34 16C29 20 23 20 18 17Z"/>
        <path fill="#2F8DE4" d="M0 18C5 14 11 15 15.5 18L13 29C9 26 4 26 0 29Z"/>
        <path fill="#F9B81C" d="M18 19C23 22 29 22 34 18L31 29C26 32 21 32 16 29Z"/>
      </svg>
      <div>
        <p class="xp-word">SIEPA<sup>xp</sup></p>
        <p class="xp-by">by Nicolas · Student Pilot x64 Edition</p>
      </div>
      <p class="xp-legal"><span>Copyright © 2026 Nicolas Berthier</span> <b>FBY</b></p>
    </div>
HTML;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $account === null ? 'Log On to SIEPA' : 'SIEPA Calendars' ?></title>
<style>
  /* Fenêtres de Windows XP : couleurs fixes, clair ou sombre */
  * { box-sizing: border-box; }
  body { display: flex; flex-direction: column; gap: 20px; min-height: 100vh; min-height: 100dvh; margin: 0; padding: 24px 16px; background: #004E98; color-scheme: light; }
  main { display: grid; gap: 20px; width: 100%; max-width: 416px; margin: auto; }
  main.desk { max-width: 540px; }
  .xp { color: #000; background: #ECE9D8; border: 1px solid #0831D9; border-radius: 8px 8px 0 0; box-shadow: 2px 3px 10px rgba(0,0,0,.45); font: 12px/1.35 Tahoma, Verdana, "Segoe UI", sans-serif; overflow: hidden; }
  .xp p { margin: 0 0 8px; }
  .xp-title { display: flex; align-items: center; justify-content: space-between; margin: 0; padding: 5px 5px 5px 8px; color: #fff; background: linear-gradient(180deg, #0997FF 0%, #0053EE 12%, #0050EE 45%, #06F 85%, #0048D8 100%); font: 700 13px/1.3 "Trebuchet MS", Tahoma, sans-serif; text-shadow: 1px 1px 1px #0F1089; }
  .xp-close { display: grid; place-items: center; width: 21px; height: 21px; color: #fff; background: linear-gradient(135deg, #F2A08C, #D8451F 45%, #B9300F); border: 1px solid #fff; border-radius: 3px; font: 700 12px/1 Tahoma, sans-serif; text-shadow: none; }
  .xp-banner { display: grid; grid-template-columns: auto 1fr; align-items: center; column-gap: 10px; padding: 14px 16px 8px; color: #fff; background: linear-gradient(90deg, #1941A5 0%, #3F73D8 55%, #7BA2E7 100%); border-bottom: 4px solid #E8862E; }
  .xp-flag { width: 62px; height: 52px; }
  .xp .xp-word { margin: 0; font: italic 700 34px/1 "Franklin Gothic Medium", "Trebuchet MS", Arial, sans-serif; letter-spacing: -.5px; }
  .xp-word sup { margin-left: 3px; color: #F48B1F; font-size: 21px; font-style: italic; line-height: 0; vertical-align: 11px; }
  .xp .xp-by { margin: 2px 0 0; font: 700 12px/1.2 "Trebuchet MS", Tahoma, sans-serif; }
  .xp .xp-legal { display: flex; grid-column: 1 / -1; justify-content: space-between; align-items: baseline; margin: 8px 0 0; font-size: 10px; }
  .xp-legal b { font: italic 700 13px "Trebuchet MS", Tahoma, sans-serif; }
  .xp-body { padding: 14px 12px 12px; }
  .xp-row { display: grid; grid-template-columns: 76px 1fr; align-items: center; column-gap: 6px; margin: 0 0 8px; font: inherit; }
  .xp input, .xp select { width: 100%; height: 22px; margin: 0; padding: 2px 4px; color: #000; background: #fff; border: 1px solid #7F9DB9; border-radius: 0; font: inherit; }
  .xp input:focus, .xp select:focus { outline: 1px solid #E8862E; outline-offset: 0; }
  .xp .xp-message { margin: 0 0 10px; padding: 5px 7px; background: #FFFFE1; border: 1px solid #000; }
  .xp-message.bad { color: #A00000; }
  .xp-message.good { color: #006400; }
  .xp-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 6px; margin-top: 12px; }
  .xp-actions.left { justify-content: flex-start; margin: 0 0 10px; }
  .xp-lang { margin-right: auto; padding: 1px 3px; color: #fff; background: #1D5FD4; font-size: 11px; }
  .xp button, .xp summary, .xp-button { display: inline-block; min-width: 75px; padding: 3px 8px; color: #000; background: linear-gradient(180deg, #FFF 0%, #F5F4EE 85%, #DCD8CA 100%); border: 1px solid #003C74; border-radius: 3px; font: inherit; font-weight: 400; text-align: center; text-decoration: none; cursor: pointer; }
  .xp button:hover:not(:disabled), .xp summary:hover, .xp-button:hover { box-shadow: inset 0 0 0 2px #F5C36A; }
  .xp button:focus-visible, .xp summary:focus-visible, .xp-button:focus-visible { outline: 1px dotted #000; outline-offset: -4px; }
  .xp button:disabled { color: #A19D8E; border-color: #B8B4A4; cursor: default; }
  .xp .xp-default { box-shadow: inset 0 0 0 2px #A7C4EF; }
  .xp details { display: flex; flex-direction: column; align-items: flex-end; }
  .xp details[open] { flex-basis: 100%; }
  .xp summary { list-style: none; }
  .xp summary::-webkit-details-marker { display: none; }
  .xp summary::after { content: " >>"; }
  .xp details[open] summary::after { content: " <<"; }
  .xp-options { align-self: stretch; margin: 10px 0 0; padding: 8px 10px 8px 24px; background: #fff; border: 1px solid #7F9DB9; }
  .xp-options li { margin-bottom: 4px; }
  .xp fieldset { margin: 12px 0 0; padding: 8px 10px 10px; border: 1px solid #D0D0BF; border-radius: 4px; }
  .xp legend { padding: 0 4px; color: #0046D5; font: 700 15px/1.3 "Trebuchet MS", Tahoma, sans-serif; }
  .xp-link { display: block; margin: 0 0 8px; font: inherit; }
  .xp-link input { margin-top: 3px; font-size: 11px; }
  .xp .xp-hint { margin: 0; color: #55524A; }
  .xp-status { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 12px; padding: 3px 8px; background: #ECE9D8; border-top: 1px solid #ACA899; font-size: 11px; }
  @media (max-width: 480px) {
    .xp { font-size: 14px; }
    .xp input, .xp select { height: 32px; font-size: 16px; } /* iPhone : pas de zoom automatique sous 16 px */
    .xp-row { grid-template-columns: 84px 1fr; }
    .xp .xp-word { font-size: 30px; }
    .xp-flag { width: 52px; height: 44px; }
    .xp button, .xp summary, .xp-button { padding: 7px 8px; }
    .xp-actions.left .xp-button { flex: 1 1 100%; }
  }
</style>
</head>
<body>
<main<?= $account !== null ? ' class="desk"' : '' ?>>
<?php if ($account !== null): ?>
  <section class="xp" aria-labelledby="xp-calendars">
    <h1 class="xp-title" id="xp-calendars">SIEPA Calendars <span class="xp-close" aria-hidden="true">✕</span></h1>
    <?= $banner ?>
    <div class="xp-body">
      <?php if (($account['status'] ?? '') === 'rejected'): ?>
        <p class="xp-message bad" role="alert">SIEPA refused your saved login, so updates have paused. Connect again below; your links stay the same.</p>
      <?php elseif (!empty($account['error'])): ?>
        <p class="xp-message bad" role="alert">Last update failed: <?= $h($account['error']) ?> It will try again the next time your calendar app checks.</p>
      <?php else: ?>
        <p class="xp-message good" role="status">Connected.</p>
      <?php endif; ?>
      <?php if (empty($account['courses'])): ?>
        <p class="xp-message bad">No course found for your account, so the classes calendar will stay empty.</p>
      <?php endif; ?>
      <p>When your calendar app checks, flights are re-read if over 20 minutes old and classes if over 2 hours old, except overnight (23:00 to 06:00 Spanish time). Your app decides how often it checks: Google Calendar can lag by up to a day, so always check SIEPA before leaving for a flight.</p>

      <?php foreach (['flights' => 'Flights and simulators', 'classes' => 'Classes'] as $type => $label): $url = $feed($type); $webcal = 'webcal://' . preg_replace('#^https?://#', '', $url); ?>
      <fieldset>
        <legend><?= $h($label) ?></legend>
        <div class="xp-actions left">
          <a class="xp-button" href="<?= $h('https://calendar.google.com/calendar/render?cid=' . rawurlencode($webcal)) ?>" target="_blank" rel="noreferrer">Add to Google Calendar</a>
          <a class="xp-button" href="<?= $h($webcal) ?>">Add to Apple / other app</a>
        </div>
        <label class="xp-link">Or copy this link (Outlook: add calendar from internet):
          <input type="text" readonly value="<?= $h($url) ?>">
        </label>
        <p class="xp-hint">Keep this link private: anyone who has it can see this calendar.</p>
      </fieldset>
      <?php endforeach; ?>

      <fieldset>
        <legend>Log Off</legend>
        <p>Deletes your saved login and calendar data from this server. Your calendars stop updating; remove them from your app too.</p>
        <form method="post" action="./">
          <input type="hidden" name="action" value="disconnect">
          <input type="hidden" name="t" value="<?= $h($token) ?>">
          <button type="submit">Disconnect and delete my data</button>
        </form>
      </fieldset>
    </div>
    <?php if (!empty($account['lastSuccess'])): ?>
      <div class="xp-status">
        <span>Last read from SIEPA: <?= $h(date('d/m/Y H:i', (int) $account['lastSuccess'])) ?> (Spain)</span>
        <span><?= count($account['events']['flights'] ?? []) ?> flights, <?= count($account['events']['classes'] ?? []) ?> classes</span>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($account === null || ($account['status'] ?? '') === 'rejected'): ?>
  <section class="xp" aria-labelledby="xp-title">
    <h2 class="xp-title" id="xp-title">Log On to SIEPA <span class="xp-close" aria-hidden="true">✕</span></h2>
    <?= $banner ?>
    <div class="xp-body">
      <?php if ($error !== null): ?><p class="xp-message bad" role="alert"><?= $h($error) ?></p><?php endif; ?>
      <?php if ($notice !== null): ?><p class="xp-message good" role="status"><?= $h($notice) ?></p><?php endif; ?>
      <form method="post" action="./">
        <input type="hidden" name="action" value="connect">
        <label class="xp-row"><span>User name:</span> <input type="text" name="user" required<?= $account === null ? ' autofocus' : '' ?> autocapitalize="none" autocomplete="username"></label>
        <label class="xp-row"><span>Password:</span> <input type="password" name="pass" required autocomplete="current-password"></label>
        <label class="xp-row"><span>Invite code:</span> <input type="text" name="invite" required autocapitalize="characters" autocomplete="off"></label>
        <label class="xp-row"><span>Log on to:</span> <select><option><?= $h($config['oaci']) ?> (this school)</option></select></label>
        <div class="xp-actions">
          <span class="xp-lang" aria-hidden="true">EN</span>
          <button class="xp-default" type="submit">OK</button>
          <button type="reset">Cancel</button>
          <button type="button" disabled>Shut Down...</button>
          <details>
            <summary>Options</summary>
            <ul class="xp-options">
              <li>Unofficial: not made or supported by EdasNet or by the school. Use your own account only.</li>
              <li>By pressing OK, your SIEPA password is stored encrypted on berthiernicolas.fr, because the server has to log in for you to read your schedule. It has to be decryptable, so whoever runs the server could technically access it.</li>
              <li>It is only used to read your own flights and classes, at most every 20 minutes, and not overnight.</li>
              <li>Use a password you don't use anywhere else.</li>
              <li>You can disconnect at any time, which deletes everything.</li>
            </ul>
          </details>
        </div>
      </form>
    </div>
  </section>
<?php endif; ?>
</main>
</body>
</html>
