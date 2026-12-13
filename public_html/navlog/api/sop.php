<?php
// =====================================================================
// API du SOP Trainer (berthiernicolas.fr/sop) : même compte et même jeton que
// Navlog Maker (en-tête X-Access-Code). Accès : SOP Trainer offert dans l'admin,
// abonnement Navlog Maker en cours, ou SOP Trainer acheté (paiement unique, à vie).
// Sans connexion :
//   GET  ?action=info      prix, achat ouvert ou non (PayPal configuré), mode test
//   POST ?action=login     { student, password, remember } -> { token } ; 402 si pas d'accès ;
//                          403 must_change + jeton (compte offert : mot de passe à choisir d'abord)
//   POST ?action=buy       { student, email, password, terms, emailCode? } -> { approveUrl, resume } (page PayPal) ;
//                          nouveau compte sans emailCode : code envoyé par e-mail, 422 field = emailCode
//   POST ?action=confirm   { student, resume } -> retour de PayPal : { paid, token? }
// Avec le jeton :
//   GET  ?action=account   « My account » : accès aux deux outils, e-mail, code Navlog
//   POST ?action=password  { current, password, email?, remember } -> { token } (première connexion : sans current)
//   POST ?action=code      { student, remember } -> { token } vrai numéro demandé dans l'admin (seule action permise après le délai)
//   GET  ?action=content  chapitres et questions approuvés dans l'admin + réglages de l'examen blanc
//   GET  ?action=progress  progression de l'élève
//   POST ?action=read      { topic, read }              chapitre lu / plus lu
//   POST ?action=answers   { results: [{id, score}] }   réponses d'entraînement (score 0..1)
//   POST ?action=exam      { score, n, min, started, topics: {chapitre: [points, total]} } ; réussite calculée ici
//                          (note de _config.json) ; même « started » (ms) déjà reçu : ignoré, 200 + progression
//   read, answers, exam : 1200 envois par heure et par élève au plus (429 too_many_attempts)
// Mot de passe oublié, abonnement : sur Navlog Maker (api/index.php).
// =====================================================================
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['HTTP_X_NAVLOG_RELEASE'] ?? '') === '') {
    header('Clear-Site-Data: "cache", "executionContexts"');    // page restée sur une ancienne version
}

$appDir = is_dir(__DIR__ . '/../_app') ? __DIR__ . '/../_app' : dirname(__DIR__, 2);
require $appDir . '/src/autoload.php';

use Navlog\Sop\Content;
use Navlog\Sop\Progress;
use Navlog\Sop\Review;
use Navlog\Web\Access;
use Navlog\Web\EmailCodes;
use Navlog\Web\FieldException;
use Navlog\Web\Payments;
use Navlog\Web\Mailer;
use Navlog\Web\Plans;
use Navlog\Web\SopPurchases;
use Navlog\Web\StudentAccounts;
use Navlog\Web\Subscriptions;
use Navlog\Web\UsageLog;

const SOP_PREVIEW = ['26201'];                     // compte(s) qui voient le contenu pas encore approuvé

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

$configFile = $appDir . '/config/config.php';
if (!is_file($configFile)) reply(503, ['error' => 'not_configured']);
$config = require $configFile;
$varDir = $config['varDir'] ?? sys_get_temp_dir();
$local = PHP_SAPI === 'cli-server';
$action = (string)($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

try {
    $accounts = new StudentAccounts($varDir);
    $access = new Access($varDir, $accounts);
    // Adresses des pages : jamais tirées de la requête en ligne (liens des e-mails, retour de PayPal)
    $siteUrl = $local ? 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/navlog/' : (string)($config['siteUrl'] ?? 'https://berthiernicolas.fr/navlog/');
    $sopUrl = $local ? 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/sop/' : (string)($config['sopUrl'] ?? 'https://berthiernicolas.fr/sop/');
    $mailer = new Mailer((string)($config['mailFrom'] ?? 'contact@berthiernicolas.fr'), $local ? "$varDir/mail" : null);
    $plans = Plans::fromConfig($config);
    $paypal = Payments::fromConfig($config);
    $subs = new Subscriptions($accounts, $paypal, $mailer, $siteUrl, $plans);
    $purchases = new SopPurchases($accounts, $paypal, $mailer, $sopUrl, $siteUrl, $plans, SopPurchases::priceFromConfig($config),
        strtoupper((string)($config['paypalCurrency'] ?? 'EUR')), new EmailCodes($varDir, $mailer));
    // En local avec de vrais paiements (Stripe sk_live_, PayPal live) : fermé (un essai serait un vrai paiement)
    $salesOpen = Payments::open($config, $local);

    // ----- Sans connexion -----
    if ($action === 'info' && $method === 'GET') {
        reply(200, ['open' => $salesOpen, 'price' => $purchases->priceLabel(), 'introPrice' => $plans->hasIntro() ? $plans->introPrice() : null,
            'monthlyPrice' => $plans->price('monthly'), 'sandbox' => !Payments::live($config), 'provider' => Payments::provider($config)]);
    }
    if ($action === 'login' && $method === 'POST') {
        $b = body(2_000);
        $who = trim(field($b, 'student'));
        $status = $access->login($who, field($b, 'password'), $ip);
        if ($status === 'blocked') reply(429, ['error' => 'too_many_attempts']);
        if ($status !== 'ok') reply(401, ['error' => 'access_code']);
        $s = $purchases->refresh($subs->refresh($accounts->get($who)));
        if (!StudentAccounts::sopAccess($s)) reply(402, ['error' => 'expired', 'student' => $s['student'], 'pending' => ($s['sop']['status'] ?? '') === 'pending']);
        // « Keep me signed in » : 30 jours ; sinon 12 h
        $days = ($b['remember'] ?? false) === true ? StudentAccounts::TOKEN_DAYS : 0.5;
        // Compte créé dans l'admin : jeton qui ne sert qu'à choisir son mot de passe (navlog/api ?action=password), ici même
        if (StudentAccounts::mustChange($s)) {
            reply(403, ['error' => 'must_change', 'token' => $accounts->token($s['student'], null, $days), 'needEmail' => empty($s['email'])]);
        }
        reply(200, ['token' => $accounts->token($s['student'], null, $days)]);
    }
    if ($action === 'buy' && $method === 'POST') {
        if (!$salesOpen) reply(503, ['error' => 'closed']);
        if (!$access->allowed('sopbuy', $ip, 10, 3600)) reply(429, ['error' => 'too_many_attempts']);
        $b = body(2_000);
        reply(200, $purchases->start(field($b, 'student'), field($b, 'email'), field($b, 'password'), ($b['terms'] ?? false) === true, null, field($b, 'emailCode')));
    }
    if ($action === 'confirm' && $method === 'POST') {
        if (!$access->allowed('sopconfirm', $ip, 60, 3600)) reply(429, ['error' => 'too_many_attempts']);
        $b = body(1_000);
        reply(200, $purchases->confirm(field($b, 'student'), field($b, 'resume')));
    }

    // ----- Avec le jeton de connexion -----
    $student = $access->studentOf((string)($_SERVER['HTTP_X_ACCESS_CODE'] ?? ''));
    if ($student === null) reply(401, ['error' => 'access_code']);
    $account = $purchases->refresh($subs->refresh($accounts->get($student)));
    if (!StudentAccounts::sopAccess($account)) reply(402, ['error' => 'expired', 'student' => $student]);
    // Compte offert pas encore utilisé : rien d'autre que le choix du mot de passe
    if (StudentAccounts::mustChange($account) && $action !== 'password') reply(403, ['error' => 'must_change', 'needEmail' => empty($account['email'])]);
    // Vrai numéro demandé dans l'admin et délai passé : rien d'autre tant que l'élève ne l'a pas donné
    if ((StudentAccounts::codeCheck($account)['overdue'] ?? false) && $action !== 'code') reply(403, ['error' => 'code_required']);
    if ($action === 'code' && $method === 'POST') {
        $b = body(1_000);
        if (!$access->allowed('code', $student, 10, 900)) reply(429, ['error' => 'too_many_attempts']);
        $accounts->changeCode($student, field($b, 'student'));     // InvalidArgumentException : 422 + message
        $days = ($b['remember'] ?? false) === true ? StudentAccounts::TOKEN_DAYS : 0.5;
        reply(200, ['token' => $accounts->token(trim(field($b, 'student')), null, $days)]);
    }

    // « My account » : accès aux deux outils, e-mail, mot de passe (mêmes règles que Navlog Maker)
    if ($action === 'account' && $method === 'GET') {
        $view = $subs->view($account);
        $sopPaid = ($account['sop']['status'] ?? '') === 'paid';
        reply(200, [
            'student' => $student,
            'email' => (string)($account['email'] ?? ''),
            'sop' => StudentAccounts::freeSop($account) ? 'offered' : ($sopPaid ? 'bought' : 'included'),
            'boughtAt' => $sopPaid ? ($account['sop']['paidAt'] ?? null) : null,
            'navlog' => StudentAccounts::freeNavlog($account) ? 'offered' : (StudentAccounts::isActive($account) ? 'subscription' : 'none'),
            'paidUntil' => $account['paid']['paidUntil'] ?? null,
            'code' => $view['sopCode'] ?? null,
            'introPrice' => $view['introPrice'] ?? null,
        ]);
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
        reply(200, ['token' => $accounts->token($student, null, $days)]);
    }

    $progress = new Progress($varDir);
    if ($action === 'progress' && $method === 'GET') {
        reply(200, ['progress' => $progress->get($student)]);
    }
    // Le contenu (11 fichiers Markdown + relecture) n'est lu que pour les actions qui s'en servent
    if (!in_array($action, ['content', 'read', 'answers', 'exam'], true)) reply(404, ['error' => 'action']);
    // Envois de progression : bornés (sinon un jeton suffit pour gonfler sans fin le journal du mois) ;
    // 1200 par heure : un élève très rapide (une réponse toutes les 3 s pendant une heure) n'est jamais freiné
    if ($method === 'POST' && !$access->allowed('sopwrite', $student, 1200, 3600)) reply(429, ['error' => 'too_many_attempts']);

    $content = new Content($appDir . '/data/sop');
    $review = new Review($varDir);
    // Aperçu : tout le contenu visible, relu ou non, pour le compte de l'administrateur (essais en ligne avant
    // publication) et en local avec SOP_SHOW_ALL=1. Les élèves ne voient que ce qui est approuvé.
    $preview = in_array($student, SOP_PREVIEW, true) || ($local && getenv('SOP_SHOW_ALL') === '1');
    $approved = $preview ? static fn(): bool => true : $review->approver();
    $topics = $content->published($approved);
    $log = UsageLog::sop($varDir . '/logs');                   // activité pour l'admin (12 mois, sans adresse IP)

    if ($action === 'content' && $method === 'GET') {
        $log->add($student, 'open');
        // Empreintes et noms de fichiers : inutiles à la page
        $clean = static fn(array $i): array => array_diff_key($i, ['hash' => 1, 'file' => 1]);
        reply(200, [
            'student' => $student,
            'preview' => $preview,
            'codeCheck' => StudentAccounts::codeCheck($account),
            'exam' => $content->exam(),
            'topics' => array_map(static fn($t) => array_diff_key($t, ['file' => 1, 'hash' => 1]) + [
                'sections' => array_map($clean, $t['sections']),
                'questions' => array_map($clean, $t['questions']),
            ], $topics),
        ]);
    }
    $knownTopics = array_flip(array_column($topics, 'id'));
    if ($action === 'read' && $method === 'POST') {
        $b = body(1_000);
        $topic = (string)($b['topic'] ?? '');
        if (!isset($knownTopics[$topic])) reply(422, ['error' => 'topic']);
        $read = ($b['read'] ?? true) !== false;
        $p = $progress->read($student, $topic, $read);
        if ($read) $log->add($student, 'read', ['topic' => $topic]);
        reply(200, ['progress' => $p]);
    }
    if ($action === 'answers' && $method === 'POST') {
        $b = body(40_000);
        $known = [];
        foreach ($topics as $t) foreach ($t['questions'] as $q) $known[$q['id']] = true;
        $results = is_array($b['results'] ?? null) ? $b['results'] : [];
        $p = $progress->answers($student, $results, $known);
        // Entraînement : une réponse à la fois. Les réponses d'un examen arrivent ensemble : l'examen est déjà au journal.
        $one = count($results) === 1 && is_array($results[0] ?? null) ? $results[0] : null;
        if ($one !== null && isset($known[(string)($one['id'] ?? '')]) && is_numeric($one['score'] ?? null)) {
            $log->add($student, 'answer', ['q' => (string)$one['id'], 's' => round(max(0.0, min(1.0, (float)$one['score'])), 2)]);
        }
        reply(200, ['progress' => $p]);
    }
    if ($action === 'exam' && $method === 'POST') {
        $p = $progress->exam($student, body(20_000), $knownTopics, $content->exam()['pass']);
        // Examen déjà reçu (même « started », page qui renvoie) : rien de plus, ni au journal
        if ($p === null) reply(200, ['progress' => $progress->get($student)]);
        $e = end($p['exams']);
        if (is_array($e)) $log->add($student, 'exam', ['score' => $e['score'], 'pass' => $e['pass'], 'n' => $e['n'], 'min' => $e['min']]);
        reply(200, ['progress' => $p]);
    }
    reply(404, ['error' => 'action']);
} catch (\InvalidArgumentException $e) {
    reply(422, ['error' => 'input', 'message' => $e->getMessage()] + ($e instanceof FieldException ? ['field' => $e->field] : []));
} catch (\Throwable $e) {
    error_log('[sop] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    reply(500, ['error' => 'server']);
}
