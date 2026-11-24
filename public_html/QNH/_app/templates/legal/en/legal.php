<?php /* Mentions légales — alignées sur https://berthiernicolas.fr/mentions-legales (éditeur, adresse, contact, hébergeur). @var QNH\View $v */
$c = $v->config;
$mail = $v->e($c['contact_email']);
?>
<p class="notice">
      This English version is provided for convenience only. In case of any discrepancy, the
      <a href="https://berthiernicolas.fr/mentions-legales">French legal notice of berthiernicolas.fr</a> prevails,
      as this site and the underlying activity are governed by French law.
    </p>

    <h3>Site publisher</h3>
    <p>
      The QNH Formation website (« the site »), part of berthiernicolas.fr, is published by:<br>
      <strong><?= $v->e($c['company']) ?></strong><br>
      SIRET: <?= $v->e($c['siret'] ?? 'registration in progress') ?><br>
      <?php if ($c['address']): ?>Address: <?= $v->e($c['address']) ?><br><?php endif; ?>
      Contact: <a href="mailto:<?= $mail ?>"><?= $mail ?></a><br>
      Founder: Nicolas Berthier
    </p>

    <h3>Publication director</h3>
    <p>Nicolas Berthier.</p>

    <h3>Hosting</h3>
    <p>
      IONOS SARL, 7 place de la Gare, BP 70109, 57201 Sarreguemines Cedex, France
      (<a href="https://www.ionos.fr">www.ionos.fr</a>)
    </p>

    <h3>Intellectual property</h3>
    <p>
      All content on this site (text, structure, layout) belongs to Nicolas Berthier unless stated
      otherwise. Reproduction without prior authorisation is prohibited.
    </p>

    <h3>Technical providers</h3>
    <p>
      — <strong>IONOS</strong> (IONOS SARL): hosts the site and its data, sends the emails.<br>
      — <strong>Stripe</strong> (Stripe Payments Europe Ltd): online card payments and refunds.<br>
      — <strong>Google Fonts</strong> (Google Ireland Ltd): fonts.<br>
      See the <a href="privacy">privacy policy</a> for more details on data shared with these
      providers.
    </p>

    <h3>Contact</h3>
    <p>For any question about this site, write to <a href="mailto:<?= $mail ?>"><?= $mail ?></a>.</p>
