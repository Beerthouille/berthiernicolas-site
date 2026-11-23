<?php
// Réglages du site. Pour le futur domaine : changer site_url (les liens internes suivent le dossier).
declare(strict_types=1);

return [
    'name' => 'QNH Formation',
    // Adresse publique absolue (images de partage, liens canoniques)
    'site_url' => 'https://berthiernicolas.fr/QNH',
    // Adresse de contact affichée (déjà publique dans les mentions légales)
    'contact_email' => 'contact@berthiernicolas.fr',
    // Heures affichées et réservées : heure de Paris (même heure qu'à Madrid / Burgos)
    'timezone' => 'Europe/Paris',
    // Expéditeur des e-mails (adresse du domaine qui envoie : à changer avec le futur domaine)
    'mail_from' => 'contact@berthiernicolas.fr',
    'mail_name' => 'QNH Formation',
    // Qui reçoit les nouvelles réservations (et le code de connexion à l'admin)
    'notify_email' => 'contact@berthiernicolas.fr',
    // Connexion à l'admin : compte Firebase de Nicolas (projet qnh-classes, comme Navlog et l'admin du site).
    // Clé publique (déjà dans les pages du site) ; seul cet UID est accepté. Sur un autre domaine, ajouter
    // ce domaine aux référents autorisés de la clé (console Google Cloud), sinon Firebase refuse.
    'firebase_api_key' => 'AIzaSyBR6GBbG7f_CuM0VhHVGcoubwGQfxl75GY',
    'admin_uid' => 'sqMAwEgAVLeB916rF6sy8gd8DAB3',
];
