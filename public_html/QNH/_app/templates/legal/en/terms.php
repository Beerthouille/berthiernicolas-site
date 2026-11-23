<?php /* CGV — sections 2 à 6 réécrites le 23 nov. 2026 pour le paiement en ligne et les packs (BROUILLON à valider par Nicolas). Prix tirés de config/offer.php. @var QNH\View $v */ ?>
<p class="notice">
      This English version is provided for convenience only. In case of any discrepancy, the
      <a href="../cgv">French version</a> prevails, as this service and the underlying activity are
      governed by French law. These terms will also be reviewed by a professional once the activity moves
      to a registered business status, particularly the mediation and withdrawal clauses below.
    </p>

    <h3>1. Purpose</h3>
    <p>
      These terms govern the sale of private tutoring lessons covering PPL and ATPL theory, delivered
      remotely by video call by Nicolas Berthier (« the instructor »), via the QNH Formation website. These
      lessons are a complementary form of academic support and do not replace training delivered by an
      approved training organisation, nor do they guarantee success in the PPL/ATPL theory exams.
    </p>

    <h3>2. Pricing</h3>
    <p>
      The price is the same for every subject (PPL or ATPL):
    </p>
    <ul>
      <li><?= $v->offer->introMinutes() ?>-minute intro call: <strong>free</strong>, no commitment;</li>
      <li>individual session: <strong><?= $v->money($v->offer->hourly()) ?> per hour</strong>, 1-hour or 2-hour sessions;</li>
      <?php foreach ($v->offer->packs() as $p): ?>
      <li><?= $p['hours'] ?>-hour pack: <strong><?= $v->money($p['price']) ?></strong> (<?= $v->money($p['per_hour']) ?> per hour);</li>
      <?php endforeach; ?>
      <li>hours à la carte, from <?= $v->offer->customMin() ?> to <?= $v->offer->customMax() ?> hours, price per hour by quantity:
        <?= implode('; ', array_map(fn($t) => ($t['from'] === $t['to'] ? $t['from'] . ' h' : $t['from'] . ' to ' . $t['to'] . ' h') . ': ' . $v->money($t['rate']) . ' per hour', $v->offer->tiers())) ?>.</li>
    </ul>
    <p>
      Prices include all taxes. As the activity is carried out on a personal basis, no VAT is charged.
      The price shown on the site at the time of the order applies.
    </p>

    <h3>3. Booking</h3>
    <p>
      Booking or buying hours requires a student account (name, email address, postal address, password), created
      online after a first sign-in with a code sent by email.
      Bookings are made online, among the free slots shown on the site (Paris time). The intro call is
      confirmed immediately. A paid session is confirmed as soon as its payment is accepted; during payment,
      the slot is held for the student for a limited time, after which it becomes free again. Each
      confirmation is sent by email.
    </p>
    <p>
      If a payment arrives after this temporary hold has ended and the slot has been booked by someone else in
      the meantime, the instructor contacts the student to agree on another slot or to give a full refund, at
      the student's choice.
    </p>

    <h3>4. Payment</h3>
    <p>
      Payment is made online, by card, when booking, through the secure payment provider Stripe. QNH Formation
      never has access to card details.
    </p>
    <p>
      Purchased hours (pack or hours à la carte) are credited to the student's account as soon as the payment is
      accepted. They are valid for every subject; a 2-hour session uses 2 hours. To use them, the student chooses
      “My pack hours” when booking: the session is deducted immediately.
    </p>

    <h3>5. Cancellation and rescheduling</h3>
    <p>
      Any session can be cancelled or rescheduled free of charge up to <strong><?= $v->offer->cancelHours() ?> hours
      before the booked time</strong>, from the student area (or by replying to the confirmation email). A session paid by card is then refunded
      to that card; a session paid with pack hours has its hours credited back. After this deadline, the session is
      due, unless the instructor exceptionally agrees otherwise.
    </p>
    <p>
      As the instructor is a student pilot himself, he may exceptionally have to cancel or reschedule a session
      because of his own flight schedule (imposed training slot, weather, aircraft availability...). In that case,
      the student is told immediately by email; what they paid is kept as credit on their account, and they choose
      a new slot in one click among those offered, or any other free slot. If they paid by card, they can also ask
      for a full refund, as long as that credit has not been used.
    </p>

    <h3>6. Right of withdrawal</h3>
    <p>
      Under Article L221-18 of the French Consumer Code, consumers have 14 days from their order to withdraw from
      a service ordered online, by writing to the instructor. However, under Article L221-28 1°, this right cannot
      be exercised for a session fully performed before the end of that period when performance began with the
      consumer's express consent: by booking a session on a date within that period, the student asks for it to
      take place before the end of the withdrawal period and acknowledges losing this right for that session once
      it has been delivered.
    </p>
    <p>
      For a pack, if the student withdraws within 14 days, unused hours are refunded; hours already used are
      charged at the individual session hourly rate.
    </p>

    <h3>7. Liability</h3>
    <p>
      The instructor commits to delivering lessons diligently and to the best of his knowledge, without
      any obligation of result. Success in theory exams depends on many factors specific to each student
      and cannot be guaranteed.
    </p>

    <h3>8. Disputes</h3>
    <p>
      In case of disagreement, the student is invited to contact the instructor directly to find an
      amicable solution. Failing an agreement, French courts will have sole jurisdiction, subject to
      mandatory consumer protection provisions.
    </p>

    <h3>Contact</h3>
    <p>For any question, write to <a href="mailto:contact@berthiernicolas.fr">contact@berthiernicolas.fr</a>.</p>
