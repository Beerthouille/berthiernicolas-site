<?php
// =====================================================================
// QNH Formation — chargement commun (pages, tests).
// Le dossier _app n'est jamais servi directement (voir _app/.htaccess).
// =====================================================================
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'QNH\\')) {
        $file = __DIR__ . '/src/QNH/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) require $file;
    }
});

return [
    'config' => require __DIR__ . '/config/config.php',
    'offer' => require __DIR__ . '/config/offer.php',
    'secrets' => is_file(__DIR__ . '/config/secrets.php') ? require __DIR__ . '/config/secrets.php' : [],
];
