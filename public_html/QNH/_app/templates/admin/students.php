<?php /** Liste des élèves. @var QNH\View $v @var array $rows */ ?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Students</h1>
  </div>
</div>
<?php if ($rows === []): ?>
<div class="panel admin-empty"><p>No students yet.</p></div>
<?php else: ?>
<div class="panel table-wrap">
  <table class="admin-table">
    <thead><tr><th scope="col">Student</th><th scope="col">Sessions</th><th scope="col">Next</th><th scope="col">Pack hours</th><th scope="col"><span class="sr-only">Messages</span></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $s): ?>
      <tr>
        <td><a href="<?= $v->url('admin_students') ?>?email=<?= rawurlencode($s['email']) ?>"><strong><?= $v->e($s['name']) ?></strong></a><br><span class="booking-mail"><?= $v->e($s['email']) ?></span></td>
        <td class="mono"><?= (int)$s['sessions'] ?></td>
        <td><?= $s['next'] ? $v->e($v->when($s['next'])) : '—' ?></td>
        <td class="mono"><?= (int)$s['balance'] ?> h</td>
        <td><?php if ($s['unread']): ?><a class="badge" href="<?= $v->url('admin_messages') ?>?email=<?= rawurlencode($s['email']) ?>"><?= (int)$s['unread'] ?> message(s)</a><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
