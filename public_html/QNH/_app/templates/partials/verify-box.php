<?php
/** Adresse pas encore vérifiée : on peut tout préparer, seule la validation finale attend le clic sur le lien reçu.
 * @var QNH\View $v @var array $student @var string $studentCsrf */
$back = $v->here !== '' ? $v->here : $v->url('book');
?>
<div class="result-box show info verify-box" role="status">
  <p><?= $v->t('account.verify_box', ['email' => $v->e($student['email'])]) ?></p>
  <?php if (str_contains($v->here, 'verify=sent')): ?><p><strong><?= $v->t('account.verify_sent') ?></strong></p><?php endif; ?>
  <form method="post" action="<?= $v->url('account') ?>">
    <input type="hidden" name="action" value="resend_verify">
    <input type="hidden" name="_csrf" value="<?= $v->e($studentCsrf) ?>">
    <input type="hidden" name="next" value="<?= $v->e($back) ?>">
    <button type="submit" class="link-button"><?= $v->t('account.verify_resend') ?></button>
  </form>
</div>
