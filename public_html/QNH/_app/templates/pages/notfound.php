<?php /** @var QNH\View $v */ ?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('notfound.title') ?></h1>
    <p class="lead"><?= $v->t('notfound.lead') ?></p>
    <a href="<?= $v->url('home') ?>" class="btn btn-primary"><?= $v->t('notfound.back') ?></a>
  </div>
</section>
