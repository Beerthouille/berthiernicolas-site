<?php
// =====================================================================
// Fichiers de données. Les fichiers modifiables par l'admin (points,
// procédures CTR) sont écrits dans un dossier à part (_app/var/data), que
// le déploiement ne touche pas ; sinon on lit la version livrée (data/).
// Chaque écriture garde une copie horodatée de la version précédente.
// =====================================================================
declare(strict_types=1);

namespace Navlog;

final class DataStore
{
    public const EDITABLE = ['points', 'ctr_routes'];
    private const KEEP_BACKUPS = 30;

    public function __construct(private readonly string $baseDir, private readonly string $editDir)
    {
    }

    public function path(string $name): string
    {
        $edited = "$this->editDir/$name.json";
        return in_array($name, self::EDITABLE, true) && is_file($edited) ? $edited : "$this->baseDir/$name.json";
    }

    public function isEdited(string $name): bool
    {
        return $this->path($name) !== "$this->baseDir/$name.json";
    }

    public function read(string $name): array
    {
        $raw = @file_get_contents($this->path($name));
        if ($raw === false) {
            throw new \RuntimeException("Missing data file: $name.json");
        }
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if ($name === 'points') {
            // Fichiers publiés avant le renommage : « Turning point » -> « Waypoint »
            foreach ($data as &$p) {
                $p['type'] = RefData::pointType((string)($p['type'] ?? ''));
            }
            unset($p);
        }
        if ($name === 'ctr_routes' && $this->isEdited($name)) {
            $data = $this->entriesInFlightOrder($data);
        }
        return $data;
    }

    /**
     * Procédures ENTRY publiées avant le 22/10/2026 : points depuis l'aérodrome (convention Excel).
     * Elles sont maintenant dans l'ordre de vol ; une ENTRY qui est exactement l'inverse de celle
     * livrée (data/) est donc une ancienne : on la retourne. Les autres ne bougent pas.
     */
    private function entriesInFlightOrder(array $routes): array
    {
        $shipped = [];
        foreach (json_decode((string)@file_get_contents("$this->baseDir/ctr_routes.json"), true) ?: [] as $r) {
            if (strtoupper((string)($r['use'] ?? '')) === 'ENTRY') {
                $shipped[RefData::key($r['airfield']) . '|' . RefData::key($r['name'])] = $r['points'];
            }
        }
        foreach ($routes as &$r) {
            $points = $r['points'] ?? [];
            $mine = $shipped[RefData::key((string)($r['airfield'] ?? '')) . '|' . RefData::key((string)($r['name'] ?? ''))] ?? null;
            if (strtoupper((string)($r['use'] ?? '')) === 'ENTRY' && count($points) > 1 && $mine !== null
                && $points !== $mine && array_reverse($points) === $mine) {
                $r['points'] = $mine;
            }
        }
        unset($r);
        return $routes;
    }

    public function refData(): RefData
    {
        return new RefData(
            $this->read('points'), $this->read('ctr_routes'), $this->read('aerodromes'),
            $this->read('fleet'), $this->read('aircraft_types'), $this->read('settings'),
            is_file("$this->baseDir/towns.json") ? "$this->baseDir/towns.json" : null,   // villes (GeoNames), jamais modifiées dans l'admin
        );
    }

    /** Écrit un fichier modifiable (copie de sauvegarde de la version actuelle, puis remplacement atomique). */
    public function write(string $name, array $data): void
    {
        if (!in_array($name, self::EDITABLE, true)) {
            throw new \InvalidArgumentException("$name is not editable");
        }
        $backups = "$this->editDir/backups";
        if (!is_dir($backups) && !@mkdir($backups, 0700, true) && !is_dir($backups)) {
            throw new \RuntimeException('Cannot create the data folder');
        }
        $current = $this->path($name);
        if (is_file($current)) {
            copy($current, sprintf('%s/%s-%s.json', $backups, $name, gmdate('Ymd-His')));
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        $tmp = "$this->editDir/.$name." . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false || !rename($tmp, "$this->editDir/$name.json")) {
            @unlink($tmp);
            throw new \RuntimeException("Cannot write $name.json");
        }
        // On ne garde que les dernières sauvegardes
        $old = glob("$backups/$name-*.json") ?: [];
        sort($old);
        foreach (array_slice($old, 0, max(0, count($old) - self::KEEP_BACKUPS)) as $f) {
            @unlink($f);
        }
    }
}
