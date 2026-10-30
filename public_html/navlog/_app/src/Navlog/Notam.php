<?php
// =====================================================================
// Bulletin NOTAM ICARO (ENAIRE, « Aerodromes Bulletin », PDF iText) :
//   fromPdf()  : lu sans bibliothèque (flux FlateDecode, texte Tm / Tj, polices
//                standard WinAnsi), dans l'ordre d'écriture du PDF :
//                « FROM jj/mm/aaaa hh:mm TO … [EST] », numéro (colonne de droite),
//                texte. Chapitres : AERODROMES, WARNINGS AERODROMES (renvois,
//                ignorés), SPECIAL AREAS ACTIVITY, MISCELLANEOUS AERODROMES.
//                Les zones permanentes de l'AIP (numéro « AIP ») sont laissées
//                de côté : elles sont sur la carte.
//   forFlight(): actifs pendant le vol (premier départ − 1 h, dernière
//                arrivée + 1 h), classés : terrains du vol, près de la route
//                (coordonnées à moins de 5 NM), autres.
// Aide seulement : le bulletin reste le document officiel.
// =====================================================================
declare(strict_types=1);

namespace Navlog;

final class Notam
{
    public const NEAR_NM = 5.0;
    private const CHAPTERS = ['AERODROMES', 'WARNINGS AERODROMES', 'SPECIAL AREAS ACTIVITY', 'MISCELLANEOUS AERODROMES'];
    private const ID_X = 480.0;            // colonne des numéros
    private const TEXT_X = 35.0;           // texte du NOTAM (en dessous : validité, activité)
    private const FOOTER_Y = 50.0;         // pied de page (numéro de page, date d'édition)
    // Mots repérés dans le texte -> étiquette affichée
    private const TAGS = [
        '/\b(CLSD|CLOSED)\b/' => 'Closed',
        '/\bNOT (ALLOWED|PERMITTED)\b|\bPROHIBITED\b/' => 'Not allowed',
        '/\bU\/S\b/' => 'Out of service',
        '/\b(WIP|WORKS?)\b/' => 'Works',
        '/\bFOD\b/' => 'FOD',
        '/\b(UAS|UNMANNED|DRON|RPA)\b/' => 'Drones',
        '/\b(CRANE|OBST)\b/' => 'Obstacle',
        '/\bPARACHUT/' => 'Parachuting',
        '/\b(HOURS|HR) OF OPERATION\b|\bAD HR\b/' => 'Opening hours',
        '/\bFREQ\b/' => 'Frequency',
        '/\bTRAINING\b/' => 'Training',
    ];
    private const IMPORTANT = ['Closed', 'Not allowed', 'Drones', 'Out of service'];

    // ----- Lecture du PDF -----

    /**
     * @return array{id: string, validFrom: ?string, validTo: ?string, items: list<array>}
     *         items : {chapter, place, id, from, to (null = PERM), est, activity, text, coords: list<array{0: float, 1: float}>, radiusNm: ?float}
     * @throws \InvalidArgumentException pas un bulletin ICARO lisible
     */
    public static function fromPdf(string $pdf): array
    {
        if (!str_starts_with($pdf, '%PDF')) throw new \InvalidArgumentException('This file is not a PDF.');
        return self::parseLines(self::lines($pdf));
    }

    /** Lignes de texte du PDF dans l'ordre d'écriture : [x, y, texte]. */
    private static function lines(string $pdf): array
    {
        $out = [];
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);
        foreach ($m[1] as $raw) {
            $s = @gzuncompress($raw);
            if ($s === false || (!str_contains($s, 'Tj') && !str_contains($s, 'TJ'))) continue;
            $x = $y = 0.0;
            preg_match_all('~([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+) Tm|([-\d.]+) ([-\d.]+) Td|\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj|\[((?:[^\]\\\\]|\\\\.)*)\]\s*TJ~s', $s, $ops, PREG_SET_ORDER);
            foreach ($ops as $op) {
                if (($op[5] ?? '') !== '') { $x = (float)$op[5]; $y = (float)$op[6]; continue; }
                if (($op[7] ?? '') !== '') { $x += (float)$op[7]; $y += (float)$op[8]; continue; }
                $text = ($op[9] ?? '') !== '' ? self::literal($op[9])
                    : implode('', array_map(self::literal(...), preg_match_all('~\(((?:[^()\\\\]|\\\\.)*)\)~s', $op[10] ?? '', $p) ? $p[1] : []));
                $text = trim((string)mb_convert_encoding($text, 'UTF-8', 'Windows-1252'));
                if ($text !== '' && $y > self::FOOTER_Y) $out[] = [$x, $y, $text];
            }
        }
        if ($out === []) throw new \InvalidArgumentException('This PDF has no text that can be read. Save the bulletin from ICARO as PDF and try again.');
        return $out;
    }

    /** Chaîne PDF « ( … ) » : \( \) \\ \n \ddd. */
    private static function literal(string $s): string
    {
        return (string)preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3})/', static fn($m) => match ($m[1]) {
            'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\',
            default => chr(octdec($m[1]) & 0xFF),
        }, $s);
    }

    private static function parseLines(array $lines): array
    {
        $id = '';
        $dates = [];
        $chapter = $place = '';
        $items = [];
        $cur = null;
        $close = static function () use (&$cur, &$items): void {
            if ($cur !== null && empty($cur['skip']) && $cur['from'] !== null && $cur['id'] !== '' && $cur['id'] !== 'AIP') {
                $text = trim(implode("\n", $cur['text']));
                $items[] = ['chapter' => $cur['chapter'], 'place' => $cur['place'], 'id' => $cur['id'], 'from' => $cur['from'],
                    'to' => $cur['to'], 'est' => $cur['est'], 'activity' => trim(implode(' ', $cur['activity'])), 'text' => $text]
                    + self::geometry($text);
            }
            $cur = null;
        };
        $prevIdentifier = false;
        foreach ($lines as [$x, $y, $t]) {
            if ($t === 'End of Bulletin') break;
            if ($t === '---' || $t === 'NOTAM' || $t === 'NIL') continue;
            if (preg_match('/^Identifier:\s*(\d+)?/', $t, $mm)) { $id = $mm[1] ?? ''; $prevIdentifier = $id === ''; continue; }
            if ($prevIdentifier && preg_match('/^\d+$/', $t)) { $id = $t; $prevIdentifier = false; continue; }
            if ($chapter === '') {                                     // en-tête : période de validité du bulletin
                if (in_array($t, self::CHAPTERS, true)) { $chapter = $t; continue; }
                if (preg_match_all('/\d\d\/\d\d\/\d{4} \d\d:\d\d/', $t, $d)) array_push($dates, ...$d[0]);
                continue;
            }
            if (in_array($t, self::CHAPTERS, true)) { $close(); $chapter = $t; $place = ''; continue; }
            if ($x >= self::ID_X) {                                    // numéro du NOTAM en cours
                if ($cur !== null && $cur['id'] === '') $cur['id'] = $t;
                continue;
            }
            if (preg_match('/^FROM (\d\d\/\d\d\/\d{4} \d\d:\d\d)\s+TO (PERM|\d\d\/\d\d\/\d{4} \d\d:\d\d)(\s+EST)?/', $t, $mm)) {
                $close();
                $cur = ['chapter' => $chapter, 'place' => $place, 'id' => '', 'from' => self::iso($mm[1]),
                    'to' => $mm[2] === 'PERM' ? null : self::iso($mm[2]), 'est' => isset($mm[3]), 'activity' => [], 'text' => []];
                continue;
            }
            if (str_starts_with($t, 'Please, see this NOTAM')) { $close(); $cur = ['skip' => true, 'id' => '']; continue; }
            if ($x < self::TEXT_X) {                                   // activité, limites verticales (ou zone AIP sans FROM)
                if ($cur === null) $cur = ['skip' => true, 'id' => ''];
                if (empty($cur['skip'])) $cur['activity'][] = $t;
                continue;
            }
            if ($x > 100) { $close(); $place = $t; continue; }       // titre centré : terrain ou zone
            if ($cur !== null && empty($cur['skip'])) $cur['text'][] = $t;
        }
        $close();
        if ($id === '' && $items === []) throw new \InvalidArgumentException('This does not look like an ICARO NOTAM bulletin.');
        return ['id' => $id, 'validFrom' => isset($dates[0]) ? self::iso($dates[0]) : null, 'validTo' => isset($dates[1]) ? self::iso($dates[1]) : null, 'items' => $items];
    }

    /** « jj/mm/aaaa hh:mm » (UTC) -> « aaaa-mm-jjThh:mmZ » */
    private static function iso(string $d): string
    {
        return sprintf('%s-%s-%sT%sZ', substr($d, 6, 4), substr($d, 3, 2), substr($d, 0, 2), substr($d, 11, 5));
    }

    /** Coordonnées « 423926N 0054458W » (ou ddmm / dddmm) et rayon (« 09NM RADIUS », « 310M RADIUS »). */
    private static function geometry(string $text): array
    {
        $coords = [];
        preg_match_all('/\b(\d{4}|\d{6})(\.\d+)?([NS])\s*(\d{5}|\d{7})(\.\d+)?([EW])\b/', $text, $m, PREG_SET_ORDER);
        foreach ($m as $c) {
            $dms = static function (string $v, string $frac, int $degDigits): float {
                $deg = (int)substr($v, 0, $degDigits);
                $min = (int)substr($v, $degDigits, 2);
                $sec = strlen($v) > $degDigits + 2 ? (float)(substr($v, $degDigits + 2) . $frac) : 0.0;
                return $deg + $min / 60 + $sec / 3600;
            };
            $lat = $dms($c[1], $c[2], 2) * ($c[3] === 'S' ? -1 : 1);
            $lon = $dms($c[4], $c[5], 3) * ($c[6] === 'W' ? -1 : 1);
            $coords[] = [round($lat, 5), round($lon, 5)];
        }
        $radius = null;
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(NM|KM|M)\s+RADIUS/', $text, $r)) {
            $v = (float)str_replace(',', '.', $r[1]);
            $radius = round(match ($r[2]) { 'NM' => $v, 'KM' => $v / 1.852, default => $v / 1852 }, 3);
        }
        return ['coords' => $coords, 'radiusNm' => $radius];
    }

    // ----- Tri pour un vol -----

    /**
     * @param array $bulletin   résultat de fromPdf() (gardé par la page, renvoyé tel quel)
     * @param list<array{0: float, 1: float}> $route  points de la route (aller, retour, dégagements), dans l'ordre
     * @param list<string> $aerodromes  terrains du vol (départ, destination, dégagement)
     * @param string $from $to  début et fin du vol (UTC, ISO) : la fenêtre est élargie d'une heure de chaque côté
     * @return array{id: string, validFrom: ?string, validTo: ?string, coversFlight: bool, aerodromes: list<array>, route: list<array>, other: list<array>, inactive: int}
     */
    public static function forFlight(array $bulletin, array $route, array $aerodromes, string $from, string $to): array
    {
        $start = (new \DateTimeImmutable($from))->modify('-1 hour');
        $end = (new \DateTimeImmutable($to))->modify('+1 hour');
        $ads = array_flip(array_map('strtoupper', $aerodromes));
        $samples = self::samples($route);
        $out = ['aerodromes' => [], 'route' => [], 'other' => []];
        $inactive = 0;
        foreach ($bulletin['items'] ?? [] as $n) {
            if (!is_array($n) || !isset($n['from'], $n['text'])) continue;
            $active = new \DateTimeImmutable((string)$n['from']) <= $end && (($n['to'] ?? null) === null || new \DateTimeImmutable((string)$n['to']) >= $start);
            if (!$active) { $inactive++; continue; }
            $tags = [];
            foreach (self::TAGS as $re => $label) if (preg_match($re, (string)$n['text']) && !in_array($label, $tags, true)) $tags[] = $label;
            $n['tags'] = $tags;
            $n['important'] = array_intersect($tags, self::IMPORTANT) !== [] || ($n['activity'] ?? '') !== '';
            $icao = preg_match('/^([A-Z]{4})\b/', (string)($n['place'] ?? ''), $m) ? $m[1] : '';
            $dist = self::distance($samples, (array)($n['coords'] ?? []), $n['radiusNm'] ?? null);
            $n['distanceNm'] = $dist === null ? null : round($dist, 1);
            if ($icao !== '' && isset($ads[$icao]) && ($n['chapter'] ?? '') !== 'SPECIAL AREAS ACTIVITY') $out['aerodromes'][] = $n;
            elseif ($dist !== null && $dist <= self::NEAR_NM) $out['route'][] = $n;
            else $out['other'][] = $n;
        }
        $vf = $bulletin['validFrom'] ?? null;
        $vt = $bulletin['validTo'] ?? null;
        $covers = $vf !== null && $vt !== null && new \DateTimeImmutable($vf) <= new \DateTimeImmutable($to) && new \DateTimeImmutable($vt) >= new \DateTimeImmutable($from);
        return ['id' => (string)($bulletin['id'] ?? ''), 'validFrom' => $vf, 'validTo' => $vt, 'coversFlight' => $covers] + $out + ['inactive' => $inactive];
    }

    /**
     * Ce que forFlight() demande, tiré du plan de vol : points de la route (aller, retour, dégagements),
     * terrains, premier départ et dernière arrivée (UTC). null sans heure de décollage.
     * @return ?array{0: list<array{0: float, 1: float}>, 1: list<string>, 2: string, 3: string}
     */
    public static function flightContext(array $plan, array $input, RefData $ref): ?array
    {
        $route = $ads = $times = [];
        foreach (['outbound', 'inbound'] as $dir) {
            $nav = $plan[$dir] ?? null;
            if ($nav === null) continue;
            foreach ($nav['route']['waypoints'] ?? [] as $name) {
                $p = $ref->locatedPoint((string)$name);
                if ($p !== null) $route[] = [(float)$p['lat'], (float)$p['lon']];
            }
            array_push($ads, ...array_filter(array_values($nav['airports'])));
            foreach ([$nav['departureMin'], $nav['legs'][$nav['lastTripLeg']]['eta'] ?? null, $nav['legs'][$nav['lastAlternateLeg']]['eta'] ?? null] as $m) {
                if ($m !== null) $times[] = (float)$m;
            }
        }
        if ($times === []) return null;
        $day = new \DateTimeImmutable($input['flight']['date'] . 'T00:00:00Z');
        $at = static fn(float $m) => $day->modify('+' . (int)round($m) . ' minutes')->format('Y-m-d\TH:i\Z');
        return [$route, array_values(array_unique($ads)), $at(min($times)), $at(max($times))];
    }

    /** Points tous les ~1 NM le long de la route. */
    private static function samples(array $route): array
    {
        $pts = [];
        for ($i = 0, $n = count($route); $i < $n; $i++) {
            $pts[] = $route[$i];
            if ($i + 1 >= $n) break;
            $d = self::nm($route[$i], $route[$i + 1]);
            for ($k = 1, $steps = (int)floor($d); $k < $steps; $k++) {
                $f = $k / $steps;
                $pts[] = [$route[$i][0] + ($route[$i + 1][0] - $route[$i][0]) * $f, $route[$i][1] + ($route[$i + 1][1] - $route[$i][1]) * $f];
            }
        }
        return $pts;
    }

    /** Distance (NM) de la route à la zone : cercle (centre − rayon), polygone (0 si la route y entre), point. null sans coordonnées. */
    private static function distance(array $samples, array $coords, ?float $radius): ?float
    {
        if ($coords === [] || $samples === []) return null;
        if ($radius !== null) $coords = [$coords[0]];           // cercle : le premier point est le centre (les suivants : exceptions…)
        $best = INF;
        foreach ($samples as $s) foreach ($coords as $c) $best = min($best, self::nm($s, $c));
        if (count($coords) >= 3 && $radius === null) {
            foreach ($samples as $s) if (self::inside($s, $coords)) return 0.0;
        }
        return max(0.0, $best - ($radius ?? 0.0));
    }

    private static function inside(array $p, array $poly): bool
    {
        $in = false;
        for ($i = 0, $j = count($poly) - 1; $i < count($poly); $j = $i++) {
            [$yi, $xi] = $poly[$i];
            [$yj, $xj] = $poly[$j];
            if ((($yi > $p[0]) !== ($yj > $p[0])) && ($p[1] < ($xj - $xi) * ($p[0] - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) $in = !$in;
        }
        return $in;
    }

    /** Distance (NM), approximation plane : suffisante à quelques dizaines de NM. */
    private static function nm(array $a, array $b): float
    {
        $dLat = ($b[0] - $a[0]) * 60;
        $dLon = ($b[1] - $a[1]) * 60 * cos(deg2rad(($a[0] + $b[0]) / 2));
        return sqrt($dLat * $dLat + $dLon * $dLon);
    }
}
