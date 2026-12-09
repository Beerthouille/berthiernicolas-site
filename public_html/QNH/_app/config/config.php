<?php
// Réglages du site. Pour le futur domaine : changer site_url (les liens internes suivent le dossier).
declare(strict_types=1);

return [
    'name' => 'QNH Formation',
    // Adresse publique absolue des pages (liens canoniques, e-mails) : la racine du domaine depuis le 29 nov. 2026
    'site_url' => 'https://berthiernicolas.fr',
    // Dossier où vivent les fichiers (assets), l'admin et l'API (webhook Stripe) : /admin appartient au site principal
    'app_url' => 'https://berthiernicolas.fr/QNH',
    // Adresse de contact affichée et adresse de réponse des e-mails aux élèves
    'contact_email' => 'contact@berthiernicolas.fr',
    // Identité légale (comme https://berthiernicolas.fr/mentions-legales). siret : null tant qu'il n'est pas attribué
    'company' => 'BERTHIER FLIGHT DIGITAL',
    'siret' => null,
    // Médiateur de la consommation (obligatoire en France, art. L612-1) : nom, adresse et site, en HTML. null : texte d'attente dans les CGV
    'mediator' => null,
    // Adresse publique de l'entreprise. null : non affichée (choix de Nicolas, 24 nov. 2026). En droit français, elle est
    // obligatoire pour vendre en ligne (mentions légales, CGV, formulaire de rétractation) : à remettre, par exemple une
    // adresse de domiciliation. Toutes les pages la reprennent d'ici.
    'address' => null,
    // Heures affichées et réservées : heure de Paris (même heure qu'à Madrid / Burgos)
    'timezone' => 'Europe/Paris',
    // Expéditeur des e-mails (adresse du domaine qui envoie : à changer avec le futur domaine)
    'mail_from' => 'contact@berthiernicolas.fr',
    'mail_name' => 'QNH Formation',
    // Qui reçoit les nouvelles réservations (et le code de connexion à l'admin). La vraie adresse est dans
    // admin_path.php (hors git) : 'notify_email' => '…' ; celle-ci ne sert que si elle manque
    'notify_email' => 'contact@berthiernicolas.fr',
    // Connexion à l'admin : compte Firebase de Nicolas (projet qnh-classes, comme Navlog et l'admin du site).
    // Clé publique (déjà dans les pages du site) ; seul cet UID est accepté. Sur un autre domaine, ajouter
    // ce domaine aux référents autorisés de la clé (console Google Cloud), sinon Firebase refuse.
    'firebase_api_key' => 'AIzaSyBR6GBbG7f_CuM0VhHVGcoubwGQfxl75GY',
    'admin_uid' => 'sqMAwEgAVLeB916rF6sy8gd8DAB3',
];
