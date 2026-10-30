<?php
// =====================================================================
// Villes et villages (GeoNames) pris comme waypoints par les élèves : gardés
// pour l'admin (onglet Waypoints, « Towns used by students »), qui peut en
// faire des waypoints publiés. Mis à jour à chaque PDF de navs.
// Fichier : _app/var/data/towns-used.json
//   nom => { count, first, last, students: [10 derniers numéros] }
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

use Navlog\RefData;

final class TownLog
{
    private const MAX_STUDENTS = 10;
    private string $file;

    public function __construct(string $varDir)
    {
        $this->file = $varDir . '/data/towns-used.json';
    }

    /** Villes de la saisie (routes et dégagements, aller et retour) : celles qui ne sont pas des points publiés. */
    public static function townsOf(array $input, RefData $ref): array
    {
        $names = [];
        foreach (['outbound', 'inbound'] as $dir) {
            foreach (['trip', 'alternate'] as $block) {
                foreach ($input[$dir][$block]['points'] ?? [] as $name) {
                    if (($ref->point((string)$name)['remark'] ?? '') === RefData::TOWN) $names[] = (string)$name;
                }
            }
        }
        return array_values(array_unique($names));
    }

    public function record(string $student, array $towns, ?\DateTimeImmutable $at = null): void
    {
        if ($towns === []) return;
        $now = StudentAccounts::iso($at);
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Cannot create the data folder');
        $fh = fopen($this->file, 'c+');
        if ($fh === false || !flock($fh, LOCK_EX)) throw new \RuntimeException('Cannot lock towns-used.json');
        try {
            $all = json_decode((string)stream_get_contents($fh), true) ?: [];
            foreach ($towns as $name) {
                $t = $all[$name] ?? ['count' => 0, 'first' => $now, 'students' => []];
                $t['count']++;
                $t['last'] = $now;
                $t['students'] = array_slice(array_values(array_unique([$student, ...$t['students']])), 0, self::MAX_STUDENTS);
                $all[$name] = $t;
            }
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /**
     * Pour l'admin : les plus utilisées d'abord, avec leurs coordonnées (pour en faire un waypoint publié) ;
     * celles devenues des points publiés entre-temps sont écartées.
     */
    public function all(RefData $ref): array
    {
        $all = is_file($this->file) ? (json_decode((string)file_get_contents($this->file), true) ?: []) : [];
        $out = [];
        foreach ($all as $name => $t) {
            $p = $ref->point((string)$name);
            if ($p === null || ($p['remark'] ?? '') !== RefData::TOWN) continue;
            $out[] = ['name' => (string)$name, 'lat' => $p['lat'], 'lon' => $p['lon']] + $t;
        }
        usort($out, static fn($a, $b) => [$b['count'], $b['last']] <=> [$a['count'], $a['last']]);
        return $out;
    }
}
