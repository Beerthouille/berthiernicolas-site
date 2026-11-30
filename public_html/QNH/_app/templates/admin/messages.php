<?php
/** Messages des élèves. @var QNH\View $v @var array $threads @var array $names @var string $email @var array $thread @var ?string $done @var string $csrf */
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Messages</h1>
  </div>
</div>
<?php if ($done === 'sent'): ?><p class="result-box show success">Reply sent: the student sees it in their area and gets it by email.</p><?php endif; ?>
<?php if ($done === 'invalid'): ?><p class="result-box show error">Empty or too long message (2000 characters).</p><?php endif; ?>

<div class="messages-grid">
  <nav class="panel thread-list" aria-label="Conversations">
    <?php if ($threads === []): ?><p class="lesson-empty">No messages yet.</p><?php endif; ?>
    <?php foreach ($threads as $t): ?>
    <a class="thread-link<?= $t['email'] === $email ? ' active' : '' ?>" href="<?= $v->url('admin_messages') ?>?email=<?= rawurlencode($t['email']) ?>">
      <strong><?= $v->e($names[$t['email']]) ?></strong>
      <span><?= $v->e(mb_strimwidth($t['last']['text'], 0, 60, '…')) ?></span>
      <?php if ($t['unread']): ?><span class="badge"><?= $t['unread'] ?> new</span><?php endif; ?>
    </a>
    <?php endforeach; ?>
  </nav>

  <section class="panel">
    <?php if ($email === ''): ?>
    <p class="lesson-empty">Pick a conversation.</p>
    <?php else: ?>
    <h2 class="account-h"><?= $v->e($names[$email] ?? $email) ?> <span class="booking-mail"><?= $v->e($email) ?></span></h2>
    <div class="note-thread">
      <?php foreach ($thread as $m): ?>
      <div class="note-bubble <?= $m['from'] === 'nicolas' ? 'student' : 'instructor' ?>"><span class="meta"><?= $m['from'] === 'nicolas' ? 'You' : 'Student' ?> · <?= $v->e(str_replace('T', ' ', substr($m['at'], 0, 16))) ?></span><?= $v->e($m['text']) ?></div>
      <?php endforeach; ?>
    </div>
    <form method="post" action="<?= $v->url('admin_messages') ?>" class="note-form">
      <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
      <input type="hidden" name="email" value="<?= $v->e($email) ?>">
      <label for="reply" class="sr-only">Reply</label>
      <textarea class="input" id="reply" name="text" maxlength="2000" required placeholder="Your reply…"></textarea>
      <button type="submit" class="btn btn-primary">Reply</button>
    </form>
    <?php endif; ?>
  </section>
</div>
