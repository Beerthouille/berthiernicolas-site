<?php
// Mesure d'audience (pour mesurer les publicités de Nicolas), seulement avec le consentement du visiteur.
// - Sans choix ou refus : un simple compteur de pages par jour (ni cookie, ni IP, ni navigateur).
// - Avec consentement : cookie « qnh_vid » (13 mois) et chaque page vue (adresse IP, page, provenance, campagne utm_…,
//   appareil, navigateur) dans var/analytics/AAAA-MM.jsonl. Réservations, achats et comptes du visiteur portent son
//   identifiant : l'admin relie ainsi chaque campagne aux réservations et au chiffre d'affaires.
// Tout est effacé au bout de 13 mois.
declare(strict_types=1);

namespace QNH;

final class Tracker
{
    public const CONSENT = 'qnh_consent';
    public const VISITOR = 'qnh_vid';
    public const CONSENT_S = 182 * 86400;   // le choix est redemandé au bout de 6 mois
    public const VISITOR_S = 395 * 86400;   // 13 mois au plus
    private const KEEP_MONTHS = 13;
    private const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public function __construct(private readonly string $dir)
    {
    }

    /** 'yes' | 'no' | null (pas encore choisi) */
    public static function consent(Request $r): ?string
    {
        $c = $r->cookies[self::CONSENT] ?? null;
        return in_array($c, ['yes', 'no'], true) ? $c : null;
    }

    /** Identifiant du visiteur s'il a accepté (sinon null). */
    public static function vid(Request $r): ?string
    {
        $v = $r->cookies[self::VISITOR] ?? null;
        return self::consent($r) === 'yes' && is_string($v) && preg_match('/^[a-f0-9]{20}$/', $v) ? $v : null;
    }

    public static function isBot(string $ua): bool
    {
        return $ua === '' || (bool)preg_match('/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless|lighthouse/i', $ua);
    }

    /**
     * Page vue (GET, page publique affichée). Renvoie l'identifiant à poser en cookie s'il est nouveau, sinon null.
     */
    public function pageview(Request $r, string $page, string $lang, string $path, \DateTimeImmutable $now): ?string
    {
        if (self::isBot($r->userAgent)) return null;
        if (self::consent($r) !== 'yes') {
            $this->count($now, 'views', $page);
            return null;
        }
        $vid = self::vid($r);
        $new = $vid === null;
        $vid ??= bin2hex(random_bytes(10));
        $row = ['t' => $now->format(DATE_ATOM), 'vid' => $vid, 'ip' => $r->ip, 'page' => $page, 'lang' => $lang,
            'path' => mb_substr($path, 0, 300), 'ref' => self::externalReferer($r), 'ua' => mb_substr($r->userAgent, 0, 300)];
        foreach (self::UTM as $k) if (isset($r->query[$k]) && is_string($r->query[$k]) && $r->query[$k] !== '') $row[$k] = mb_substr($r->query[$k], 0, 100);
        foreach (['gclid' => 'Google Ads', 'fbclid' => 'Facebook / Instagram Ads', 'msclkid' => 'Microsoft Ads'] as $k => $name) {
            if (isset($r->query[$k]) && !isset($row['utm_source'])) $row['utm_source'] = $name;
        }
        $this->append($now, $row);
        return $new ? $vid : null;
    }

    /** Choix du bandeau, compté sans rien sur la personne (taux d'acceptation). */
    public function choice(string $choice, \DateTimeImmutable $now): void
    {
        $this->count($now, 'choices', $choice);
    }

    // ---------- Lecture (admin) ----------

    /** Pages vues avec consentement entre deux dates (incluses), dans l'ordre. */
    public function views(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        for ($m = $from->modify('first day of this month')->setTime(0, 0); $m <= $to; $m = $m->modify('+1 month')) {
            $file = "$this->dir/" . $m->format('Y-m') . '.jsonl';
            if (!is_file($file)) continue;
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $row = json_decode($line, true);
                if (!is_array($row)) continue;
                $t = substr($row['t'], 0, 10);
                if ($t >= $from->format('Y-m-d') && $t <= $to->format('Y-m-d')) $out[] = $row;
            }
        }
        return $out;
    }

    /** Compteurs anonymes : ['views' => [jour => [page => n]], 'choices' => [jour => [yes|no|reset => n]]] */
    public function counts(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = ['views' => [], 'choices' => []];
        for ($m = $from->modify('first day of this month')->setTime(0, 0); $m <= $to; $m = $m->modify('+1 month')) {
            $file = "$this->dir/counts-" . $m->format('Y-m') . '.json';
            $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
            if (!is_array($data)) continue;
            foreach (['views', 'choices'] as $kind) {
                foreach ($data[$kind] ?? [] as $day => $n) {
                    if ($day >= $from->format('Y-m-d') && $day <= $to->format('Y-m-d')) $out[$kind][$day] = $n;
                }
            }
        }
        return $out;
    }

    /** Provenance lisible : campagne utm, sinon site d'où vient le visiteur, sinon « Accès direct ». */
    public static function source(array $row): string
    {
        if (isset($row['utm_source'])) return $row['utm_source'] . (isset($row['utm_medium']) ? ' / ' . $row['utm_medium'] : '');
        $host = (string)parse_url((string)($row['ref'] ?? ''), PHP_URL_HOST);
        if ($host === '') return 'Accès direct';
        $host = preg_replace('/^(www|m|l|lm)\./', '', $host);
        foreach (['google.' => 'Google', 'bing.' => 'Bing', 'duckduckgo.' => 'DuckDuckGo', 'instagram.' => 'Instagram', 'facebook.' => 'Facebook',
            'linkedin.' => 'LinkedIn', 'youtube.' => 'YouTube', 't.co' => 'X (Twitter)', 'tiktok.' => 'TikTok', 'whatsapp.' => 'WhatsApp'] as $k => $name) {
            if (str_starts_with($host, $k) || str_contains($host, ".$k")) return $name;
        }
        return $host;
    }

    /** Appareil et navigateur, d'après le navigateur annoncé. */
    public static function device(string $ua): array
    {
        $kind = preg_match('/iPad|Tablet/i', $ua) ? 'Tablette' : (preg_match('/Mobi|Android/i', $ua) ? 'Mobile' : 'Ordinateur');
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => 'Autre',
        };
        $os = match (true) {
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => '',
        };
        return ['kind' => $kind, 'browser' => $browser, 'os' => $os];
    }

    // ---------- Écriture ----------

    private static function externalReferer(Request $r): string
    {
        $host = (string)parse_url($r->referer, PHP_URL_HOST);
        if ($host === '' || $host === explode(':', $r->host)[0]) return '';
        return mb_substr(preg_replace('/[?#].*$/', '', $r->referer) ?? '', 0, 200);   // sans paramètres : rien de personnel
    }

    private function append(\DateTimeImmutable $now, array $row): void
    {
        $file = $this->file($now, $now->format('Y-m') . '.jsonl');
        file_put_contents($file, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function count(\DateTimeImmutable $now, string $kind, string $key): void
    {
        $file = $this->file($now, 'counts-' . $now->format('Y-m') . '.json');
        $h = fopen($file, 'c+');
        if ($h === false) return;
        flock($h, LOCK_EX);
        $data = json_decode((string)stream_get_contents($h), true) ?: [];
        $day = $now->format('Y-m-d');
        $data[$kind][$day][$key] = ($data[$kind][$day][$key] ?? 0) + 1;
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, (string)json_encode($data));
        fflush($h);
        flock($h, LOCK_UN);
        fclose($h);
    }

    /** Chemin d'un fichier du mois ; à la création d'un nouveau mois, les mois de plus de 13 mois sont effacés. */
    private function file(\DateTimeImmutable $now, string $name): string
    {
        if (!is_dir($this->dir)) mkdir($this->dir, 0700, true);
        $file = "$this->dir/$name";
        if (!is_file($file)) $this->purge($now);
        return $file;
    }

    public function purge(\DateTimeImmutable $now): void
    {
        $limit = $now->modify('first day of this month')->modify('-' . self::KEEP_MONTHS . ' months')->format('Y-m');
        foreach (glob("$this->dir/*") ?: [] as $f) {
            if (preg_match('/(\d{4}-\d{2})\.jsonl?$/', basename($f), $m) && $m[1] < $limit) unlink($f);
        }
    }
}
