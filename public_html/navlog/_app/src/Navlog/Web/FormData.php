<?php
// Listes affichées par le formulaire, et la carte : points publiés (coordonnées
// VFR de l'AIP) avec les procédures CTR dans l'ordre de vol. Pas de n° d'identité.
declare(strict_types=1);

namespace Navlog\Web;

use Navlog\RefData;

final class FormData
{
    public const MAX_TURNING_POINTS = 100;   // garde-fou seulement : une nav longue continue sur autant de feuilles que nécessaire

    public function __construct(private readonly RefData $ref)
    {
    }

    public function build(): array
    {
        $aerodromes = [];
        $procedures = [];
        $waypoints = [];
        $map = ['points' => [], 'procedures' => []];
        foreach ($this->ref->allPoints() as $p) {
            if ($this->ref->locatedPoint($p['name']) !== null) {
                $map['points'][] = ['name' => $p['name'], 'type' => $p['type'], 'airfield' => $p['airfield'],
                    'lat' => round((float)$p['lat'], 5), 'lon' => round((float)$p['lon'], 5)];
            }
            if ($p['type'] === 'Aerodrome') {
                $ad = $this->ref->aerodrome($p['name']);
                $aerodromes[] = ['icao' => $p['name'], 'name' => $ad['name'] ?? ''];
            } elseif ($p['type'] === RefData::WAYPOINT) {
                $waypoints[] = $p['name'];
            }
        }
        foreach ($this->ref->ctrRoutes as $r) {
            $ad = strtoupper($r['airfield']);
            $procedures[$ad] ??= ['exits' => [], 'entries' => []];
            $use = strtoupper($r['use']);
            if ($use !== 'ENTRY') $procedures[$ad]['exits'][] = $r['name'];
            if ($use !== 'EXIT') $procedures[$ad]['entries'][] = $r['name'];
            // Points dans l'ordre de vol, comme RouteBuilder : BOTH est écrit dans le sens de la sortie
            // alt : altitude de la procédure (carte VAC), final : dernière branche vers le terrain ; pré-remplies sur la page
            if ($use !== 'ENTRY') $map['procedures'][] = ['airfield' => $ad, 'name' => $r['name'], 'kind' => 'exit', 'points' => $r['points'],
                'alt' => $r['exitAlt'] ?? null];
            if ($use !== 'EXIT') $map['procedures'][] = ['airfield' => $ad, 'name' => $r['name'], 'kind' => 'entry',
                'points' => $use === 'ENTRY' ? $r['points'] : array_reverse($r['points']), 'alt' => $r['entryAlt'] ?? null, 'final' => $r['finalAlt'] ?? null];
        }
        foreach ($procedures as &$p) {
            $p['exits'] = self::sorted($p['exits']);
            $p['entries'] = self::sorted($p['entries']);
        }
        unset($p);
        usort($aerodromes, static fn($a, $b) => strcmp($a['icao'], $b['icao']));

        $fleet = [];
        foreach ($this->ref->allAircraft() as $a) {
            $type = $this->ref->massBalanceConfig($a['type'], $a['registration']);
            $fleet[] = [
                'registration' => $a['registration'],
                'type' => $a['type'],
                'hasMassBalance' => $type !== null,
                'wingLockers' => isset($type['arms']['wingLockers']),
            ];
        }

        return [
            'aerodromes' => $aerodromes,
            'procedures' => $procedures,
            'waypoints' => self::sorted($waypoints),
            'map' => $map,
            'fleet' => $fleet,
            'altitudeChoices' => $this->ref->setting('altitudeChoices'),
            'fuelModes' => array_keys($this->ref->setting('fuelFlows')),
            'maxTurningPoints' => self::MAX_TURNING_POINTS,
        ];
    }

    /** @param list<string> $names */
    private static function sorted(array $names): array
    {
        $names = array_values(array_unique($names));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return $names;
    }
}
