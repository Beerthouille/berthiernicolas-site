<?php
// Preuves affichées sur l'accueil. Tout bloc vide reste caché : le site n'affiche rien d'inventé.
// À remplir par Nicolas, uniquement avec du vrai.
declare(strict_types=1);

return [
    // Matières réussies à l'examen (Austro Control) : code => [note en %, mois 'AAAA-MM'].
    // Dès qu'une matière est listée, les autres matières ATPL s'affichent « bientôt ».
    // Exemple : '031' => [94, '2026-06'],
    'results' => [
    ],

    // Avis d'élèves (5 avant le lancement) : prénom, école, matière, résultat, texte.
    // 'near' place l'avis à côté d'une section : 'hero', 'method', 'pricing' ou 'about'.
    // Exemple : ['first' => 'Léa', 'school' => 'FlyBy', 'subject' => '031', 'outcome' => 'Réussi, 92 %', 'text' => ['en' => '…'], 'near' => 'hero'],
    'reviews' => [
    ],

    // Vidéo de 60–90 s (fichier .mp4 dans assets/video/, servi par le site : pas de lecteur tiers) et son image d'aperçu.
    'video' => null,          // ex. 'video/nicolas-031.mp4'
    'video_poster' => null,   // ex. 'img/video-poster.jpg'

    // Portrait (yeux visibles, fond neutre). null : la photo actuelle reste en place.
    'portrait' => null,       // ex. 'img/portrait.jpg'

    // Contact direct, avec le délai de réponse annoncé. null : non affiché.
    'whatsapp' => null,       // ex. '+34600000000' (format international, sans espaces)
    'reply_hours' => 24,
];
