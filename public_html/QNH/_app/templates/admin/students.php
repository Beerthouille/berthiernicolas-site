<?php /** Liste des élèves. @var QNH\View $v @var array $rows */ ?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Élèves</h1>
  </div>
</div>
<?php if ($rows === []): ?>
<div class="panel admin-empty"><p>Aucun élève pour l'instant.</p></div>
<?php else: ?>
<div class="panel table-wrap">
  <table class="admin-table">
    <thead><tr><th scope="col">Élève</th><th scope="col">Séances</th><th scope="col">Prochaine</th><th scope="col">Heures de pack</th><th scope="col"><span class="sr-only">Messages</span></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $s): ?>
      <tr>
        <td><a href="<?= $v->url('admin_students', 'fr') ?>?email=<?= rawurlencode($s['email']) ?>"><strong><?= $v->e($s['name']) ?></strong></a><br><span class="booking-mail"><?= $v->e($s['email']) ?></span></td>
        <td class="mono"><?= (int)$s['sessions'] ?></td>
        <td><?= $s['next'] ? $v->e($v->when($s['next'])) : '—' ?></td>
        <td class="mono"><?= (int)$s['balance'] ?> h</td>
        <td><?php if ($s['unread']): ?><a class="badge" href="<?= $v->url('admin_messages', 'fr') ?>?email=<?= rawurlencode($s['email']) ?>"><?= (int)$s['unread'] ?> message(s)</a><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
