<?php /** Bandeau final : appel découverte. @var QNH\View $v */ ?>
<section class="cta-band-wrap">
  <div class="wrap">
    <div class="cta-band">
      <div>
        <h2><?= $v->t($v->introUsed ? 'home.final_title_used' : 'home.final_title') ?></h2>
        <p><?= $v->t($v->introUsed ? 'home.final_text_used' : 'home.final_text') ?></p>
      </div>
      <?php [$url, $text] = $v->startCta(); ?>
      <a href="<?= $url ?>" class="btn btn-primary btn-lg"><?= $text ?></a>
    </div>
  </div>
</section>
