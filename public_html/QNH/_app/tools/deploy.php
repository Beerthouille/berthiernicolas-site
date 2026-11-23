<?php
// =====================================================================
// Prépare le dossier à envoyer chez IONOS : public_html/QNH (ensuite FileZilla).
//   php "QNH coaching/site/_app/tools/deploy.php" [dossier_cible] [--dry-run]
//
// Copie le site (index.php, .htaccess, assets/, _app/) en laissant de côté les tests, le README et
// les données de développement. Ne touche JAMAIS à _app/var/ (données réelles du serveur).
// Supprime de la cible les fichiers qui n'existent plus dans le site (dont l'ancien site statique),
// sauf _app/var/ et _app/config/secrets.php.
// =====================================================================
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit("En ligne de commande uniquement.\n");

$site = dirname(__DIR__, 2);
$args = array_values(array_filter(array_slice($argv, 1), fn($a) => $a !== '--dry-run'));
$dry = in_array('--dry-run', $argv, true);
$target = rtrim(str_replace('\\', '/', $args[0] ?? dirname($site, 2) . '/public_html/QNH'), '/');

// Fichiers jamais envoyés
// secrets.php : la copie locale porte la clé de TEST ; le serveur garde la sienne (clés live)
$skip = fn(string $rel) => $rel === 'README.md' || $rel === '_app/config/secrets.php'
    || str_starts_with($rel, '_app/var/') || str_starts_with($rel, '_app/tests/')
    || preg_match('~(^|/)\.(git|DS_Store)~', $rel);
// Fichiers de la cible jamais supprimés (vivent sur le serveur)
$keep = fn(string $rel) => str_starts_with($rel, '_app/var/') || $rel === '_app/config/secrets.php';

/** @return array<string, string> chemin relatif => chemin absolu */
function listFiles(string $dir): array
{
    $out = [];
    if (!is_dir($dir)) return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $out[ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/')] = $f->getPathname();
    }
    ksort($out);
    return $out;
}

$source = array_filter(listFiles($site), fn($rel) => !$skip($rel), ARRAY_FILTER_USE_KEY);
foreach (['index.php', '.htaccess', '_app/.htaccess', '_app/bootstrap.php', 'assets/css/qnh.css'] as $must) {
    if (!isset($source[$must])) { fwrite(STDERR, "Fichier indispensable absent : $must\n"); exit(1); }
}
if (isset($source['_app/config/secrets.php'])) { fwrite(STDERR, "secrets.php ne doit jamais être copié\n"); exit(1); }
if (!is_file("$target/_app/config/secrets.php")) {
    echo "Note : pas de _app/config/secrets.php dans la cible — créer celui du serveur (clés live) à partir de secrets.sample.php ; d'ici là le paiement par carte reste fermé.\n";
}

$current = listFiles($target);
$add = $update = $remove = [];
foreach ($source as $rel => $abs) {
    if (!isset($current[$rel])) $add[] = $rel;
    elseif (hash_file('sha256', $abs) !== hash_file('sha256', $current[$rel])) $update[] = $rel;
}
foreach ($current as $rel => $abs) {
    if (!isset($source[$rel]) && !$keep($rel)) $remove[] = $rel;
}

printf("%s -> %s%s\n", $site, $target, $dry ? '   (essai : rien n\'est écrit)' : '');
printf("  %d nouveaux, %d modifiés, %d supprimés, %d inchangés\n", count($add), count($update), count($remove), count($source) - count($add) - count($update));
foreach ($remove as $rel) echo "  - $rel\n";
if ($dry) exit(0);

foreach ([...$add, ...$update] as $rel) {
    $dest = "$target/$rel";
    if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0755, true);
    if (!copy($source[$rel], $dest)) { fwrite(STDERR, "Copie impossible : $rel\n"); exit(1); }
}
foreach ($remove as $rel) unlink("$target/$rel");
// Dossiers devenus vides (hors _app/var)
$dirs = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($dirs as $d) {
    if ($d->isDir() && !str_contains(str_replace('\\', '/', $d->getPathname()), '/_app/var') && count(scandir($d->getPathname())) === 2) rmdir($d->getPathname());
}
echo "Terminé. Envoie public_html/QNH avec FileZilla (sans écraser _app/var sur le serveur).\n";
