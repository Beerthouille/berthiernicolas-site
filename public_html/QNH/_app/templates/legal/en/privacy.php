<?php /* Privacy policy — updated 3 Dec 2026: session reminders, messages after sessions, newsletter (24 Nov: reviews (23 Nov: student accounts, audience measurement with consent). DRAFT to be approved by Nicolas. */ ?>
<p class="notice">
      The data controller is <?= $v->e($v->config['company']) ?><?= $v->config['address'] ? ' (' . $v->e($v->config['address']) . ')' : '' ?>, represented by
      Nicolas Berthier. See the <a href="legal-notice">legal notice</a>.
    </p>

    <h2>What data is collected</h2>
    <ul>
      <li>Your account: first name, last name, email address, postal address (shown on your receipts) and your
      password, stored only as an encrypted fingerprint (nobody can read it, not even Nicolas).</li>
      <li>When you book: the format, the subject, the slot, and the free text you write about your level and goal (optional).</li>
      <li>When you pay: the amount, the date and the payment references sent by Stripe. Your card details are
      entered at Stripe and are never received or stored by this site.</li>
      <li>In your student area: your sessions, your purchased hours, your receipts and your messages with Nicolas,
      including the message he may write to you after a session (what you covered, what to revise), and whether you
      attended a session.</li>
      <li>Only if you tick the box when you create your account or in your account details: that you want QNH news and offers by email, with the date
      and the exact wording you agreed to, and the date you unsubscribe.</li>
      <li>If you leave a review: your first name, your school or course (optional), your rating, your text and your
      email address. Only the first name, school, rating, text and month are shown; the email address never is.</li>
      <li>For security: a fingerprint of your IP address (not the address itself), kept for at most one hour to
      limit abuse and password guessing.</li>
      <li>Only if you accept (“Cookies: your choice” banner): the pages you visit, date and time, the site or ad you
      came from, your device and browser, and your IP address.</li>
    </ul>

    <h2>Why this data is collected</h2>
    <ul>
      <li>To organise the sessions you book (confirm the slot, tell you about changes, follow your progress), to take
      and refund payments, to issue your receipts and give you access to your area: this is necessary for our contract.</li>
      <li>To send you reminders before your sessions (one while you can still move or cancel for free, and one about 2 hours before): part of organising
      the sessions you booked.</li>
      <li>To send you QNH news and offers (a few emails a year): only if you ticked the box, which is never ticked for
      you. Every such email has a one-click unsubscribe link; you can also untick the box in your account details.</li>
      <li>To publish your review, check whether you had a session (“Verified student”) and tell you if it is not
      published: with your agreement, given when you send it.</li>
      <li>To protect the site against abuse: Nicolas's legitimate interest.</li>
      <li>To measure the site's audience and the effectiveness of its ads (which links and campaigns bring students):
      only with your consent, which you can withdraw at any time.</li>
    </ul>
    <p>No data is sold or passed on. No third-party advertising tool (Google, Meta…) is installed on the site.</p>

    <h2>Who has access to this data</h2>
    <p>
      Only Nicolas Berthier can see your data. His access is protected by a password and a code sent to him by email.
      The following providers process it to run the site:
    </p>
    <ul>
      <li><strong>IONOS</strong> (IONOS SARL, France) — hosting of the site and its data, sending emails, on servers in the European Union.</li>
      <li><strong>Stripe</strong> (Stripe Payments Europe Ltd, Ireland) — card payments and refunds. Stripe receives your
      name, email and the amount; its own terms apply to the payment.</li>
      <li><strong>Google Firebase</strong> (Google Ireland Ltd) — checks Nicolas's password when he signs in. No student data is sent there.</li>
      <li><strong>Google Fonts</strong> (Google Ireland Ltd) — the site's fonts are loaded from Google's servers, which therefore receive your browser's IP address.</li>
    </ul>

    <h2>Data retention</h2>
    <ul>
      <li>Account, sessions and messages: while your account is in use, then 3 years after your last session or sign-in, unless you ask for deletion earlier.</li>
      <li>Payments and receipts: 10 years, as required by accounting rules.</li>
      <li>Reviews: while they are published; a review that is refused or removed is deleted at once.</li>
      <li>Audience measurement: at most 13 months, then deleted automatically.</li>
      <li>Newsletter: your address is used for it until you unsubscribe; the proof of your agreement and of your
      unsubscription is kept 3 years, to be able to show it.</li>
      <li>Sign-in codes: 15 minutes.</li>
    </ul>

    <h2 id="cookies">Cookies</h2>
    <ul>
      <li><code>qnh_eleve</code> — technical: keeps you signed in to your student area; removed when you close your browser.</li>
      <li><code>qnh_theme</code> — technical, only if you use the light/dark button: remembers your choice, for 1 year.</li>
      <li><code>qnh_consent</code> — technical: remembers your choice about audience measurement, for 6 months.</li>
      <li><code>qnh_vid</code> — audience measurement, <strong>only if you accept</strong>: a random identifier linking your
      visits together (at most 13 months). If you refuse, it is not set; if you change your mind, it is deleted.</li>
    </ul>
    <p>
      Without your consent, the site only counts page views per day, with no cookie and nothing about you. You can change
      your choice at any time with the “Cookies” link at the bottom of every page.
    </p>

    <h2>Your rights</h2>
    <p>
      Under the General Data Protection Regulation (GDPR), you have the right to access, rectify, erase, restrict,
      port and object to the processing of your personal data, and to withdraw your consent at any time. You can edit
      your name, address and password yourself in “My account”. For anything else, write to
      <a href="mailto:<?= $v->e($v->config['contact_email']) ?>"><?= $v->e($v->config['contact_email']) ?></a>.
      You may also lodge a complaint with the CNIL (cnil.fr).
    </p>

    <h2>Contact</h2>
    <p>For any question about your data, write to <a href="mailto:<?= $v->e($v->config['contact_email']) ?>"><?= $v->e($v->config['contact_email']) ?></a>.</p>
