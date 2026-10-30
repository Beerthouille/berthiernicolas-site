<?php
// =====================================================================
// Place les résultats du moteur dans les mêmes cellules que les formules
// Excel des feuilles Nav Outbound / Inbound et MB*.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Pdf;

use Navlog\NavCalculator;

final class SheetValues
{
    /**
     * Feuille nav (zone A1:AB22).
     * @param array $nav    résultat FlightPlanner (outbound ou inbound)
     * @param array $flight {date, callsign, registration}
     * @param array{0: int, 1: int}|null $range branches de cette feuille (dégagement sur une 2e feuille), null = toutes
     */
    public static function nav(array $nav, array $flight, ?array $range = null): array
    {
        [$first, $last] = $range ?? [1, PHP_INT_MAX];
        $shift = $first - 1;                                   // 2e feuille : branches renumérotées à partir de 1
        $sheetLegs = min($last, $nav['route']['totalLegs']) - $shift;
        $v = [];
        // Corps du tableau : tout vient du moteur (cases vides si pas de branche)
        foreach (range(9, 22) as $r) {
            foreach (self::columns('A', 'AB') as $c) $v[$c . $r] = null;
        }
        $h = $nav['header'];
        $fp = $nav['fuelPlan'];
        $ap = $nav['airports'];
        $v += [
            'F2' => NumberFormat::dateSerial($flight['date']),
            'F3' => $flight['callsign'],
            'F4' => $flight['registration'],
            'K2' => $ap['departure'], 'P2' => $ap['destination'], 'U2' => $ap['alternate'] ?: null,
            'K3' => $h['tom'] ?? 'No M&B sheet',
            'P3' => $h['lmDestination'], 'U3' => $h['lmAlternate'],
            'K4' => $h['elevation']['departure'], 'P4' => $h['elevation']['destination'], 'U4' => $h['elevation']['alternate'],
            'F6' => $h['frequencies'],
            'U6' => $nav['departureMin'] === null ? null : $nav['departureMin'] / 1440,
            'Z1' => $fp['tripL'], 'AB1' => $fp['tripKg'],
            'Z2' => $fp['alternateL'], 'AB2' => $fp['alternateKg'],
            'Z3' => $fp['contingencyL'], 'AB3' => $fp['contingencyKg'],
            'Z4' => $fp['finalReserveL'], 'AB4' => $fp['finalReserveKg'],
        ];

        // Noms des points : A9, A10, A12 … A22 puis O9, O10 … O22
        $w = array_slice($nav['route']['waypoints'], $shift, $sheetLegs + 1);
        $v['A9'] = $w[0] ?? null;
        for ($k = 1; $k <= 7; $k++) $v['A' . (8 + 2 * $k)] = $w[$k] ?? null;
        if ($sheetLegs >= 8) {
            $v['O9'] = $w[7] ?? null;
            for ($k = 1; $k <= 7; $k++) $v['O' . (8 + 2 * $k)] = $w[7 + $k] ?? null;
        }

        // Branches : colonnes de gauche (1 à 7) et de droite (8 à 14)
        $left = ['C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'];
        $right = ['Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z', 'AA', 'AB'];
        foreach ($nav['legs'] as $global => $l) {
            $n = $global - $shift;
            if ($n < 1 || $n > NavCalculator::MAX_LEGS || $global > $last) continue;
            [$tc, $var, $alt, $tas, $wd, $ws, $wca, $dist, $gs, $ete, $eta, $fuel] = $n <= 7 ? $left : $right;
            $r = 7 + 2 * ($n <= 7 ? $n : $n - 7);
            $v[$tc . $r] = $l['tc'];
            $v[$var . $r] = $l['var'];
            $v[$var . ($r + 1)] = $l['mc'];
            $v[$alt . $r] = is_numeric($l['altitude']) ? (float)$l['altitude'] : $l['altitude'];
            $v[$tas . $r] = $l['tas'];
            $v[$wd . $r] = $l['windDir'];
            $v[$ws . $r] = $l['windSpeed'];
            $v[$wca . $r] = $l['wca'];
            $v[$wca . ($r + 1)] = $l['mh'];
            $v[$dist . $r] = $l['dist'];
            $v[$dist . ($r + 1)] = $l['distRemaining'];
            $v[$gs . $r] = $l['gs'];
            $v[$ete . $r] = $l['ete'];
            $v[$eta . $r] = $l['eta'] === null ? null : fmod($l['eta'], 1440) / 1440;
            $v[$fuel . $r] = $l['fuel'];
            $v[$fuel . ($r + 1)] = $l['fuelRemaining'];
        }
        return $v;
    }

    /**
     * Fiche M&B (feuille du classeur) remplie avec le résultat MassBalance.
     * @param array $flight {date, registration, studentCode, notam, taf}
     */
    public static function massBalance(string $sheet, array $mb, array $flight): array
    {
        $i = $mb['items'];
        $to = $mb['takeoff'];
        $ld = $mb['landing'];
        $trip = $ld['tripFuelKg'] ?? null;
        $tripMoment = $trip === null ? null : $trip * $i['fuel']['arm'];
        $date = NumberFormat::dateSerial($flight['date']);
        $item = static fn(string $k, string $f) => $i[$k][$f] ?? null;
        // Case « Signature » : signature dessinée (PNG en base64) sinon nom tapé, écrit en police manuscrite
        $sign = trim((string)($flight['signature'] ?? ''));
        $drawn = (string)($flight['signatureImage'] ?? '');
        $signature = $sign === '' && $drawn === '' ? null : ['signature' => $sign] + ($drawn !== '' ? ['image' => $drawn] : []);

        $kind = strtolower(preg_replace('/(out|in)b\d?$/i', '', str_replace(' ', '', $sheet)));
        $page2 = (bool)preg_match('/B2$/', $sheet);
        return match (true) {
            $kind === 'mbp208' => [
                'A6' => $date, 'C6' => $flight['registration'], 'D6' => $flight['studentCode'], 'E6' => $signature,
                'B8' => $flight['taf'], 'B9' => $flight['notam'],
                'C12' => $item('empty', 'mass'), 'D12' => $item('empty', 'arm'), 'E12' => $item('empty', 'moment'),
                'C13' => $item('pilot', 'mass'), 'E13' => $item('pilot', 'moment'),
                'C14' => $item('copilot', 'mass'), 'E14' => $item('copilot', 'moment'),
                'C15' => $item('baggage', 'mass'), 'E15' => $item('baggage', 'moment'),
                'C16' => $item('fuel', 'mass'), 'E16' => $item('fuel', 'moment'),
                'C17' => $to['mass'], 'E17' => $to['moment'], 'D18' => $to['cg'],
                'C19' => $trip, 'E19' => $tripMoment,
                'C20' => $ld['mass'] ?? null, 'E20' => $ld['moment'] ?? null, 'D21' => $ld['cg'] ?? null,
            ],
            $kind === 'mbcruz' && !$page2 => [
                'C9' => $item('empty', 'mass'), 'D9' => $item('empty', 'arm'), 'E9' => $item('empty', 'moment'),
                'C10' => $item('pilot', 'mass'), 'E10' => $item('pilot', 'moment'),
                'C11' => $item('copilot', 'mass'), 'E11' => $item('copilot', 'moment'),
                'C12' => $item('baggage', 'mass'), 'E12' => $item('baggage', 'moment'),
                'C13' => $item('wingLockers', 'mass'), 'E13' => $item('wingLockers', 'moment'),
                'C14' => $item('fuel', 'mass'), 'E14' => $item('fuel', 'moment'),
                'C16' => $to['mass'], 'D16' => $to['cg'], 'E16' => $to['moment'], 'D17' => $to['cgPctMac'],
                'E29' => $flight['registration'], 'E31' => $date, 'E32' => $flight['studentCode'],
            ],
            $kind === 'mbcruz' => [
                'B6' => $flight['registration'], 'B7' => $to['cgPctMac'],
                'B9' => $item('empty', 'mass'), 'B10' => $item('pilot', 'mass'), 'B11' => $item('copilot', 'mass'),
                'B12' => $item('baggage', 'mass'), 'B13' => $item('wingLockers', 'mass'), 'B14' => $item('fuel', 'mass'),
                'B15' => $to['mass'], 'B16' => $mb['zeroFuelMass'],
                'B18' => $date, 'B19' => $flight['studentCode'], 'B20' => $signature,
            ],
            $kind === 'mbp202' => [
                'B2' => $item('empty', 'mass'), 'C2' => $item('empty', 'arm'), 'D2' => $item('empty', 'moment'),
                'B4' => $item('pilot', 'mass'), 'D4' => $item('pilot', 'moment'),
                'B5' => $item('copilot', 'mass'), 'D5' => $item('copilot', 'moment'),
                'B6' => $item('baggage', 'mass'), 'D6' => $item('baggage', 'moment'),
                'B7' => $item('fuel', 'mass'), 'D7' => $item('fuel', 'moment'),
                'B9' => $to['mass'], 'D9' => $to['moment'],
                'B11' => $trip, 'D11' => $tripMoment,
                'B12' => $ld['mass'] ?? null, 'D12' => $ld['moment'] ?? null,
            ],
            $kind === 'mbpmentor' => [
                'A4' => $date, 'C4' => $flight['registration'], 'D4' => $flight['studentCode'], 'E4' => $signature,
                'B6' => $flight['taf'], 'B7' => $flight['notam'],
                'C10' => $item('empty', 'mass'), 'D10' => $item('empty', 'arm'), 'E10' => $item('empty', 'moment'),
                'C11' => $item('pilot', 'mass'), 'E11' => $item('pilot', 'moment'),
                'C12' => $item('copilot', 'mass'), 'E12' => $item('copilot', 'moment'),
                'C13' => $item('baggage', 'mass'), 'E13' => $item('baggage', 'moment'),
                'C14' => $item('fuel', 'mass'), 'E14' => $item('fuel', 'moment'),
                'C15' => $to['mass'], 'D15' => $to['cg'], 'E15' => $to['moment'],
                'C16' => $trip, 'E16' => $tripMoment,
                'C17' => $ld['mass'] ?? null, 'D17' => $ld['cg'] ?? null, 'E17' => $ld['moment'] ?? null,
            ],
            // Fiches d'origine remplies par-dessus (OverlayRenderer) : valeurs déjà mises en forme, point décimal comme la fiche
            $kind === 'mbp2006' => [
                'date' => self::ddmmyyyy($flight['date']), 'registration' => $flight['registration'],
                'studentCode' => $flight['studentCode'], 'signature' => trim((string)($flight['signature'] ?? '')),
                'signatureImage' => $drawn,
                'weather' => $flight['taf'], 'notams' => $flight['notam'],
                'emptyMass' => self::dot($item('empty', 'mass'), 1), 'emptyArm' => self::dot($item('empty', 'arm'), 3),
                'emptyMoment' => self::dot($item('empty', 'moment'), 2),
                'pilotMass' => self::dot($item('pilot', 'mass'), 1), 'pilotMoment' => self::dot($item('pilot', 'moment'), 2),
                'copilotMass' => self::dot($item('copilot', 'mass'), 1), 'copilotMoment' => self::dot($item('copilot', 'moment'), 2),
                'baggageMass' => self::dot($item('baggage', 'mass'), 1), 'baggageMoment' => self::dot($item('baggage', 'moment'), 2),
                'zeroFuelMass' => self::dot($mb['zeroFuelMass'], 1),
                'zeroFuelArm' => $mb['zeroFuelMass'] != 0.0 ? self::dot($mb['zeroFuelMoment'] / $mb['zeroFuelMass'], 3) : '',
                'zeroFuelMoment' => self::dot($mb['zeroFuelMoment'], 2),
                'fuelMass' => self::dot($item('fuel', 'mass'), 1), 'fuelMoment' => self::dot($item('fuel', 'moment'), 2),
                'takeoffMass' => self::dot($to['mass'], 1), 'takeoffMoment' => self::dot($to['moment'], 2),
                'tripMass' => self::dot($ld['tripFuel'] ?? null, 1), 'tripMoment' => self::dot($ld['tripMoment'] ?? null, 2),
                'landingMass' => self::dot($ld['mass'] ?? null, 1), 'landingMoment' => self::dot($ld['moment'] ?? null, 2),
            ],
            $kind === 'mbpa28' => [
                // Une seule ligne « Pilot and Front Passenger » : pilote + instructeur
                'studentName' => trim((string)($flight['signature'] ?? '')), 'studentCode' => $flight['studentCode'],
                'date' => self::ddmmyyyy($flight['date']), 'registration' => $flight['registration'],
                'emptyMass' => self::dot($item('empty', 'mass'), 1), 'emptyArm' => self::dot($item('empty', 'arm'), 2),
                'emptyMoment' => self::dot($item('empty', 'moment'), 0),
                'pilotMass' => self::dot(($item('pilot', 'mass') ?? 0) + ($item('copilot', 'mass') ?? 0), 1),
                'pilotMoment' => self::dot(($item('pilot', 'moment') ?? 0) + ($item('copilot', 'moment') ?? 0), 0),
                'fuelMass' => self::dot($item('fuel', 'mass'), 1), 'fuelMoment' => self::dot($item('fuel', 'moment'), 0),
                'baggageMass' => self::dot($item('baggage', 'mass'), 1), 'baggageMoment' => self::dot($item('baggage', 'moment'), 0),
                'totalMass' => self::dot($to['mass'], 1), 'totalArm' => self::dot($to['cg'], 2), 'totalMoment' => self::dot($to['moment'], 0),
                'landing' => sprintf('Fuel on board %.0f L (%.1f US gal).', $mb['fuelKg'] / 0.72, $mb['fuelKg'] / 0.72 / 3.785411784)
                    . ($ld === null ? '' : sprintf('  Landing (trip fuel %.1f lb): %.1f lb, CG %.2f in, moment %.0f in-lb.',
                        $ld['tripFuel'], $ld['mass'], $ld['cg'], $ld['moment'])),
                '_chart' => array_values(array_filter([
                    ['T/O', $to['cg'], $to['mass']],
                    $ld === null ? null : ['LDG', $ld['cg'], $ld['mass']],
                ])),
            ],
            default => throw new \InvalidArgumentException("Feuille M&B inconnue : $sheet"),
        };
    }

    /** Nombre avec point décimal (fiches d'origine en anglais), vide si absent. */
    private static function dot(?float $v, int $decimals): string
    {
        return $v === null ? '' : number_format($v, $decimals, '.', '');
    }

    private static function ddmmyyyy(string $ymd): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
        return $d ? $d->format('d/m/Y') : $ymd;
    }

    /** @return list<string> */
    private static function columns(string $from, string $to): array
    {
        $out = [];
        $col = $from;
        while (true) {
            $out[] = $col;
            if ($col === $to) break;
            $col++;                                            // incrément alphabétique PHP : Z -> AA
        }
        return $out;
    }
}
