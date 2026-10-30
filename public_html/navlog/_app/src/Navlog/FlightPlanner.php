<?php
// =====================================================================
// Enchaîne tout le dossier de vol :
//   M&B aller (plein max) → nav aller → M&B retour (carburant aller − trip aller) → nav retour.
// Rassemble les alertes (MTOW, centrage, carburant, branches, points).
// =====================================================================
declare(strict_types=1);

namespace Navlog;

final class FlightPlanner
{
    // « Mass and balance standard » : 1 h 30 au débit « Standard » des réglages (20 L/h)
    public const STANDARD_HOURS = 1.5;
    public const STANDARD_FUEL_MODE = 'Standard';

    private RouteBuilder $routes;
    private NavCalculator $nav;
    private MassBalance $mb;

    public function __construct(private readonly RefData $ref)
    {
        $this->routes = new RouteBuilder($ref);
        $this->nav = new NavCalculator($ref);
        $this->mb = new MassBalance($ref);
    }

    /**
     * @param array{
     *   registration: string, pilotKg: float, instructorKg?: float, baggageKg?: float, wingLockersKg?: float,
     *   aircraftType?: string,
     *   outbound: array, inbound?: ?array
     * } $input  chaque nav : {departureTime, trip{departure, exit, points, entry, arrival}, alternate?, legs[n]}
     */
    public function plan(array $input): array
    {
        $aircraft = $this->ref->aircraft($input['registration']);
        if ($aircraft === null) {
            throw new \InvalidArgumentException('Immatriculation inconnue');
        }
        $type = $input['aircraftType'] ?? $aircraft['type'];   // aircraftType : réservé aux tests
        $hasMb = $this->mb->supports($type, isset($input['aircraftType']) ? null : $aircraft['registration']);
        $density = (float)$this->ref->setting('fuel', 'densityKgPerL');
        $loads = [
            'pilot' => (float)$input['pilotKg'],
            'copilot' => (float)($input['instructorKg'] ?? 0),
            'baggage' => (float)($input['baggageKg'] ?? 0),
            'wingLockers' => (float)($input['wingLockersKg'] ?? 0),
        ];
        $alerts = [];
        if (!$hasMb) {
            $alerts[] = "No M&B sheet for $type: fuel on board unknown";
        }

        // ----- Aller -----
        $mbOut = $hasMb ? $this->mb->compute($type, (float)$aircraft['bem'], (float)$aircraft['moment'], $loads, null, null) : null;
        $fuelOutKg = $mbOut['fuelKg'] ?? null;
        $out = $this->navFor($input['outbound'], $fuelOutKg === null ? null : $fuelOutKg / $density);
        $tripOutKg = $out['fuelPlan']['tripKg'];
        if ($hasMb) {
            $mbOut = $this->mb->compute($type, (float)$aircraft['bem'], (float)$aircraft['moment'], $loads, $fuelOutKg, $tripOutKg);
        }
        $alerts = [...$alerts, ...$this->navAlerts('NAV OUTBOUND', $out), ...self::prefixed('M&B OUTBOUND', $mbOut['alerts'] ?? [])];
        // Dégagement aller : de la destination (carburant restant) au dégagement
        $mbOutAlt = $hasMb ? $this->alternateMb($type, $aircraft, $loads, $out, $fuelOutKg - $tripOutKg) : null;
        $alerts = [...$alerts, ...self::prefixed('M&B OUTBOUND ALTERNATE', $mbOutAlt['alerts'] ?? [])];

        // ----- Retour : carburant aller − trip aller (le carburant du dégagement aller n'est jamais compté comme brûlé) -----
        $in = $mbIn = $mbInAlt = null;
        if (!empty($input['inbound'])) {
            $fuelInKg = $fuelOutKg === null ? null : $fuelOutKg - $tripOutKg;
            $in = $this->navFor($input['inbound'], $fuelInKg === null ? null : $fuelInKg / $density);
            if ($hasMb) {
                $mbIn = $this->mb->compute($type, (float)$aircraft['bem'], (float)$aircraft['moment'], $loads, $fuelInKg, $in['fuelPlan']['tripKg']);
                $mbInAlt = $this->alternateMb($type, $aircraft, $loads, $in, $fuelInKg - $in['fuelPlan']['tripKg']);
            }
            $alerts = [...$alerts, ...$this->navAlerts('NAV INBOUND', $in), ...self::prefixed('M&B INBOUND', $mbIn['alerts'] ?? []),
                ...self::prefixed('M&B INBOUND ALTERNATE', $mbInAlt['alerts'] ?? [])];
        }

        return [
            'aircraft' => ['registration' => $aircraft['registration'], 'type' => $type, 'hasMassBalance' => $hasMb],
            'outbound' => $out + ['header' => $this->header($out, $mbOut)],
            'inbound' => $in === null ? null : $in + ['header' => $this->header($in, $mbIn)],
            'massBalance' => ['outbound' => $mbOut, 'inbound' => $mbIn, 'outboundAlternate' => $mbOutAlt, 'inboundAlternate' => $mbInAlt],
            'alerts' => $alerts,
        ];
    }

    /**
     * M&B du dégagement (planification) : « décollage » = à la destination, avec le carburant restant
     * après le trajet ; « atterrissage » = au dégagement, moins le carburant destination → dégagement.
     * null sans dégagement.
     */
    private function alternateMb(string $type, array $aircraft, array $loads, array $nav, float $fuelAtDestinationKg): ?array
    {
        if (($nav['airports']['alternate'] ?? '') === '') return null;
        return $this->mb->compute($type, (float)$aircraft['bem'], (float)$aircraft['moment'], $loads,
            $fuelAtDestinationKg, (float)$nav['fuelPlan']['alternateKg']);
    }

    /**
     * « Mass and balance standard » (maniabilité, pas de nav) : plein maximal sous la MTOW
     * et condition atterrissage après 1 h 30 au débit « Standard ».
     * @param array{registration: string, pilotKg: float, instructorKg?: float, baggageKg?: float, wingLockersKg?: float} $input
     */
    public function standard(array $input): array
    {
        $aircraft = $this->ref->aircraft($input['registration']) ?? throw new \InvalidArgumentException('Immatriculation inconnue');
        $type = $aircraft['type'];
        if (!$this->mb->supports($type, $aircraft['registration'])) {
            return ['aircraft' => ['registration' => $aircraft['registration'], 'type' => $type, 'hasMassBalance' => false],
                'massBalance' => null, 'alerts' => ["No M&B sheet for $type"]];
        }
        $flow = (float)($this->ref->setting('fuelFlows')[self::STANDARD_FUEL_MODE] ?? 0);
        $tripKg = self::STANDARD_HOURS * $flow * (float)$this->ref->setting('fuel', 'densityKgPerL');
        $mb = $this->mb->compute($type, (float)$aircraft['bem'], (float)$aircraft['moment'], [
            'pilot' => (float)$input['pilotKg'],
            'copilot' => (float)($input['instructorKg'] ?? 0),
            'baggage' => (float)($input['baggageKg'] ?? 0),
            'wingLockers' => (float)($input['wingLockersKg'] ?? 0),
        ], null, $tripKg);
        return [
            'aircraft' => ['registration' => $aircraft['registration'], 'type' => $type, 'hasMassBalance' => true],
            'massBalance' => $mb,
            'alerts' => self::prefixed('M&B STANDARD', $mb['alerts']),
        ];
    }

    private function navFor(array $leg, ?float $fobL): array
    {
        $route = $this->routes->buildNav($leg['trip'], $leg['alternate'] ?? null);
        $result = $this->nav->compute($route, $leg['legs'] ?? [], self::minutes($leg['departureTime'] ?? null), $fobL);
        $result['airports'] = [
            'departure' => $leg['trip']['departure'],
            'destination' => $leg['trip']['arrival'],
            'alternate' => ($route['altStart'] !== null) ? ($leg['alternate']['arrival'] ?? '') : '',
        ];
        $result['departureMin'] = self::minutes($leg['departureTime'] ?? null);
        return $result;
    }

    /** Ligne d'en-tête de la feuille nav : masses, élévations, fréquences. */
    private function header(array $nav, ?array $mb): array
    {
        $plan = $nav['fuelPlan'];
        $tom = $mb['takeoff']['mass'] ?? null;
        $lmDest = $tom === null ? null : $tom - $plan['tripKg'];
        $ap = $nav['airports'];
        $freq = [];
        $seen = [];
        foreach ([$ap['departure'], $ap['destination'], $ap['alternate']] as $icao) {
            $k = RefData::key((string)$icao);
            if ($k === '' || isset($seen[$k])) continue;
            $seen[$k] = true;
            $freq[] = $icao . ' ' . ($this->ref->aerodrome($icao)['freq'] ?? '?');
        }
        $routeFreq = (string)$this->ref->setting('routeFrequencies');
        if ($routeFreq !== '') $freq[] = $routeFreq;

        return [
            'tom' => $tom,
            'lmDestination' => $lmDest,
            'lmAlternate' => $lmDest === null ? null : $lmDest - $plan['alternateKg'],
            'elevation' => array_map(fn($icao) => $icao === '' ? null : ($this->ref->aerodrome($icao)['elevation'] ?? null), $ap),
            'frequencies' => implode(' // ', $freq) . ' //',
        ];
    }

    /** @return list<string> */
    private function navAlerts(string $label, array $nav): array
    {
        $alerts = [];
        // Trop de branches pour la feuille : le dégagement passe sur une 2e feuille, le reste est refusé
        $route = $nav['route'];
        $trip = $route['altStart'] === null ? $route['totalLegs'] : $route['altStart'] - 1;
        $alt = $route['totalLegs'] - $trip;
        if ($trip > NavCalculator::MAX_LEGS) {
            $alerts[] = "$label: $trip legs to destination (max " . NavCalculator::MAX_LEGS . ')';
        }
        if ($alt > NavCalculator::MAX_LEGS) {
            $alerts[] = "$label: $alt legs to alternate (max " . NavCalculator::MAX_LEGS . ')';
        }
        $missingAlt = $unknown = false;
        foreach ($nav['routeLegs'] as $l) {
            if ($l['unknownPoint']) { $unknown = true; }
            elseif ($l['dist'] === null) { $missingAlt = true; }
        }
        if ($missingAlt) {
            $alerts[] = "$label: enter the altitudes to place TOC / TOD";
        }
        if ($unknown) {
            $alerts[] = "$label: unknown waypoint or invalid coordinates";
        }
        if ($nav['fuelPlan']['sufficient'] === false) {
            $alerts[] = sprintf('%s: insufficient fuel (%.1f L on board, %.1f L required)',
                $label, $nav['fuelOnBoardL'], $nav['fuelPlan']['requiredL']);
        }
        return $alerts;
    }

    /** « 14:05 » ou nombre de minutes → minutes depuis 0 h UTC. */
    public static function minutes(mixed $time): ?float
    {
        if (is_int($time) || is_float($time)) {
            return (float)$time;
        }
        if (is_string($time) && preg_match('/^\s*(\d{1,2})[:hH](\d{2})\s*$/', $time, $m)) {
            return (float)((int)$m[1] * 60 + (int)$m[2]);
        }
        return null;
    }

    /** @return list<string> */
    private static function prefixed(string $label, array $alerts): array
    {
        return array_map(static fn($a) => "$label: $a", $alerts);
    }
}
