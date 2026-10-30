<?php
declare(strict_types=1);

namespace Calsiepa;

require __DIR__ . '/SiepaClient.php';
require __DIR__ . '/ScheduleParser.php';
require __DIR__ . '/Ics.php';
require __DIR__ . '/Accounts.php';
require __DIR__ . '/Sync.php';

// Un plantage ne doit jamais afficher ni journaliser le mot de passe (arguments des traces d'exception).
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');

// Chez IONOS, les en-têtes du .htaccess ne s'appliquent pas aux réponses PHP : envoyés ici.
header('Strict-Transport-Security: max-age=31536000');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

date_default_timezone_set('Europe/Madrid');
$config = require __DIR__ . '/config.php';
// CALSIEPA_VAR / CALSIEPA_BASE : essai local uniquement, pour ne pas écrire de comptes dans le dossier à envoyer.
$config['baseUrl'] = getenv('CALSIEPA_BASE') ?: $config['baseUrl'];
$accounts = new Accounts(getenv('CALSIEPA_VAR') ?: __DIR__ . '/var', $config['encryptionKey']);
$sync = new Sync($accounts, static fn(): SiepaClient => new SiepaClient());

return ['config' => $config, 'accounts' => $accounts, 'sync' => $sync];
