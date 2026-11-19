<?php
// =====================================================================
// Calcul d'une nav, fidèle aux feuilles Excel :
//   1) Route maker (B28:O43) : TC, distances, VAR, position du TOC / TOD ;
//   2) Nav Outbound / Inbound : TAS, WCA, MH, GS, ETE, ETA, carburant, restes.
// Une valeur absente vaut null (cellule "" dans Excel).
// =====================================================================
declare(strict_types=1);

namespace Navlog;

final class NavCalculator
{
    public const MAX_LEGS = 14;   // 2 × 7 cases sur la feuille nav

    public const DEPARTURE = 'DEPARTURE';
    public const CLIMB = 'CLIMB';
    public const CRUISE = 'CRUISE';
    public const DESCENT = 'DESCENT';
    public const ARRIVAL = 'ARRIVAL';

    public function __construct(private readonly RefData $ref)
    {
    }

    /**
     * Branches de chaque feuille nav : une seule feuille si tout tient, sinon le dégagement
     * passe sur une 2e feuille (numérotée à partir de 1, la distance restante repart déjà à zéro).
     * @return list<array{0: int, 1: int}> [première, dernière] branche de chaque feuille
     */
    public static function sheets(array $route): array
    {
        $total = $route['totalLegs'];
        if ($total <= self::MAX_LEGS || $route['altStart'] === null) {
            return [[1, min($total, self::MAX_LEGS)]];
        }
        $a = $route['altStart'];
        return [[1, min($a - 1, self::MAX_LEGS)], [$a, min($total, $a - 1 + self::MAX_LEGS)]];
    }

    /** Une branche est-elle hors des feuilles (trajet ou dégagement de plus de 14 branches) ? */
    public static function isOver(array $route, int $n): bool
    {
        foreach (self::sheets($route) as [$first, $last]) {
            if ($n >= $first && $n <= $last) return false;
        }
        return true;
    }

    /**
     * @param array{waypoints: list<string>, tripLegs: int, totalLegs: int, altStart: ?int, departure: string} $route
     * @param array<int, array{altitude?: mixed, windDir?: int|float|null, windSpeed?: int|float|null, fuelMode?: ?string}> $legInputs
     *        saisies par numéro de branche (à partir de 1)
     * @param ?float $departureMin heure de départ UTC en minutes depuis 0 h
     * @param ?float $fuelOnBoardL carburant au départ (L), null si pas de fiche M&B
     */
    public function compute(array $route, array $legInputs, ?float $departureMin, ?float $fuelOnBoardL): array
    {
        $legs = $this->routeMaker($route, $legInputs);
        $nav = $this->navSheet($route, $legs, $legInputs, $departureMin, $fuelOnBoardL);
        return $nav + ['route' => $route, 'routeLegs' => $legs];
    }

    /**
     * Route magnétique de chaque branche (MC de la feuille nav, arrondie au degré), pour choisir
     * l'altitude pendant la saisie (règle semi-circulaire). null si un point n'est pas localisé.
     * @return array<int, ?int> par numéro de branche (à partir de 1)
     */
    public function magneticCourses(array $route): array
    {
        $out = [];
        foreach ($this->routeMaker($route, []) as $n => $leg) {
            $out[$n] = $leg['tc'] === null ? null : (int)round(ExcelMath::mod($leg['tc'] + $leg['var'], 360)) % 360;
        }
        return $out;
    }

    // -----------------------------------------------------------------
    // Feuille Route maker
    // -----------------------------------------------------------------

    /** @return array<int, array<string, mixed>> branches indexées à partir de 1 */
    private function routeMaker(array $route, array $legInputs): array
    {
        $w = $route['waypoints'];
        $n = $route['totalLegs'];
        $perf = $this->ref->setting('performance');
        $legs = [];

        for ($i = 1; $i <= $n; $i++) {
            $from = $w[$i - 1];
            $to = $w[$i];
            // Pour les branches TOC / TOD, on mesure entre les vrais points
            $fa = RouteBuilder::isMarker($from) ? ($w[$i - 2] ?? '') : $from;
            $ta = RouteBuilder::isMarker($to) ? ($w[$i + 1] ?? '') : $to;
            $pa = $this->ref->locatedPoint($fa);
            $pb = $this->ref->locatedPoint($ta);
            $tc = $seg = null;
            if ($pa !== null && $pb !== null) {
                $tc = Geo::trueCourse((float)$pa['lat'], (float)$pa['lon'], (float)$pb['lat'], (float)$pb['lon']);
                $seg = Geo::distanceNm((float)$pa['lat'], (float)$pa['lon'], (float)$pb['lat'], (float)$pb['lon']);
            }
            $legs[$i] = [
                'n' => $i,
                'from' => $from,
                'to' => $to,
                'tc' => $tc,
                'segmentNm' => $seg,
                'unknownPoint' => $tc === null,
                'var' => $this->ref->variation($fa),
                'routePhase' => $this->routePhase($i, $from, $to, $route),
                'markerTas' => null,
                'markerGs' => null,
                'markerTimeMin' => null,
                'markerNm' => null,
            ];
        }

        // Distance jusqu'au TOC / depuis le TOD (colonnes L, M, N, O)
        for ($i = 1; $i <= $n; $i++) {
            $leg = &$legs[$i];
            $tas = match (true) {
                strtoupper($leg['to']) === RouteBuilder::TOC => (float)$perf['tasClimb'],
                strtoupper($leg['from']) === RouteBuilder::TOD => (float)$perf['tasDescent'],
                default => null,
            };
            if ($tas === null) {
                unset($leg);
                continue;
            }
            $leg['markerTas'] = $tas;
            if ($leg['tc'] !== null) {
                $mc = ExcelMath::mod($leg['tc'] + $leg['var'], 360);
                $wd = (float)($legInputs[$i]['windDir'] ?? 0);
                $ws = (float)($legInputs[$i]['windSpeed'] ?? 0);
                $leg['markerGs'] = ExcelMath::round($tas - cos(deg2rad(ExcelMath::mod($wd - $mc, 360))) * $ws);
            }
            $a = Altitude::parse($legInputs[$i]['altitude'] ?? null);
            $p = $i === 1
                ? Altitude::parse($this->ref->aerodrome($route['departure'])['elevation'] ?? null)
                : Altitude::parse($legInputs[$i - 1]['altitude'] ?? null);
            if ($a !== null && $p !== null) {
                $leg['markerTimeMin'] = ExcelMath::mround(abs($a - $p) / (float)$perf['climbDescentRateFpm'], 0.5);
            }
            if ($leg['markerGs'] !== null && $leg['markerTimeMin'] !== null) {
                $leg['markerNm'] = ExcelMath::round($leg['markerGs'] * $leg['markerTimeMin'] / 60);
            }
            unset($leg);
        }

        // Distance affichée de la branche (colonne F)
        for ($i = 1; $i <= $n; $i++) {
            $leg = &$legs[$i];
            $seg = $leg['segmentNm'];
            $from = strtoupper($leg['from']);
            $to = strtoupper($leg['to']);
            $mark = static fn(int $k): ?float => $legs[$k]['markerNm'] ?? null;
            $leg['dist'] = match (true) {
                $seg === null => null,
                $to === RouteBuilder::TOC => $mark($i) === null ? null : min($seg, $mark($i)),
                $from === RouteBuilder::TOC => $mark($i - 1) === null ? null : max(0, $seg - min($seg, $mark($i - 1))),
                $from === RouteBuilder::TOD => $mark($i) === null ? null : min($seg, $mark($i)),
                $to === RouteBuilder::TOD => $mark($i + 1) === null ? null : max(0, $seg - min($seg, $mark($i + 1))),
                default => $seg,
            };
            $leg['dist'] = $leg['dist'] === null ? null : (float)$leg['dist'];
            unset($leg);
        }
        return $legs;
    }

    /** Phase affichée dans Route maker (colonne I). */
    private function routePhase(int $i, string $from, string $to, array $route): string
    {
        return match (true) {
            $i === 1 || $i === $route['altStart'] => self::DEPARTURE,
            $i === $route['tripLegs'] || $i === $route['totalLegs'] => self::ARRIVAL,
            strtoupper($to) === RouteBuilder::TOC => self::CLIMB,
            strtoupper($from) === RouteBuilder::TOD => self::DESCENT,
            default => self::CRUISE,
        };
    }

    // -----------------------------------------------------------------
    // Feuille Nav (7 branches à gauche, 7 à droite)
    // -----------------------------------------------------------------

    private function navSheet(array $route, array $routeLegs, array $legInputs, ?float $departureMin, ?float $fob): array
    {
        $perf = $this->ref->setting('performance');
        $flows = $this->ref->setting('fuelFlows');
        $modes = $this->ref->setting('phaseModes');
        $fuel = $this->ref->setting('fuel');
        // Branches calculées : celles des feuilles (dégagement sur une 2e feuille si besoin)
        $count = max(array_column(self::sheets($route), 1));
        $a = $route['altStart'] ?? 99;
        $rate = (float)$perf['climbDescentRateFpm'];
        $maxN = max($count, self::MAX_LEGS);

        $dist = [];
        for ($n = 1; $n <= $maxN; $n++) {
            $dist[$n] = $n <= $count ? $routeLegs[$n]['dist'] : null;
        }
        // Dernière branche avec une distance avant / après le début du dégagement (AZ3, AZ4)
        $lastTrip = $lastAlt = 0;
        foreach ($dist as $n => $d) {
            if ($d !== null && $d > 0) {
                if ($n < $a) { $lastTrip = $n; } else { $lastAlt = $n; }
            }
        }

        $legs = [];
        for ($n = 1; $n <= $count; $n++) {
            $rl = $routeLegs[$n];
            $in = $legInputs[$n] ?? [];
            $altRaw = $in['altitude'] ?? null;
            $altFt = Altitude::parse($altRaw);
            $wd = isset($in['windDir']) && $in['windDir'] !== '' ? (float)$in['windDir'] : null;
            $ws = isset($in['windSpeed']) && $in['windSpeed'] !== '' ? (float)$in['windSpeed'] : null;

            $f = strtolower(str_replace(' ', '', $rl['to']));
            $s = strtolower(str_replace(' ', '', $rl['from']));
            $phase = match (true) {
                $n === 1 || $n === $a => self::DEPARTURE,
                $n === $lastTrip || $n === $lastAlt => self::ARRIVAL,
                $f === 'toc' => self::CLIMB,
                $s === 'tod' => self::DESCENT,
                default => self::CRUISE,
            };

            $tc = $rl['tc'];
            $var = $rl['var'];
            // Excel laisse MC vide quand TC + VAR = -1 (TC 000, VAR -1) : corrigé ici, MC = 359.
            $mc = $tc === null ? null : ExcelMath::mod($tc + $var, 360);

            $tas = match ($phase) {
                self::DEPARTURE, self::CLIMB => (float)$perf['tasClimb'],
                self::DESCENT, self::ARRIVAL => (float)$perf['tasDescent'],
                default => $altFt === null ? null
                    : ExcelMath::roundDown((float)$perf['casCruise'] * (1 + (float)$perf['tasCorrectionPer1000ft'] * $altFt / 1000) + 1e-9),
            };

            $wca = $mh = $gs = null;
            if ($tas !== null && $wd !== null && $ws !== null && $mc !== null) {
                $wca = 60 * $ws * sin(deg2rad($wd - $mc)) / $tas;            // règle du 60
                $mh = ExcelMath::mod($mc + $wca, 360);                        // 006 - 20 → 346, pas -014
                $gs = ExcelMath::round($tas - cos(deg2rad(ExcelMath::mod($wd - $mc, 360))) * $ws);
            }

            $d = $dist[$n];
            if ($phase === self::CLIMB || $phase === self::DESCENT) {
                $prev = $this->previousAltitude($n, $legInputs);
                $ete = ($altFt === null || $prev === null) ? null : ExcelMath::mround(abs($altFt - $prev) / $rate, 0.5);
            } elseif ($d === null || $gs === null || $gs == 0.0) {
                $ete = null;
            } else {
                $ete = ExcelMath::mround($d / ($gs / 60), 0.5);
                if ($ete !== null && $n === 1) {
                    $ete += (float)$perf['engineStartMin'];                   // mise en route, 1re branche seulement
                }
            }
            $ete = $this->fixedMinutes($routeLegs, $dist, $n) ?? $ete;

            $mode = trim((string)($in['fuelMode'] ?? '')) !== '' ? trim((string)$in['fuelMode']) : $modes[$phase];
            $ff = self::flowFor($flows, $mode);
            $legFuel = ($ete === null || $ff === null) ? null : ExcelMath::round($ete * $ff / 60, 2);

            $legs[$n] = [
                'n' => $n,
                'from' => $rl['from'],
                'to' => $rl['to'],
                'phase' => $phase,
                'alternate' => $n >= $a,
                'tc' => $tc,
                'var' => $var,
                'mc' => $mc,
                'altitude' => $altRaw,
                'altitudeFt' => $altFt,
                'tas' => $tas,
                'windDir' => $wd,
                'windSpeed' => $ws,
                'wca' => $wca,
                'mh' => $mh,
                'dist' => $d,
                'gs' => $gs,
                'ete' => $ete,
                'fuelMode' => $mode,
                'fuelFlow' => $ff,
                'fuel' => $legFuel,
                'unknownPoint' => $rl['unknownPoint'],
            ];
        }

        // ETA, carburant restant, distance restante
        for ($n = 1; $n <= $count; $n++) {
            $leg = &$legs[$n];
            $ete = $leg['ete'];
            $prevEta = match (true) {
                $n === 1 => $departureMin,
                $n === 8 => self::lastNonNull($legs, 'eta', 1, 7) ?? $departureMin,
                default => $legs[$n - 1]['eta'],
            };
            $leg['eta'] = ($ete === null || $prevEta === null) ? null : $prevEta + $ete;

            $prevRem = match (true) {
                $n === 1 => $fob,
                $n === 8 => self::lastNonNull($legs, 'fuelRemaining', 1, 7) ?? $fob,
                default => $legs[$n - 1]['fuelRemaining'],
            };
            $leg['fuelRemaining'] = ($leg['fuel'] === null || $prevRem === null) ? null : $prevRem - $leg['fuel'];

            if ($leg['dist'] === null) {
                $leg['distRemaining'] = null;
            } else {
                $sum = 0.0;
                for ($m = $n + 1; $m <= $maxN; $m++) {
                    if (($m >= $a) === ($n >= $a)) {
                        $sum += $dist[$m] ?? 0.0;
                    }
                }
                $leg['distRemaining'] = $sum;
            }
            unset($leg);
        }

        // Bilan carburant (W1:AB4)
        $trip = $alt = 0.0;
        foreach ($legs as $n => $leg) {
            if ($leg['fuel'] !== null) {
                if ($n < $a) { $trip += $leg['fuel']; } else { $alt += $leg['fuel']; }
            }
        }
        $density = (float)$fuel['densityKgPerL'];
        // Contingency : 5 % du trip ou 5 min au débit de croisière, le plus grand des deux ; réserve finale fixe
        $cruiseFlow = (float)($flows[$modes[self::CRUISE]] ?? 0);
        $contingency = max($trip * (float)$fuel['contingencyRatio'], $cruiseFlow * (float)($fuel['contingencyMinutes'] ?? 0) / 60);
        $final = (float)$fuel['finalReserveL'];
        $required = $trip + $alt + $contingency + $final;

        return [
            'legs' => $legs,
            'legCount' => $route['totalLegs'],
            'lastTripLeg' => $lastTrip,
            'lastAlternateLeg' => $lastAlt,
            'fuelOnBoardL' => $fob,
            'fuelPlan' => [
                'tripL' => $trip, 'tripKg' => $trip * $density,
                'alternateL' => $alt, 'alternateKg' => $alt * $density,
                'contingencyL' => $contingency, 'contingencyKg' => $contingency * $density,
                'finalReserveL' => $final, 'finalReserveKg' => $final * $density,
                'requiredL' => $required,
                'sufficient' => $fob === null ? null : $fob >= $required,
            ],
        ];
    }

    /** Altitude de la branche précédente ; la 8e reprend la dernière saisie à gauche. */
    private function previousAltitude(int $n, array $legInputs): ?float
    {
        if ($n === 1) {
            return null;
        }
        if ($n === 8) {
            for ($k = 7; $k >= 1; $k--) {
                $raw = $legInputs[$k]['altitude'] ?? null;
                if (!Altitude::isBlank($raw)) {
                    return Altitude::parse($raw);
                }
            }
            return null;
        }
        return Altitude::parse($legInputs[$n - 1]['altitude'] ?? null);
    }

    /**
     * Temps imposés par l'école (settings fixedTimes, aujourd'hui LEBG) : sortie aérodrome → point de la CTR = exitMin,
     * mise en route comprise ; entrée jusqu'à l'aérodrome = entryMin au total, partagées selon la distance
     * (LEBG : S → E1 → LEBG, E → E1 → LEBG). null : temps calculé.
     */
    private function fixedMinutes(array $routeLegs, array $dist, int $n): ?float
    {
        $from = trim($routeLegs[$n]['from']);
        foreach ($this->ref->setting('fixedTimes') as $icao => $t) {
            $ctr = static fn(string $p): bool => (bool)preg_match('/\s' . preg_quote($icao, '/') . '$/i', trim($p));   // « N lebg », « E1 lebg »…
            $isAd = static fn(string $p): bool => strcasecmp(trim($p), $icao) === 0;
            if ($isAd($from) && $ctr($routeLegs[$n]['to'])) {
                return (float)$t['exitMin'];
            }
            if (!$ctr($from)) {
                continue;
            }
            // Branches d'entrée : de la première qui part d'un point de la CTR jusqu'à celle qui arrive à l'aérodrome
            $first = $last = $n;
            while (isset($routeLegs[$first - 1]) && $ctr($routeLegs[$first - 1]['from'])) $first--;
            while (isset($routeLegs[$last + 1]) && $ctr($routeLegs[$last]['to'])) $last++;
            if (!$isAd($routeLegs[$last]['to'])) {
                continue;
            }
            $legs = range($first, $last);
            $total = array_sum(array_map(static fn($k) => (float)($dist[$k] ?? 0), $legs));
            $done = 0.0;                                                 // la dernière branche prend le reste : total exact
            foreach ($legs as $k) {
                $share = $total > 0 ? (float)($dist[$k] ?? 0) / $total : 1 / count($legs);
                $min = $k === $last ? (float)$t['entryMin'] - $done : ExcelMath::mround($t['entryMin'] * $share, 0.5);
                if ($k === $n) return $min;
                $done += $min;
            }
        }
        return null;
    }

    private static function lastNonNull(array $legs, string $key, int $from, int $to): ?float
    {
        for ($k = $to; $k >= $from; $k--) {
            if (isset($legs[$k][$key])) {
                return $legs[$k][$key];
            }
        }
        return null;
    }

    private static function flowFor(array $flows, string $mode): ?float
    {
        foreach ($flows as $name => $value) {
            if (strcasecmp((string)$name, $mode) === 0) {
                return (float)$value;
            }
        }
        return null;
    }
}
