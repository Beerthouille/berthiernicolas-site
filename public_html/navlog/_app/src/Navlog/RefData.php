<?php
// Données de référence (data/*.json) : points, procédures CTR, aérodromes,
// flotte, types d'avion, réglages. Les recherches par nom ignorent la casse,
// comme XLOOKUP / FILTER dans Excel.
declare(strict_types=1);

namespace Navlog;

final class RefData
{
    /** @var array<string, array{name: string, type: string, airfield: string, lat: ?float, lon: ?float, var: ?float, remark: string}> */
    private array $points = [];
    /** @var array<string, array{icao: string, name: string, elevation: ?float, freq: string, taf: string}> */
    private array $aerodromes = [];
    /** @var array<string, array{type: string, registration: string, bem: ?float, moment: ?float}> */
    private array $fleet = [];

    /**
     * @param list<array<string, mixed>> $points
     * @param list<array{airfield: string, name: string, points: list<string>, use: string}> $ctrRoutes
     * @param list<array<string, mixed>> $aerodromes
     * @param list<array<string, mixed>> $fleet
     * @param array<string, array<string, mixed>> $aircraftTypes
     * @param array<string, mixed> $settings
     */
    public function __construct(
        array $points,
        public readonly array $ctrRoutes,
        array $aerodromes,
        array $fleet,
        public readonly array $aircraftTypes,
        public readonly array $settings,
        private readonly ?string $townsFile = null,      // data/towns.json (GeoNames) : lu seulement si un nom n'est pas un point publié
    ) {
        foreach ($points as $p) {
            $p['type'] = self::pointType((string)($p['type'] ?? ''));
            $this->points[self::key($p['name'])] ??= $p;   // XLOOKUP : la 1re occurrence gagne
        }
        foreach ($aerodromes as $a) {
            $this->aerodromes[self::key($a['icao'])] ??= $a;
        }
        foreach ($fleet as $f) {
            $this->fleet[self::key($f['registration'])] ??= $f;
        }
    }

    public static function load(string $dir): self
    {
        $read = static function (string $name) use ($dir): array {
            $raw = file_get_contents("$dir/$name.json");
            if ($raw === false) {
                throw new \RuntimeException("Missing data file: $name.json");
            }
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        };
        return new self(
            $read('points'),
            $read('ctr_routes'),
            $read('aerodromes'),
            $read('fleet'),
            $read('aircraft_types'),
            $read('settings'),
            is_file("$dir/towns.json") ? "$dir/towns.json" : null,
        );
    }

    // ----- Villes et villages (GeoNames) : waypoints libres, cliqués sur la carte -----
    public const TOWN = 'Town';
    /** @var ?array<string, array{0: string, 1: float, 2: float, 3: int}> */
    private ?array $towns = null;

    /** @return array<string, array{0: string, 1: float, 2: float, 3: int}> clé = nom en minuscules */
    private function towns(): array
    {
        if ($this->towns === null) {
            $data = $this->townsFile === null ? [] : json_decode((string)file_get_contents($this->townsFile), true);
            $this->towns = [];
            foreach ($data['towns'] ?? [] as $t) $this->towns[self::key((string)$t[0])] = $t;
        }
        return $this->towns;
    }

    /** Ville ou village (pas un point publié) sous forme de point « Waypoint », remarque « Town ». */
    public function town(string $name): ?array
    {
        $t = $this->towns()[self::key($name)] ?? null;
        return $t === null ? null : ['name' => $t[0], 'type' => self::WAYPOINT, 'airfield' => '', 'lat' => $t[1], 'lon' => $t[2], 'var' => null, 'remark' => self::TOWN];
    }

    /**
     * Noms à dessiner sur la carte : villes et villages dans le cadre, de rang $maxRank au plus (0 ville, 1 bourg,
     * 2 village), les plus importants d'abord, $limit au plus. Format compact [nom, lat, lon, rang].
     * @return list<array{0: string, 1: float, 2: float, 3: int}>
     */
    public function townsIn(float $s, float $w, float $n, float $e, int $maxRank, int $limit): array
    {
        $out = [];
        foreach ($this->towns() as $t) {
            if ($t[3] <= $maxRank && $t[1] >= $s && $t[1] <= $n && $t[2] >= $w && $t[2] <= $e) $out[] = $t;
        }
        usort($out, static fn($a, $b) => $a[3] <=> $b[3]);   // usort est stable : ordre du fichier (population) gardé
        return array_slice($out, 0, $limit);
    }

    /**
     * Ville ou village le plus proche de (lat, lon) à moins de $radiusNm ; les plus grandes d'abord
     * à distance presque égale (un bourg plutôt que le hameau voisin). null si rien d'assez près.
     * @return ?array{name: string, lat: float, lon: float, rank: int, distanceNm: float}
     */
    public function nearestTown(float $lat, float $lon, float $radiusNm): ?array
    {
        $best = null;
        $k = cos(deg2rad($lat));
        foreach ($this->towns() as $t) {
            $d = sqrt((($t[1] - $lat) * 60) ** 2 + (($t[2] - $lon) * 60 * $k) ** 2);
            if ($d > $radiusNm) continue;
            $score = $d + $t[3] * $radiusNm * 0.15;          // rang 0 ville, 1 bourg, 2 village
            if ($best === null || $score < $best[0]) $best = [$score, $t, $d];
        }
        return $best === null ? null : ['name' => $best[1][0], 'lat' => $best[1][1], 'lon' => $best[1][2], 'rank' => $best[1][3], 'distanceNm' => round($best[2], 2)];
    }

    /** Types de point : Aerodrome, CTR point, Waypoint (ancien nom Excel « Turning point », encore lu). */
    public const WAYPOINT = 'Waypoint';

    public static function pointType(string $type): string
    {
        return strcasecmp(trim($type), 'Turning point') === 0 ? self::WAYPOINT : trim($type);
    }

    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /** @return list<array<string, mixed>> */
    public function allPoints(): array
    {
        return array_values($this->points);
    }

    /**
     * Configuration M&B d'un type ; null s'il n'y a pas de fiche, ou si la fiche est réservée
     * à certaines immatriculations (« registrations », ex. P2006 NG) et que l'avion n'en fait pas partie.
     */
    public function massBalanceConfig(string $type, ?string $registration = null): ?array
    {
        $cfg = $this->aircraftTypes[$type] ?? null;
        if ($cfg === null || $registration === null || empty($cfg['registrations'])) {
            return $cfg;
        }
        return in_array(strtoupper(trim($registration)), array_map('strtoupper', $cfg['registrations']), true) ? $cfg : null;
    }

    /** @return list<array<string, mixed>> */
    public function allAircraft(): array
    {
        return array_values($this->fleet);
    }

    /** Point publié (admin) ; sinon ville ou village de GeoNames (remarque « Town »). */
    public function point(string $name): ?array
    {
        return $this->points[self::key($name)] ?? $this->town($name);
    }

    public function aerodrome(string $icao): ?array
    {
        return $this->aerodromes[self::key($icao)] ?? null;
    }

    public function aircraft(string $registration): ?array
    {
        return $this->fleet[self::key($registration)] ?? null;
    }

    /** Point dont les coordonnées sont exploitables (sinon Excel affiche « ? »). */
    public function locatedPoint(string $name): ?array
    {
        $p = $this->point($name);
        if ($p === null || !is_numeric($p['lat']) || !is_numeric($p['lon'])
            || abs((float)$p['lat']) > 90 || abs((float)$p['lon']) > 180) {
            return null;
        }
        return $p;
    }

    /**
     * Variation d'un point (colonne VAR CALC) : la sienne, sinon celle de son
     * aérodrome de rattachement, sinon la valeur par défaut. Point inconnu : défaut.
     */
    public function variation(string $name): float
    {
        $default = (float)$this->settings['varDefault'];
        $p = $this->point($name);
        if ($p === null || $p['name'] === '') {
            return $default;
        }
        if (is_numeric($p['var'])) {
            return (float)$p['var'];
        }
        if ($p['airfield'] !== '') {
            $ad = $this->point($p['airfield']);
            if ($ad !== null && is_numeric($ad['var'])) {
                return (float)$ad['var'];
            }
        }
        return $default;
    }

    public function setting(string ...$path): mixed
    {
        $v = $this->settings;
        foreach ($path as $k) {
            $v = $v[$k];
        }
        return $v;
    }
}
