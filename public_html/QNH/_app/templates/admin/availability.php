<?php
/**
 * Disponibilités : horaires habituels et jours ouverts chaque semaine, puis le calendrier (un clic = ouvrir / fermer).
 * @var QNH\View $v @var array $default @var list<int> $openDays @var string $month @var DateTimeImmutable $monthStart
 * @var list<array> $cells @var int $lead @var ?string $prev @var ?string $next @var ?string $day @var array $dayRanges
 * @var bool $dayException @var list<array> $dayBookings @var list<array> $dayFlights @var array $blocks vols à venir (id => vol)
 * @var array $blockForm @var ?list<array> $preview séances touchées (aperçu) @var int $cancelledCount
 * @var array $errors @var ?string $done @var string $csrf @var ?string $changed jour qui vient d'être modifié @var int $changedBooked ses réservations
 */
use QNH\AdminPages;

[$from, $to] = explode('-', $default[0] ?? '10:00-22:00');
$dayName = fn(string $date) => preg_replace('/ \d{4} .*$/', '', $v->when($date . 'T00:00'));   // « mardi 24 novembre »
$monthName = preg_replace('/^\S+ \d+ (\S+ \d{4}).*$/u', '$1', $v->when($month . '-01T00:00'));
$url = fn(array $q) => $v->url('admin_availability') . '?' . http_build_query($q);
$when = fn(string $dt) => preg_replace('/^(\S+ \d+ \S+) \d{4}/u', '$1', $v->when($dt));   // « jeudi 26 novembre à 08:00 »
$messages = ['blocked' => $cancelledCount ? "Flight blocked: $cancelledCount session(s) cancelled, the students were emailed." : 'Flight blocked. No session was planned.',
    'unblocked' => 'Flight removed: this time is free again.',
    'week' => 'Usual week saved.', 'opened' => 'Day opened.', 'closed' => 'Day closed.', 'close' => 'Day closed.', 'hours' => 'Hours for the day saved.', 'reset' => 'The day follows the usual week again.'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>My availability</h1>
    <p class="field-note">Click a day to set its hours: one or several time frames. Paris time. Students see the changes right away.</p>
  </div>
</div>

<?php // Saved: a short message over the page (fades away), so the calendar does not move ?>
<?php if (isset($messages[$done])): ?><p class="result-box show success avail-toast" role="status"><?= $messages[$done] ?><?php if (in_array($done, ['closed', 'close'], true) && $changedBooked): ?> Note: <?= $changedBooked ?> booking(s) are still planned that day.<?php endif; ?></p><?php endif; ?>
<?php $topErrors = $day !== null ? array_diff_key($errors, ['day' => 1]) : $errors;   // a day's error shows in its pop-up ?>
<?php if ($topErrors): ?><p class="result-box show error" role="alert"><?= $v->e(implode(' ', $topErrors)) ?></p><?php endif; ?>

<div class="avail-layout">
  <section class="panel avail-cal" aria-labelledby="calTitle">
    <div class="avail-cal-head">
      <h2 id="calTitle"><?= $v->e(mb_convert_case($monthName, MB_CASE_TITLE)) ?></h2>
      <div class="avail-cal-nav">
        <?php if ($prev): ?><a class="icon-btn" href="<?= $v->e($url(['month' => $prev])) ?>" aria-label="Previous month">‹</a><?php else: ?><span class="icon-btn is-off" aria-hidden="true">‹</span><?php endif; ?>
        <?php if ($next): ?><a class="icon-btn" href="<?= $v->e($url(['month' => $next])) ?>" aria-label="Next month">›</a><?php else: ?><span class="icon-btn is-off" aria-hidden="true">›</span><?php endif; ?>
      </div>
    </div>
    <div class="avail-grid">
      <?php foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $dow): ?><span class="dow" aria-hidden="true"><?= $dow ?></span><?php endforeach; ?>
      <?php for ($i = 0; $i < $lead; $i++): ?><span class="avail-day empty"></span><?php endfor; ?>
      <?php foreach ($cells as $c):
          $open = $c['ranges'] !== [];
          $custom = $open && $c['ranges'] !== $default;
          $cls = 'avail-day ' . ($open ? 'open' : 'closed') . ($c['flight'] ? ' flight' : '') . ($c['today'] ? ' today' : '') . ($c['date'] === $day ? ' selected' : '') . ($c['exception'] ? ' exception' : '') . ($c['date'] === $changed ? ' changed' : '');
          $label = $dayName($c['date']) . ' : ' . ($open ? 'open ' . implode(', ', $c['ranges']) : 'closed') . ($c['flight'] ? ', flight blocked' : '') . ($c['booked'] ? ", {$c['booked']} booking(s)" : '') . ($c['editable'] ? '. Click to set its hours.' : '');
      ?>
      <div class="<?= $cls ?><?= $c['editable'] ? '' : ' past' ?>">
        <?php if ($c['editable']): ?>
        <a href="<?= $v->e($url(['month' => $month, 'day' => $c['date']])) ?>#day" class="avail-toggle" aria-label="<?= $v->e($label) ?>" title="<?= $v->e($label) ?>"<?= $c['date'] === $day ? ' aria-current="date"' : '' ?>>
        <?php else: ?>
        <span class="avail-toggle" title="<?= $v->e($label) ?>">
        <?php endif; ?>
          <span class="n"><?= $c['d'] ?></span>
          <span class="h"><?= $open ? ($custom ? $v->e(str_replace(':00', '', implode(' ', $c['ranges']))) : 'open') : 'closed' ?></span>
          <?php if ($c['booked']): ?><span class="b" aria-hidden="true"><?= $c['booked'] ?></span><?php endif; ?>
          <?php if ($c['flight']): ?><span class="f" aria-hidden="true">flight</span><?php endif; ?>
        <?= $c['editable'] ? '</a>' : '</span>' ?>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="avail-legend"><span class="lg open">open</span><span class="lg closed">closed</span><span class="lg exception">changed that day</span><span class="lg booked">bookings</span><span class="lg flight">flight</span></p>
  </section>

  <div class="avail-side">
    <section class="panel" id="flight" aria-labelledby="flightTitle">
      <h2 id="flightTitle">Flight / unavailable</h2>
      <p class="field-note">Block the time of your flight. Sessions planned in it are cancelled; each student keeps what they paid as credit and gets 3 nearby slots they can book in one click (or a refund if they paid by card).</p>
      <?php if (isset($errors['block'])): ?><p class="result-box show error" role="alert"><?= $v->e($errors['block']) ?></p><?php endif; ?>
      <form method="post" action="<?= $v->url('admin_availability') ?>" class="flight-form">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <fieldset class="avail-times">
          <legend>Start</legend>
          <input class="input mono" type="date" name="from_date" value="<?= $v->e($blockForm['from_date']) ?>" required aria-label="Start date">
          <input class="input mono" type="time" name="from_time" value="<?= $v->e($blockForm['from_time']) ?>" step="300" required aria-label="Start time">
        </fieldset>
        <fieldset class="avail-times">
          <legend>End</legend>
          <input class="input mono" type="date" name="to_date" value="<?= $v->e($blockForm['to_date']) ?>" required aria-label="End date">
          <input class="input mono" type="time" name="to_time" value="<?= $v->e($blockForm['to_time']) ?>" step="300" required aria-label="End time">
        </fieldset>
        <div class="field">
          <label for="flightNote">Note for you <span class="hint">(optional, never shown to students)</span></label>
          <input class="input" id="flightNote" name="note" maxlength="80" value="<?= $v->e($blockForm['note']) ?>" placeholder="E.g. LEBG–LEMD rotation">
        </div>
        <?php if ($preview !== null): ?>
        <div class="flight-preview" role="status">
          <?php if ($preview === []): ?>
          <p><strong>No session planned</strong> in this period.</p>
          <?php else: ?>
          <p><strong><?= count($preview) ?> session(s) will be cancelled</strong> and the students told:</p>
          <ul class="avail-bookings">
            <?php foreach ($preview as $b): ?>
            <li><span class="mono"><?= $v->e($when($b['start'])) ?></span> · <?= $v->e($b['first'] . ' ' . $b['last']) ?> · <?= $b['type'] === 'intro' ? 'setup call' : $b['hours'] . ' h' ?><?= $b['status'] === 'held' ? ' (payment in progress: stopped)' : '' ?></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
          <div class="avail-actions">
            <button type="submit" name="action" value="block_confirm" class="btn <?= $preview === [] ? 'btn-primary' : 'btn-danger' ?>"><?= $preview === [] ? 'Block this period' : 'Block and tell ' . count($preview) . ' student(s)' ?></button>
            <button type="submit" name="action" value="block_preview" class="btn btn-secondary">Check again</button>
          </div>
        </div>
        <?php else: ?>
        <button type="submit" name="action" value="block_preview" class="btn btn-primary">Check the sessions affected</button>
        <?php endif; ?>
      </form>
      <?php if ($blocks): ?>
      <h3 class="flight-list-title">Upcoming flights</h3>
      <ul class="flight-list">
        <?php foreach ($blocks as $id => $k): ?>
        <li>
          <span><?= $v->e($when($k['start'])) ?> → <?= $v->e($when($k['end'])) ?><?= $k['note'] !== '' ? '<br><span class="hint">' . $v->e($k['note']) . '</span>' : '' ?></span>
          <form method="post" action="<?= $v->url('admin_availability') ?>" data-confirm="Remove this flight? This time can be booked again (sessions already cancelled stay cancelled).">
            <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $v->e((string)$id) ?>">
            <button type="submit" name="action" value="block_delete" class="btn btn-ghost btn-sm">Remove</button>
          </form>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="weekTitle">
      <h2 id="weekTitle">Usual week</h2>
      <form method="post" action="<?= $v->url('admin_availability') ?>" class="avail-week">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="week">
        <fieldset class="avail-times">
          <legend>My usual hours</legend>
          <label>from <input class="input mono" type="time" name="from" value="<?= $v->e($from) ?>" step="300" required></label>
          <label>to <input class="input mono" type="time" name="to" value="<?= $v->e($to) ?>" step="300" required></label>
        </fieldset>
        <fieldset class="avail-days">
          <legend>Open every week on</legend>
          <?php foreach (AdminPages::DAYS as $n => $name): ?>
          <label class="check"><input type="checkbox" name="days[]" value="<?= $n ?>"<?= in_array((int)$n, $openDays, true) ? ' checked' : '' ?>> <span><?= $name ?></span></label>
          <?php endforeach; ?>
        </fieldset>
        <p class="field-note">A day opened with one click in the calendar takes these hours. Days you changed one by one stay as you set them.</p>
        <button type="submit" class="btn btn-secondary">Save the usual week</button>
      </form>
    </section>
  </div>
</div>

<?php // Day editor: opens over the calendar (site.js fetches ?day=… and shows its form here). Shown open on load when the
      // address already names a day (link opened in a new tab, or the server sent the form back with an error). ?>
<dialog class="auth-dialog day-dialog" id="day" aria-labelledby="dayTitle"<?= $day !== null ? ' data-open' : '' ?>>
  <button type="button" class="icon-btn auth-close" aria-label="Close"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
  <div class="auth-body day-body">
    <?php if ($day !== null): ?>
      <h2 id="dayTitle"><?= $v->e(mb_convert_case(mb_substr($dayName($day), 0, 1), MB_CASE_UPPER) . mb_substr($dayName($day), 1)) ?></h2>
      <?php if (isset($errors['day'])): ?><p class="result-box show error" role="alert"><?= $v->e($errors['day']) ?></p><?php endif; ?>
      <p class="field-note"><?= $dayRanges === [] ? 'Closed' : 'Open: ' . $v->e(implode(', ', $dayRanges)) ?><?= $dayException ? ' (changed for this day)' : ' (usual week)' ?></p>
      <?php foreach ($dayFlights as $k): ?><p class="flight-chip">Flight: <?= $v->e($when($k['start'])) ?> → <?= $v->e($when($k['end'])) ?><?= $k['note'] !== '' ? ' · ' . $v->e($k['note']) : '' ?></p><?php endforeach; ?>
      <?php if ($dayBookings): ?>
      <ul class="avail-bookings">
        <?php foreach ($dayBookings as $b): ?>
        <li><span class="mono"><?= substr($b['start'], 11, 5) ?></span> <?= (int)$b['minutes'] ?> min · <?= $v->e($b['first'] . ' ' . $b['last']) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?><p class="field-note">No booking that day.</p><?php endif; ?>
      <form method="post" action="<?= $v->url('admin_availability') ?>" class="avail-hours">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="date" value="<?= $day ?>">
        <fieldset class="avail-frames" data-frames>
          <legend>Time frames that day</legend>
          <?php // a closed day shows the usual hours, ready to open; one empty row to add a frame without JavaScript
          foreach (array_merge($dayRanges ?: $default, ['-']) as $i => $range): [$a, $b] = explode('-', $range); ?>
          <div class="avail-frame"<?= $range === '-' ? ' data-spare' : '' ?>>
            <input class="input mono" type="time" name="from[]" value="<?= $v->e($a) ?>" step="300" aria-label="Frame <?= $i + 1 ?> start">
            <span aria-hidden="true">→</span>
            <input class="input mono" type="time" name="to[]" value="<?= $v->e($b) ?>" step="300" aria-label="Frame <?= $i + 1 ?> end">
            <button type="button" class="btn btn-ghost btn-sm" data-remove-frame aria-label="Remove frame <?= $i + 1 ?>" hidden>Remove</button>
          </div>
          <?php endforeach; ?>
          <button type="button" class="btn btn-ghost btn-sm" data-add-frame hidden>+ Add a time frame</button>
        </fieldset>
        <p class="field-note">5-minute steps. Frames that touch or overlap are joined. Students can book any time inside a frame.</p>
        <div class="avail-actions">
          <button type="submit" name="action" value="hours" class="btn btn-primary"><?= $dayRanges === [] ? 'Open this day' : 'Save this day' ?></button>
          <?php if ($dayRanges !== []): ?><button type="submit" name="action" value="close" class="btn btn-secondary">Close this day</button><?php endif; ?>
          <?php if ($dayException): ?><button type="submit" name="action" value="reset" class="btn btn-ghost">Back to the usual week</button><?php endif; ?>
        </div>
      </form>
    <?php endif; ?>
  </div>
</dialog>
