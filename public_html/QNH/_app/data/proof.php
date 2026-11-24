<?php
// Preuves affichées sur l'accueil. Tout bloc vide reste caché : le site n'affiche rien d'inventé.
// À remplir par Nicolas, uniquement avec du vrai.
declare(strict_types=1);

return [
    // Examens théoriques ATPL : les 13 matières réussies, moyenne générale en %. null : rien d'affiché.
    'atpl_average' => 90.2,

    // Vidéo de 60–90 s (fichier .mp4 dans assets/video/, servi par le site : pas de lecteur tiers) et son image d'aperçu.
    'video' => null,          // ex. 'video/nicolas-031.mp4'
    'video_poster' => null,   // ex. 'img/video-poster.jpg'

    // Portrait (yeux visibles, fond neutre). null : la photo actuelle reste en place.
    'portrait' => null,       // ex. 'img/portrait.jpg'

    // Contact direct, avec le délai de réponse annoncé. null : non affiché.
    'whatsapp' => null,       // ex. '+34600000000' (format international, sans espaces)
    'reply_hours' => 24,
];
