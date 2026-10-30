<?php
// Orthodromie (formules de la feuille Route maker) et lecture des coordonnées DMS.
declare(strict_types=1);

namespace Navlog;

final class Geo
{
    public const EARTH_RADIUS_NM = 3440.065;

    /** Cap vrai initial, arrondi au degré, 0..359 (Route maker colonne E). */
    public static function trueCourse(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $pA = deg2rad($lat1);
        $pB = deg2rad($lat2);
        $dL = deg2rad($lon2 - $lon1);
        $deg = rad2deg(atan2(sin($dL) * cos($pB), cos($pA) * sin($pB) - sin($pA) * cos($pB) * cos($dL)));
        return (int)ExcelMath::mod(ExcelMath::round($deg), 360);
    }

    /** Distance orthodromique arrondie au NM (Route maker colonne K). */
    public static function distanceNm(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $pA = deg2rad($lat1);
        $pB = deg2rad($lat2);
        $dL = deg2rad($lon2 - $lon1);
        $c = min(1.0, sin($pA) * sin($pB) + cos($pA) * cos($pB) * cos($dL));
        return (int)ExcelMath::round(acos($c) * self::EARTH_RADIUS_NM);
    }

    /**
     * Coordonnées collées en DMS (« 42°21'29"N 3°37'13"W », « 422129N 0033713W » n'est pas géré,
     * comme dans Excel). Renvoie [lat, lon] arrondis à 6 décimales, ou null.
     * @return array{0: float, 1: float}|null
     */
    public static function parseDms(string $text): ?array
    {
        $s = strtoupper($text);
        $s = str_replace(['°', 'º', "'", '"', '′', '″', ','], ' ', $s);
        $s = preg_replace('/([NSEW])/', ' $1 ', $s);
        $tokens = preg_split('/\s+/', trim((string)$s), -1, PREG_SPLIT_NO_EMPTY);
        if (!$tokens) {
            return null;
        }
        $hA = null;
        foreach ($tokens as $i => $t) {
            if ($t === 'N' || $t === 'S') { $hA = $i; break; }
        }
        if ($hA === null || $hA === 0) {
            return null;
        }
        $rest = array_slice($tokens, $hA + 1);
        $hB = null;
        foreach ($rest as $i => $t) {
            if ($t === 'E' || $t === 'W') { $hB = $i; break; }
        }
        if ($hB === null || $hB === 0) {
            return null;
        }
        $lat = self::sexagesimal(array_slice($tokens, 0, $hA));
        $lon = self::sexagesimal(array_slice($rest, 0, $hB));
        if ($lat === null || $lon === null) {
            return null;
        }
        $lat *= $tokens[$hA] === 'S' ? -1 : 1;
        $lon *= $rest[$hB] === 'W' ? -1 : 1;
        if (abs($lat) > 90 || abs($lon) > 180) {
            return null;
        }
        return [round($lat, 6), round($lon, 6)];
    }

    /** @param list<string> $parts degrés, minutes, secondes */
    private static function sexagesimal(array $parts): ?float
    {
        $sum = 0.0;
        foreach ($parts as $k => $p) {
            if (!is_numeric($p)) {
                return null;
            }
            $sum += (float)$p / (60 ** $k);
        }
        return $sum;
    }
}
