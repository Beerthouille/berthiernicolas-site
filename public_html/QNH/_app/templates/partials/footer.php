<?php
/** @var QNH\View $v */
$proof = $v->data('proof');
$mail = $v->config['contact_email'];
?>
<footer>
  <div class="wrap">
    <div class="footer-grid">
      <div class="footer-brand">
        <a href="<?= $v->url('home') ?>" class="logo" aria-label="QNH Formation"><?= $v->render('partials/mark') ?><span class="logo-word">Formation</span></a>
        <p><?= $v->t('footer.tag') ?></p>
      </div>
      <div>
        <h2 class="footer-h"><?= $v->t('footer.contact') ?></h2>
        <ul>
          <li><a href="mailto:<?= $v->e($mail) ?>"><?= $v->e($mail) ?></a></li>
          <?php if ($proof['whatsapp']): ?><li><a href="https://wa.me/<?= $v->e(ltrim($proof['whatsapp'], '+')) ?>" rel="noopener"><?= $v->t('footer.whatsapp') ?></a></li><?php endif; ?>
          <li class="footer-note"><?= $v->t('footer.reply', ['n' => (string)(int)$proof['reply_hours']]) ?></li>
        </ul>
      </div>
      <div>
        <h2 class="footer-h"><?= $v->t('footer.nav') ?></h2>
        <ul>
          <li><a href="<?= $v->section('method') ?>"><?= $v->t('nav.method') ?></a></li>
          <li><a href="<?= $v->section('subjects') ?>"><?= $v->t('nav.subjects') ?></a></li>
          <li><a href="<?= $v->url('pricing') ?>"><?= $v->t('nav.pricing') ?></a></li>
          <li><a href="<?= $v->url('packs') ?>"><?= $v->t('nav.packs') ?></a></li>
          <li><a href="<?= $v->url('review') ?>"><?= $v->t('nav.reviews') ?></a></li>
          <li><a href="<?= $v->section('about') ?>"><?= $v->t('nav.about') ?></a></li>
          <li><a href="<?= $v->url('book') ?>"><?= $v->t('nav.book') ?></a></li>
          <li><a href="<?= $v->url('account') ?>"><?= $v->t('nav.account') ?></a></li>
        </ul>
      </div>
      <div>
        <h2 class="footer-h"><?= $v->t('footer.info') ?></h2>
        <ul>
          <li><a href="<?= $v->url('legal') ?>"><?= $v->t('footer.legal') ?></a></li>
          <li><a href="<?= $v->url('terms') ?>"><?= $v->t('footer.terms') ?></a></li>
          <li><a href="<?= $v->url('privacy') ?>"><?= $v->t('footer.privacy') ?></a></li>
          <?php if ($v->consent !== null): ?>
          <li>
            <form method="post" action="<?= $v->url('consent') ?>" class="footer-form">
              <input type="hidden" name="back" value="<?= $v->e($v->here) ?>">
              <button type="submit" name="choice" value="reset" class="footer-link"><?= $v->t('consent.change') ?></button>
            </form>
          </li>
          <?php endif; ?>
          <li><a href="https://berthiernicolas.fr/navlog/"><?= $v->t('footer.tools') ?>: <?= $v->t('footer.navlog') ?></a></li>
        </ul>
      </div>
    </div>
    <div class="footer-base">
      <span>© <?= date('Y') ?> <?= $v->e($v->config['name']) ?></span>
    </div>
  </div>
</footer>
