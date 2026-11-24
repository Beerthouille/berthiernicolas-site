<?php
/** @var QNH\View $v */
$o = $v->offer;
$subjects = $v->subjects();
$proof = $v->data('proof');
$questions = $v->data('questions');
$results = $proof['results'];
$tracks = $v->list('home.tracks');
$firstTrack = array_key_first($tracks);   // ATPL first: the main subject
$letters = ['A', 'B', 'C', 'D'];
$months = $v->list('cal.months');
// Avis placés à côté de la section qu'ils appuient ('proof' par défaut : bandeau de preuves)
$reviews = fn(string $near) => array_values(array_filter($proof['reviews'], fn($r) => ($r['near'] ?? 'proof') === $near));
$quote = function (array $r) use ($v): string {
    return '<figure class="review"><blockquote><p>' . $v->e($r['text'][$v->lang] ?? reset($r['text'])) . '</p></blockquote>'
        . '<figcaption><strong>' . $v->e($r['first']) . '</strong>, ' . $v->e(implode(', ', array_filter([$r['school'] ?? '', $r['subject'] ?? '', $r['outcome'] ?? '']))) . '</figcaption></figure>';
};
$monthText = function (string $ym) use ($months): string { [$y, $m] = explode('-', $ym); return $months[(int)$m - 1] . ' ' . $y; };
$faq = $v->list('home.faq');
array_splice($faq, 4, 0, [$v->list('home.faq_pay')[$v->card ? 0 : 1]]);
$media = $proof['portrait'] ?? null;

// Données structurées : la personne, le service et ses prix, la FAQ
$site = rtrim($v->config['site_url'], '/');
$offers = [['@type' => 'Offer', 'name' => strip_tags($v->t('offer.intro_name')), 'price' => 0, 'priceCurrency' => 'EUR']];
foreach ($o->durations() as $h) $offers[] = ['@type' => 'Offer', 'name' => strip_tags($v->t('pricing.row_lesson' . $h)), 'price' => $o->hourly() * $h, 'priceCurrency' => 'EUR'];
foreach ($o->packs() as $p) $offers[] = ['@type' => 'Offer', 'name' => strip_tags($v->t('pricing.row_pack', ['hours' => $p['hours']])), 'price' => $p['price'], 'priceCurrency' => 'EUR'];
$ld = [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'Person', '@id' => "$site/#nicolas", 'name' => 'Nicolas Berthier', 'jobTitle' => strip_tags($v->t('home.about_role')), 'url' => $site . '/'],
        ['@type' => 'Service', 'name' => $v->config['name'], 'serviceType' => strip_tags($v->t('meta.home_title')), 'provider' => ['@id' => "$site/#nicolas"],
            'areaServed' => 'Online', 'availableLanguage' => ['fr', 'en'], 'offers' => $offers],
        ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => strip_tags($f[0]), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags($f[1])]], $faq)],
    ],
];
?>
<section class="hero" id="top">
  <div class="wrap hero-grid">
    <div class="hero-copy">
      <h1><?= $v->t('home.title') ?></h1>
      <p class="lead"><?= $v->t('home.lead') ?></p>

      <div class="track-switch" id="trackSwitch" hidden>
        <span class="track-label" id="trackLabel"><?= $v->t('home.track_label') ?></span>
        <div class="seg" role="group" aria-labelledby="trackLabel">
          <?php foreach ($tracks as $key => [$label]): ?>
          <button type="button" class="seg-btn<?= $key === $firstTrack ? ' active' : '' ?>" data-track="<?= $key ?>" aria-pressed="<?= $key === $firstTrack ? 'true' : 'false' ?>"><?= $label ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php foreach ($tracks as $key => [, $text]): ?>
      <p class="track-text" data-track="<?= $key ?>"<?= $key === $firstTrack ? '' : ' hidden' ?>><?= $text ?></p>
      <?php endforeach; ?>

      <div class="hero-cta">
        <a href="<?= $v->url('book') ?>?type=intro" class="btn btn-primary btn-lg"><?= $v->t('home.cta_intro') ?></a>
      </div>
      <p class="hero-note"><?= $v->t('home.cta_intro_note') ?></p>
      <p class="hero-facts"><?= $v->t('home.facts') ?></p>
      <?php if ($results): ?>
      <p class="hero-proof"><?php foreach ($results as $code => [$score]): ?><span><?= $v->e($code) ?> <strong><?= (int)$score ?> %</strong></span><?php endforeach; ?></p>
      <?php endif; ?>
      <?php foreach (array_slice($reviews('hero'), 0, 1) as $r): ?><?= $quote($r) ?><?php endforeach; ?>
    </div>

    <div class="hero-quiz">
      <?php foreach ($questions as $key => $q): $t = $q[$v->lang]; ?>
      <form class="quiz panel" data-track="<?= $key ?>" data-answer="<?= (int)$q['answer'] ?>"<?= $key === $firstTrack ? '' : ' hidden' ?> aria-labelledby="quiz-<?= $key ?>">
        <p class="quiz-label"><?= $v->t('home.quiz_label') ?></p>
        <h2 class="quiz-head" id="quiz-<?= $key ?>"><?= $v->t('home.quiz_head', ['code' => $v->e($q['code']), 'subject' => $v->e($t['subject'])]) ?></h2>
        <fieldset class="quiz-options">
          <legend class="quiz-q"><?= $v->e($t['q']) ?></legend>
          <?php foreach ($t['options'] as $i => $opt): ?>
          <label class="quiz-option">
            <input type="radio" name="q-<?= $key ?>" value="<?= $i ?>">
            <span class="quiz-letter" aria-hidden="true"><?= $letters[$i] ?></span>
            <span class="quiz-text"><?= $v->e($opt) ?></span>
          </label>
          <?php endforeach; ?>
        </fieldset>
        <p class="quiz-result" role="status" aria-live="polite"></p>
        <details class="quiz-why">
          <summary><?= $v->t('home.quiz_show') ?></summary>
          <div class="quiz-why-body">
            <p class="quiz-answer" data-right="<?= $v->e(strip_tags($v->t('home.quiz_right'))) ?>" data-wrong="<?= $v->e(strip_tags($v->t('home.quiz_wrong'))) ?>"><strong><?= $letters[$q['answer']] ?>. <?= $v->e($t['options'][$q['answer']]) ?></strong></p>
            <h3><?= $v->t('home.quiz_why') ?></h3>
            <p><?= $v->e($t['why']) ?></p>
            <p class="quiz-more"><?= $v->t('home.quiz_more') ?></p>
            <a href="<?= $v->url('book') ?>?type=intro" class="btn btn-secondary"><?= $v->t('home.cta_intro') ?></a>
          </div>
        </details>
      </form>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($results || $reviews('proof')): ?>
<section id="proof" class="proof-band">
  <div class="wrap">
    <?php if ($results): ?>
    <div class="section-head">
      <h2><?= $v->t('home.results_title') ?></h2>
      <p class="lead"><?= $v->t('home.results_lead') ?></p>
    </div>
    <ul class="results">
      <?php foreach ($results as $code => [$score, $month]):
          $s = current(array_filter($subjects['atpl'], fn($x) => $x['code'] === (string)$code)) ?: current(array_filter($subjects['ppl'], fn($x) => $x['code'] === (string)$code)); ?>
      <li>
        <span class="result-score"><?= (int)$score ?> %</span>
        <span class="result-name"><?= $v->e($code) ?> <?= $s ? $v->e($s['title']) : '' ?></span>
        <span class="result-month"><?= $v->t('home.results_month', ['month' => $v->e($monthText($month))]) ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if ($reviews('proof')): ?>
    <h2 class="reviews-title"><?= $v->t('home.reviews_title') ?></h2>
    <div class="reviews"><?php foreach (array_slice($reviews('proof'), 0, 2) as $r): ?><?= $quote($r) ?><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section id="method">
  <div class="wrap">
    <div class="section-head">
      <h2><?= $v->t('home.method_title') ?></h2>
    </div>
    <ol class="steps-3">
      <?php foreach ($v->list('home.steps') as $i => [$title, $text]): ?>
      <li>
        <span class="step-n" aria-hidden="true"><?= $i + 1 ?></span>
        <h3><?= $title ?></h3>
        <p><?= $text ?></p>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php foreach ($reviews('method') as $r): ?><?= $quote($r) ?><?php endforeach; ?>
  </div>
</section>

<section id="subjects" class="tinted">
  <div class="wrap">
    <div class="section-head">
      <h2><?= $v->t('home.subjects_title', ['ppl' => (string)count($subjects['ppl']), 'atpl' => (string)count($subjects['atpl'])]) ?></h2>
      <p class="lead"><?= $v->t('home.subjects_note') ?></p>
    </div>
    <div class="subjects-bar" id="subjectsBar" hidden>
      <div class="seg" id="subjectSwitch" role="group" aria-label="<?= $v->e(strip_tags($v->t('nav.subjects'))) ?>">
        <?php foreach (['atpl', 'ppl'] as $i => $track): ?>
        <button type="button" class="seg-btn<?= $i === 0 ? ' active' : '' ?>" data-track="<?= $track ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>"><?= $v->t("subjects.$track") ?></button>
        <?php endforeach; ?>
      </div>
      <div class="subject-search">
        <label for="subjectSearch"><?= $v->t('home.subjects_search') ?></label>
        <input type="search" class="input" id="subjectSearch" placeholder="<?= $v->e(strip_tags($v->t('home.subjects_search_ph'))) ?>" autocomplete="off">
      </div>
    </div>
    <?php foreach (['atpl', 'ppl'] as $track): ?>
    <div class="subject-group" data-track="<?= $track ?>">
      <h3 class="subject-group-title"><?= $v->t("subjects.$track") ?></h3>
      <ul class="subject-list">
        <?php foreach ($subjects[$track] as $s): $r = $results[$s['code']] ?? null; ?>
        <li class="subject" data-search="<?= $v->e(mb_strtolower($s['code'] . ' ' . $s['title'] . ' ' . $s['desc'])) ?>">
          <span class="subject-code"><?= $v->e($s['code']) ?></span>
          <div>
            <h4><?= $v->e($s['title']) ?></h4>
            <p><?= $v->e($s['desc']) ?></p>
          </div>
          <?php if ($r): ?><span class="status status-ok"><?= $v->t('home.subjects_passed', ['score' => (string)(int)$r[0]]) ?></span>
          <?php elseif ($results && $track === 'atpl'): ?><span class="status"><?= $v->t('home.subjects_soon') ?></span><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endforeach; ?>
    <p class="subjects-none" id="subjectsNone" hidden><?= $v->t('home.subjects_none') ?></p>
  </div>
</section>

<section id="pricing">
  <div class="wrap">
    <div class="section-head">
      <h2><?= $v->t('home.pricing_title') ?></h2>
    </div>
    <?= $v->render('partials/price-table') ?>
    <p class="more-link"><a href="<?= $v->url('pricing') ?>"><?= $v->t('home.pricing_link') ?></a></p>
    <?php foreach ($reviews('pricing') as $r): ?><?= $quote($r) ?><?php endforeach; ?>
  </div>
</section>

<section id="about" class="tinted">
  <div class="wrap about-grid">
    <figure class="about-media">
      <?php if ($proof['video']): ?>
      <video controls preload="none" playsinline width="720" height="960"<?= $proof['video_poster'] ? ' poster="' . $v->asset($proof['video_poster']) . '"' : '' ?> aria-label="<?= $v->e(strip_tags($v->t('home.about_video'))) ?>">
        <source src="<?= $v->asset($proof['video']) ?>" type="video/mp4">
      </video>
      <?php else: ?>
      <img src="<?= $v->asset($media ?? 'img/photo.jpg') ?>" alt="<?= $v->t($media ? 'home.about_portrait_alt' : 'home.about_photo_alt') ?>" width="720" height="960" loading="lazy" decoding="async">
      <?php endif; ?>
    </figure>
    <div class="about-text">
      <h2><?= $v->t('home.about_title') ?></h2>
      <p class="about-role"><?= $v->t('home.about_role') ?></p>
      <?php foreach ($v->list('home.about_p') as $p): ?><p><?= $p ?></p><?php endforeach; ?>
      <?php foreach ($reviews('about') as $r): ?><?= $quote($r) ?><?php endforeach; ?>
    </div>
  </div>
</section>

<section id="faq">
  <div class="wrap">
    <div class="section-head">
      <h2><?= $v->t('home.faq_title') ?></h2>
    </div>
    <div class="faq">
      <?php foreach ($faq as [$q, $a]): ?>
      <details>
        <summary><?= $q ?></summary>
        <div class="faq-a"><p><?= $a ?></p></div>
      </details>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?= $v->render('partials/cta') ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
