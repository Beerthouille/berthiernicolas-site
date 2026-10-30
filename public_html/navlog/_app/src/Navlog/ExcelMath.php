<?php
// Fonctions d'arrondi et de modulo qui se comportent comme celles d'Excel.
declare(strict_types=1);

namespace Navlog;

final class ExcelMath
{
    /** ROUND : demi-unité arrondie en s'éloignant de zéro (comme PHP round). */
    public static function round(float $x, int $digits = 0): float
    {
        return round($x, $digits, PHP_ROUND_HALF_UP);
    }

    /** ROUNDDOWN : tronque vers zéro. */
    public static function roundDown(float $x, int $digits = 0): float
    {
        $f = 10 ** $digits;
        return ($x < 0 ? -1 : 1) * floor(abs($x) * $f) / $f;
    }

    /** MROUND : null quand Excel renvoie #NUM! (signes opposés). */
    public static function mround(float $x, float $multiple): ?float
    {
        if ($x * $multiple < 0) {
            return null;
        }
        return round($x / $multiple, 0, PHP_ROUND_HALF_UP) * $multiple;
    }

    /** MOD : le résultat a le signe du diviseur (MOD(-1;360) = 359). */
    public static function mod(float $a, float $b): float
    {
        $r = fmod($a, $b);
        if ($r != 0.0 && ($r < 0) !== ($b < 0)) {
            $r += $b;
        }
        return $r;
    }
}
