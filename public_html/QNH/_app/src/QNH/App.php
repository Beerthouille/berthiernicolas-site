<?php
// Point d'entrée : trouve la page, traite les formulaires (réservation, paiement, packs, admin), répond.
// Réponse = [statut, en-têtes, corps], ce qui rend tout testable sans serveur.
declare(strict_types=1);

namespace QNH;

final class App
{
    private const TEMPLATES = [
        'home' => 'pages/home',
        'pricing' => 'pages/pricing',
        'book' => 'pages/book',
        'book_done' => 'pages/book_done',
        'packs' => 'pages/packs',
        'pack_done' => 'pages/pack_done',
        'legal' => 'pages/legal',
        'legal_fr' => 'pages/legal',
        'terms' => 'pages/legal',
        'privacy' => 'pages/legal',
        'review' => 'pages/review',
        'news_unsubscribe' => 'pages/unsubscribe',
        'notfound' => 'pages/notfound',
    ];

    private readonly array $offer;
    private readonly \DateTimeZone $tz;
    private readonly Store $store;
    private readonly string $sessionDir;   // sessions gardées 30 jours, hors du dossier partagé du serveur
    private readonly Bookings $bookings;
    private readonly RateLimit $limit;
    private readonly Payments $payments;
    private readonly Notices $notices;
    private readonly Messages $messages;
    private readonly Reviews $reviews;
    private ?Session $studentSession = null;
    private readonly Firebase $firebase;
    private readonly Flights $flights;
    private readonly Siepa $siepa;
    private readonly Accounts $accounts;
    private readonly Tracker $tracker;
    /** @var \Closure(): \DateTimeImmutable */
    private readonly \Closure $clock;
    /** Dossier d'index.php dans l'URL de la requête en cours (« /QNH » en ligne) : les fichiers de assets/ y sont */
    private string $dir = '';

    public function __construct(
        private readonly array $config,
        array $offer,
        private readonly string $appDir,
        ?string $varDir = null,
        private ?Session $session = null,
        ?Mailer $mailer = null,
        ?\Closure $clock = null,
        array $secrets = [],
        ?Stripe $stripe = null,
        ?Firebase $firebase = null,
    ) {
        $admin = (string)($secrets['admin_path'] ?? '');
        Routes::$admin = preg_match('/^[a-z0-9-]{8,64}$/', $admin) ? $admin : 'admin';
        $this->firebase = $firebase ?? new Firebase((string)($config['firebase_api_key'] ?? ''), (string)($config['admin_uid'] ?? ''),
            preg_replace('~^(https?://[^/]+).*$~', '$1/', $config['site_url']));
        $varDir ??= "$appDir/var";
        $this->tz = new \DateTimeZone($config['timezone']);
        $this->store = new Store($varDir);
        $this->sessionDir = "$varDir/sessions";
        $offer = Settings::apply($offer, $this->store->read('settings'));   // réglages modifiés dans l'admin
        $this->offer = $offer;
        $this->bookings = new Bookings($this->store, $offer, require "$appDir/data/subjects.php", $this->tz);
        $this->limit = new RateLimit($this->store);
        $this->clock = $clock ?? fn() => new \DateTimeImmutable('now', $this->tz);
        // Serveur local et tests : e-mails écrits dans var/outbox au lieu d'être envoyés
        $mailer ??= new Mailer($config['mail_from'], $config['mail_name'], in_array(PHP_SAPI, ['cli', 'cli-server'], true) ? "$varDir/outbox" : null);
        // Every email in English, even for bookings saved in French before the site went English-only
        $this->notices = new Notices($mailer, $config, fn(string $lang) => $this->view('en', 'book', rtrim((string)parse_url($config['site_url'], PHP_URL_PATH), '/')));
        $stripe ??= new Stripe((string)($secrets['stripe_secret'] ?? ''), (string)($secrets['stripe_webhook_secret'] ?? ''));
        $this->payments = new Payments($this->bookings, $this->store, new Credits($this->store), $stripe, $this->notices, $offer);
        $this->messages = new Messages($this->store);
        $this->reviews = new Reviews($this->store);
        $this->accounts = new Accounts($this->store);
        $this->tracker = new Tracker("$varDir/analytics");
        $this->flights = new Flights($this->bookings, $this->payments, $this->notices, $this->store, $this->tz);
        $this->siepa = new Siepa($this->store, $this->bookings, $this->notices, (string)($secrets['siepa_feed'] ?? ''), $this->tz);
        $this->studentSession = $session;        // tests : une session en mémoire pour tout
    }

    public function bookings(): Bookings { return $this->bookings; }
    public function payments(): Payments { return $this->payments; }
    public function flights(): Flights { return $this->flights; }
    public function siepa(): Siepa { return $this->siepa; }

    /**
     * Tâches de fond, après la réponse (le visiteur n'attend pas) et par tools/cron.php : rappels de séance d'abord,
     * puis vols SIEPA (lus au plus toutes les 20 min, jusqu'à 90 s d'attente). Une tâche en échec n'empêche pas l'autre.
     */
    public function afterResponse(): void
    {
        $now = ($this->clock)();
        try {
            foreach ($this->bookings->claimReminders($now) as $r) $this->notices->reminder($r['booking'], $r['kind']);
        } catch (\Throwable $e) {
            error_log('QNH rappels : ' . $e->getMessage());
        }
        try {
            $this->siepa->refresh($now);
        } catch (\Throwable $e) {
            error_log('QNH SIEPA : ' . $e->getMessage());
        }
    }
    public function accounts(): Accounts { return $this->accounts; }
    public function tracker(): Tracker { return $this->tracker; }

    /** @return array{0: int, 1: array<string,string>, 2: string} */
    public function respond(Request $r): array
    {
        // $dir : dossier d'index.php (« /QNH » en ligne : assets, admin, API). $home : adresse publique des pages,
        // tirée de site_url (« » : à la racine de berthiernicolas.fr depuis le 29 nov. 2026).
        $dir = rtrim(str_replace('\\', '/', dirname($r->scriptName)), '/');
        $home = rtrim((string)parse_url($this->config['site_url'], PHP_URL_PATH), '/');
        $this->dir = $dir;
        $raw = (string)parse_url($r->uri, PHP_URL_PATH);
        $inDir = $dir !== '' && ($raw === $dir || str_starts_with($raw, "$dir/"));
        if ($inDir) $raw = substr($raw, strlen($dir));
        $path = rawurldecode($raw);
        $base = $inDir ? $dir : $home;   // liens et cookies suivent l'adresse d'arrivée (admin : /QNH)
        $q = $r->query ? '?' . http_build_query($r->query) : '';

        $route = Routes::resolve($path, $r->query);
        // L'admin ne répond que sous /QNH : à la racine, son adresse est une page introuvable
        if (!$inDir && $dir !== '' && $dir !== $home && str_starts_with($route['page'] ?? '', 'admin')) $route = ['page' => 'notfound', 'lang' => 'en'];
        // Ancienne adresse /QNH/x d'une page publique : 301 vers la racine. Admin et API (webhook Stripe) restent sous /QNH.
        if ($inDir && $dir !== $home && !isset(Routes::SPECIAL[$route['page'] ?? $route['redirect'][0] ?? ''])) {
            $to = isset($route['redirect']) ? Routes::path($route['redirect'][0]) : ltrim($raw, '/');   // ltrim : jamais « //autre-site »
            return [301, self::securityHeaders() + ['Location' => "$home/$to$q"], ''];
        }
        if (isset($route['redirect'])) {
            [$page, $lang] = $route['redirect'];
            return [301, self::securityHeaders() + ['Location' => "$base/" . Routes::path($page) . $q], ''];
        }
        [$page, $lang] = [$route['page'], $route['lang']];
        $view = $this->view($lang, $page, $base);
        $view->consent = Tracker::consent($r);
        $theme = $r->cookies['qnh_theme'] ?? null;   // set by the header toggle (site.js)
        $view->theme = in_array($theme, ['light', 'dark'], true) ? $theme : null;
        $view->today = ($this->clock)()->setTimezone($this->tz)->format('Y-m-d');
        $view->card = $this->payments->cardEnabled();
        $view->here = "$base$path" . ($r->query ? '?' . http_build_query($r->query) : '');
        $origin = ($r->https ? 'https' : 'http') . '://' . $r->host;
        if (!isset(Routes::SPECIAL[$page])) {   // pages publiques : l'appel gratuit n'est plus proposé à qui l'a déjà eu
            $view->student = $student = $this->student($base, $r);
            $view->introUsed = $student !== null && $this->bookings->introUsed($student['email']);
        }

        $res = match (true) {
            $page === 'consent' => $this->consent($r, $base),
            $page === 'slots' => $this->slots($r),
            $page === 'agenda' => $this->agenda($r),
            $page === 'stripe' => $this->webhook($r),
            str_starts_with($page, 'admin') => (new AdminPages($view, $this->bookings, $this->payments, $this->messages, $this->notices,
                new AdminAuth($this->session ??= new PhpSession("$base/", $r->https, 'qnh_admin', 'Strict', $this->sessionDir), $this->limit, $this->firebase, new EmailCodes($this->store), fn(string $code) => $this->notices->adminCode($code)),
                new Audit($this->store), new Settings($this->store), $this->offer, $this->clock, $this->flights, $this->accounts, $this->tracker, $this->reviews, $this->siepa, new Newsletters($this->store)))->handle($page, $r),
            str_starts_with($page, 'account') => (new AccountPages($view, $this->bookings, $this->payments, $this->messages, $this->notices,
                $this->studentAuth($base, $r), $this->clock, fn(View $v, string $tpl, array $data, int $status, array $headers) => $this->page($v, $data, $status, $headers, $tpl), $this->flights, $this->accounts))->handle($page, $r),
            $page === 'book' && $r->method === 'POST' => $this->bookPost($r, $view, $origin),
            $page === 'book' => $this->bookPage($r, $view, $base),
            $page === 'book_done' => $this->bookDone($r, $view, $base),
            $page === 'home' => $this->page($view, ['reviews' => $this->shownReviews()]),
            $page === 'review' => $this->reviewPage($r, $view, $base),
            $page === 'news_unsubscribe' => $this->unsubscribe($r, $view),
            $page === 'packs' => $this->packs($r, $view, $origin),
            $page === 'pack_done' => $this->packDone($r, $view, $base),
            default => $this->page($view, [], $page === 'notfound' ? 404 : 200),
        };
        return $this->track($r, $page, $lang, $base, $path, $res);
    }

    /** Page publique affichée (GET, 200, HTML) : mesure d'audience selon le choix du visiteur. Jamais l'admin ni l'API. */
    private function track(Request $r, string $page, string $lang, string $base, string $path, array $res): array
    {
        if ($r->method !== 'GET' || $res[0] !== 200 || !str_starts_with($res[1]['Content-Type'] ?? '', 'text/html')
            || str_starts_with($page, 'admin') || isset(Routes::SPECIAL[$page])) return $res;
        $vid = $this->tracker->pageview($r, $page, $lang, $path, ($this->clock)());
        if ($vid !== null) $res[1]['Set-Cookie'] = self::cookie(Tracker::VISITOR, $vid, Tracker::VISITOR_S, $base, $r->https);
        return $res;
    }

    /** Choix du bandeau (oui / non / redemander), puis retour à la page. Refus : le cookie visiteur est effacé. */
    private function consent(Request $r, string $base): array
    {
        $back = (string)($r->post['back'] ?? '');
        if ($r->method !== 'POST' || !$r->sameOrigin() || !str_starts_with($back, "$base/") || str_contains($back, '//') || preg_match('/[\x00-\x1f\x7f]/', $back)) $back = "$base/";
        $choice = (string)($r->post['choice'] ?? '');
        $headers = self::securityHeaders() + ['Cache-Control' => 'no-store', 'Location' => $back];
        if ($r->method === 'POST' && $r->sameOrigin() && in_array($choice, ['yes', 'no', 'reset'], true)) {
            $this->tracker->choice($choice, ($this->clock)());
            $headers['Set-Cookie'] = $choice === 'reset'
                ? [self::cookie(Tracker::CONSENT, '', 0, $base, $r->https)]
                : [self::cookie(Tracker::CONSENT, $choice, Tracker::CONSENT_S, $base, $r->https)];
            if ($choice !== 'yes') $headers['Set-Cookie'][] = self::cookie(Tracker::VISITOR, '', 0, $base, $r->https);
        }
        return [303, $headers, ''];
    }

    private static function cookie(string $name, string $value, int $maxAge, string $base, bool $https): string
    {
        return "$name=" . rawurlencode($value) . "; Max-Age=$maxAge; Path=$base/; SameSite=Lax; HttpOnly" . ($https ? '; Secure' : '');
    }

    public function handle(Request $r): void
    {
        [$status, $headers, $body] = $this->respond($r);
        http_response_code($status);
        foreach ($headers as $k => $v) {
            foreach (array_values((array)$v) as $i => $one) header("$k: $one", $i === 0);   // plusieurs Set-Cookie possibles
        }
        echo $body;
    }

    // ---------- Réservation ----------

    private function bookForm(array $src): array
    {
        $type = in_array($src['type'] ?? '', ['intro', 'lesson'], true) ? $src['type'] : '';
        $hours = (int)($src['hours'] ?? 1);
        return [
            'type' => $type,
            'hours' => in_array($hours, array_map('intval', $this->offer['durations']), true) ? $hours : 1,
            'subject' => (string)($src['subject'] ?? ''),
            'date' => (string)($src['date'] ?? ''),
            'time' => (string)($src['time'] ?? ''),
            'first' => (string)($src['first'] ?? ''),
            'last' => (string)($src['last'] ?? ''),
            'email' => (string)($src['email'] ?? ''),
            'goal' => (string)($src['goal'] ?? ''),
            'pay' => ($src['pay'] ?? '') === 'credits' ? 'credits' : 'card',
            'terms' => isset($src['terms']),
        ];
    }

    private function bookPost(Request $r, View $view, string $origin): array
    {
        $form = $this->bookForm($r->post);
        $now = ($this->clock)();
        $card = $this->payments->cardEnabled();
        $fail = fn(array $errors) => $this->page($view, ['form' => $form, 'errors' => $errors, 'cardEnabled' => $card] + $this->who($this->student($view->base, $r)), 422);
        if (!$r->sameOrigin()) return $fail(['form' => 'origin']);
        $account = $this->student($view->base, $r);
        if ($account === null) {
            return $this->toSignIn($view, $view->url('book') . '?' . http_build_query(array_intersect_key($r->post, array_flip(['type', 'hours', 'subject', 'date', 'time']))));
        }
        $form = self::withAccount($form, $account);
        if (!$this->accounts->verified($account['email'])) return $fail(['form' => 'verify']);   // tout se prépare sans ; seule la validation l'exige
        if ($form['type'] === 'intro' && $this->bookings->introUsed($account['email'])) return $fail(['type' => 'intro_used']);
        if ($form['type'] === 'lesson' && $form['pay'] === 'card' && !$card) return $fail(['form' => 'payment_off']);
        if (!$this->limit->hit('book', $r->ip, 6, 3600, $now->getTimestamp())) return $fail(['form' => 'rate']);
        try {
            $b = $this->bookings->create(self::withAccount($r->post, $account), $view->lang, $now);
        } catch (BookingError $e) {
            return $fail($e->errors);
        }
        $done = $view->url('book_done') . '?ref=' . $b['id'];
        if (($vid = Tracker::vid($r)) !== null) $this->bookings->note($b['id'], ['vid' => $vid]);

        if ($b['type'] === 'intro') {
            $this->notices->bookingConfirmed($b);
        } elseif ($b['pay'] === 'credits') {
            // Élève connecté : son adresse est prouvée, les heures sont utilisées tout de suite
            $res = $this->payments->confirmCreditsDirect($b, $now);
            if ($res === 'insufficient') return $fail(['form' => 'insufficient']);
        } else {
            try {
                $label = strip_tags($view->t('book.type_lesson' . $b['hours'])) . ' · ' . ($b['subject_label'] ?? '') . ' · ' . $view->when($b['start']);
                $url = $this->payments->startCard($b, $origin . $view->url('book_done'), 'QNH Formation — ' . $label, $now);
                return [303, self::securityHeaders() + ['Location' => $url], ''];
            } catch (\RuntimeException $e) {
                error_log('QNH Stripe : ' . $e->getMessage());
                $this->bookings->release($b['id'], $now);
                return $fail(['form' => 'payment_error']);
            }
        }
        return [303, self::securityHeaders() + ['Location' => $done], ''];
    }

    private function bookDone(Request $r, View $view, string $base): array
    {
        $now = ($this->clock)();
        $ref = (string)($r->post['ref'] ?? $r->query['ref'] ?? '');
        $b = $this->bookings->find($ref);
        if ($b === null) return $this->page($this->view($view->lang, 'notfound', $base), [], 404);

        $state = null;
        if (isset($r->query['cancel'])) {
            $this->payments->abandon($b, $now);
            $state = 'abandoned';
        } elseif (isset($r->query['paid']) && ($b['session'] ?? '') !== '' && $b['status'] === 'held') {
            try {
                $res = $this->payments->settle($b['session'], $now);
                if ($res === 'unpaid') $state = 'pending';
            } catch (\RuntimeException $e) {
                error_log('QNH Stripe : ' . $e->getMessage());
                $state = 'pending';    // le webhook confirmera
            }
        }
        $b = $this->bookings->find($ref);
        return $this->page($view, ['booking' => $b, 'now' => $now, 'state' => $state], 200, self::privateHeaders());
    }

    // ---------- Avis ----------

    /** Avis publiés, avec la mention « élève vérifié » (cette adresse a eu une séance ou l'appel). */
    private function shownReviews(): array
    {
        $now = ($this->clock)();
        return array_map(fn($x) => $x + ['verified' => $this->bookings->hadSession($x['email'], $now)], $this->reviews->published());
    }

    /** Page des avis : tous les avis publiés, et le formulaire (l'avis attend la validation de Nicolas). */
    private function reviewPage(Request $r, View $view, string $base): array
    {
        $student = $this->student($base, $r);
        $data = ['reviews' => $this->shownReviews(), 'errors' => [], 'sent' => ($r->query['done'] ?? '') === 'sent',
            'form' => ['first' => $student['first'] ?? '', 'school' => '', 'rating' => 0, 'text' => '', 'email' => $student['email'] ?? '']];
        $view->noindex = $data['reviews'] === [];   // empty page: kept out of Google until a review is published
        if ($r->method !== 'POST') return $this->page($view, $data);
        $now = ($this->clock)();
        [$f, $errors] = Reviews::check($r->post);
        if (!$r->sameOrigin()) $errors['form'] = 'origin';
        elseif ($errors === [] && !$this->limit->hit('review', $r->ip, 3, 3600, $now->getTimestamp())) $errors['form'] = 'rate';
        if ($errors !== []) return $this->page($view, ['form' => $f, 'errors' => $errors] + $data, 422);
        $this->reviews->add($f, $now);
        $this->notices->reviewPending($f, $this->bookings->hadSession($f['email'], $now));
        return [303, self::securityHeaders() + ['Location' => $view->url('review') . '?done=sent#add'], ''];
    }

    /**
     * Lien « se désabonner » des newsletters : une simple visite ne fait que demander (les antivirus des messageries ouvrent
     * les liens à l'avance) ; le désabonnement est un POST, autorisé par le seul jeton (aussi le « un clic » de Gmail, RFC 8058).
     */
    private function unsubscribe(Request $r, View $view): array
    {
        $view->noindex = true;
        $token = (string)($r->post['t'] ?? $r->query['t'] ?? '');
        $email = $this->accounts->byNewsToken($token);
        $state = match (true) {
            $email === null => 'invalid',
            $r->method === 'POST' => 'done',
            !$this->accounts->newsOn($email) => 'already',
            default => 'ask',
        };
        if ($state === 'done') $this->accounts->setNews($email, false, ($this->clock)(), 'unsubscribe link');
        return $this->page($view, ['state' => $state, 'email' => $email ?? '', 'token' => $token], 200, self::privateHeaders());
    }

    /** Fichier d'agenda d'une réservation confirmée. */
    private function agenda(Request $r): array
    {
        $b = $this->bookings->find((string)($r->query['ref'] ?? ''));
        if ($b === null || $b['status'] !== 'confirmed') return [404, self::securityHeaders() + ['Content-Type' => 'text/plain; charset=UTF-8'], 'Not found'];
        $v = $this->view($b['lang'], 'book', '');
        $title = 'QNH — ' . strip_tags($b['type'] === 'intro' ? $v->t('book.type_intro') : $v->t('book.type_lesson' . $b['hours']));
        $desc = trim(($b['subject_label'] ?? '') . "\n" . strip_tags($v->t('book.ics_note')));
        return [200, self::securityHeaders() + self::privateHeaders() + [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="qnh-' . substr($b['start'], 0, 10) . '.ics"',
        ], Ics::event($b, $title, $desc, $this->tz, ($this->clock)())];
    }

    /** Créneaux libres en JSON pour le calendrier : { tz, slots: { "2026-11-25": ["18:00", …] } } */
    private function slots(Request $r): array
    {
        $type = (string)($r->query['type'] ?? '');
        $hours = (int)($r->query['hours'] ?? 1);
        $minutes = $this->bookings->minutesFor($type, $hours);
        $headers = self::securityHeaders() + ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store'];
        if ($minutes === null) return [400, $headers, json_encode(['error' => 'type'])];
        $slots = $this->bookings->freeSlots($type, $hours, ($this->clock)());
        return [200, $headers, json_encode(['tz' => $this->config['timezone'], 'minutes' => $minutes, 'slots' => (object)$slots], JSON_UNESCAPED_SLASHES)];
    }

    private function studentAuth(string $base, Request $r): StudentAuth
    {
        $this->studentSession ??= new PhpSession("$base/", $r->https, 'qnh_eleve', 'Lax', $this->sessionDir);
        return new StudentAuth($this->studentSession, new EmailCodes($this->store), $this->limit, $this->accounts, $this->notices);
    }

    /** Élève connecté avec un compte complet (il faut un compte pour réserver ou acheter), ou null. */
    private function student(string $base, Request $r): ?array
    {
        $email = $this->studentAuth($base, $r)->current((($this->clock)())->getTimestamp());
        return $email !== null && $this->accounts->complete($email) ? $this->accounts->find($email) : null;
    }

    /** Page de réservation : l'élève connecté, et s'il a déjà eu son appel découverte (alors plus proposé). */
    private function who(?array $student): array
    {
        return ['student' => $student, 'introUsed' => $student !== null && $this->bookings->introUsed($student['email']),
            'balance' => $student !== null ? $this->payments->balance($student['email']) : 0] + $this->verifyState($student);
    }

    /** Adresse e-mail pas encore vérifiée : la page le dit (avec un bouton pour renvoyer le lien), la validation est refusée. */
    private function verifyState(?array $student): array
    {
        $verified = $student === null || $this->accounts->verified($student['email']);
        return ['verified' => $verified, 'studentCsrf' => $verified ? '' : ($this->studentSession !== null ? (new StudentAuth($this->studentSession, new EmailCodes($this->store), $this->limit, $this->accounts, $this->notices))->csrf() : '')];
    }

    /** Page de réservation : un élève qui a des heures de pack les voit cochées d'office (sauf choix explicite dans l'adresse). */
    private function bookPage(Request $r, View $view, string $base): array
    {
        $who = $this->who($this->student($base, $r));
        $form = $this->prefill($this->bookForm($r->query), $base, $r);
        if ($who['balance'] > 0 && !isset($r->query['pay'])) $form['pay'] = 'credits';
        return $this->page($view, ['form' => $form, 'errors' => [], 'cardEnabled' => $this->payments->cardEnabled()] + $who);
    }

    /** Vers la connexion, puis retour ici (avec les choix déjà faits : formule, jour, heure…). */
    private function toSignIn(View $view, string $next): array
    {
        return [303, self::securityHeaders() + ['Cache-Control' => 'no-store', 'Location' => $view->url('account') . '?' . http_build_query(['next' => $next])], ''];
    }

    /** Les champs d'identité viennent toujours du compte, jamais du formulaire. */
    private static function withAccount(array $in, array $account): array
    {
        return ['first' => $account['first'], 'last' => $account['last'], 'email' => $account['email']] + $in;
    }

    /** Élève connecté : nom et adresse déjà remplis dans le formulaire de réservation. */
    private function prefill(array $form, string $base, Request $r): array
    {
        $account = $this->student($base, $r);
        return $account === null ? $form : self::withAccount($form, $account);
    }

    // ---------- Packs ----------

    private function packs(Request $r, View $view, string $origin): array
    {
        $card = $this->payments->cardEnabled();
        $choice = (string)($r->post['pack'] ?? $r->query['pack'] ?? '');
        $form = ['pack' => $choice === 'custom' ? 'custom' : (int)$choice, 'hours' => max(1, min($view->offer->customMax(), (int)($r->post['hours'] ?? $r->query['hours'] ?? 20))),
            'first' => (string)($r->post['first'] ?? ''),
            'last' => (string)($r->post['last'] ?? ''), 'email' => (string)($r->post['email'] ?? ''), 'terms' => isset($r->post['terms'])];
        $account = $this->student($view->base, $r);
        if ($account !== null) $form = self::withAccount($form, $account);
        if ($r->method !== 'POST') return $this->page($view, ['form' => $form, 'errors' => [], 'cardEnabled' => $card, 'student' => $account] + $this->verifyState($account));
        $now = ($this->clock)();
        $fail = fn(array $errors) => $this->page($view, ['form' => $form, 'errors' => $errors, 'cardEnabled' => $card, 'student' => $account] + $this->verifyState($account), 422);
        if (!$r->sameOrigin()) return $fail(['form' => 'origin']);
        if ($account === null) return $this->toSignIn($view, $view->url('packs') . '?' . http_build_query(['pack' => $form['pack'], 'hours' => $form['hours']]));
        if (!$this->accounts->verified($account['email'])) return $fail(['form' => 'verify']);
        if (!$card) return $fail(['form' => 'payment_off']);
        if (!$this->limit->hit('pack', $r->ip, 6, 3600, $now->getTimestamp())) return $fail(['form' => 'rate']);
        try {
            $order = $this->payments->createOrder(self::withAccount($r->post, $account), $view->lang, $now);
            if (($vid = Tracker::vid($r)) !== null) $this->store->update('orders', function (array &$all) use ($order, $vid) { $all[$order['id']]['vid'] = $vid; });
            $label = 'QNH Formation — ' . strip_tags($view->t($order['custom'] ? 'packs.item_custom' : 'packs.item', ['hours' => $order['hours']]));
            $url = $this->payments->startPack($order, $origin . $view->url('pack_done'), $label, $now);
        } catch (BookingError $e) {
            return $fail($e->errors);
        } catch (\RuntimeException $e) {
            error_log('QNH Stripe : ' . $e->getMessage());
            return $fail(['form' => 'payment_error']);
        }
        return [303, self::securityHeaders() + ['Location' => $url], ''];
    }

    private function packDone(Request $r, View $view, string $base): array
    {
        $now = ($this->clock)();
        $o = $this->payments->order((string)($r->query['order'] ?? ''));
        if ($o === null) return $this->page($this->view($view->lang, 'notfound', $base), [], 404);
        $state = isset($r->query['cancel']) ? 'abandoned' : null;
        if (isset($r->query['paid']) && $o['status'] === 'pending' && ($o['session'] ?? '') !== '') {
            try {
                if ($this->payments->settle($o['session'], $now) === 'unpaid') $state = 'pending';
            } catch (\RuntimeException $e) {
                error_log('QNH Stripe : ' . $e->getMessage());
                $state = 'pending';
            }
        }
        $o = $this->payments->order($o['id']);
        return $this->page($view, ['order' => $o, 'state' => $state, 'balance' => $o['status'] === 'paid' ? $this->payments->balance($o['email']) : null], 200, self::privateHeaders());
    }

    private function webhook(Request $r): array
    {
        $headers = self::securityHeaders() + ['Content-Type' => 'text/plain; charset=UTF-8'];
        if ($r->method !== 'POST') return [405, $headers, 'POST only'];
        $status = $this->payments->webhook($r->body, (string)$r->stripeSignature, ($this->clock)());
        return [$status, $headers, $status === 200 ? 'ok' : 'invalid'];
    }

    // ---------- Rendu ----------

    private function view(string $lang, string $page, string $base): View
    {
        return new View($lang, $page, $base, $this->config, new Offer($this->offer), $this->appDir, $this->dir);
    }

    private function page(View $view, array $data = [], int $status = 200, array $headers = [], ?string $template = null): array
    {
        $body = $view->render('layout', ['content' => $view->render($template ?? self::TEMPLATES[$view->page], $data)]);
        if ($view->student !== null) $headers += ['Cache-Control' => 'private, no-cache'];   // page personnalisée (prénom de l'élève)
        return [$status, self::securityHeaders() + $headers + ['Content-Type' => 'text/html; charset=UTF-8'], $body];
    }

    private static function privateHeaders(): array
    {
        return ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];
    }

    public static function securityHeaders(): array
    {
        return [
            // form-action : le formulaire de paiement repart vers la page Stripe (redirection 303)
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; "
                . "font-src https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; "
                . "base-uri 'self'; form-action 'self' https://checkout.stripe.com; object-src 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];
    }
}
