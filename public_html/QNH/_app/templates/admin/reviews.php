<?php
/** Avis : à valider, puis publiés. @var QNH\View $v @var list<array> $pending @var list<array> $published @var ?string $done @var string $csrf */
$card = function (array $r, bool $isPending) use ($v, $csrf): string {
    ob_start(); ?>
    <article class="panel admin-review">
      <p class="admin-review-head">
        <span class="stars" aria-label="<?= (int)$r['rating'] ?> out of 5"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span>
        <strong><?= $v->e($r['first']) ?></strong><?= $r['school'] !== '' ? ', ' . $v->e($r['school']) : '' ?>
        <span class="booking-mail"><?= $v->e($r['email']) ?></span>
        <span class="badge<?= $r['verified'] ? ' paid' : '' ?>"><?= $r['verified'] ? 'Verified student' : 'Not verified' ?></span>
        <span class="booking-mail"><?= $v->e(str_replace('T', ' ', substr($r['at'], 0, 16))) ?></span>
      </p>
      <p class="admin-review-text"><?= nl2br($v->e($r['text'])) ?></p>
      <div class="admin-review-actions">
        <?php if ($isPending): ?>
        <form method="post" action="<?= $v->url('admin_reviews') ?>">
          <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="id" value="<?= $v->e($r['id']) ?>">
          <button type="submit" name="action" value="publish" class="btn btn-primary btn-sm">Publish</button>
        </form>
        <?php endif; ?>
        <form method="post" action="<?= $v->url('admin_reviews') ?>" class="admin-review-remove" data-confirm="<?= $isPending ? 'Refuse this review?' : 'Remove this review from the site?' ?>">
          <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="id" value="<?= $v->e($r['id']) ?>">
          <label class="sr-only" for="reason-<?= $v->e($r['id']) ?>">Reason sent to the author</label>
          <input class="input" id="reason-<?= $v->e($r['id']) ?>" name="reason" maxlength="500" placeholder="Reason sent to the author (in English)">
          <button type="submit" name="action" value="remove" class="btn btn-ghost btn-sm"><?= $isPending ? 'Refuse' : 'Remove' ?></button>
        </form>
      </div>
    </article>
    <?php return (string)ob_get_clean();
};
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Reviews</h1>
  </div>
</div>
<?php if ($done === 'published'): ?><p class="result-box show success">Review published: it shows on the homepage and the reviews page.</p><?php endif; ?>
<?php if ($done === 'removed'): ?><p class="result-box show success">Review removed (no reason given: the author was not told).</p><?php endif; ?>
<?php if ($done === 'removed_told'): ?><p class="result-box show success">Review removed: the author got the reason by email.</p><?php endif; ?>
<p class="field-note">A refused or removed review must be explained to its author (French consumer code): write the reason, it is emailed to them. Without a reason, nothing is sent (for example if the author asked you to remove it).</p>

<h2 class="account-h">To approve (<?= count($pending) ?>)</h2>
<?php if ($pending === []): ?><p class="lesson-empty">No review waiting.</p><?php endif; ?>
<?php foreach ($pending as $r): ?><?= $card($r, true) ?><?php endforeach; ?>

<h2 class="account-h">Published (<?= count($published) ?>)</h2>
<?php if ($published === []): ?><p class="lesson-empty">No review published.</p><?php endif; ?>
<?php foreach ($published as $r): ?><?= $card($r, false) ?><?php endforeach; ?>
