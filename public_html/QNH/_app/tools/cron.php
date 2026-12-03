<?php
// =====================================================================
// Tâches de fond sans attendre une visite : rappels de séance et vols SIEPA.
//   php _app/tools/cron.php        (toutes les 15 min, par une tâche planifiée « cron » chez IONOS si l'offre le permet)
// Sans tâche planifiée, les mêmes tâches tournent déjà après chaque visite du site (index.php) : le cron les rend ponctuelles
// même quand personne ne visite le site.
// =====================================================================
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit("En ligne de commande uniquement.\n");
$boot = require dirname(__DIR__) . '/bootstrap.php';
// Mailer réel : en ligne de commande, l'App écrirait sinon les e-mails dans var/outbox (mode tests)
$mailer = new QNH\Mailer($boot['config']['mail_from'], $boot['config']['mail_name'], null);
(new QNH\App($boot['config'], $boot['offer'], dirname(__DIR__), mailer: $mailer, secrets: $boot['secrets']))->afterResponse();
