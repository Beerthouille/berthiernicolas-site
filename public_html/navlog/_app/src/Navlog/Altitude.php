<?php
// Altitudes saisies : nombre en pieds ou niveau de vol « FL75 » (= 7500 ft).
declare(strict_types=1);

namespace Navlog;

final class Altitude
{
    public static function parse(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float)$value;
        }
        if (!is_string($value)) {
            return null;
        }
        $t = trim($value);
        if (str_starts_with(strtoupper($t), 'FL')) {
            $level = trim(substr($t, 2));
            return is_numeric($level) ? (float)$level * 100 : null;
        }
        return is_numeric($t) ? (float)$t : null;
    }

    public static function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
