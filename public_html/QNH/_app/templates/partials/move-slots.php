<?php
/**
 * Nouveau créneau (espace élève et admin), sans JavaScript : les jours libres en liens, puis les heures du jour
 * choisi, une ligne par heure (départs toutes les 5 min : tout afficher d'un coup ferait des milliers de boutons).
 * @var QNH\View $v @var array<string, list<string>> $slots @var string $day @var array $booking @var string $dayUrl adresse avec ?id=…
 */
$dayName = fn(string $date) => preg_replace('/ \d{4} .*$/', '', $v->when($date . 'T00:00'));   // « mardi 24 novembre »
$hours = [];
foreach ($slots[$day] ?? [] as $t) $hours[(int)substr($t, 0, 2)][] = $t;
?>
<nav class="day-pick" aria-label="<?= $v->e($v->t('account.move_days')) ?>">
  <?php foreach (array_slice(array_keys($slots), 0, 30) as $d): ?>
  <a href="<?= $v->e($dayUrl . '&day=' . $d) ?>"<?= $d === $day ? ' aria-current="date"' : '' ?>><?= $v->e($dayName($d)) ?></a>
  <?php endforeach; ?>
</nav>
<fieldset class="move-day" data-wheel-radios data-hour="<?= $v->e(strip_tags($v->t('book.wheel_hour'))) ?>" data-minute="<?= $v->e(strip_tags($v->t('book.wheel_minute'))) ?>">
  <legend><?= $v->e($dayName($day)) ?></legend>
  <div class="slot-grid by-hour">
    <?php foreach ($hours as $h => $times): ?>
    <div class="hour-row" role="group" aria-label="<?= $h ?> h">
      <span class="hour-label" aria-hidden="true"><?= $h ?> h</span>
      <div class="hour-slots">
        <?php foreach ($times as $t): $current = $booking['start'] === "{$day}T{$t}"; ?>
        <label class="slot-radio"><input type="radio" name="slot" value="<?= $v->e("$day|$t") ?>" aria-label="<?= $t ?>" required<?= $current ? ' disabled' : '' ?>><span class="slot<?= $current ? ' current' : '' ?>">:<?= substr($t, 3) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</fieldset>
<script src="<?= $v->asset('js/wheel.js') ?>" defer></script>
