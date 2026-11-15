<?php
// =====================================================================
// API de l'admin Navlog (points et procédures CTR).
//   GET  ?action=data                 points, procédures, listes, avertissements
//   POST ?action=save                 { points, procedures } -> contrôle + écriture (422 si erreurs)
//   GET  ?action=export&file=points   téléchargement JSON (points | ctr_routes)
//   GET  ?action=activity&days=30     journal d'utilisation du site + résumé par élève
//   GET  ?action=townsUsed            villes (GeoNames) prises comme waypoints par les élèves, les plus utilisées d'abord
//   GET  ?action=students             comptes élèves (sans mot de passe) : illimité ou abonnement
//   POST ?action=studentSave          { student, password, access: both|navlog|sop } -> crée (accès offert choisi) /
//                                     remplace le mot de passe (l'élève choisira le sien à sa prochaine connexion)
//   POST ?action=studentAccess        { student, access }   compte offert : Navlog Maker, SOP Trainer ou les deux
//   POST ?action=studentDelete        { student }       (abonnement PayPal résilié, « My flights » effacé)
//   POST ?action=studentUnlimited     { student }       abonné / acheteur SOP / offert en partie -> les deux offerts (abonnement PayPal résilié)
//   POST ?action=sopGrant             { student }       SOP Trainer donné à vie (paiement reçu autrement)
//   POST ?action=sopRevoke            { student }       SOP Trainer retiré (après un remboursement fait chez PayPal)
//   POST ?action=codeAsk              { student, days } vrai numéro demandé (pop-up), accès coupé après days jours ; days = 0 : annulé
//   GET  ?action=backup               ZIP de _app/var (comptes, clé, données publiées, messages, journal)
//   GET  ?action=messages             suggestions des élèves (waypoints / villes manquants)
//   POST ?action=messageStatus        { id, status: new|done }   POST ?action=messageDelete { id }
//   GET  ?action=sopReview            SOP Trainer : tout le contenu (data/sop) + statut de relecture de chaque élément
//   POST ?action=sopReviewSet         { changes: [{ id, status: ok|fix|todo, note }] }
//   GET  ?action=sopProgress          SOP Trainer : progression élève par élève
//   GET  ?action=sopActivity&days=30  SOP Trainer : journal (séances d'entraînement regroupées, achats) + résumé par élève
// Toutes les actions demandent l'en-tête X-Firebase-Token (compte admin du site).
// =====================================================================
declare(strict_types=1);

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Content-Type-Options: nosniff');

$appDir = is_dir(__DIR__ . '/../_app') ? __DIR__ . '/../_app' : dirname(__DIR__, 2);
require $appDir . '/src/autoload.php';

use Navlog\Admin\FirebaseAuth;
use Navlog\Admin\ReferenceValidator;
use Navlog\DataStore;
use Navlog\Sop\Activity as SopActivity;
use Navlog\Sop\Content as SopContent;
use Navlog\Sop\Progress as SopProgress;
use Navlog\Sop\Review as SopReview;
use Navlog\Web\Access;
use Navlog\Web\Flights;
use Navlog\Web\Mailer;
use Navlog\Web\Payments;
use Navlog\Web\Plans;
use Navlog\Web\SopPurchases;
use Navlog\Web\StudentAccounts;
use Navlog\Web\Suggestions;
use Navlog\Web\TownLog;
use Navlog\Web\UsageLog;

function reply(int $code, array $data): never
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$configFile = $appDir . '/config/config.php';
if (!is_file($configFile)) reply(503, ['error' => 'not_configured']);
$config = require $configFile;

$auth = new FirebaseAuth((string)($config['firebaseApiKey'] ?? ''), (string)($config['adminUid'] ?? ''),
    (string)($config['firebaseReferer'] ?? 'https://berthiernicolas.fr/'));
$token = (string)($_SERVER['HTTP_X_FIREBASE_TOKEN'] ?? '');
// Essais en local uniquement : serveur de développement PHP (jamais le cas chez IONOS) + variable d'environnement
$devMode = PHP_SAPI === 'cli-server' && getenv('NAVLOG_DEV_ADMIN') === '1' && $token === 'dev';
// Jetons refusés : 30 par adresse IP et par quart d'heure au plus (pas de martèlement de Google depuis le site)
$varDir = $config['varDir'] ?? sys_get_temp_dir();
$guard = new Access($varDir, new StudentAccounts($varDir));
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (!$devMode && !$guard->allowed('admin', $ip, 30, 900, false)) reply(429, ['error' => 'too_many_attempts']);
$status = $devMode ? 'ok' : $auth->check($token);
if ($status === 'unavailable') reply(502, ['error' => 'google']);
if ($status !== 'ok') {
    $guard->allowed('admin', $ip, 30, 900);
    reply(403, ['error' => 'denied']);
}

$store = new DataStore($appDir . '/data', ($config['varDir'] ?? sys_get_temp_dir()) . '/data');
$action = (string)($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$snapshot = static function () use ($store): array {
    $points = $store->read('points');
    $procedures = $store->read('ctr_routes');
    $aerodromes = $store->read('aerodromes');
    $codes = array_column($aerodromes, 'icao');
    $check = (new ReferenceValidator())->validate($points, $procedures, $codes);
    return [
        'points' => $points,
        'procedures' => $procedures,
        'aerodromeCodes' => $codes,
        'aerodromes' => (object)array_column($aerodromes, 'name', 'icao'),   // titres des blocs de procédures
        'types' => ReferenceValidator::TYPES,
        'uses' => ReferenceValidator::USES,
        'warnings' => $check['warnings'],
        'errors' => $check['errors'],
        'edited' => $store->isEdited('points') || $store->isEdited('ctr_routes'),
    ];
};

try {
    if ($action === 'data' && $method === 'GET') {
        reply(200, $snapshot());
    }
    if ($action === 'save' && $method === 'POST') {
        $body = json_decode((string)file_get_contents('php://input', false, null, 0, 2_000_000), true);
        if (!is_array($body)) reply(400, ['error' => 'json']);
        $codes = array_column($store->read('aerodromes'), 'icao');
        $result = (new ReferenceValidator())->validate($body['points'] ?? null, $body['procedures'] ?? null, $codes);
        if ($result['errors'] !== []) {
            reply(422, ['error' => 'invalid', 'errors' => $result['errors'], 'warnings' => $result['warnings']]);
        }
        $store->write('points', $result['points']);
        $store->write('ctr_routes', $result['procedures']);
        reply(200, ['saved' => true] + $snapshot());
    }
    if ($action === 'townsUsed' && $method === 'GET') {
        reply(200, ['towns' => (new TownLog($config['varDir'] ?? sys_get_temp_dir()))->all($store->refData())]);
    }
    if ($action === 'activity' && $method === 'GET') {
        $days = max(1, min(400, (int)($_GET['days'] ?? 30)));
        $events = (new UsageLog(($config['varDir'] ?? sys_get_temp_dir()) . '/logs'))->recent($days);
        reply(200, ['days' => $days, 'events' => $events, 'students' => UsageLog::byStudent($events)]);
    }
    // Mots de passe des élèves : jamais renvoyés (seule l'empreinte est gardée)
    $students = new StudentAccounts($config['varDir'] ?? sys_get_temp_dir());
    $studentList = static function () use ($students, $config): array {
        $logs = ($config['varDir'] ?? sys_get_temp_dir()) . '/logs';
        $last = array_column(UsageLog::byStudent((new UsageLog($logs))->recent(400)), 'last', 'who');
        // Dernière action sur SOP Trainer, si elle est plus récente
        foreach (UsageLog::sop($logs)->recent(400, 50_000) as $e) {
            if (strcmp($e['t'], $last[$e['who']] ?? '') > 0) $last[$e['who']] = $e['t'];
        }
        return ['students' => array_map(static fn($s) => $s + ['lastActivity' => $last[$s['student']] ?? null], $students->all())];
    };
    if ($action === 'students' && $method === 'GET') {
        reply(200, $studentList());
    }
    if (in_array($action, ['studentSave', 'studentDelete', 'studentUnlimited', 'studentAccess', 'studentUntil', 'sopGrant', 'sopRevoke', 'codeAsk'], true) && $method === 'POST') {
        $body = json_decode((string)file_get_contents('php://input', false, null, 0, 10_000), true);
        if (!is_array($body)) reply(400, ['error' => 'json']);
        $number = strtoupper((string)($body['student'] ?? ''));
        // Supprimé ou passé en illimité : l'abonnement PayPal en cours est résilié (plus de prélèvement)
        $stopPayPal = static function () use ($students, $number, $config): void {
            $s = $students->get($number);
            if (in_array($s['paid']['status'] ?? '', ['active', 'pending', 'suspended'], true)) {
                try {
                    Payments::fromConfig($config)->cancelSubscription($s['paid']['subscriptionId'], 'Account changed by the administrator');
                } catch (\RuntimeException $e) {
                    error_log('[navlog admin] ' . $e->getMessage());   // abonnement jamais approuvé : rien à résilier
                }
            }
        };
        try {
            if ($action === 'studentSave') {
                // Nouveau compte : accès offert choisi (Navlog Maker, SOP Trainer ou les deux) ; compte existant : mot de passe seulement
                $free = (string)($body['access'] ?? 'both');
                if (!in_array($free, StudentAccounts::FREE, true)) throw new \InvalidArgumentException('Choose Navlog Maker, SOP Trainer or both.');
                $isNew = $students->get(trim($number)) === null;
                $students->set($number, (string)($body['password'] ?? ''));
                if ($isNew) $students->setOffered($number, $free);
                if ($isNew && (int)($body['months'] ?? 0) > 0) $students->setOfferedUntil($number, (int)$body['months']);
            } elseif ($action === 'studentUntil') {
                // Accès offert pour un temps (élève qui paie en espèces) : N mois à partir d'aujourd'hui, 0 = sans fin
                $students->setOfferedUntil($number, (int)($body['months'] ?? -1));
            } elseif ($action === 'studentAccess') {
                $s = $students->get(trim($number)) ?? throw new \InvalidArgumentException('Unknown student code.');
                if (!StudentAccounts::wasOffered($s)) throw new \InvalidArgumentException('This account pays for its access: use Make unlimited to offer both.');
                $students->setOffered($number, (string)($body['access'] ?? ''));
            } elseif ($action === 'studentUnlimited') {
                $stopPayPal();
                $students->update($number, static function (array $r): array {
                    // mot de passe choisi à l'inscription (abonnement ou achat SOP) : gardé
                    if (isset($r['paid']) || isset($r['sop'])) $r['ownPassword'] ??= $r['paid']['created'] ?? $r['sop']['created'] ?? StudentAccounts::iso();
                    unset($r['paid'], $r['resume'], $r['sop'], $r['sopResume'], $r['navlogCode'], $r['freeUntil']);
                    $r['free'] = 'both';
                    return $r;
                });
            } elseif ($action === 'codeAsk') {
                $students->askCode($number, (int)($body['days'] ?? 0));
            } elseif ($action === 'sopGrant' || $action === 'sopRevoke') {
                // SOP Trainer à la main ; un remboursement se fait depuis le compte PayPal, pas d'ici
                $varDir = $config['varDir'] ?? sys_get_temp_dir();
                $purchases = new SopPurchases($students, Payments::fromConfig($config),
                    new Mailer((string)($config['mailFrom'] ?? 'contact@berthiernicolas.fr'), PHP_SAPI === 'cli-server' ? "$varDir/mail" : null),
                    (string)($config['sopUrl'] ?? 'https://berthiernicolas.fr/sop/'), (string)($config['siteUrl'] ?? 'https://berthiernicolas.fr/navlog/'),
                    Plans::fromConfig($config));
                $action === 'sopGrant' ? $purchases->grant($number) : $purchases->revoke($number);
            } else {
                $stopPayPal();
                $students->delete($number);
                (new Flights($config['varDir'] ?? sys_get_temp_dir()))->deleteAll($number);   // « My flights » de l'élève aussi
                (new SopProgress($config['varDir'] ?? sys_get_temp_dir()))->delete($number);  // et sa progression SOP
            }
        } catch (\InvalidArgumentException $e) {
            reply(422, ['error' => 'invalid', 'message' => $e->getMessage()]);
        }
        reply(200, ['saved' => true] + $studentList());
    }
    // Suggestions des élèves (waypoints / villes manquants)
    $suggestions = new Suggestions($config['varDir'] ?? sys_get_temp_dir());
    if ($action === 'messages' && $method === 'GET') {
        reply(200, ['messages' => $suggestions->all(), 'new' => $suggestions->countNew()]);
    }
    if (($action === 'messageStatus' || $action === 'messageDelete') && $method === 'POST') {
        $body = json_decode((string)file_get_contents('php://input', false, null, 0, 2_000), true);
        if (!is_array($body)) reply(400, ['error' => 'json']);
        $id = (string)($body['id'] ?? '');
        try {
            $action === 'messageStatus' ? $suggestions->setStatus($id, (string)($body['status'] ?? '')) : $suggestions->delete($id);
        } catch (\InvalidArgumentException $e) {
            reply(422, ['error' => 'invalid', 'message' => $e->getMessage()]);
        }
        reply(200, ['messages' => $suggestions->all(), 'new' => $suggestions->countNew()]);
    }
    // SOP Trainer : relecture du contenu, progression des élèves
    if (in_array($action, ['sopReview', 'sopReviewSet', 'sopProgress', 'sopActivity'], true)) {
        $sop = new SopContent($appDir . '/data/sop');
        $review = new SopReview($config['varDir'] ?? sys_get_temp_dir());
        $items = $sop->items();
        $reviewView = static fn(): array => ['topics' => $sop->topics(), 'errors' => $sop->errors(), 'state' => (object)$review->state($items)];
        if ($action === 'sopReview' && $method === 'GET') reply(200, $reviewView());
        if ($action === 'sopReviewSet' && $method === 'POST') {
            $body = json_decode((string)file_get_contents('php://input', false, null, 0, 400_000), true);
            if (!is_array($body) || !is_array($body['changes'] ?? null)) reply(400, ['error' => 'json']);
            try {
                $review->set($body['changes'], $items);
            } catch (\InvalidArgumentException $e) {
                reply(422, ['error' => 'invalid', 'message' => $e->getMessage()]);
            }
            reply(200, ['saved' => true] + $reviewView());
        }
        if ($action === 'sopProgress' && $method === 'GET') {
            $questionTopics = [];
            foreach ($sop->topics() as $t) foreach ($t['questions'] as $q) $questionTopics[$q['id']] = $t['id'];
            reply(200, [
                'students' => (new SopProgress($config['varDir'] ?? sys_get_temp_dir()))->summaries($questionTopics, count($sop->topics())),
                'topics' => array_map(static fn($t) => ['id' => $t['id'], 'title' => $t['title']], $sop->topics()),
            ]);
        }
        if ($action === 'sopActivity' && $method === 'GET') {
            $days = max(1, min(400, (int)($_GET['days'] ?? 30)));
            $questionTopics = [];
            foreach ($sop->topics() as $t) foreach ($t['questions'] as $q) $questionTopics[$q['id']] = $t['id'];
            // Achats payés de la période (gardés dans les comptes, pas dans le journal)
            $since = time() - $days * 86400;
            $buys = [];
            foreach ($students->all() as $s) {
                $at = $s['sop']['paidAt'] ?? null;
                if (($s['sop']['status'] ?? '') === 'paid' && $at !== null && strtotime($at) >= $since) {
                    $buys[] = ['t' => $at, 'who' => $s['student'], 'by' => (string)($s['sop']['by'] ?? 'paypal')];
                }
            }
            $rows = SopActivity::rows(UsageLog::sop(($config['varDir'] ?? sys_get_temp_dir()) . '/logs')->recent($days, 50_000), $questionTopics, $buys);
            reply(200, [
                'days' => $days,
                'events' => array_slice($rows, 0, 2000),
                'students' => SopActivity::byStudent($rows),
                'topics' => array_map(static fn($t) => ['id' => $t['id'], 'title' => $t['title']], $sop->topics()),
            ]);
        }
    }
    // Sauvegarde de _app/var (comptes, clé, waypoints publiés, messages, journal) : un ZIP à garder sur son PC
    if ($action === 'backup' && $method === 'GET') {
        $var = $config['varDir'] ?? sys_get_temp_dir();
        $file = tempnam(sys_get_temp_dir(), 'navlog-backup');
        $zip = new ZipArchive();
        if ($file === false || $zip->open($file, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create the backup');
        $zip->addFromString('README.txt', "Navlog Maker backup of navlog/_app/var (" . gmdate('Y-m-d H:i') . " UTC).\r\n"
            . "To restore: upload these files and folders into navlog/_app/var/ on the server with FileZilla (replace).\r\n"
            . "Keep this file private: it contains the student accounts and the secret key.\r\n");
        if (is_file("$var/student.key")) $zip->addFile("$var/student.key", 'student.key');
        foreach (['data', 'logs'] as $sub) {
            if (!is_dir("$var/$sub")) continue;
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$var/$sub", FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && !str_starts_with($f->getFilename(), '.')) {   // ni verrou ni fichier temporaire
                    $zip->addFile($f->getPathname(), $sub . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen("$var/$sub") + 1)));
                }
            }
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="navlog-backup-' . gmdate('Ymd-Hi') . '.zip"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        @unlink($file);
        exit;
    }
    if ($action === 'export' && $method === 'GET') {
        $file = (string)($_GET['file'] ?? '');
        if (!in_array($file, DataStore::EDITABLE, true)) reply(404, ['error' => 'file']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '.json"');
        echo json_encode($store->read($file), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION), "\n";
        exit;
    }
    reply(404, ['error' => 'action']);
} catch (\Throwable $e) {
    error_log('[navlog admin] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    reply(500, ['error' => 'server']);
}
