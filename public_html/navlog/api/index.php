<?php
// =====================================================================
// API de la page Navlog Maker.
// Sans connexion :
//   GET  ?action=file&id=…&n=…  PDF gardé 30 min pour un téléphone (lien secret donné par pdf…&split=1&links=1)
//   GET  ?action=info      formules d'abonnement (ouvertes ou non), chiffres de la page de connexion
//   POST ?action=login      { student, password } -> { token, account } ; 402 si l'abonnement est terminé
//   POST ?action=subscribe  { student, email, password, plan, code?, emailCode? } -> { approveUrl, resume } (page PayPal) ;
//                           nouveau compte sans emailCode : code envoyé par e-mail, 422 field = emailCode ;
//                           code : code SOP Trainer du compte -> premier mois à moitié prix (mensuelle)
//   POST ?action=confirm    { student, resume } -> retour de PayPal : { active, token? }
//   POST ?action=forgot     { student } -> lien par e-mail (réponse identique dans tous les cas)
//   POST ?action=reset      { student, token, password } -> nouveau mot de passe
// Avec le jeton de connexion (en-tête X-Access-Code) :
//   GET  ?action=data   listes du formulaire + compte
//   POST ?action=password { current?, password, email?, remember } -> nouveau jeton ; seule action permise
//                       (avec « data ») tant qu'un compte créé dans l'admin n'a pas choisi son mot de passe
//   POST ?action=seen   { what: welcome|firstDownload } -> pop-up déjà vue
//   POST ?action=profile { profile: { callsignOut, callsignIn, pilotKg, instructorKg, baggageKg, wingLockersKg, signature } }
//                       -> gardé sur le compte, rendu dans account.profile (rempli sur un autre appareil)
//   POST ?action=code   { student, remember } -> vrai numéro demandé dans l'admin : le compte passe sous ce numéro, nouveau jeton ;
//                       délai passé : seule action permise (avec « data »)
//   POST ?action=check  { flight, outbound, inbound } -> branches + alertes
//   POST ?action=weather même saisie -> { weather: [{dir, role, icao, time, taf, issues}] } TAF de chaque terrain
//                       comparé aux minima de l'école sur ETA ±1 h (TafCheck)
//   GET  ?action=towns&s=&w=&n=&e=&z=  noms de villes à dessiner sur la carte (cadre visible, plus de villages en zoomant)
//   POST ?action=town   { lat, lon, radiusNm } -> { town: {name, lat, lon, rank, distanceNm} | null } ville ou village le plus
//                       proche d'un clic sur la carte (GeoNames, data/towns.json) ; ses PDF de navs l'inscrivent pour l'admin (TownLog)
//   POST ?action=wind   { date, departureTime, trip, altitudeFt? } -> { wind: {dir, speed, model, levelFt, hour, at} | null }
//                       vent prévu (ECMWF via Open-Meteo) moyen sur la route, à l'altitude prévue (Winds)
//   POST ?action=notam  { pdf (base64) | bulletin, + saisie | standard: {aerodrome, date} } -> { bulletin (lu), flight : NOTAM actifs pendant le vol,
//                       aerodromes / route (à moins de 5 NM) / other } ; flight null si la saisie est incomplète (Notam)
//   POST ?action=pdf[&parts=all|nav|wb][&split=1]  même saisie -> fichier PDF (navs + fiches M&B, navs seules ou fiches M&B seules),
//                       ou avec split=1 : { files: [{name, pdf (base64)}], saved } un PDF par document ; 422 + erreurs
//   POST ?action=standard { flight, standard: {aerodrome} } -> fiche M&B « standard » (1 h 30 de carburant)
//   GET  ?action=flights                         « My flights » : liste
//   POST ?action=flightGet    { id }             saisie d'un vol (pour le rouvrir)
//   POST ?action=flightSave   { id, draft, payload? }
//   POST ?action=flightDelete { id }
//   POST ?action=flightPdf[&parts=…] { id }      PDF retéléchargé depuis la dernière saisie gardée
//   POST ?action=suggest  { place, near, note } -> waypoint / ville manquant, lu dans l'admin (Messages)
//                         { kind: 'bug', sop?, message, where } -> bug (ou valeur hors SOP) signalé (« Found a bug? »), même boîte
//   POST ?action=cancel   résiliation de l'abonnement (accès jusqu'à la fin de la période payée)
// Réponses PDF : en-tête X-Navlog-Saved = minutes gagnées en tout (compteur « Time saved »).
// =====================================================================
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Content-Type-Options: nosniff');
// Page restée sur une ancienne version (elle n'envoie pas X-Navlog-Release) : le navigateur vide le cache
// du site et recharge les onglets ouverts quand il le sait faire. Sauf les PDF ouverts dans un onglet (lien direct).
if (($_GET['action'] ?? '') !== 'file' && ($_SERVER['HTTP_X_NAVLOG_RELEASE'] ?? '') === '') {
    header('Clear-Site-Data: "cache", "executionContexts"');
}

// En ligne : le moteur est dans ../_app ; en développement : dans « Navlog maker ».
$appDir = is_dir(__DIR__ . '/../_app') ? __DIR__ . '/../_app' : dirname(__DIR__, 2);
require $appDir . '/src/autoload.php';

use Navlog\DataStore;
use Navlog\FlightPlanner;
use Navlog\Pdf\FlightPdf;
use Navlog\Taf;
use Navlog\Notam;
use Navlog\RouteBuilder;
use Navlog\Winds;
use Navlog\TafCheck;
use Navlog\Web\Access;
use Navlog\Web\EmailCodes;
use Navlog\Web\FieldException;
use Navlog\Web\Flights;
use Navlog\Web\FormData;
use Navlog\Web\InputParser;
use Navlog\Web\Mailer;
use Navlog\Web\Payments;
use Navlog\Web\Plans;
use Navlog\Web\PlanService;
use Navlog\Web\Reminders;
use Navlog\Web\Stats;
use Navlog\Web\StudentAccounts;
use Navlog\Web\TownLog;
use Navlog\Web\Subscriptions;
use Navlog\Web\Suggestions;
use Navlog\Web\TimeSaved;
use Navlog\Web\UsageLog;

function reply(int $code, array $data): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(int $max): array
{
    $body = json_decode((string)file_get_contents('php://input', false, null, 0, $max), true);
    if (!is_array($body)) reply(400, ['error' => 'json']);
    return $body;
}

/** Champ texte d'une requête : tout autre type (liste, objet) vaut chaîne vide. */
function field(array $b, string $key): string
{
    $v = $b[$key] ?? '';
    $v = is_string($v) || is_int($v) ? (string)$v : '';
    return $key === 'student' ? strtoupper($v) : $v;   // numéro d'université tapé « u24010 »
}

/**
 * Téléphone : les PDF gardés 30 min dans _app/var/tmp derrière un identifiant secret, ouverts chacun dans
 * un nouvel onglet (?action=file) au lieu de remplacer la page. Les anciens sont effacés au passage.
 * @param list<array{name: string, bytes: string}> $files
 * @return list<array{name: string, url: string}>
 */
function storeFiles(string $varDir, array $files): array
{
    $dir = "$varDir/tmp";
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Cannot create the tmp folder');
    foreach (glob("$dir/pdf-*") ?: [] as $old) {
        if (@filemtime($old) < time() - 1800) @unlink($old);
    }
    $id = bin2hex(random_bytes(16));
    $out = [];
    foreach ($files as $n => $f) {
        file_put_contents("$dir/pdf-$id-$n.pdf", $f['bytes']);
        file_put_contents("$dir/pdf-$id-$n.name", $f['name']);
        $out[] = ['name' => $f['name'], 'url' => "api/index.php?action=file&id=$id&n=$n"];
    }
    return $out;
}

/** Fichier PDF envoyé à la page. */
function sendPdf(string $pdf, string $name, array $headers = []): never
{
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    foreach ($headers as $k => $v) header("$k: $v");
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

$configFile = $appDir . '/config/config.php';
if (!is_file($configFile)) {
    reply(503, ['error' => 'not_configured']);
}
$config = require $configFile;
$varDir = $config['varDir'] ?? sys_get_temp_dir();
$local = PHP_SAPI === 'cli-server';                    // serveur PHP de développement (jamais chez IONOS)
$action = (string)($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

$accounts = new StudentAccounts($varDir);
$access = new Access($varDir, $accounts);
// Adresse de la page : jamais tirée de la requête en ligne (liens des e-mails)
// En local : la page d'où vient l'appel (/navlog/ avec tools/dev_router.php, / avec le serveur de l'admin), pour revenir au même endroit après le paiement
$siteUrl = $local ? 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . preg_replace('#api/[^/]*$#', '', (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))
    : (string)($config['siteUrl'] ?? 'https://berthiernicolas.fr/navlog/');
$plans = Plans::fromConfig($config);
$mailer = new Mailer((string)($config['mailFrom'] ?? 'contact@berthiernicolas.fr'), $local ? "$varDir/mail" : null);
$subs = new Subscriptions($accounts, Payments::fromConfig($config), $mailer, $siteUrl, $plans, new EmailCodes($varDir, $mailer));
// En local avec de vrais paiements (Stripe sk_live_, PayPal live) : fermé (un essai serait un vrai paiement)
$subscriptionsOpen = $plans->open() && Payments::open($config, $local);
// E-mails programmés (astuces J+1, fin d'essai) : vérifiés au chargement de la page, au plus toutes les 10 min
$reminders = static function () use ($accounts, $subs, $mailer, $plans, $siteUrl, $varDir): void {
    try {
        (new Reminders($accounts, $subs, $mailer, $plans, $siteUrl, $varDir))->runIfDue();
    } catch (\Throwable $e) {
        error_log('[navlog reminders] ' . $e->getMessage());
    }
};
// Compte vu par la page : formule, essai, pop-ups déjà vues, temps gagné
$view = static fn(array $s): array => $subs->view($s) + [
    'mustChange' => StudentAccounts::mustChange($s),
    'hasEmail' => !empty($s['email']),
    'email' => (string)($s['email'] ?? ''),      // déjà là sauf pour les comptes offerts : page « My account »
    'seen' => array_keys($s['seen'] ?? []),
    'savedMin' => TimeSaved::minutes($s['saved'] ?? null),
    'codeCheck' => StudentAccounts::codeCheck($s),     // vrai numéro demandé dans l'admin : { deadline, overdue }
    'profile' => (object)($s['profile'] ?? []),          // indicatifs, masses, signature : sur tous les appareils
];

try {
    // ----- Sans connexion -----
    if ($action === 'info' && $method === 'GET') {
        $reminders();
        $stats = (new Stats($varDir, new UsageLog($varDir . '/logs')))
            ->public($accounts, (new DataStore($appDir . '/data', $varDir . '/data'))->refData());
        reply(200, ['subscriptions' => $subscriptionsOpen, 'price' => $plans->price('monthly'), 'plans' => $plans->public(),
            'trialDays' => Plans::TRIAL_DAYS, 'sandbox' => !Payments::live($config), 'provider' => Payments::provider($config), 'stats' => $stats]);
    }
    // PDF gardé pour un téléphone (lien secret, 30 min) : affiché dans l'onglet, pas téléchargé
    if ($action === 'file' && $method === 'GET') {
        $id = (string)($_GET['id'] ?? '');
        $n = (string)($_GET['n'] ?? '');
        $file = "$varDir/tmp/pdf-$id-$n.pdf";
        if (!preg_match('/^[0-9a-f]{32}$/', $id) || !preg_match('/^\d{1,2}$/', $n) || !is_file($file) || filemtime($file) < time() - 1800) {
            header('Content-Type: text/plain; charset=utf-8');
            http_response_code(404);
            echo "This document has expired. Go back to Navlog Maker and download it again.\n";
            exit;
        }
        $name = preg_replace('/[^A-Za-z0-9_.-]/', '', (string)@file_get_contents("$varDir/tmp/pdf-$id-$n.name")) ?: 'navlog.pdf';
        header('Cache-Control: private, no-store');
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $name . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    if ($action === 'login' && $method === 'POST') {
        $b = body(2_000);
        $student = trim(field($b, 'student'));
        $status = $access->login($student, field($b, 'password'), $ip);
        if ($status === 'blocked') reply(429, ['error' => 'too_many_attempts']);
        if ($status !== 'ok') reply(401, ['error' => 'access_code']);
        $s = $subs->refresh($accounts->get($student));
        if (!StudentAccounts::isActive($s)) reply(402, ['error' => 'expired', 'student' => $student, 'account' => $subs->view($s)]);
        // « Keep me signed in » : 30 jours ; sinon 12 h (la page le garde jusqu'à la fermeture du navigateur)
        $days = ($b['remember'] ?? false) === true ? StudentAccounts::TOKEN_DAYS : 0.5;
        reply(200, ['token' => $accounts->token($student, null, $days), 'account' => $view($s)]);
    }
    if ($action === 'subscribe' && $method === 'POST') {
        if (!$subscriptionsOpen) reply(503, ['error' => 'closed']);
        if (!$access->allowed('subscribe', $ip, 10, 3600)) reply(429, ['error' => 'too_many_attempts']);
        $b = body(2_000);
        try {
            reply(200, $subs->start(field($b, 'student'), field($b, 'email'), field($b, 'password'), field($b, 'plan') ?: 'monthly', null, field($b, 'code'), field($b, 'emailCode')));
        } catch (\InvalidArgumentException $e) {
            // field « emailCode » : code envoyé à l'adresse (nouveau compte), à saisir sur la page
            reply(422, ['error' => 'input', 'message' => $e->getMessage()] + ($e instanceof FieldException ? ['field' => $e->field] : []));
        }
    }
    if ($action === 'confirm' && $method === 'POST') {
        if (!$access->allowed('confirm', $ip, 60, 3600)) reply(429, ['error' => 'too_many_attempts']);
        $b = body(1_000);
        reply(200, $subs->confirm(trim(field($b, 'student')), field($b, 'resume')));
    }
    if ($action === 'forgot' && $method === 'POST') {
        if ($access->allowed('forgot', $ip, 5, 3600)) {
            $subs->forgot(field(body(1_000), 'student'));
        }
        reply(200, ['sent' => true]);                       // même réponse : on ne dit pas si le compte existe
    }
    if ($action === 'reset' && $method === 'POST') {
        if (!$access->allowed('reset', $ip, 10, 900, false)) reply(429, ['error' => 'too_many_attempts']);
        $b = body(2_000);
        try {
            $token = $subs->reset(field($b, 'student'), field($b, 'token'), field($b, 'password'));
        } catch (\InvalidArgumentException $e) {
            $access->allowed('reset', $ip, 10, 900);
            reply(422, ['error' => 'input', 'message' => $e->getMessage()]);
        }
        reply(200, ['token' => $token]);
    }

    // ----- Avec le jeton de connexion -----
    $student = $access->studentOf((string)($_SERVER['HTTP_X_ACCESS_CODE'] ?? ''));
    if ($student === null) reply(401, ['error' => 'access_code']);
    $account = $subs->refresh($accounts->get($student));   // fin de période : PayPal relu (renouvelé ?)
    if (!StudentAccounts::isActive($account)) {
        reply(402, ['error' => 'expired', 'student' => $student, 'account' => $subs->view($account)]);
    }
    // Compte créé dans l'admin : rien d'autre tant que l'élève n'a pas choisi son propre mot de passe
    if (StudentAccounts::mustChange($account) && !in_array($action, ['data', 'password'], true)) {
        reply(403, ['error' => 'must_change']);
    }
    // Vrai numéro demandé dans l'admin et délai passé : rien d'autre tant que l'élève ne l'a pas donné
    if ((StudentAccounts::codeCheck($account)['overdue'] ?? false) && !in_array($action, ['data', 'code'], true)) {
        reply(403, ['error' => 'code_required']);
    }
    $who = $student;

    if ($action === 'code' && $method === 'POST') {
        $b = body(1_000);
        if (!$access->allowed('code', $student, 10, 900)) reply(429, ['error' => 'too_many_attempts']);
        try {
            $accounts->changeCode($student, field($b, 'student'));
        } catch (\InvalidArgumentException $e) {
            reply(422, ['error' => 'input', 'message' => $e->getMessage()]);
        }
        $days = ($b['remember'] ?? false) === true ? StudentAccounts::TOKEN_DAYS : 0.5;
        reply(200, ['token' => $accounts->token(trim(field($b, 'student')), null, $days)]);
    }

    if ($action === 'password' && $method === 'POST') {
        $b = body(2_000);
        if (!$access->allowed('password', $student, 10, 900, false)) reply(429, ['error' => 'too_many_attempts']);
        try {
            $accounts->choosePassword($account, field($b, 'current'), field($b, 'password'), field($b, 'email'));
        } catch (FieldException $e) {
            if ($e->field === 'current') $access->allowed('password', $student, 10, 900);   // mauvais mot de passe : compté
            reply(422, ['error' => 'input', 'field' => $e->field, 'message' => $e->getMessage()]);
        }
        $days = ($b['remember'] ?? false) === true ? StudentAccounts::TOKEN_DAYS : 0.5;
        reply(200, ['token' => $accounts->token($student, null, $days), 'account' => $view($accounts->get($student))]);
    }
    if ($action === 'seen' && $method === 'POST') {
        $what = field(body(500), 'what');
        if (!in_array($what, ['welcome', 'firstDownload'], true)) reply(400, ['error' => 'what']);
        $accounts->update($student, static function (array $r) use ($what): array {
            $r['seen'][$what] ??= StudentAccounts::iso();
            return $r;
        });
        reply(200, ['account' => $view($accounts->get($student))]);
    }
    if ($action === 'profile' && $method === 'POST') {
        $p = body(120_000)['profile'] ?? null;          // avec la signature dessinée (PNG, 60 Ko au plus)
        reply(200, ['profile' => (object)$accounts->setProfile($student, is_array($p) ? $p : [])]);
    }
    if ($action === 'cancel' && $method === 'POST') {
        $subs->cancel($student);
        reply(200, ['account' => $view($accounts->get($student))]);
    }

    // Points et procédures : version modifiée dans l'admin si elle existe
    $ref = (new DataStore($appDir . '/data', $varDir . '/data'))->refData();
    // Journal pour l'admin : qui = numéro d'élève
    $log = new UsageLog($varDir . '/logs');
    $flights = new Flights($varDir);
    // Un PDF de plus : journal, compteur public, compteur « Time saved » de l'élève (repris du journal au premier usage)
    $issued = static function (array $details, array $counts) use ($log, $varDir, $accounts, $student): int {
        $log->add($student, 'download', $details + ['navs' => $counts['nav'], 'mbs' => $counts['mb']]);
        (new Stats($varDir, $log))->addDocument();          // « Flight documents issued » de la page de connexion
        $seed = isset($accounts->get($student)['saved']) ? null : TimeSaved::fromLog($log->recent(400), $student);
        $accounts->update($student, static function (array $r) use ($seed, $details, $counts): array {
            $r['saved'] = TimeSaved::add($r['saved'] ?? $seed, TimeSaved::key($details), $counts['nav'], $counts['mb'],
                ($details['parts'] ?? '') === 'standard');
            return $r;
        });
        return TimeSaved::minutes($accounts->get($student)['saved'] ?? null);
    };
    // Navs et fiches M&B d'une saisie complète ; $split : un PDF par document (navlog aller, M&B aller, M&B dégagement…)
    $flightPdf = static function (array $body, string $parts, bool $split = false) use ($ref, $appDir, $varDir, $issued, $student): never {
        if (!in_array($parts, FlightPdf::PARTS, true)) reply(400, ['error' => 'parts']);
        $service = new PlanService($ref, new InputParser($ref));
        [$input, $errors] = $service->parse($body);
        if ($errors !== []) reply(422, ['error' => 'input', 'errors' => $errors]);
        if ($parts !== 'wb') (new TownLog($varDir))->record($student, TownLog::townsOf($input, $ref));   // villes prises comme waypoints : pour l'admin
        @mkdir($varDir, 0700, true);
        set_time_limit(60);
        // Fiches M&B seules : même calcul complet (le carburant du trajet vient des navs)
        $plan = (new FlightPlanner($ref))->plan($input);
        $maker = new FlightPdf($ref, $appDir . '/templates', new Taf($varDir), $varDir);
        $pages = $maker->pages($plan, $input['flight'], $parts);
        if ($pages === []) reply(422, ['error' => 'no_wb']);   // type sans fiche M&B
        $reg = preg_replace('/[^A-Z0-9-]/i', '', $input['registration']);
        if ($split) {
            // Fichiers séparés : en JSON (base64) que la page enregistre un par un ; téléphone (links=1) : des liens
            $files = array_map(static fn($f) => [
                'name' => sprintf('%s_%s_%s.pdf', $f['label'], $input['flight']['date'], $reg),
                'bytes' => $maker->document($f['pages'], str_replace('_', ' ', $f['label']) . " $reg " . $input['flight']['date']),
            ], FlightPdf::split($pages));
            $files = ($_GET['links'] ?? '') === '1' ? storeFiles($varDir, $files)
                : array_map(static fn($f) => ['name' => $f['name'], 'pdf' => base64_encode($f['bytes'])], $files);
            $saved = $issued(UsageLog::flightDetails($input, $parts), FlightPdf::counts($pages));
            reply(200, ['files' => $files, 'saved' => $saved]);
        }
        $pdf = $maker->document($pages, 'Navlog ' . $plan['aircraft']['registration'] . ' ' . $input['flight']['date']);
        $saved = $issued(UsageLog::flightDetails($input, $parts), FlightPdf::counts($pages));
        $suffix = ['all' => '', 'nav' => '_navlogs', 'wb' => '_MB'][$parts];
        $name = sprintf('Navlog_%s_%s%s.pdf', $input['flight']['date'], preg_replace('/[^A-Z0-9-]/i', '', $input['registration']), $suffix);
        sendPdf($pdf, $name, ['X-Navlog-Saved' => (string)$saved]);
    };

    if ($action === 'data' && $method === 'GET') {
        $log->add($who, 'open');
        $reminders();
        // Numéro d'élève du compte : pré-rempli dans « Student code »
        reply(200, (new FormData($ref))->build() + ['student' => $student, 'account' => $view($account)]);
    }
    if ($action === 'suggest' && $method === 'POST') {
        $body = body(40_000);                                // avec le vol en cours joint (30 Ko au plus gardés)
        try {
            $box = new Suggestions($varDir);
            field($body, 'kind') === 'bug'
                ? $box->report($who, field($body, 'message'), field($body, 'where'), null,
                    ($body['sop'] ?? false) === true ? 'sop' : field($body, 'topic'),
                    is_array($body['details'] ?? null) ? $body['details'] : [], is_array($body['flight'] ?? null) ? $body['flight'] : null)
                : $box->add($who, field($body, 'place'), field($body, 'near'), field($body, 'note'));
        } catch (\InvalidArgumentException $e) {
            reply(422, ['error' => 'input', 'message' => $e->getMessage()]);
        }
        reply(200, ['saved' => true]);
    }
    if ($action === 'standard' && $method === 'POST') {
        $body = body(120_000);                               // avec la signature dessinée (PNG, 60 Ko au plus)
        [$input, $errors] = (new InputParser($ref))->parseStandard($body);
        if ($errors !== []) reply(422, ['error' => 'input', 'errors' => $errors]);
        @mkdir($varDir, 0700, true);
        set_time_limit(60);
        $standard = (new FlightPlanner($ref))->standard($input);
        $maker = new FlightPdf($ref, $appDir . '/templates', new Taf($varDir), $varDir);
        $pages = $maker->standardPages($standard, $input['flight'], $input['aerodrome']);
        if ($pages === []) reply(422, ['error' => 'no_wb']);
        $pdf = $maker->document($pages, 'M&B standard ' . $input['registration'] . ' ' . $input['flight']['date']);
        $saved = $issued(array_filter([
            'parts' => 'standard', 'reg' => $input['registration'], 'flightDate' => $input['flight']['date'],
            'route' => $input['aerodrome'] . ' (standard M&B)', 'studentCode' => $input['flight']['studentCode'],
        ], static fn($v) => $v !== ''), FlightPdf::counts($pages));
        $name = sprintf('MB_standard_%s_%s.pdf', $input['flight']['date'], preg_replace('/[^A-Z0-9-]/i', '', $input['registration']));
        if (($_GET['links'] ?? '') === '1') {                    // téléphone : un lien à ouvrir dans un nouvel onglet
            reply(200, ['files' => storeFiles($varDir, [['name' => $name, 'bytes' => $pdf]]), 'saved' => $saved, 'alerts' => $standard['alerts']]);
        }
        sendPdf($pdf, $name, [
            'X-Navlog-Alerts' => json_encode($standard['alerts']),       // ASCII (\u…), affichées par la page
            'X-Navlog-Saved' => (string)$saved,
        ]);
    }
    if ($action === 'check' && $method === 'POST') {
        $service = new PlanService($ref, new InputParser($ref));
        reply(200, $service->check(body(200_000)));
    }
    if ($action === 'weather' && $method === 'POST') {
        [$input, $errors] = (new PlanService($ref, new InputParser($ref)))->parse(body(200_000));
        if ($errors !== []) reply(422, ['error' => 'input', 'errors' => $errors]);
        $taf = new Taf($varDir);
        $tafOf = static fn(string $icao): ?string => $taf->raw((string)($ref->aerodrome($icao)['taf'] ?? $icao));
        reply(200, ['weather' => TafCheck::flight((new FlightPlanner($ref))->plan($input), $input, $tafOf)]);
    }
    if ($action === 'towns' && $method === 'GET') {
        // Noms dessinés sur la carte : cadre visible ; zoom 8 villes et bourgs, 9 et plus villages aussi (jamais l'un sur l'autre :
        // tri par importance côté page) ; avant 8, rien ; 300 au plus
        $box = array_map(static fn($k) => is_numeric($_GET[$k] ?? null) ? (float)$_GET[$k] : null, ['s' => 's', 'w' => 'w', 'n' => 'n', 'e' => 'e']);
        if (in_array(null, $box, true) || $box['n'] - $box['s'] > 6 || $box['e'] - $box['w'] > 8) reply(200, ['towns' => []]);
        $z = (int)($_GET['z'] ?? 8);
        if ($z < 8) reply(200, ['towns' => []]);
        reply(200, ['towns' => $ref->townsIn($box['s'], $box['w'], $box['n'], $box['e'], $z === 8 ? 1 : 2, 300)]);
    }
    if ($action === 'town' && $method === 'POST') {
        // Clic sur la carte à côté des points publiés : ville ou village le plus proche (rayon selon le zoom, 5 NM au plus)
        $b = body(500);
        if (!is_numeric($b['lat'] ?? null) || !is_numeric($b['lon'] ?? null)) reply(400, ['error' => 'json']);
        $radius = max(0.2, min(5.0, is_numeric($b['radiusNm'] ?? null) ? (float)$b['radiusNm'] : 1.0));
        reply(200, ['town' => $ref->nearestTown((float)$b['lat'], (float)$b['lon'], $radius)]);
    }
    if ($action === 'wind' && $method === 'POST') {
        $b = body(20_000);
        $date = field($b, 'date');
        $time = field($b, 'departureTime');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) || !is_array($b['trip'] ?? null)) {
            reply(422, ['error' => 'input', 'message' => 'Choose the date, the take-off time and the route first.']);
        }
        $points = [];
        foreach ((new RouteBuilder($ref))->buildNav($b['trip'], null)['waypoints'] as $name) {
            $p = $ref->locatedPoint((string)$name);
            if ($p !== null) $points[] = [(float)$p['lat'], (float)$p['lon']];
        }
        $alt = is_numeric($b['altitudeFt'] ?? null) ? max(1000.0, min(12000.0, (float)$b['altitudeFt'])) : 5500.0;
        // Heure : 30 min après le décollage (milieu d'une nav type)
        $at = (new \DateTimeImmutable("{$date}T{$time}:00Z"))->modify('+30 minutes');
        $wind = (new Winds("$varDir/tmp", (string)($config['openMeteoKey'] ?? '')))->forRoute($points, $at, $alt);
        reply(200, ['wind' => $wind === null ? null : $wind + ['at' => gmdate('Y-m-d\TH:i:s\Z')]]);
    }
    if ($action === 'notam' && $method === 'POST') {
        $b = body(4_000_000);
        try {
            // Bulletin envoyé une fois (PDF), puis gardé par la page et renvoyé déjà lu
            $bulletin = is_string($b['pdf'] ?? null) ? Notam::fromPdf((string)base64_decode($b['pdf'], true))
                : (is_array($b['bulletin'] ?? null) ? $b['bulletin'] : throw new \InvalidArgumentException('Add the bulletin first.'));
        } catch (\InvalidArgumentException $e) {
            reply(422, ['error' => 'input', 'message' => $e->getMessage()]);
        }
        if (is_array($b['standard'] ?? null)) {
            // M&B standard : l'aérodrome choisi (et 5 NM autour), toute la journée du vol
            $ad = $ref->point(field($b['standard'], 'aerodrome'));
            $date = field($b['standard'], 'date');
            $context = $ad !== null && $ad['type'] === 'Aerodrome' && is_numeric($ad['lat']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                ? [[[(float)$ad['lat'], (float)$ad['lon']]], [$ad['name']], "{$date}T00:00Z", "{$date}T23:59Z"] : null;
        } else {
            [$input, $errors] = (new PlanService($ref, new InputParser($ref)))->parse($b);
            $context = $errors === [] ? Notam::flightContext((new FlightPlanner($ref))->plan($input), $input, $ref) : null;
        }
        reply(200, ['bulletin' => $bulletin, 'flight' => $context === null ? null : Notam::forFlight($bulletin, ...$context)]);
    }
    if ($action === 'pdf' && $method === 'POST') {
        $flightPdf(body(200_000), (string)($_GET['parts'] ?? 'all'), ($_GET['split'] ?? '') === '1');
    }

    // ----- My flights -----
    if ($action === 'flights' && $method === 'GET') {
        reply(200, ['flights' => $flights->list($student)]);
    }
    if (in_array($action, ['flightGet', 'flightSave', 'flightDelete', 'flightPdf'], true) && $method === 'POST') {
        $b = body(300_000);
        $id = field($b, 'id');
        try {
            Flights::id($id);
            if ($action === 'flightSave') {
                reply(200, ['flight' => $flights->save($student, $id, $b['draft'] ?? null, $b['payload'] ?? null)]);
            }
        } catch (\InvalidArgumentException $e) {
            reply(422, ['error' => 'input', 'message' => $e->getMessage()]);
        }
        if ($action === 'flightDelete') {
            $flights->delete($student, $id);
            reply(200, ['flights' => $flights->list($student)]);
        }
        $f = $flights->get($student, $id) ?? reply(404, ['error' => 'flight']);
        if ($action === 'flightGet') reply(200, ['flight' => ['id' => $f['id'], 'draft' => $f['draft']]]);
        if (!isset($f['payload'])) reply(422, ['error' => 'no_pdf']);
        $flightPdf($f['payload'], (string)($_GET['parts'] ?? 'all'), ($_GET['split'] ?? '') === '1');
    }
    reply(404, ['error' => 'action']);
} catch (\Throwable $e) {
    error_log('[navlog] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    reply(500, ['error' => 'server']);
}
