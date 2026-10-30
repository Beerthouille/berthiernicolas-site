<?php
// =====================================================================
// TAF comparé aux minima de l'école (Phase 3 Training Manual p. 10) :
//               FI                     SOLO
//   Visibilité  5000 m                 7000 m
//   Plafond     1500 ft (BKN/OVC)      2500 ft (BKN/OVC)
//   Température 35 °C (FI discretion)  35 °C
// sur ETA ±1 h à chaque terrain (départ à l'heure de décollage, destination,
// dégagement). Vol solo = sans masse instructeur.
// Toutes les 15 min de la fenêtre : conditions en vigueur (base, FM, BECMG
// terminés) + TEMPO / PROB et BECMG en cours. Aide seulement : le vent de
// travers (limites de chaque avion) n'est pas vérifié.
// =====================================================================
declare(strict_types=1);

namespace Navlog;

final class TafCheck
{
    public const MINIMA = ['fi' => ['vis' => 5000, 'ceiling' => 1500], 'solo' => ['vis' => 7000, 'ceiling' => 2500]];
    public const MAX_TEMP = 35;
    private const WINDOW_MIN = 60;
    private const STEP_MIN = 15;

    /**
     * Terrains du vol, dans l'ordre, avec ce que dit leur TAF.
     * @param callable(string): ?string $tafOf  TAF brut d'un terrain ; '' ou null : pas de TAF
     * @return list<array{dir: string, role: string, icao: string, time: string, taf: ?string, issues: ?list<string>}>
     *         issues null : pas de TAF pour cette heure (pas encore publié, terrain sans TAF)
     */
    public static function flight(array $plan, array $input, callable $tafOf): array
    {
        $solo = (float)($input['instructorKg'] ?? 0) <= 0;
        $day = new \DateTimeImmutable($input['flight']['date'] . 'T00:00:00Z');
        $out = [];
        foreach (['outbound', 'inbound'] as $dir) {
            $nav = $plan[$dir] ?? null;
            if ($nav === null || $nav['departureMin'] === null) continue;
            $ap = $nav['airports'];
            $points = [
                ['departure', $ap['departure'], $nav['departureMin']],
                ['destination', $ap['destination'], $nav['legs'][$nav['lastTripLeg']]['eta'] ?? null],
                ['alternate', $ap['alternate'], $ap['alternate'] === '' ? null : ($nav['legs'][$nav['lastAlternateLeg']]['eta'] ?? null)],
            ];
            foreach ($points as [$role, $icao, $min]) {
                if ($icao === '' || $min === null) continue;
                $at = $day->modify('+' . (int)round($min) . ' minutes');
                $taf = $tafOf($icao) ?: null;
                $out[] = ['dir' => $dir, 'role' => $role, 'icao' => $icao, 'time' => $at->format('H:i'),
                    'taf' => $taf, 'issues' => $taf === null ? null : self::issues($taf, $at, $solo)];
            }
        }
        return $out;
    }

    /** Ce qui passe sous les minima autour de $at (±1 h) ; null si le TAF ne couvre pas cette heure. */
    public static function issues(string $taf, \DateTimeImmutable $at, bool $solo): ?array
    {
        $parsed = self::parse($taf, $at);
        if ($parsed === null) return null;
        [$validFrom, $validTo, $groups] = $parsed;
        if ($at < $validFrom || $at > $validTo) return null;
        $min = self::MINIMA[$solo ? 'solo' : 'fi'];
        $issues = [];
        for ($m = -self::WINDOW_MIN; $m <= self::WINDOW_MIN; $m += self::STEP_MIN) {
            $t = $at->modify("$m minutes");
            if ($t < $validFrom || $t >= $validTo) continue;
            foreach (self::conditionsAt($groups, $t) as $c) {
                $label = $c['label'] === '' ? '' : "{$c['label']}: ";
                if ($c['vis'] !== null && $c['vis'] < $min['vis']) $issues[] = "{$label}visibility {$c['vis']} m (minimum {$min['vis']} m)";
                if ($c['ceiling'] !== null && $c['ceiling'] < $min['ceiling']) $issues[] = "{$label}ceiling {$c['ceiling']} ft (minimum {$min['ceiling']} ft)";
            }
        }
        if (preg_match('/\bTX(M?)(\d\d)\/\d{4}Z\b/', $taf, $m) && !$m[1] && (int)$m[2] >= self::MAX_TEMP) {
            $issues[] = "maximum temperature {$m[2]} °C (limit " . self::MAX_TEMP . ' °C' . ($solo ? ')' : ', FI discretion)');
        }
        return array_values(array_unique($issues));
    }

    /** Conditions possibles à l'heure $t : celles en vigueur, puis chaque TEMPO / PROB / BECMG en cours. */
    private static function conditionsAt(array $groups, \DateTimeImmutable $t): array
    {
        $now = ['label' => '', 'vis' => null, 'ceiling' => null];
        $extra = [];
        foreach ($groups as $g) {
            if ($g['kind'] === 'base') $now = $g;
            elseif ($g['kind'] === 'fm' && $g['start'] <= $t) $now = $g;                       // remplace tout
            elseif ($g['kind'] === 'becmg' && $g['end'] <= $t) {                                 // changement fini
                $now = ['label' => $g['label'], 'vis' => $g['vis'] ?? $now['vis'], 'ceiling' => $g['ceiling'] ?? $now['ceiling']];
            } elseif ($g['kind'] !== 'fm' && $g['start'] <= $t && $t < $g['end']) $extra[] = $g;   // TEMPO, PROB, BECMG en cours
        }
        return [$now, ...$extra];
    }

    /**
     * Validité et groupes du TAF (dans l'ordre) ; null sans période de validité.
     * @return ?array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: list<array{label: string, kind: string, start: \DateTimeImmutable, end: \DateTimeImmutable, vis: ?int, ceiling: ?int}>}
     */
    private static function parse(string $taf, \DateTimeImmutable $ref): ?array
    {
        $t = preg_split('/\s+/', strtoupper(trim((string)preg_replace('/=.*$/s', '', $taf))));
        $v = null;
        foreach ($t as $i => $tok) {
            if (preg_match('/^\d{4}\/\d{4}$/', $tok)) { $v = $i; break; }
        }
        if ($v === null) return null;
        [$validFrom, $validTo] = self::period($t[$v], $ref);
        $groups = [];
        $cur = ['label' => '', 'kind' => 'base', 'start' => $validFrom, 'end' => $validTo, 'tokens' => []];
        for ($i = $v + 1, $n = count($t); $i < $n; $i++) {
            $tok = $t[$i];
            $next = null;
            if (preg_match('/^FM(\d\d)(\d\d)(\d\d)$/', $tok, $m)) {
                $next = ['label' => $tok, 'kind' => 'fm', 'start' => self::time($m[1], $m[2], $ref)->modify("+{$m[3]} minutes"), 'end' => $validTo];
            } elseif (in_array($tok, ['BECMG', 'TEMPO'], true) || preg_match('/^PROB\d\d$/', $tok)) {
                $label = $tok;
                if (str_starts_with($tok, 'PROB') && ($t[$i + 1] ?? '') === 'TEMPO') $label .= ' ' . $t[++$i];
                if (!preg_match('/^\d{4}\/\d{4}$/', $t[$i + 1] ?? '')) continue;
                $p = $t[++$i];
                [$s, $e] = self::period($p, $ref);
                $next = ['label' => "$label $p", 'kind' => $tok === 'BECMG' ? 'becmg' : 'tempo', 'start' => $s, 'end' => $e];
            }
            if ($next === null) { $cur['tokens'][] = $tok; continue; }
            $groups[] = $cur;
            $cur = $next + ['tokens' => []];
        }
        $groups[] = $cur;
        return [$validFrom, $validTo, array_map(static fn($g) => array_diff_key($g, ['tokens' => 1]) + self::values($g['tokens']), $groups)];
    }

    /**
     * Visibilité (m) et plafond (ft : BKN/OVC/VV le plus bas) écrits dans un groupe ; null si le groupe n'en dit rien.
     * Nuages donnés sans BKN/OVC/VV (FEW, SCT, NSC, CAVOK…) : pas de plafond (NO_CEILING).
     */
    private const NO_CEILING = 99999;
    private static function values(array $tokens): array
    {
        $vis = $ceiling = null;
        foreach ($tokens as $tok) {
            if ($tok === 'CAVOK') { $vis = 9999; $ceiling ??= self::NO_CEILING; }
            elseif (preg_match('/^\d{4}$/', $tok)) $vis = (int)$tok;
            elseif (preg_match('/^(BKN|OVC|VV)(\d{3})/', $tok, $m)) $ceiling = min($ceiling ?? self::NO_CEILING, (int)$m[2] * 100);
            elseif (preg_match('/^(FEW|SCT)\d{3}|^(NSC|SKC|NCD|CLR)$/', $tok)) $ceiling ??= self::NO_CEILING;
        }
        return ['vis' => $vis, 'ceiling' => $ceiling];
    }

    /** « DDHH/DDHH » -> [début, fin] ; mois et année pris autour de $ref (jour du vol). */
    private static function period(string $p, \DateTimeImmutable $ref): array
    {
        [$a, $b] = explode('/', $p);
        return [self::time(substr($a, 0, 2), substr($a, 2, 2), $ref), self::time(substr($b, 0, 2), substr($b, 2, 2), $ref)];
    }

    /** Jour DD à HH h (24 = minuit suivant) du mois de $ref, ou du mois d'avant / d'après s'il est plus proche. */
    private static function time(string $dd, string $hh, \DateTimeImmutable $ref): \DateTimeImmutable
    {
        $best = null;
        foreach (['-1 month', '+0 month', '+1 month'] as $shift) {
            $month = $ref->modify('first day of this month')->modify($shift);
            if ((int)$dd > (int)$month->format('t')) continue;
            $d = $month->setDate((int)$month->format('Y'), (int)$month->format('m'), (int)$dd)->setTime(0, 0)->modify('+' . (int)$hh . ' hours');
            if ($best === null || abs($d->getTimestamp() - $ref->getTimestamp()) < abs($best->getTimestamp() - $ref->getTimestamp())) $best = $d;
        }
        return $best;
    }
}
