<?php
// =====================================================================
// E-mails programmés (astuces J+1, fin d'essai) depuis une tâche planifiée
// IONOS, si on en crée une : php .../navlog/api/cron.php (toutes les heures).
// Sans tâche planifiée, la page s'en charge à chaque visite (au plus toutes
// les 10 minutes). Jamais exécuté depuis le web.
// =====================================================================
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$appDir = is_dir(__DIR__ . '/../_app') ? __DIR__ . '/../_app' : dirname(__DIR__, 2);
require $appDir . '/src/autoload.php';

use Navlog\Web\Mailer;
use Navlog\Web\Payments;
use Navlog\Web\Plans;
use Navlog\Web\Reminders;
use Navlog\Web\StudentAccounts;
use Navlog\Web\Subscriptions;

$config = require $appDir . '/config/config.php';
$varDir = $config['varDir'] ?? sys_get_temp_dir();
$siteUrl = (string)($config['siteUrl'] ?? 'https://berthiernicolas.fr/navlog/');
$accounts = new StudentAccounts($varDir);
$plans = Plans::fromConfig($config);
$mailer = new Mailer((string)($config['mailFrom'] ?? 'contact@berthiernicolas.fr'));
$subs = new Subscriptions($accounts, Payments::fromConfig($config), $mailer, $siteUrl, $plans);
$sent = (new Reminders($accounts, $subs, $mailer, $plans, $siteUrl, $varDir))->run();
echo "$sent email(s) sent\n";
