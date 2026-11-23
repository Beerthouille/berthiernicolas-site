<?php
/**
 * Disponibilités : horaires habituels et jours ouverts chaque semaine, puis le calendrier (un clic = ouvrir / fermer).
 * @var QNH\View $v @var array $default @var list<int> $openDays @var string $month @var DateTimeImmutable $monthStart
 * @var list<array> $cells @var int $lead @var ?string $prev @var ?string $next @var ?string $day @var array $dayRanges
 * @var bool $dayException @var list<array> $dayBookings @var list<array> $dayFlights @var array $blocks vols à venir (id => vol)
 * @var array $blockForm @var ?list<array> $preview séances touchées (aperçu) @var int $cancelledCount
 * @var array $errors @var ?string $done @var string $csrf
 */
use QNH\AdminPages;

[$from, $to] = explode('-', $default[0] ?? '10:00-22:00');
$dayName = fn(string $date) => preg_replace('/ \d{4} .*$/', '', $v->when($date . 'T00:00'));   // « mardi 24 novembre »
$monthName = preg_replace('/^\S+ \d+ (\S+ \d{4}).*$/u', '$1', $v->when($month . '-01T00:00'));
$url = fn(array $q) => $v->url('admin_availability', 'fr') . '?' . http_build_query($q);
$when = fn(string $dt) => preg_replace('/^(\S+ \d+ \S+) \d{4}/u', '$1', $v->when($dt));   // « jeudi 26 novembre à 08:00 »
$messages = ['blocked' => $cancelledCount ? "Vol bloqué : $cancelledCount séance(s) annulée(s), les élèves sont prévenus par e-mail." : 'Vol bloqué. Aucune séance n\'était prévue.',
    'unblocked' => 'Vol retiré : ce temps est de nouveau libre.',
    'week' => 'Semaine type enregistrée.', 'opened' => 'Jour ouvert.', 'closed' => 'Jour fermé.', 'hours' => 'Horaires du jour enregistrés.', 'reset' => 'Le jour suit de nouveau la semaine type.'];
?>
<div class="admin-head-row">
  <div>
    <p class="eyebrow">Administration</p>
    <h1>Mes disponibilités</h1>
    <p class="field-note">Clique sur un jour pour l'ouvrir ou le fermer. Heure de Paris. Les élèves voient les changements tout de suite.</p>
  </div>
</div>

<?php if (isset($messages[$done])): ?><p class="result-box show success" role="status"><?= $messages[$done] ?><?php if ($done === 'closed' && $dayBookings): ?> Attention : <?= count($dayBookings) ?> réservation(s) restent prévues ce jour-là (voir ci-dessous).<?php endif; ?></p><?php endif; ?>
<?php if ($errors): ?><p class="result-box show error" role="alert"><?= $v->e(implode(' ', $errors)) ?></p><?php endif; ?>

<div class="avail-layout">
  <section class="panel avail-cal" aria-labelledby="calTitle">
    <div class="avail-cal-head">
      <h2 id="calTitle"><?= $v->e(mb_convert_case($monthName, MB_CASE_TITLE)) ?></h2>
      <div class="avail-cal-nav">
        <?php if ($prev): ?><a class="icon-btn" href="<?= $v->e($url(['month' => $prev])) ?>" aria-label="Mois précédent">‹</a><?php else: ?><span class="icon-btn is-off" aria-hidden="true">‹</span><?php endif; ?>
        <?php if ($next): ?><a class="icon-btn" href="<?= $v->e($url(['month' => $next])) ?>" aria-label="Mois suivant">›</a><?php else: ?><span class="icon-btn is-off" aria-hidden="true">›</span><?php endif; ?>
      </div>
    </div>
    <form method="post" action="<?= $v->url('admin_availability', 'fr') ?>" class="avail-grid">
      <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
      <?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $dow): ?><span class="dow" aria-hidden="true"><?= $dow ?></span><?php endforeach; ?>
      <?php for ($i = 0; $i < $lead; $i++): ?><span class="avail-day empty"></span><?php endfor; ?>
      <?php foreach ($cells as $c):
          $open = $c['ranges'] !== [];
          $custom = $open && $c['ranges'] !== $default;
          $cls = 'avail-day ' . ($open ? 'open' : 'closed') . ($c['flight'] ? ' flight' : '') . ($c['today'] ? ' today' : '') . ($c['date'] === $day ? ' selected' : '') . ($c['exception'] ? ' exception' : '');
          $label = $dayName($c['date']) . ' : ' . ($open ? 'ouvert ' . implode(', ', $c['ranges']) : 'fermé') . ($c['flight'] ? ', vol bloqué' : '') . ($c['booked'] ? ", {$c['booked']} réservation(s)" : '') . ($c['editable'] ? ($open ? '. Cliquer pour fermer.' : '. Cliquer pour ouvrir.') : '');
      ?>
      <div class="<?= $cls ?><?= $c['editable'] ? '' : ' past' ?>">
        <?php if ($c['editable']): ?>
        <button type="submit" name="toggle" value="<?= $c['date'] ?>" class="avail-toggle" aria-label="<?= $v->e($label) ?>" title="<?= $v->e($label) ?>">
        <?php else: ?>
        <span class="avail-toggle" title="<?= $v->e($label) ?>">
        <?php endif; ?>
          <span class="n"><?= $c['d'] ?></span>
          <span class="h"><?= $open ? ($custom ? $v->e(str_replace(':00', '', implode(' ', $c['ranges']))) : 'ouvert') : 'fermé' ?></span>
          <?php if ($c['booked']): ?><span class="b" aria-hidden="true"><?= $c['booked'] ?></span><?php endif; ?>
          <?php if ($c['flight']): ?><span class="f" aria-hidden="true">vol</span><?php endif; ?>
        <?= $c['editable'] ? '</button>' : '</span>' ?>
        <?php if ($c['editable']): ?><a class="avail-more" href="<?= $v->e($url(['month' => $month, 'day' => $c['date']])) ?>#jour" aria-label="<?= $v->e('Horaires et réservations du ' . $dayName($c['date'])) ?>" title="Horaires et réservations">⋯</a><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </form>
    <p class="avail-legend"><span class="lg open">ouvert</span><span class="lg closed">fermé</span><span class="lg exception">changé ce jour-là</span><span class="lg booked">réservations</span><span class="lg flight">vol</span><span class="lg more">⋯ horaires d'un jour</span></p>
  </section>

  <div class="avail-side">
    <?php if ($day !== null): ?>
    <section class="panel" id="jour" aria-labelledby="dayTitle">
      <h2 id="dayTitle"><?= $v->e(mb_convert_case(mb_substr($dayName($day), 0, 1), MB_CASE_UPPER) . mb_substr($dayName($day), 1)) ?></h2>
      <p class="field-note"><?= $dayRanges === [] ? 'Fermé' : 'Ouvert : ' . $v->e(implode(', ', $dayRanges)) ?><?= $dayException ? ' (changé pour ce jour)' : ' (semaine type)' ?></p>
      <?php foreach ($dayFlights as $k): ?><p class="flight-chip">Vol : <?= $v->e($when($k['start'])) ?> → <?= $v->e($when($k['end'])) ?><?= $k['note'] !== '' ? ' · ' . $v->e($k['note']) : '' ?></p><?php endforeach; ?>
      <?php if ($dayBookings): ?>
      <ul class="avail-bookings">
        <?php foreach ($dayBookings as $b): ?>
        <li><span class="mono"><?= substr($b['start'], 11, 5) ?></span> <?= (int)$b['minutes'] ?> min · <?= $v->e($b['first'] . ' ' . $b['last']) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?><p class="field-note">Aucune réservation ce jour-là.</p><?php endif; ?>
      <form method="post" action="<?= $v->url('admin_availability', 'fr') ?>" class="avail-hours">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="date" value="<?= $day ?>">
        <div class="field">
          <label for="dayRanges">Horaires ce jour-là</label>
          <input class="input mono" id="dayRanges" name="ranges" value="<?= $v->e(implode(', ', $dayRanges)) ?>" placeholder="fermé">
          <p class="field-note">Exemple : <code>10:00-14:00</code> ou <code>10:00-12:00, 15:00-22:00</code>. Vide = fermé.</p>
        </div>
        <div class="avail-actions">
          <button type="submit" name="action" value="hours" class="btn btn-primary">Enregistrer ce jour</button>
          <?php if ($dayException): ?><button type="submit" name="action" value="reset" class="btn btn-secondary">Revenir à la semaine type</button><?php endif; ?>
        </div>
      </form>
    </section>
    <?php endif; ?>

    <section class="panel" id="vol" aria-labelledby="flightTitle">
      <h2 id="flightTitle">Vol / indisponibilité</h2>
      <p class="field-note">Bloque le temps de ton vol. Les séances prévues dedans sont annulées ; chaque élève garde ce qu'il a payé en crédit et reçoit 3 créneaux proches, réservables d'un clic (ou le remboursement s'il a payé par carte).</p>
      <?php if (isset($errors['block'])): ?><p class="result-box show error" role="alert"><?= $v->e($errors['block']) ?></p><?php endif; ?>
      <form method="post" action="<?= $v->url('admin_availability', 'fr') ?>" class="flight-form">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <fieldset class="avail-times">
          <legend>Début</legend>
          <input class="input mono" type="date" name="from_date" value="<?= $v->e($blockForm['from_date']) ?>" required aria-label="Date de début">
          <input class="input mono" type="time" name="from_time" value="<?= $v->e($blockForm['from_time']) ?>" step="300" required aria-label="Heure de début">
        </fieldset>
        <fieldset class="avail-times">
          <legend>Fin</legend>
          <input class="input mono" type="date" name="to_date" value="<?= $v->e($blockForm['to_date']) ?>" required aria-label="Date de fin">
          <input class="input mono" type="time" name="to_time" value="<?= $v->e($blockForm['to_time']) ?>" step="300" required aria-label="Heure de fin">
        </fieldset>
        <div class="field">
          <label for="flightNote">Note pour toi <span class="hint">(facultatif, jamais montrée aux élèves)</span></label>
          <input class="input" id="flightNote" name="note" maxlength="80" value="<?= $v->e($blockForm['note']) ?>" placeholder="Ex. : rotation LEBG–LEMD">
        </div>
        <?php if ($preview !== null): ?>
        <div class="flight-preview" role="status">
          <?php if ($preview === []): ?>
          <p><strong>Aucune séance prévue</strong> dans cette période.</p>
          <?php else: ?>
          <p><strong><?= count($preview) ?> séance(s) seront annulées</strong> et les élèves prévenus :</p>
          <ul class="avail-bookings">
            <?php foreach ($preview as $b): ?>
            <li><span class="mono"><?= $v->e($when($b['start'])) ?></span> · <?= $v->e($b['first'] . ' ' . $b['last']) ?> · <?= $b['type'] === 'intro' ? 'appel découverte' : $b['hours'] . ' h' ?><?= $b['status'] === 'held' ? ' (paiement en cours : arrêté)' : '' ?></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
          <div class="avail-actions">
            <button type="submit" name="action" value="block_confirm" class="btn <?= $preview === [] ? 'btn-primary' : 'btn-danger' ?>"><?= $preview === [] ? 'Bloquer cette période' : 'Bloquer et prévenir ' . count($preview) . ' élève(s)' ?></button>
            <button type="submit" name="action" value="block_preview" class="btn btn-secondary">Vérifier de nouveau</button>
          </div>
        </div>
        <?php else: ?>
        <button type="submit" name="action" value="block_preview" class="btn btn-primary">Vérifier les séances touchées</button>
        <?php endif; ?>
      </form>
      <?php if ($blocks): ?>
      <h3 class="flight-list-title">Vols à venir</h3>
      <ul class="flight-list">
        <?php foreach ($blocks as $id => $k): ?>
        <li>
          <span><?= $v->e($when($k['start'])) ?> → <?= $v->e($when($k['end'])) ?><?= $k['note'] !== '' ? '<br><span class="hint">' . $v->e($k['note']) . '</span>' : '' ?></span>
          <form method="post" action="<?= $v->url('admin_availability', 'fr') ?>" data-confirm="Retirer ce vol ? Ce temps redevient réservable (les séances déjà annulées le restent).">
            <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $v->e((string)$id) ?>">
            <button type="submit" name="action" value="block_delete" class="btn btn-ghost btn-sm">Retirer</button>
          </form>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="weekTitle">
      <h2 id="weekTitle">Semaine type</h2>
      <form method="post" action="<?= $v->url('admin_availability', 'fr') ?>" class="avail-week">
        <input type="hidden" name="_csrf" value="<?= $v->e($csrf) ?>">
        <input type="hidden" name="action" value="week">
        <fieldset class="avail-times">
          <legend>Mes horaires habituels</legend>
          <label>de <input class="input mono" type="time" name="from" value="<?= $v->e($from) ?>" step="300" required></label>
          <label>à <input class="input mono" type="time" name="to" value="<?= $v->e($to) ?>" step="300" required></label>
        </fieldset>
        <fieldset class="avail-days">
          <legend>Ouvert chaque semaine le</legend>
          <?php foreach (AdminPages::DAYS as $n => $name): ?>
          <label class="check"><input type="checkbox" name="days[]" value="<?= $n ?>"<?= in_array((int)$n, $openDays, true) ? ' checked' : '' ?>> <span><?= $name ?></span></label>
          <?php endforeach; ?>
        </fieldset>
        <p class="field-note">Un jour ouvert d'un clic dans le calendrier prend ces horaires. Les jours changés un par un restent comme tu les as mis.</p>
        <button type="submit" class="btn btn-secondary">Enregistrer la semaine type</button>
      </form>
    </section>
  </div>
</div>
