<?php
// Adresses du site, en français et en anglais, et redirections des anciennes pages .html.
declare(strict_types=1);

namespace QNH;

final class Routes
{
    /** page => [en => chemin] (sans le dossier du site). Site en anglais uniquement depuis le 23 nov. 2026. */
    public const PAGES = [
        'home' => ['en' => ''],
        'pricing' => ['en' => 'pricing'],
        'book' => ['en' => 'book'],
        'book_done' => ['en' => 'book/confirmation'],
        'packs' => ['en' => 'packs'],
        'pack_done' => ['en' => 'packs/confirmation'],
        'account' => ['en' => 'account'],
        'account_move' => ['en' => 'account/move'],
        'account_receipt' => ['en' => 'account/receipt'],
        'account_flight' => ['en' => 'account/flight'],
        'account_verify' => ['en' => 'account/verify'],
        'account_profile' => ['en' => 'account/details'],
        'legal' => ['en' => 'legal-notice'],
        'legal_fr' => ['en' => 'mentions-legales'],   // version française qui fait foi (berthiernicolas.fr/mentions-legales)
        'terms' => ['en' => 'terms'],
        'privacy' => ['en' => 'privacy'],
        'review' => ['en' => 'reviews'],
        'news_unsubscribe' => ['en' => 'newsletter/unsubscribe'],
    ];

    /** Anciennes adresses (version française, puis anglaise sous « en/ ») => page : redirigées, paramètres gardés
     *  (liens des e-mails déjà envoyés, retours de paiement Stripe en cours). */
    public const OLD = [
        'tarifs' => 'pricing', 'reserver' => 'book', 'reserver/confirmation' => 'book_done', 'packs/confirmation' => 'pack_done',
        'espace' => 'account', 'espace/deplacer' => 'account_move', 'espace/recu' => 'account_receipt', 'espace/vol' => 'account_flight',
        'espace/compte' => 'account_profile', 'cgv' => 'terms', 'confidentialite' => 'privacy',
        'en' => 'home', 'en/pricing' => 'pricing', 'en/book' => 'book', 'en/book/confirmation' => 'book_done', 'en/packs' => 'packs',
        'en/packs/confirmation' => 'pack_done', 'en/account' => 'account', 'en/account/move' => 'account_move',
        'en/account/receipt' => 'account_receipt', 'en/account/flight' => 'account_flight', 'en/account/details' => 'account_profile',
        'en/legal-notice' => 'legal', 'en/terms' => 'terms', 'en/privacy' => 'privacy',
        // site statique d'avant
        'index.html' => 'home', 'index.php' => 'home', 'mentions-legales.html' => 'legal_fr', 'legal-notice.html' => 'legal',
        'cgv.html' => 'terms', 'terms-of-sale.html' => 'terms', 'confidentialite.html' => 'privacy', 'privacy-policy.html' => 'privacy',
        'portail.html' => 'account',
    ];

    /** Premier segment de l'adresse de l'admin. Secret en ligne (config/admin_path.php, hors git) : « /QNH/admin » est
     *  alors une page introuvable comme une autre, pour ne pas montrer aux curieux qu'une connexion existe. */
    public static string $admin = 'admin';

    /** Pages hors du site public, restées sous /QNH : administration et API */
    public const SPECIAL = [
        'admin' => 'admin',
        'admin_availability' => 'admin/availability',
        'admin_logout' => 'admin/logout',
        'admin_messages' => 'admin/messages',
        'admin_students' => 'admin/students',
        'admin_move' => 'admin/move',
        'admin_settings' => 'admin/settings',
        'admin_audience' => 'admin/audience',
        'admin_reviews' => 'admin/reviews',
        'admin_newsletter' => 'admin/newsletter',
        'slots' => 'api/creneaux',
        'agenda' => 'api/agenda',
        'stripe' => 'api/stripe',
        'consent' => 'api/consentement',
    ];

    /**
     * Chemin relatif au dossier du site (« », « pricing », « book/ »…) =>
     * ['page' => id, 'lang' => en|fr] ou ['redirect' => [id, 'en']] ou ['page' => 'notfound', 'lang' => 'en'].
     */
    public static function resolve(string $path, array $query = []): array
    {
        $path = trim($path, '/');
        $first = explode('/', $path)[0];
        if (self::$admin !== 'admin' && $first === 'admin') return ['page' => 'notfound', 'lang' => 'en'];
        if ($first === self::$admin) $path = 'admin' . substr($path, strlen(self::$admin));
        foreach (self::PAGES as $page => $paths) {
            if ($paths['en'] === $path) return ['page' => $page, 'lang' => 'en'];
        }
        if (isset(self::OLD[$path])) return ['redirect' => [self::OLD[$path], 'en']];
        $special = array_search($path, self::SPECIAL, true);
        if ($special !== false) return ['page' => $special, 'lang' => 'en'];
        return ['page' => 'notfound', 'lang' => 'en'];
    }

    /** La langue ne change plus l'adresse (gardée en paramètre pour les appels existants). */
    public static function path(string $page, string $lang = 'en'): string
    {
        $p = self::PAGES[$page]['en'] ?? self::SPECIAL[$page] ?? '';
        return str_starts_with($page, 'admin') ? self::$admin . substr($p, 5) : $p;
    }
}
