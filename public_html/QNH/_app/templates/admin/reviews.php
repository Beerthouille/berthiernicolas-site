<?php
/** Avis : à valider, puis publiés. @var QNH\View $v @var list<array> $pending @var list<array> $published @var ?string $done @var string $csrf */
$card = function (array $r, bool $isPending) use ($v, $csrf): string {
    ob_start(); ?>
    <article class="panel admin-review">
      <p class="admin-review-head">
        <span class="stars" aria-label="<?= (int)$r['rating'] ?> sur 5"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span>
        <strong><?= $v->e($r['first']) ?></strong><?= $r['school'] !== '' ? ', ' . $v->e($r['school']) : '' ?>
        <span class="booking-mail"><?= $v->e($r['email']) ?></span>
        <span class="badge<?= $r['verified'] ? ' paid' : '' ?>"><?= $r['verified'] ? 'Élève vérifié' : 'Non vérifié' ?></span>
        <span class="booking-mail"><?= $v->e(str_replace('T', ' ', substr($r['at'], 0, 16))) ?></span>
      </p>
      <p class="admin-review-text"><?= nl2br($v->e($r['text'])) ?></p>
      <div class="admin-review-actions">
        <?php if ($isPending): ?>
        <form method="post" action="<?= $v->url('admin_reviews', 'fr') ?>">
          <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="id" value="<?= $v->e($r['id']) ?>">
          <button type="submit" name="action" value="publish" class="btn btn-primary btn-sm">Publier</button>
        </form>
        <?php endif; ?>
        <form method="post" action="<?= $v->url('admin_reviews', 'fr') ?>" class="admin-review-remove" data-confirm="<?= $isPending ? 'Refuser cet avis ?' : 'Retirer cet avis du site ?' ?>">
          <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>"><input type="hidden" name="id" value="<?= $v->e($r['id']) ?>">
          <label class="sr-only" for="reason-<?= $v->e($r['id']) ?>">Raison envoyée à l'auteur</label>
          <input class="input" id="reason-<?= $v->e($r['id']) ?>" name="reason" maxlength="500" placeholder="Raison envoyée à l'auteur (en anglais, recommandé)">
          <button type="submit" name="action" value="remove" class="btn btn-ghost btn-sm"><?= $isPending ? 'Refuser' : 'Retirer' ?></button>
        </form>
      </div>
    </article>
    <?php return (string)ob_get_clean();
};
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Avis</h1>
  </div>
</div>
<?php if ($done === 'published'): ?><p class="result-box show success">Avis publié : il apparaît sur l'accueil et la page des avis.</p><?php endif; ?>
<?php if ($done === 'removed'): ?><p class="result-box show success">Avis supprimé (aucune raison donnée : l'auteur n'a pas été prévenu).</p><?php endif; ?>
<?php if ($done === 'removed_told'): ?><p class="result-box show success">Avis supprimé : l'auteur a reçu la raison par e-mail.</p><?php endif; ?>
<p class="field-note">Un avis refusé ou retiré doit être expliqué à son auteur (Code de la consommation) : écris la raison, elle lui est envoyée par e-mail. Sans raison, rien n'est envoyé (par exemple si l'auteur t'a demandé de le retirer).</p>

<h2 class="account-h">À valider (<?= count($pending) ?>)</h2>
<?php if ($pending === []): ?><p class="lesson-empty">Aucun avis en attente.</p><?php endif; ?>
<?php foreach ($pending as $r): ?><?= $card($r, true) ?><?php endforeach; ?>

<h2 class="account-h">Publiés (<?= count($published) ?>)</h2>
<?php if ($published === []): ?><p class="lesson-empty">Aucun avis publié.</p><?php endif; ?>
<?php foreach ($published as $r): ?><?= $card($r, false) ?><?php endforeach; ?>
