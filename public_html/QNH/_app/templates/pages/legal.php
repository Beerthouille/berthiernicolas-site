<?php /** Mentions légales, CGV, confidentialité. @var QNH\View $v */ ?>
<section class="page-head page-head-short">
  <div class="wrap">
    <h1><?= $v->t('legalpages.' . $v->page) ?></h1>
  </div>
</section>
<section class="legal-body">
  <div class="wrap">
    <div class="prose">
      <?php require __DIR__ . "/../legal/{$v->lang}/{$v->page}.php"; ?>
    </div>
  </div>
</section>
