<?php
// Copier ce fichier en « secrets.php » (même dossier) et le remplir. secrets.php ne doit jamais être
// partagé ni envoyé ailleurs que sur le serveur ; sans lui, le paiement par carte est désactivé.
declare(strict_types=1);

return [
    // dashboard.stripe.com > Développeurs > Clés API : « sk_test_… » pour les essais, « sk_live_… » en vrai.
    // La clé de test doit venir du compte principal, pas d'un « sandbox » (comme pour Navlog).
    'stripe_secret' => '',
    // dashboard.stripe.com > Développeurs > Webhooks > Ajouter un endpoint :
    //   URL : https://<site>/api/stripe   événements : checkout.session.completed, checkout.session.expired
    // puis copier le « Signing secret » (« whsec_… »).
    'stripe_webhook_secret' => '',
    // Lien « vols » de calsiepa (https://…/calsiepa/feed.php?t=…&type=flights) : les vols SIEPA ferment
    // les créneaux tout seuls. Vide = pas d'import.
    'siepa_feed' => '',
];
