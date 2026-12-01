<?php
// Rendu des pages : textes de la langue, liens, échappement. Les gabarits sont dans _app/templates.
declare(strict_types=1);

namespace QNH;

final class View
{
    private array $strings;
    /** @var array<string, string> variables communes à tous les textes ({hourly}, {min}…) */
    private array $vars;
    /** Choix du bandeau de mesure d'audience : 'yes' | 'no' | null (bandeau affiché) */
    public ?string $consent = null;
    /** Thème choisi avec le bouton de l'en-tête : 'light' | 'dark' | null (réglage du système, via theme.js) */
    public ?string $theme = null;
    /** Paiement par carte ouvert (clé Stripe en place) : sinon le site ne promet pas de paiement en ligne */
    public bool $card = false;
    /** Date du jour (« 2026-11-24 »), donnée par l'application */
    public string $today = '';
    /** Élève connecté (compte complet) sur une page publique : l'en-tête le montre. null : personne */
    public ?array $student = null;
    /** Élève connecté qui a déjà eu son appel gratuit : les boutons « appel gratuit » mènent aux séances */
    public bool $introUsed = false;
    /** Adresse de la page affichée (retour après le choix du bandeau) */
    public string $here = '';
    /** Page à ne pas indexer (avis encore vides…) : balise robots noindex, pas de lien canonique */
    public bool $noindex = false;
    public readonly string $assetBase;
    public readonly string $lang;

    public function __construct(
        string $lang,
        public readonly string $page,
        public readonly string $base,       // dossier du site dans l'URL, ex. « /QNH » ou « »
        public readonly array $config,
        public readonly Offer $offer,
        private readonly string $appDir,
        ?string $assetBase = null,   // dossier des fichiers statiques (« /QNH ») quand les pages sont servies ailleurs (racine)
    ) {
        $this->assetBase = $assetBase ?? $base;
        // Tout est en anglais (une seule langue de textes) ; une ancienne réservation marquée « fr » s'affiche en anglais
        $lang = $this->lang = is_file("$appDir/lang/$lang.php") ? $lang : 'en';
        $this->strings = require "$appDir/lang/$lang.php";
        $packs = array_column($offer->packs(), 'hours');
        $last = array_pop($packs);
        $this->vars = [
            'hourly' => Offer::money($offer->hourly(), $lang),
            'lowest' => Offer::money($offer->lowestPerHour(), $lang),
            'min' => (string)$offer->introMinutes(),
            'cancel' => (string)$offer->cancelHours(),
            'packs' => $packs === [] ? (string)$last : implode(', ', $packs) . ' ' . $this->raw('offer.or') . ' ' . $last,
            'email' => $config['contact_email'],
            'hourly2' => Offer::money($offer->hourly() * 2, $lang),
            'hold' => (string)$offer->holdMinutes(),
            'hold_c' => (string)$offer->creditsHoldMinutes(),
        ];
    }

    /** Date d'ouverture des séances payantes en toutes lettres (« 1 February 2027 ») tant qu'elle est à venir, sinon null. */
    public function lessonsStart(): ?string
    {
        $from = $this->offer->lessonsFrom();
        if ($from === null || $from <= $this->today) return null;
        $d = new \DateTimeImmutable($from);
        return $d->format('j') . ' ' . $this->raw('cal.months')[(int)$d->format('n') - 1] . ' ' . $d->format('Y');
    }

    /** Bouton principal [adresse, texte] : l'appel gratuit, ou une séance pour l'élève qui l'a déjà eu. */
    public function startCta(string $label = 'home.cta_intro'): array
    {
        return $this->introUsed ? [$this->url('book') . '?type=lesson', $this->t('account.book')] : [$this->url('book') . '?type=intro', $this->t($label)];
    }

    /** Texte (HTML de confiance) avec variables remplacées. */
    public function t(string $key, array $vars = []): string
    {
        $v = $this->raw($key);
        return is_string($v) ? strtr($v, self::braces($vars + $this->vars)) : $key;
    }

    /** Liste ou tableau de textes (FAQ, étapes…), variables remplacées. */
    public function list(string $key): array
    {
        $v = $this->raw($key);
        if (!is_array($v)) return [];
        $map = self::braces($this->vars);
        array_walk_recursive($v, function (&$s) use ($map) { if (is_string($s)) $s = strtr($s, $map); });
        return $v;
    }

    public function e(string|int|float|null $s): string
    {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function money(float $amount): string { return Offer::money($amount, $this->lang); }

    /** « mercredi 25 novembre 2026 à 18:00 » / « Wednesday 25 November 2026 at 18:00 » */
    public function when(string $start): string
    {
        $d = new \DateTimeImmutable($start);
        return $this->t('cal.when', [
            'day' => $this->raw('cal.days')[(int)$d->format('N') - 1],
            'd' => $d->format('j'),
            'month' => $this->raw('cal.months')[(int)$d->format('n') - 1],
            'y' => $d->format('Y'),
            'time' => $d->format('H:i'),
        ]);
    }

    /** Lien vers une page, dans cette langue (ou une autre), avec ancre éventuelle. */
    public function url(string $page, ?string $lang = null, string $anchor = ''): string
    {
        $p = Routes::path($page, $lang ?? $this->lang);
        return $this->base . '/' . ($p === '' ? '' : $p) . ($anchor !== '' ? "#$anchor" : '');
    }

    /** Ancre d'une section de l'accueil : « #matieres » sur l'accueil, lien complet ailleurs. */
    public function section(string $anchor): string
    {
        return $this->page === 'home' ? "#$anchor" : $this->url('home', null, $anchor);
    }

    public function absolute(string $page, ?string $lang = null): string
    {
        $p = Routes::path($page, $lang ?? $this->lang);
        return rtrim($this->config['site_url'], '/') . '/' . $p;
    }

    /** Fichier statique avec numéro de version (le navigateur recharge après chaque modification). */
    public function asset(string $path): string
    {
        $file = dirname($this->appDir) . '/assets/' . $path;
        $v = is_file($file) ? '?v=' . filemtime($file) : '';
        return $this->assetBase . '/assets/' . $path . $v;
    }

    public function subjects(): array
    {
        $all = require $this->appDir . '/data/subjects.php';
        $i = $this->lang === 'en' ? 2 : 1;
        return array_map(fn($list) => array_map(fn($s) => ['code' => $s[0], 'title' => $s[$i][0], 'desc' => $s[$i][1], 'short' => $s[$i][2] ?? $s[$i][0]], $list), $all);
    }

    /** Bande des matières de l'accueil : pour chaque matière ATPL qui en a, une question tirée au hasard parmi tous les parcours (ordre des matières). */
    public function subjectQuestions(): array
    {
        $byCode = [];
        foreach ($this->data('questions') as $list) foreach ($list as $q) $byCode[$q['code']][] = $q;
        $out = [];
        foreach ($this->subjects()['atpl'] as $s) if (isset($byCode[$s['code']])) $out[$s['code']] = $byCode[$s['code']][array_rand($byCode[$s['code']])];
        return $out;
    }

    /** Fichier de données de _app/data (preuves, questions du jour…). */
    public function data(string $name): array
    {
        return require $this->appDir . "/data/$name.php";
    }

    public function render(string $__tpl, array $__data = []): string
    {
        // Noms internes préfixés : une donnée appelée « template » ou « data » doit arriver telle quelle au gabarit
        $v = $this;
        extract($__data, EXTR_SKIP);
        ob_start();
        require $this->appDir . "/templates/$__tpl.php";
        return (string)ob_get_clean();
    }

    private function raw(string $key): mixed
    {
        $v = $this->strings;
        foreach (explode('.', $key) as $k) {
            if (!is_array($v) || !array_key_exists($k, $v)) return null;
            $v = $v[$k];
        }
        return $v;
    }

    private static function braces(array $vars): array
    {
        $out = [];
        foreach ($vars as $k => $val) $out['{' . $k . '}'] = (string)$val;
        return $out;
    }
}
