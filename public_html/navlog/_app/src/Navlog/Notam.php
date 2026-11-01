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
//                Créneaux lus dans « WITH ACTIVITY PERIOD » ou dans le texte
//                (« OCT 19 1400-1630 », « MON 0000-SR/ SS-2200 »…) : hors créneau,
//                le NOTAM passe dans notActive. Écriture non reconnue, ou EXC :
//                le NOTAM reste actif (on ne devine jamais).
//                Horaires d'ouverture : à la journée seulement, car entre deux
//                créneaux le service est fermé, et c'est cela qu'il faut lire.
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
    private const HOURS = '/\b(HOURS|HRS?) OF (OPERATION|OPS)\b|\bHRS? OPS\b|\bAD HR\b|\b(OPERATIONAL|OPERATING) HOURS\b/';
    private const MONTHS = ['JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12];
    private const WEEKDAYS = ['MON' => 1, 'TUE' => 2, 'WED' => 3, 'THU' => 4, 'FRI' => 5, 'SAT' => 6, 'SUN' => 7];
    private const MONTH_RE = 'JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC';
    private const WEEKDAY_RE = 'MON|TUE|WED|THU|FRI|SAT|SUN';
    private const TIME_RE = '(?:\d{4}|SR|SS)-(?:\d{4}|SR|SS)|H24';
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
        self::HOURS => 'Opening hours',
        '/\bFREQ\b/' => 'Frequency',
        '/\bTRAINING\b/' => 'Training',
        '/\bPPR\b/' => 'PPR',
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
            // \s+ : iOS (PDF ré-enregistré sur iPhone) coupe les lignes n'importe où entre les opérandes
            preg_match_all('~([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+Tm|([-\d.]+)\s+([-\d.]+)\s+Td|\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj|\[((?:[^\]\\\\]|\\\\.)*)\]\s*TJ~s', $s, $ops, PREG_SET_ORDER);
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
     * @return array{id: string, validFrom: ?string, validTo: ?string, coversFlight: bool, aerodromes: list<array>, route: list<array>, other: list<array>, notActive: list<array>, inactive: int}
     *         notActive : terrains du vol et près de la route, valides mais hors de leurs créneaux
     */
    public static function forFlight(array $bulletin, array $route, array $aerodromes, string $from, string $to): array
    {
        $start = (new \DateTimeImmutable($from))->modify('-1 hour');
        $end = (new \DateTimeImmutable($to))->modify('+1 hour');
        $ads = array_flip(array_map('strtoupper', $aerodromes));
        $samples = self::samples($route);
        $out = ['aerodromes' => [], 'route' => [], 'other' => []];
        $notActive = [];
        $inactive = 0;
        foreach ($bulletin['items'] ?? [] as $n) {
            if (!is_array($n) || !isset($n['from'], $n['text'])) continue;
            [$validFrom, $validTo] = self::validity($n);
            if ($validFrom > $end || ($validTo !== null && $validTo < $start)) { $inactive++; continue; }
            $tags = [];
            foreach (self::TAGS as $re => $label) if (preg_match($re, (string)$n['text']) && !in_array($label, $tags, true)) $tags[] = $label;
            $n['tags'] = $tags;
            $n['important'] = array_intersect($tags, self::IMPORTANT) !== [] || ($n['activity'] ?? '') !== '';
            $icao = preg_match('/^([A-Z]{4})\b/', (string)($n['place'] ?? ''), $m) ? $m[1] : '';
            $dist = self::distance($samples, (array)($n['coords'] ?? []), $n['radiusNm'] ?? null);
            $n['distanceNm'] = $dist === null ? null : round($dist, 1);
            $group = $icao !== '' && isset($ads[$icao]) && ($n['chapter'] ?? '') !== 'SPECIAL AREAS ACTIVITY' ? 'aerodromes'
                : ($dist !== null && $dist <= self::NEAR_NM ? 'route' : 'other');
            if (self::scheduled($n, max($start, $validFrom), $validTo === null ? $end : min($end, $validTo), $route[0] ?? null)) $out[$group][] = $n;
            elseif ($group === 'other') $inactive++;
            else { $n['important'] = false; $notActive[] = $n; }
        }
        $vf = $bulletin['validFrom'] ?? null;
        $vt = $bulletin['validTo'] ?? null;
        $covers = $vf !== null && $vt !== null && new \DateTimeImmutable($vf) <= new \DateTimeImmutable($to) && new \DateTimeImmutable($vt) >= new \DateTimeImmutable($from);
        return ['id' => (string)($bulletin['id'] ?? ''), 'validFrom' => $vf, 'validTo' => $vt, 'coversFlight' => $covers] + $out + ['notActive' => $notActive, 'inactive' => $inactive];
    }

    /** Début et fin (null = PERM) du NOTAM ; à la journée pour des horaires d'ouverture. */
    private static function validity(array $n): array
    {
        $from = new \DateTimeImmutable((string)$n['from']);
        $to = ($n['to'] ?? null) === null ? null : new \DateTimeImmutable((string)$n['to']);
        return preg_match(self::HOURS, (string)$n['text']) ? [$from->setTime(0, 0), $to?->setTime(23, 59)] : [$from, $to];
    }

    /**
     * Un créneau du NOTAM touche-t-il la fenêtre $start-$end (déjà limitée à sa validité) ?
     * Oui s'il n'a pas de créneaux, ou s'ils ne sont pas reconnus.
     * @param ?array{0: float, 1: float} $sunAt  position pour le lever et le coucher du soleil
     */
    private static function scheduled(array $n, \DateTimeImmutable $start, \DateTimeImmutable $end, ?array $sunAt): bool
    {
        $rules = preg_match('/WITH ACTIVITY PERIOD:\s*(.*?)\s*(?:VERTICAL LIMITS|$)/s', (string)($n['activity'] ?? ''), $m)
            ? self::rules($m[1]) : self::rulesInText((string)$n['text']);
        if ($rules === null || $rules === []) return true;
        $dayOnly = (bool)preg_match(self::HOURS, (string)$n['text']);
        $first = $start->setTime(0, 0);
        for ($d = $first->modify('-1 day'); $d <= $end; $d = $d->modify('+1 day')) {    // la veille : créneau qui passe minuit
            foreach ($rules as $r) {
                if (!self::onDay($r, $d)) continue;
                if ($dayOnly) {
                    if ($d >= $first) return true;
                    continue;
                }
                foreach ($r['times'] as [$a, $b]) {
                    $a = self::minutes($a, $d, $sunAt);
                    $b = self::minutes($b, $d, $sunAt);
                    if ($a === null || $b === null) return true;
                    if ($b < $a) $b += 1440;
                    if ($d->modify("+$a minutes") <= $end && $d->modify("+$b minutes") >= $start) return true;
                }
            }
        }
        return false;
    }

    private static function onDay(array $rule, \DateTimeImmutable $d): bool
    {
        if ($rule['weekdays'] !== []) return in_array((int)$d->format('N'), $rule['weekdays'], true);
        if ($rule['days'] === []) return true;
        foreach ($rule['days'] as [$month, $day]) {
            if ($day === (int)$d->format('j') && ($month === null || $month === (int)$d->format('n'))) return true;
        }
        return false;
    }

    /** Minutes depuis 0 h UTC ; null : lever / coucher du soleil sans position connue. */
    private static function minutes(int|string $t, \DateTimeImmutable $d, ?array $sunAt): ?int
    {
        if (is_int($t)) return $t;
        if ($sunAt === null) return null;
        $sun = date_sun_info($d->modify('+12 hours')->getTimestamp(), $sunAt[0], $sunAt[1]);
        return (int)floor(($sun[$t === 'SR' ? 'sunrise' : 'sunset'] - $d->getTimestamp()) / 60);
    }

    /** Écritures du bulletin ramenées à une seule : « 11 SEP: 1005 - 1335 / 00:00-SR » -> « SEP 11  1005-1335   0000-SR ». */
    private static function normalize(string $s): string
    {
        $s = (string)preg_replace('/\(?\bPS PPR[^)\n]*\)?/', ' ', strtoupper($s));
        $s = (string)preg_replace('/\b(\d\d):(\d\d)\b/', '$1$2', $s);
        $s = (string)preg_replace('/[ \t]*-[ \t]*/', '-', $s);
        $s = (string)preg_replace('/\b(' . self::WEEKDAY_RE . ') TO (' . self::WEEKDAY_RE . ')\b/', '$1-$2', $s);
        $s = (string)preg_replace('/\b(\d\d(?:-\d\d)?) (' . self::MONTH_RE . ')\b/', '$2 $1', $s);
        return str_replace([',', '/', ':'], ' ', $s);
    }

    /**
     * Créneaux : « SEP 01-04 07 0730-1300, 13 1700-2100 », « TUE-FRI 0100-SR SS-2200 », « 0600-1700 »…
     * Après des heures, un jour ou un mois commence une nouvelle règle ; le mois reste valable pour la suite.
     * @return ?list<array{days: list<array{0: ?int, 1: int}>, weekdays: list<int>, times: list<array{0: int|string, 1: int|string}>}>
     *         aucun jour : tous les jours ; null : un mot n'est pas reconnu
     */
    private static function rules(string $s): ?array
    {
        $rules = [];
        $cur = null;
        $month = null;
        $bareMonth = false;       // mois sans jour : « OCT 0800-1000 » n'est pas compris
        foreach (preg_split('/\s+/', self::normalize($s), -1, PREG_SPLIT_NO_EMPTY) as $tok) {
            if ($tok === 'AND' || $tok === 'HR') continue;
            if (preg_match('/^(?:' . self::TIME_RE . ')$/', $tok)) {
                if ($bareMonth) return null;
                $time = [];
                foreach ($tok === 'H24' ? ['0000', '2400'] : explode('-', $tok) as $p) {
                    if ($p === 'SR' || $p === 'SS') { $time[] = $p; continue; }
                    [$hh, $mm] = [(int)substr($p, 0, 2), (int)substr($p, 2)];
                    if ($hh > 24 || $mm > 59) return null;
                    $time[] = $hh * 60 + $mm;
                }
                $cur ??= ['days' => [], 'weekdays' => [], 'times' => []];
                $cur['times'][] = $time;
                continue;
            }
            if ($cur !== null && $cur['times'] !== []) { $rules[] = $cur; $cur = null; }
            $cur ??= ['days' => [], 'weekdays' => [], 'times' => []];
            if (isset(self::MONTHS[$tok])) {
                $month = self::MONTHS[$tok];
                $bareMonth = true;
            } elseif (preg_match('/^(\d\d)(?:-(\d\d))?$/', $tok, $m)) {
                [$a, $b] = [(int)$m[1], (int)($m[2] ?? $m[1])];
                if ($a < 1 || $b > 31 || $b < $a) return null;
                foreach (range($a, $b) as $day) $cur['days'][] = [$month, $day];
                $bareMonth = false;
            } elseif (preg_match('/^(' . self::WEEKDAY_RE . ')(?:-(' . self::WEEKDAY_RE . '))?$/', $tok, $m)) {
                [$a, $b] = [self::WEEKDAYS[$m[1]], self::WEEKDAYS[$m[2] ?? $m[1]]];
                for ($i = $a; ; $i = $i % 7 + 1) {
                    $cur['weekdays'][] = $i;
                    if ($i === $b) break;
                }
            } else return null;
        }
        if ($cur !== null) $rules[] = $cur;
        foreach ($rules as $r) {
            if ($r['times'] === [] || ($r['days'] !== [] && $r['weekdays'] !== [])) return null;
        }
        return $rules;
    }

    /**
     * Créneaux écrits dans le texte, une ligne par date ; les lignes sans heure sont l'en-tête.
     * null : pas de créneau, ou une ligne n'est pas comprise (« CIV: SUMMER 0630-1915 ») ; EXC peut tout inverser.
     */
    private static function rulesInText(string $text): ?array
    {
        if (preg_match('/\b(EXC|EXCEPT|OUTSIDE)\b/i', $text)) return null;
        $schedule = '';
        foreach (explode("\n", self::normalize($text)) as $line) {
            if (!preg_match('/\b(?:' . self::TIME_RE . ')\b/', $line)) continue;
            if (preg_match('/^\s*(?:(?:' . self::TIME_RE . '|AND)\s*)+$/', $line)) {     // suite d'heures de la date d'au-dessus
                if ($schedule === '') return null;
                $schedule .= " $line";
                continue;
            }
            if (!preg_match('/\b(?:' . self::MONTH_RE . '|' . self::WEEKDAY_RE . ')\b/', $line, $m, PREG_OFFSET_CAPTURE)) return null;
            if (preg_match('/\b\d\d(-\d\d)?\s*$/', substr($line, 0, $m[0][1]))) return null;   // « 12 14 OCT » : un jour resterait devant
            $schedule .= ' ' . substr($line, $m[0][1]);
        }
        return $schedule === '' ? null : self::rules($schedule);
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
