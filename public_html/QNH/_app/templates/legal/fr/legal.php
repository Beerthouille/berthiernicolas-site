<?php /* Mentions légales en français, version qui fait foi (berthiernicolas.fr/mentions-legales). Même contenu que legal/en/legal.php. @var QNH\View $v */
$c = $v->config;
$mail = $v->e($c['contact_email']);
?>
<p class="notice" lang="en">
      An <a href="<?= $v->url('legal') ?>" hreflang="en">English version of this legal notice</a> is available.
      This French version prevails, as the site and the underlying activity are governed by French law.
    </p>

    <h2>Éditeur du site</h2>
    <p>
      Le site QNH Formation (« le site »), qui fait partie de berthiernicolas.fr, est édité par :<br>
      <strong><?= $v->e($c['company']) ?></strong><br>
      SIRET : <?= $v->e($c['siret'] ?? 'en cours d’attribution') ?><br>
      <?php if ($c['address']): ?>Adresse : <?= $v->e($c['address']) ?><br><?php endif; ?>
      Contact : <a href="mailto:<?= $mail ?>"><?= $mail ?></a><br>
      Fondateur : Nicolas Berthier
    </p>

    <h2>Directeur de la publication</h2>
    <p>Nicolas Berthier.</p>

    <h2>Hébergement</h2>
    <p>
      IONOS SARL, 7 place de la Gare, BP 70109, 57201 Sarreguemines Cedex, France
      (<a href="https://www.ionos.fr">www.ionos.fr</a>)
    </p>

    <h2>Propriété intellectuelle</h2>
    <p>
      Tous les contenus du site (textes, structure, mise en page) appartiennent à Nicolas Berthier, sauf mention
      contraire. Toute reproduction sans autorisation préalable est interdite.
    </p>

    <h2>Prestataires techniques</h2>
    <p>
      — <strong>IONOS</strong> (IONOS SARL) : héberge le site et ses données, envoie les e-mails.<br>
      — <strong>Stripe</strong> (Stripe Payments Europe Ltd) : paiements par carte en ligne et remboursements.<br>
      — <strong>Google Fonts</strong> (Google Ireland Ltd) : polices de caractères.<br>
      Les données partagées avec ces prestataires sont détaillées dans la
      <a href="<?= $v->url('privacy') ?>" hreflang="en">politique de confidentialité</a> (en anglais).
    </p>

    <h2>Contact</h2>
    <p>Pour toute question sur ce site, écrivez à <a href="mailto:<?= $mail ?>"><?= $mail ?></a>.</p>
