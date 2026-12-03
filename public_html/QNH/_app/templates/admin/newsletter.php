<?php
/**
 * Newsletter : écrire, s'envoyer un essai, envoyer aux abonnés ; les abonnés (avec la date de leur accord) ; les envois passés.
 * @var QNH\View $v @var array $subscribers adresse => compte @var array $sent envois @var array $form @var ?array $note [type, texte]
 * @var ?string $done @var int $n @var string $csrf
 */
use QNH\Newsletters;

$count = count($subscribers);
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Newsletter</h1>
    <p class="field-note">Sent only to students who ticked “Send me news and offers” (at sign-up or in their account details) and confirmed their email address (<?= $count ?> today). Each email ends with a one-click unsubscribe link.</p>
  </div>
</div>

<?php if ($done === 'sent'): ?><p class="result-box show success" role="status">Newsletter sent to <?= $n ?> subscriber<?= $n === 1 ? '' : 's' ?>.</p><?php endif; ?>
<?php if ($note): ?><p class="result-box show <?= $note[0] ?>" role="<?= $note[0] === 'error' ? 'alert' : 'status' ?>"><?= $v->e($note[1]) ?></p><?php endif; ?>

<div class="avail-layout">
  <section class="panel" aria-labelledby="nlWrite">
    <h2 id="nlWrite">Write</h2>
    <form method="post" action="<?= $v->url('admin_newsletter') ?>" class="nl-form">
      <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
      <div class="field">
        <label for="nlSubject">Subject</label>
        <input class="input" id="nlSubject" name="subject" maxlength="<?= Newsletters::SUBJECT_MAX ?>" required value="<?= $v->e($form['subject']) ?>" placeholder="E.g. New: weekend sessions for the March exams">
      </div>
      <div class="field">
        <label for="nlBody">Message</label>
        <textarea class="input" id="nlBody" name="body" rows="14" maxlength="<?= Newsletters::BODY_MAX ?>" required placeholder="# A short title&#10;&#10;Hello,&#10;&#10;Your text…&#10;&#10;-> Book a session: https://berthiernicolas.fr/book&#10;&#10;Nicolas"><?= $v->e($form['body']) ?></textarea>
        <p class="field-note">Layout, as in your other emails: a line starting with “# ” is the big title, “## ” a small green heading, “> Label: text” a highlighted box, “-> Label: https://…” a button. Leave an empty line between paragraphs.</p>
      </div>
      <div class="avail-actions">
        <button type="submit" name="action" value="test" class="btn btn-secondary">Send a test to me</button>
        <button type="submit" name="action" value="send" class="btn btn-primary" data-confirm="Send this newsletter to <?= $count ?> subscriber<?= $count === 1 ? '' : 's' ?> now? It cannot be taken back."<?= $count ? '' : ' disabled' ?>>Send to <?= $count ?> subscriber<?= $count === 1 ? '' : 's' ?></button>
      </div>
    </form>
  </section>

  <div class="avail-side">
    <section class="panel" aria-labelledby="nlSubs">
      <h2 id="nlSubs">Subscribers</h2>
      <?php if (!$subscribers): ?><p class="field-note">Nobody yet. Students subscribe by ticking the box when they sign up or in their account details.</p><?php else: ?>
      <ul class="avail-bookings">
        <?php foreach ($subscribers as $email => $a): ?>
        <li><a href="<?= $v->url('admin_students') ?>?email=<?= rawurlencode((string)$email) ?>"><?= $v->e(trim(($a['first'] ?? '') . ' ' . ($a['last'] ?? '')) ?: (string)$email) ?></a> <span class="hint">since <?= $v->e(substr($a['news']['at'], 0, 10)) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <section class="panel" aria-labelledby="nlSent">
      <h2 id="nlSent">Sent</h2>
      <?php if (!$sent): ?><p class="field-note">No newsletter sent yet.</p><?php else: ?>
      <ul class="avail-bookings">
        <?php foreach ($sent as $id => $s): ?>
        <li>
          <strong><?= $v->e($s['subject']) ?></strong><br>
          <span class="hint"><?= $v->e(substr($s['created'], 0, 10)) ?> · <?= count($s['sent']) ?> recipient<?= count($s['sent']) === 1 ? '' : 's' ?></span>
          <?php if ($s['done'] === null): ?>
          <form method="post" action="<?= $v->url('admin_newsletter') ?>">
            <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="action" value="resume"><input type="hidden" name="id" value="<?= $v->e((string)$id) ?>">
            <button type="submit" class="btn btn-ghost btn-sm">Interrupted: send to the rest</button>
          </form>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>
</div>
