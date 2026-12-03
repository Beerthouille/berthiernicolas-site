<?php
// L'offre affichée sur le site (et, à partir de la phase 3, celle facturée).
// Choisie avec Nicolas le 23 nov. 2026.
declare(strict_types=1);

return [
    'currency' => 'EUR',
    'hourly' => 30,                 // € par heure, séance à l'unité
    'durations' => [1, 2],          // heures réservables par séance
    'intro_minutes' => 20,          // appel découverte, gratuit
    // Heures à la carte : l'élève choisit de « min » à « max » heures ; prix de l'heure selon la quantité
    // (à partir de « from » heures => « rate » € / h). Modifiable dans Admin → Réglages.
    'custom' => ['min' => 1, 'max' => 150, 'tiers' => [
        ['from' => 1, 'rate' => 30],
        ['from' => 5, 'rate' => 28],
        ['from' => 10, 'rate' => 27],
        ['from' => 50, 'rate' => 25],
    ]],
    'packs' => [                    // heures => prix total en €
        ['hours' => 5, 'price' => 140],
        ['hours' => 10, 'price' => 270],
    ],
    // Séances payantes réservables à partir de cette date (avant : seulement l'appel gratuit). Tant qu'elle est à venir,
    // les N jours de réservation à l'avance comptent à partir d'elle. null : pas de date de début.
    'lessons_from' => '2027-02-01',
    'cancel_hours' => 24,           // annulation ou report gratuit jusqu'à N heures avant
    'siepa' => ['before' => 90, 'after' => 90],   // vols SIEPA : minutes bloquées avant et après (réglables dans l'admin)
    'booking' => [
        'step' => 5,                // heures de début possibles toutes les N minutes (5 : quasiment libre)
        'min_notice_hours' => 12,   // pas de réservation à moins de N heures
        'horizon_days' => 60,       // réservable jusqu'à N jours à l'avance
        'buffer_minutes' => 15,     // pause de Nicolas après chaque réservation (séance ou appel découverte)
        'hold_minutes' => 35,       // créneau bloqué pendant le paiement par carte (session Stripe de 31 min)
        'credits_hold_minutes' => 20, // créneau bloqué le temps de saisir le code reçu par e-mail
    ],
];
