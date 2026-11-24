<?php /* CGV — revues le 24 nov. 2026 (vente à distance B2C, droit français, micro-entreprise sans TVA). SIRET et médiateur : config.php, null tant qu'ils ne sont pas connus. Prix tirés de config/offer.php. @var QNH\View $v */
$c = $v->config;
$mail = $v->e($c['contact_email']);
?>
<p class="notice">Last updated: 24 November 2026.</p>

    <h3>1. Seller</h3>
    <p>
      <strong><?= $v->e($c['company']) ?></strong>, French sole proprietorship (micro-entreprise) of Nicolas Berthier<br>
      SIRET: <?= $v->e($c['siret'] ?? 'registration in progress') ?><br>
      <?php if ($c['address']): ?>Address: <?= $v->e($c['address']) ?><br><?php endif; ?>
      Contact: <a href="mailto:<?= $mail ?>"><?= $mail ?></a><br>
      See also the <a href="legal-notice">legal notice</a>.
    </p>

    <h3>2. Purpose</h3>
    <p>
      These terms govern the sale, through the QNH Formation website, of private tutoring lessons covering ATPL and PPL
      theory, given remotely by video call by Nicolas Berthier (« the instructor ») on behalf of the seller, to
      consumers (« the student »). These lessons are complementary academic support: they do not replace training given
      by an approved training organisation (ATO) and do not guarantee success in the ATPL or PPL theory exams.
      Booking or buying means accepting these terms.
    </p>

    <h3>3. Prices</h3>
    <p>The price is the same for every subject (ATPL or PPL):</p>
    <ul>
      <li><?= $v->offer->introMinutes() ?>-minute setup call: <strong>free</strong>, no commitment, once per student;</li>
      <li>individual session: <strong><?= $v->money($v->offer->hourly()) ?> per hour</strong>, 1-hour or 2-hour sessions;</li>
      <?php foreach ($v->offer->packs() as $p): ?>
      <li><?= $p['hours'] ?>-hour pack: <strong><?= $v->money($p['price']) ?></strong> (<?= $v->money($p['per_hour']) ?> per hour);</li>
      <?php endforeach; ?>
      <li>hours à la carte, from <?= $v->offer->customMin() ?> to <?= $v->offer->customMax() ?> hours, price per hour by quantity:
        <?= implode('; ', array_map(fn($t) => ($t['from'] === $t['to'] ? $t['from'] . ' h' : $t['from'] . ' to ' . $t['to'] . ' h') . ': ' . $v->money($t['rate']) . ' per hour', $v->offer->tiers())) ?>.</li>
    </ul>
    <p>
      Prices are in euros. <strong>VAT not applicable, article 293 B of the French General Tax Code (CGI).</strong>
      The price shown on the site when the order is placed applies.
    </p>

    <h3>4. Ordering and booking</h3>
    <p>
      Booking or buying hours requires a student account (name, email address, postal address, password), created
      online after a first sign-in with a code sent by email.
      Sessions are booked online among the free slots shown on the site (Paris time). Before confirming, the student
      sees a summary of the format, subject, date and price, and accepts these terms. The setup call is confirmed
      immediately. A paid session is confirmed as soon as its payment is accepted; during payment the slot is held for
      a limited time, after which it becomes free again. Every confirmation is sent by email.
    </p>
    <p>
      If a payment arrives after this hold has ended and the slot has been booked by someone else in the meantime, the
      instructor contacts the student to agree on another slot or to give a full refund, at the student's choice.
    </p>

    <h3>5. Payment</h3>
    <p>
      Payment is made online, by card, when ordering, through the secure payment provider Stripe. The seller never
      has access to card details. A payment receipt is available in the student area.
    </p>
    <p>
      Purchased hours (pack or hours à la carte) are credited to the student's account as soon as the payment is
      accepted. They are valid for every subject; a 2-hour session uses 2 hours. To use them, the student chooses
      “My pack hours” when booking: the session is deducted immediately.
    </p>

    <h3>6. Sessions</h3>
    <p>
      Sessions take place by video call at the booked time; the link is sent by email beforehand. The student needs a
      computer or tablet with a camera, a microphone and a stable connection.
    </p>

    <h3>7. Cancelling and rescheduling</h3>
    <p>
      Any session can be cancelled or rescheduled free of charge up to <strong><?= $v->offer->cancelHours() ?> hours
      before the booked time</strong>, from the student area. A session paid by card is then refunded to that card; a
      session paid with pack hours has its hours credited back. After this deadline, the session is due, unless the
      instructor agrees otherwise, and without prejudice to the right of withdrawal (section 8).
    </p>
    <p>
      As the instructor is also in flight training, he may exceptionally have to cancel a session because of his own
      flight schedule (imposed training slot, weather, aircraft availability). The student is told immediately by email;
      what they paid is kept as credit on their account and they choose a new slot. If they paid by card, they can
      instead ask for a full refund, as long as that credit has not been used.
    </p>

    <h3 id="withdrawal">8. Right of withdrawal</h3>
    <p>
      Under Article L221-18 of the French Consumer Code, the student has <strong>14 days from the order</strong> to
      withdraw, without giving a reason and at no cost other than those below. To withdraw, the student sends a clear
      statement (for example the model form below) by email to <a href="mailto:<?= $mail ?>"><?= $mail ?></a>,
      before the end of that period. The refund is made within 14 days, to the card used for payment.
    </p>
    <p>
      By booking a session on a date within these 14 days, the student expressly asks for it to take place before the
      end of the withdrawal period. Under Article L221-28 1° of the Consumer Code, the right of withdrawal can no longer be
      exercised for a session that has been fully given; the student acknowledges this when booking. A session not yet
      given can still be withdrawn from within the 14 days, even less than <?= $v->offer->cancelHours() ?> hours before it.
    </p>
    <p>
      For a pack or hours à la carte, if the student withdraws within 14 days, the unused hours are refunded; under
      Article L221-25, the hours already used are charged at the price per hour of that pack or quantity, in proportion
      to the service given.
    </p>

    <h3>9. Liability</h3>
    <p>
      The instructor commits to giving lessons diligently and to the best of his knowledge; this is an obligation of
      means, not of result. Success in theory exams depends on many factors specific to each student and cannot be
      guaranteed.
    </p>

    <h3>10. Personal data</h3>
    <p>Personal data is processed as described in the <a href="privacy">privacy policy</a>.</p>

    <h3>11. Complaints and mediation</h3>
    <p>
      For any complaint, the student writes first to <a href="mailto:<?= $mail ?>"><?= $mail ?></a>.
    </p>
    <p>
      If no solution is found, the student may use a consumer mediator free of charge (Articles L611-1 and following of
      the Consumer Code), at the latest one year after their written complaint:
      <?php if ($c['mediator'] ?? null): ?><?= $c['mediator'] ?>.<?php else: ?>the mediator's name and contact details will be given here once the seller's registration is complete.<?php endif; ?>
    </p>

    <h3>12. Applicable law and disputes</h3>
    <p>
      These terms are governed by French law. A student living in another country of the European Union keeps the
      protection given by the mandatory consumer law of that country. In the event of a dispute, the student may bring
      proceedings before the court of their place of residence or that of the seller.
    </p>

    <h3 id="withdrawal-form">Model withdrawal form</h3>
    <p>(Fill in and send this form only if you wish to withdraw from the contract.)</p>
    <p class="model-form">
      To <?= $v->e(implode(', ', array_filter([$c['company'], $c['address']]))) ?>, <?= $mail ?>:<br>
      I hereby give notice that I withdraw from my contract for the following service: …<br>
      Ordered on: …<br>
      Name: …<br>
      Address: …<br>
      Email used for the order: …<br>
      Date: …
    </p>
