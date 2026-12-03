<?php
// QNH Formation — toutes les pages passent par ici (.htaccess en production, routeur de php -S en local).
declare(strict_types=1);

// Serveur de développement (php -S … index.php) : fichiers statiques servis tels quels, jamais _app/
if (PHP_SAPI === 'cli-server') {
    $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!str_contains($path, '/_app') && is_file(__DIR__ . $path)) return false;
} else {
    // En ligne : jamais d'erreur PHP affichée aux visiteurs (elles vont dans le journal du serveur)
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

$boot = require __DIR__ . '/_app/bootstrap.php';
try {
    $app = new QNH\App($boot['config'], $boot['offer'], __DIR__ . '/_app', secrets: $boot['secrets']);
    $app->handle(QNH\Request::fromGlobals());
    // Réponse envoyée : le visiteur n'attend pas la lecture des vols SIEPA qui suit
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    try { $app->afterResponse(); } catch (Throwable $e) { error_log('QNH SIEPA : ' . $e->getMessage()); }
} catch (Throwable $e) {
    // Erreur imprévue : journal côté serveur, page neutre côté visiteur (aucun détail technique)
    error_log('QNH : ' . $e::class . ' ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    echo '<!DOCTYPE html><html lang="fr"><meta charset="UTF-8"><title>QNH Formation</title>'
        . '<p style="font-family:sans-serif;max-width:40em;margin:4em auto">Une erreur est survenue. Réessaie dans un instant. / Something went wrong, please try again.</p>';
}
