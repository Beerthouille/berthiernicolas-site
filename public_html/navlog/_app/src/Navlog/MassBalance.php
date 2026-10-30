<?php
// =====================================================================
// Masse et centrage, une configuration par type (data/aircraft_types.json),
// fidèle aux feuilles MB p208 / MB CRUZ / MB p202 / MB Pmentor, puis aux fiches
// d'origine du P2006 NG (kg, m) et du PA-28-181 (lb, in).
// La saisie du site est en kg : pour un type en livres (massUnit « lb »), les
// masses sont converties ; masse à vide et moment viennent de la flotte en lb.
// =====================================================================
declare(strict_types=1);

namespace Navlog;

final class MassBalance
{
    public const KG_TO_LB = 2.20462262;

    public function __construct(private readonly RefData $ref)
    {
    }

    /** Une fiche existe-t-elle pour ce type (et cette immatriculation, si la fiche est limitée à certains avions) ? */
    public function supports(string $aircraftType, ?string $registration = null): bool
    {
        return $this->ref->massBalanceConfig($aircraftType, $registration) !== null;
    }

    /**
     * @param array{pilot?: float, copilot?: float, baggage?: float, wingLockers?: float} $loads masses en kg
     * @param ?float $fuelKg carburant embarqué ; null = plein maximal sous la MTOW (fiche aller)
     * @param ?float $tripFuelKg carburant consommé jusqu'à destination (condition atterrissage)
     */
    public function compute(string $aircraftType, float $bem, float $moment, array $loads, ?float $fuelKg, ?float $tripFuelKg): array
    {
        $cfg = $this->ref->aircraftTypes[$aircraftType] ?? throw new \InvalidArgumentException("Pas de fiche M&B pour $aircraftType");
        $arms = $cfg['arms'];
        $unit = ($cfg['massUnit'] ?? 'kg') === 'lb' ? 'lb' : 'kg';
        $f = $unit === 'lb' ? self::KG_TO_LB : 1.0;            // kg saisis -> unité de la fiche

        $items = ['empty' => ['mass' => $bem, 'arm' => $bem != 0.0 ? $moment / $bem : null, 'moment' => $moment]];
        foreach (['pilot', 'copilot', 'baggage', 'wingLockers'] as $k) {
            if (isset($arms[$k])) {
                $m = (float)($loads[$k] ?? 0) * $f;
                $items[$k] = ['mass' => $m, 'arm' => (float)$arms[$k], 'moment' => $m * (float)$arms[$k]];
            }
        }
        $zeroFuel = array_sum(array_column($items, 'mass'));
        $fuel = $fuelKg !== null ? $fuelKg * $f : max(0.0, min((float)$cfg['maxFuelKg'] * $f, (float)$cfg['mtow'] - $zeroFuel));
        $items['fuel'] = ['mass' => $fuel, 'arm' => (float)$arms['fuel'], 'moment' => $fuel * (float)$arms['fuel']];

        $tow = array_sum(array_column($items, 'mass'));
        $tom = array_sum(array_column($items, 'moment'));
        $takeoff = $this->condition($cfg, $tow, $tom);

        $landing = null;
        if ($cfg['landing'] && $tripFuelKg !== null) {
            $trip = $tripFuelKg * $f;
            $landing = $this->condition($cfg, $tow - $trip, $tom - $trip * (float)$arms['fuel'], (float)($cfg['mlw'] ?? $cfg['mtow']))
                + ['tripFuelKg' => $tripFuelKg, 'tripFuel' => $trip, 'tripMoment' => $trip * (float)$arms['fuel']];
        }

        $alerts = [];
        $mzfw = isset($cfg['mzfw']) ? (float)$cfg['mzfw'] : null;
        if ($mzfw !== null && $zeroFuel > $mzfw) {
            $alerts[] = sprintf('zero-fuel mass %.1f %s > MZFW %.0f %s', $zeroFuel, $unit, $mzfw, $unit);
        }
        if ($takeoff['overMtow']) {
            $alerts[] = sprintf('take-off mass %.1f %s > MTOW %.0f %s', $tow, $unit, $cfg['mtow'], $unit);
        }
        if ($takeoff['cgOut']) {
            $alerts[] = 'take-off CG out of limits';
        }
        if ($landing !== null && $landing['overMtow']) {
            $alerts[] = sprintf('landing mass %.1f %s > MLW %.0f %s', $landing['mass'], $unit, $cfg['mlw'] ?? $cfg['mtow'], $unit);
        }
        if ($landing !== null && $landing['cgOut']) {
            $alerts[] = 'landing CG out of limits';
        }

        return [
            'type' => $aircraftType,
            'model' => $cfg['model'],
            'unit' => $cfg['unit'],
            'massUnit' => $unit,
            'mtow' => (float)$cfg['mtow'],
            'items' => $items,
            'zeroFuelMass' => $zeroFuel,
            'zeroFuelMoment' => $tom - $items['fuel']['moment'],
            'fuelKg' => $fuel / $f,
            'takeoff' => $takeoff,
            'landing' => $landing,
            'alerts' => $alerts,
        ];
    }

    /** Limite d'une enveloppe (liste [masse, bras]) pour une masse donnée, interpolée ; constante au-delà des bouts. */
    public static function envelopeLimit(array $points, float $mass): float
    {
        usort($points, static fn($a, $b) => $a[0] <=> $b[0]);
        if ($mass <= $points[0][0]) return (float)$points[0][1];
        foreach ($points as $i => [$w, $arm]) {
            if ($mass <= $w) {
                [$w0, $a0] = $points[$i - 1];
                return $a0 + ($arm - $a0) * ($mass - $w0) / ($w - $w0);
            }
        }
        return (float)end($points)[1];
    }

    private function condition(array $cfg, float $mass, float $moment, ?float $maxMass = null): array
    {
        $cg = $mass != 0.0 ? $moment / $mass : null;
        $cgPct = null;
        $cgOut = false;
        $limits = $cfg['cg'];
        if ($cg !== null && $limits !== null) {
            if ($limits['kind'] === 'arm') {
                $cgOut = $cg < $limits['min'] || $cg > $limits['max'];
            } elseif ($limits['kind'] === 'envelope') {
                // Limites avant / arrière qui dépendent de la masse (PA-28)
                $cgOut = $cg < self::envelopeLimit($limits['forward'], $mass) || $cg > self::envelopeLimit($limits['aft'], $mass);
            } else {
                // % MAC : le bras (mm) rapporté à la corde (MB CRUZ D17)
                $cgPct = $cg / $limits['macMm'] * 100;
                $cgOut = $cgPct < $limits['minPct'] || $cgPct > $limits['maxPct'];
            }
        }
        return [
            'mass' => $mass,
            'moment' => $moment,
            'cg' => $cg,
            'cgPctMac' => $cgPct,
            'overMtow' => $mass > ($maxMass ?? (float)$cfg['mtow']),
            'cgOut' => $cgOut,
        ];
    }
}
