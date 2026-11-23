<?php /** Bandeau final : appel découverte. @var QNH\View $v */ ?>
<section class="cta-band-wrap">
  <div class="wrap">
    <div class="cta-band">
      <div>
        <h2><?= $v->t('home.final_title') ?></h2>
        <p><?= $v->t('home.final_text') ?></p>
      </div>
      <a href="<?= $v->url('book') ?>?type=intro" class="btn btn-primary btn-lg"><?= $v->t('home.cta_intro') ?></a>
    </div>
  </div>
</section>
