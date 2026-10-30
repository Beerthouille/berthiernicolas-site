<?php
// =====================================================================
// Contrôle des points et procédures CTR envoyés par l'admin avant écriture.
// Erreurs (bloquantes) : mêmes règles que la colonne CHECK d'Excel
// (coordonnées, point CTR sans aérodrome, doublon) + noms réservés,
// procédures vers des points inexistants, procédures ambiguës.
// Avertissements (non bloquants) : aérodrome absent de la liste des
// aérodromes, point CTR utilisé par une procédure d'un autre terrain.
// Clés d'erreur : « points.3.lat », « procedures.5.points.1 »…
// =====================================================================
declare(strict_types=1);

namespace Navlog\Admin;

use Navlog\Geo;
use Navlog\RefData;

final class ReferenceValidator
{
    public const TYPES = ['Aerodrome', 'CTR point', RefData::WAYPOINT];
    public const USES = ['BOTH', 'ENTRY', 'EXIT'];

    /**
     * @param list<string> $aerodromeCodes OACI connus (élévation, fréquences, TAF)
     * @return array{points: list<array>, procedures: list<array>, errors: array<string, string>, warnings: list<string>}
     */
    public function validate(mixed $points, mixed $procedures, array $aerodromeCodes): array
    {
        $errors = [];
        $warnings = [];
        $points = is_array($points) ? array_values($points) : [];
        $procedures = is_array($procedures) ? array_values($procedures) : [];
        if (count($points) > 2000 || count($procedures) > 500) {
            return ['points' => [], 'procedures' => [], 'errors' => ['_' => 'Too many entries'], 'warnings' => []];
        }

        // ----- Points -----
        $outPoints = [];
        $byName = [];
        foreach ($points as $i => $p) {
            $p = is_array($p) ? $p : [];
            $name = self::text($p['name'] ?? '');
            $type = RefData::pointType(self::text($p['type'] ?? ''));
            $k = "points.$i";
            if ($name === '') {
                $errors["$k.name"] = 'Name required';
            } elseif (mb_strlen($name) > 40 || preg_match('/[<>"\x00-\x1F]/', $name)) {
                $errors["$k.name"] = 'Invalid name';
            } elseif (in_array(strtoupper($name), ['TOC', 'TOD'], true)) {
                $errors["$k.name"] = 'TOC and TOD are reserved';
            } elseif (isset($byName[mb_strtolower($name)])) {
                $errors["$k.name"] = 'Duplicate name';
            }
            $byName[mb_strtolower($name)] ??= $i;
            if (!in_array($type, self::TYPES, true)) {
                $errors["$k.type"] = 'Choose a type';
            }

            $lat = self::number($p['lat'] ?? null);
            $lon = self::number($p['lon'] ?? null);
            $dms = self::text($p['dms'] ?? '');
            if (($lat === null || $lon === null) && $dms !== '') {
                [$lat, $lon] = Geo::parseDms($dms) ?? [null, null];   // coordonnées collées en DMS
            }
            if ($lat === null || $lon === null) {
                $errors["$k.lat"] = 'Coordinates required (decimal degrees or DMS)';
            } elseif (abs($lat) > 90 || abs($lon) > 180) {
                $errors["$k.lat"] = 'Coordinates out of range';
            }
            $var = self::number($p['var'] ?? null);
            if ($var !== null && abs($var) > 30) {
                $errors["$k.var"] = 'VAR between -30 and 30 (E negative, W positive)';
            }
            $remark = self::text($p['remark'] ?? '');
            if (mb_strlen($remark) > 80) {
                $errors["$k.remark"] = 'Max 80 characters';
            }
            $outPoints[] = [
                'name' => $name,
                'type' => $type,
                'airfield' => $type === 'CTR point' ? strtoupper(self::text($p['airfield'] ?? '')) : '',
                'lat' => $lat === null ? null : round($lat, 6),
                'lon' => $lon === null ? null : round($lon, 6),
                'var' => $var,
                'remark' => $remark,
            ];
        }

        $typeOf = [];
        foreach ($outPoints as $p) {
            $typeOf[mb_strtolower($p['name'])] ??= $p;
        }
        $codes = array_map('strtoupper', $aerodromeCodes);
        foreach ($outPoints as $i => $p) {
            if ($p['type'] === 'CTR point') {
                $ad = $typeOf[mb_strtolower($p['airfield'])] ?? null;
                if ($p['airfield'] === '') {
                    $errors["points.$i.airfield"] = 'Airfield required for a CTR point';
                } elseif ($ad === null || $ad['type'] !== 'Aerodrome') {
                    $errors["points.$i.airfield"] = 'Unknown aerodrome';
                }
            }
            if ($p['type'] === 'Aerodrome' && $p['name'] !== '' && !in_array(strtoupper($p['name']), $codes, true)) {
                $warnings[] = "{$p['name']}: not in the aerodrome list (no elevation, frequency or TAF station)";
            }
        }

        // ----- Procédures -----
        $outProcs = [];
        $seen = [];
        foreach ($procedures as $j => $r) {
            $r = is_array($r) ? $r : [];
            $k = "procedures.$j";
            $airfield = strtoupper(self::text($r['airfield'] ?? ''));
            $name = self::text($r['name'] ?? '');
            $use = strtoupper(self::text($r['use'] ?? 'BOTH'));
            $ad = $typeOf[mb_strtolower($airfield)] ?? null;
            if ($ad === null || $ad['type'] !== 'Aerodrome') {
                $errors["$k.airfield"] = 'Choose an aerodrome';
            }
            if ($name === '' || mb_strlen($name) > 12 || preg_match('/[<>"\x00-\x1F]/', $name)) {
                $errors["$k.name"] = 'Short name required (e.g. N, E1)';
            }
            if (!in_array($use, self::USES, true)) {
                $errors["$k.use"] = 'BOTH, ENTRY or EXIT';
            }
            $list = [];
            foreach (array_slice(is_array($r['points'] ?? null) ? array_values($r['points']) : [], 0, 3) as $n => $pt) {
                $pt = self::text($pt);
                if ($pt === '') continue;
                $target = $typeOf[mb_strtolower($pt)] ?? null;
                if ($target === null || $target['type'] !== 'CTR point') {
                    $errors["$k.points.$n"] = 'Not a CTR point';
                    continue;
                }
                if ($ad !== null && strcasecmp($target['airfield'], $airfield) !== 0) {
                    $warnings[] = "$airfield $name: {$target['name']} belongs to {$target['airfield']}";
                }
                $list[] = $target['name'];
            }
            if ($list === []) {
                $errors["$k.points.0"] ??= 'At least one point';
            }
            // Même terrain + même nom : utilisations qui se chevauchent = route ambiguë
            $key = strtoupper($airfield) . '|' . mb_strtolower($name);
            foreach ($seen[$key] ?? [] as $otherUse) {
                if ($use === 'BOTH' || $otherUse === 'BOTH' || $use === $otherUse) {
                    $errors["$k.name"] = "Duplicate of $airfield $name ($otherUse)";
                }
            }
            $seen[$key][] = $use;
            // Altitudes de la carte VAC (facultatives, pré-remplies sur les navs) : sortie, entrée, dernière branche vers le terrain
            $alts = [];
            foreach (['exitAlt' => $use !== 'ENTRY', 'entryAlt' => $use !== 'EXIT', 'finalAlt' => $use !== 'EXIT'] as $f => $applies) {
                $v = trim((string)(is_scalar($r[$f] ?? null) ? $r[$f] : ''));
                if ($v === '' || !$applies) continue;
                if (!preg_match('/^\d{3,5}$/', $v) || (int)$v < 500 || (int)$v > 15000) {
                    $errors["$k.$f"] = '500 to 15000 ft';
                    continue;
                }
                $alts[$f] = (int)$v;
            }
            $outProcs[] = ['airfield' => $ad['name'] ?? $airfield, 'name' => $name, 'points' => $list, 'use' => $use] + $alts;
        }

        return ['points' => $outPoints, 'procedures' => $outProcs, 'errors' => $errors, 'warnings' => array_values(array_unique($warnings))];
    }

    private static function text(mixed $v): string
    {
        return is_scalar($v) ? trim((string)$v) : '';
    }

    private static function number(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) return (float)$v;
        if (!is_string($v) || trim($v) === '') return null;
        $s = str_replace(',', '.', trim($v));
        return is_numeric($s) ? (float)$s : null;
    }
}
