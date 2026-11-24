<?php
/** Note moyenne et nombre d'avis, ou rien s'il n'y en a pas. @var QNH\View $v @var list<array> $reviews */
$n = count($reviews);
if ($n === 0) return;
$avg = number_format(array_sum(array_column($reviews, 'rating')) / $n, 1);
?>
<p class="reviews-summary"><span class="stars" aria-hidden="true">★</span> <?= $v->t($n === 1 ? 'reviews.summary_one' : 'reviews.summary_many', ['avg' => $avg, 'n' => (string)$n]) ?></p>
