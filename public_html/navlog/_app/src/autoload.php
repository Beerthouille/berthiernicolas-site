<?php
// Chargement automatique des classes Navlog\* depuis src/Navlog/.
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Navlog\\')) {
        $file = __DIR__ . '/Navlog/' . str_replace('\\', '/', substr($class, 7)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// Bibliothèques PDF (vendor/ à côté de src/) : Dompdf, FPDF puis FPDI qui l'étend
$vendor = dirname(__DIR__) . '/vendor';
if (is_dir($vendor)) {
    require_once $vendor . '/dompdf/autoload.inc.php';
    require_once $vendor . '/fpdf/fpdf.php';
    require_once $vendor . '/fpdi/src/autoload.php';
}
