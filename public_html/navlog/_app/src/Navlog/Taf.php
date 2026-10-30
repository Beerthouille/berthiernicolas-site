<?php
// =====================================================================
// TAF brut depuis aviationweather.gov (comme la macro UpdateAllTAF) :
// un TAF par ligne, « XXXX : TAF unavailable » en cas d'échec.
// Cache de 10 minutes par station.
// =====================================================================
declare(strict_types=1);

namespace Navlog;

class Taf   // pas « final » : les tests la remplacent pour ne pas aller sur le réseau
{
    private const URL = 'https://aviationweather.gov/api/data/taf?ids=%s&format=raw';
    private const TTL_S = 600;

    public function __construct(private readonly ?string $cacheDir = null)
    {
    }

    /** @param list<string> $stations */
    public function text(array $stations): string
    {
        $lines = [];
        foreach (array_unique(array_filter(array_map(static fn($s) => strtoupper(trim($s)), $stations))) as $st) {
            if (!preg_match('/^[A-Z0-9]{4}$/', $st)) continue;
            $taf = $this->fetch($st);
            $lines[] = $taf === null ? "$st : TAF unavailable" : ($taf === '' ? "$st : No TAF available" : $taf);
        }
        return implode("\n", $lines);
    }

    /** TAF brut d'une station : '' s'il n'y en a pas, null si aviationweather.gov ne répond pas. */
    public function raw(string $station): ?string
    {
        $station = strtoupper(trim($station));
        return preg_match('/^[A-Z0-9]{4}$/', $station) ? $this->fetch($station) : '';
    }

    private function fetch(string $station): ?string
    {
        $cache = $this->cacheDir === null ? null : $this->cacheDir . "/taf-$station.txt";
        if ($cache !== null && is_file($cache) && filemtime($cache) > time() - self::TTL_S) {
            return (string)file_get_contents($cache);
        }
        $ch = curl_init(sprintf(self::URL, $station));
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
                 CURLOPT_USERAGENT => 'berthiernicolas.fr navlog'];
        // Magasin de certificats du système (utile sous Windows ; sans effet ailleurs)
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === false || $status !== 200) {
            return null;
        }
        // Chaque TAF sur une seule ligne
        $taf = trim((string)preg_replace('/\s+/', ' ', (string)$body));
        if ($cache !== null && (is_dir(dirname($cache)) || @mkdir(dirname($cache), 0700, true))) {
            @file_put_contents($cache, $taf, LOCK_EX);
        }
        return $taf;
    }
}
