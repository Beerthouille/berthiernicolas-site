<?php
// =====================================================================
// Vent prévu pour une nav (pré-remplissage : l'élève le vérifie sur Windy
// ou AEMET, SOP 2511) : modèle ECMWF IFS 0,25° servi par Open-Meteo, aux
// niveaux 900 à 700 hPa, ramené à l'altitude prévue grâce à la hauteur
// géopotentielle du jour, à l'heure la plus proche, moyenné (vecteurs) sur
// les points de la route.
// Open-Meteo est gratuit pour un usage non commercial : avec une clé
// (config « openMeteoKey ») l'adresse « customer-api » est utilisée.
// Cache de 30 min par demande (_app/var/tmp).
// =====================================================================
declare(strict_types=1);

namespace Navlog;

class Winds   // pas « final » : les tests remplacent fetch() pour ne pas aller sur le réseau
{
    public const MODEL = 'ecmwf_ifs025';
    private const LEVELS = [900, 850, 800, 750, 700];
    private const TTL_S = 1800;
    private const MAX_POINTS = 8;

    public function __construct(private readonly ?string $cacheDir = null, private readonly string $apiKey = '')
    {
    }

    /**
     * @param list<array{0: float, 1: float}> $points  points de la route (lat, lon)
     * @return ?array{dir: int, speed: int, model: string, levelFt: int, hour: string}  null : prévision indisponible
     */
    public function forRoute(array $points, \DateTimeImmutable $at, float $altitudeFt): ?array
    {
        if ($points === []) return null;
        $points = self::spread($points, self::MAX_POINTS);
        $data = $this->fetch($points, $at->format('Y-m-d'));
        if ($data === null) return null;
        $hour = $at->setTime((int)$at->format('H'), 0)->modify((int)$at->format('i') >= 30 ? '+1 hour' : '+0 hour');
        $u = $v = 0.0;
        $n = 0;
        foreach (array_is_list($data) ? $data : [$data] as $loc) {
            $i = array_search($hour->format('Y-m-d\TH:i'), $loc['hourly']['time'] ?? [], true);
            if ($i === false) continue;
            $w = self::atAltitude($loc['hourly'], $i, $altitudeFt * 0.3048);
            if ($w === null) continue;
            $rad = deg2rad($w[0]);
            $u += -$w[1] * sin($rad);                         // direction d'où vient le vent -> vecteur
            $v += -$w[1] * cos($rad);
            $n++;
        }
        if ($n === 0) return null;
        $u /= $n;
        $v /= $n;
        $speed = (int)round(sqrt($u * $u + $v * $v));
        $dir = $speed === 0 ? 0 : (int)round(fmod(rad2deg(atan2(-$u, -$v)) + 360, 360));
        return ['dir' => $dir === 0 && $speed > 0 ? 360 : $dir, 'speed' => $speed, 'model' => 'ECMWF', 'levelFt' => (int)round($altitudeFt), 'hour' => $hour->format('H:i')];
    }

    /** Vent (direction, vitesse kt) à l'altitude (m) : interpolé entre les deux niveaux qui l'encadrent. */
    public static function atAltitude(array $h, int $i, float $altM): ?array
    {
        $levels = [];
        foreach (self::LEVELS as $p) {
            $z = $h["geopotential_height_{$p}hPa"][$i] ?? null;
            $s = $h["wind_speed_{$p}hPa"][$i] ?? null;
            $d = $h["wind_direction_{$p}hPa"][$i] ?? null;
            if ($z !== null && $s !== null && $d !== null) $levels[] = [(float)$z, (float)$s, (float)$d];
        }
        if ($levels === []) return null;
        usort($levels, static fn($a, $b) => $a[0] <=> $b[0]);
        if ($altM <= $levels[0][0]) return [$levels[0][2], $levels[0][1]];
        $last = $levels[count($levels) - 1];
        if ($altM >= $last[0]) return [$last[2], $last[1]];
        for ($k = 0; $k < count($levels) - 1; $k++) {
            [$z1, $s1, $d1] = $levels[$k];
            [$z2, $s2, $d2] = $levels[$k + 1];
            if ($altM < $z1 || $altM > $z2) continue;
            $f = ($altM - $z1) / (($z2 - $z1) ?: 1);
            // En vecteurs : 350° et 010° donnent 000°, pas 180°
            $u = -((1 - $f) * $s1 * sin(deg2rad($d1)) + $f * $s2 * sin(deg2rad($d2)));
            $v = -((1 - $f) * $s1 * cos(deg2rad($d1)) + $f * $s2 * cos(deg2rad($d2)));
            return [fmod(rad2deg(atan2(-$u, -$v)) + 360, 360), sqrt($u * $u + $v * $v)];
        }
        return null;
    }

    /** Au plus $max points répartis le long de la route (le premier et le dernier toujours). */
    private static function spread(array $points, int $max): array
    {
        $n = count($points);
        if ($n <= $max) return $points;
        $out = [];
        for ($k = 0; $k < $max; $k++) $out[] = $points[(int)round($k * ($n - 1) / ($max - 1))];
        return $out;
    }

    /** Réponse d'Open-Meteo (une entrée par point, ou un objet pour un seul point) ; null en cas d'échec. */
    protected function fetch(array $points, string $date): ?array
    {
        $vars = [];
        foreach (self::LEVELS as $p) array_push($vars, "wind_speed_{$p}hPa", "wind_direction_{$p}hPa", "geopotential_height_{$p}hPa");
        $query = http_build_query([
            'latitude' => implode(',', array_map(static fn($p) => round($p[0], 3), $points)),
            'longitude' => implode(',', array_map(static fn($p) => round($p[1], 3), $points)),
            'hourly' => implode(',', $vars), 'models' => self::MODEL, 'wind_speed_unit' => 'kn',
            'start_date' => $date, 'end_date' => $date, 'timezone' => 'GMT',
        ] + ($this->apiKey !== '' ? ['apikey' => $this->apiKey] : []));
        $url = ($this->apiKey !== '' ? 'https://customer-api.open-meteo.com' : 'https://api.open-meteo.com') . "/v1/forecast?$query";
        $cache = $this->cacheDir === null ? null : $this->cacheDir . '/wind-' . md5($url) . '.json';
        if ($cache !== null && is_file($cache) && filemtime($cache) > time() - self::TTL_S) {
            return json_decode((string)file_get_contents($cache), true);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT => 'berthiernicolas.fr navlog']
            + (defined('CURLSSLOPT_NATIVE_CA') ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA] : []));   // magasin de certificats de Windows
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = is_string($body) && $code === 200 ? json_decode($body, true) : null;
        if (!is_array($data)) {
            error_log("[navlog winds] Open-Meteo HTTP $code");
            return null;
        }
        if ($cache !== null) {
            @mkdir(dirname($cache), 0700, true);
            @file_put_contents($cache, json_encode($data));
        }
        return $data;
    }
}
