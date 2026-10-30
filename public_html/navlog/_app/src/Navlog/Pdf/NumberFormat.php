<?php
// =====================================================================
// Affiche une valeur avec un format de nombre Excel (ceux des feuilles
// imprimées) : General, 0, 0.00, 000, #,##0, 0.##" Kg", General\ " L",
// hh:mm, dd/mm/yyyy, @ et les formats à sections (pos;nég;zéro).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Pdf;

final class NumberFormat
{
    /**
     * @param float $maxEm place disponible en em de la police (format General : Excel retire des décimales pour tenir)
     */
    public static function format(mixed $value, string $code, float $maxEm = 6.2, string $decimalSeparator = '.'): string
    {
        $text = self::formatDot($value, $code, $maxEm);
        if ($decimalSeparator === '.' || !(is_int($value) || is_float($value)) || preg_match('/[hdy]|mm/i', $code)) {
            return $text;
        }
        // Séparateurs régionaux : 1 234,5 (les textes fixes du format ne contiennent ni « . » ni « , »)
        return strtr($text, ['.' => $decimalSeparator, ',' => $decimalSeparator === ',' ? ' ' : ',']);
    }

    /** Largeur d'un texte en em (Arial / Helvetica). */
    public static function widthEm(string $text): float
    {
        $w = 0.0;
        foreach (mb_str_split($text) as $ch) {
            $w += match (true) {
                ctype_digit($ch) => 0.556,
                $ch === '.' || $ch === ',' || $ch === ' ' || $ch === 'i' || $ch === 'l' => 0.278,
                $ch === '-' || $ch === 'r' || $ch === 't' || $ch === 'f' => 0.333,
                $ch === 'W' || $ch === 'M' || $ch === 'm' || $ch === 'w' => 0.85,
                $ch === '&' || ctype_upper($ch) => 0.70,
                default => 0.53,
            };
        }
        return $w;
    }

    private static function formatDot(mixed $value, string $code, float $maxEm): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (!is_int($value) && !is_float($value)) {
            return (string)$value;                             // texte : affiché tel quel
        }
        $value = (float)$value;
        $sections = self::sections($code);
        $section = $sections[0];
        if ($value < 0 && isset($sections[1]) && $sections[1] !== '' && !str_contains($sections[1], '@')) {
            $section = $sections[1];
            $value = abs($value);
        }
        if ($value == 0.0 && isset($sections[2]) && $sections[2] !== '') {
            $section = $sections[2];
        }

        [$pattern, $prefix, $suffix] = self::literals($section);
        $p = strtolower($pattern);
        if (trim($p) === '' || $p === '@' || str_contains($p, 'general')) {
            return $prefix . self::general($value, $maxEm - self::widthEm($prefix . $suffix)) . $suffix;
        }
        if (preg_match('/[hsyd]|m{1,4}/', $p) && !preg_match('/^[#0.,]+$/', $p)) {
            return $prefix . self::dateTime($value, $pattern) . $suffix;
        }
        // Section négative explicite : la valeur est déjà positive, le signe vient du format (\-)
        return $prefix . self::numeric($value, $pattern) . $suffix;
    }

    /** Numéro de série Excel d'une date (1900, base 30/12/1899). */
    public static function dateSerial(string $ymd): ?float
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new \DateTimeZone('UTC'));
        if (!$d) {
            return null;
        }
        $base = new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC'));
        return (float)$base->diff($d)->days;
    }

    /** @return list<string> */
    private static function sections(string $code): array
    {
        $out = [];
        $cur = '';
        $quoted = false;
        $len = strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $ch = $code[$i];
            if ($ch === '"') $quoted = !$quoted;
            if ($ch === '\\' && $i + 1 < $len) { $cur .= $ch . $code[++$i]; continue; }
            if ($ch === ';' && !$quoted) { $out[] = $cur; $cur = ''; continue; }
            $cur .= $ch;
        }
        $out[] = $cur;
        return $out;
    }

    /** Sépare le motif des textes fixes ("…" et \x) placés avant / après. @return array{0: string, 1: string, 2: string} */
    private static function literals(string $section): array
    {
        $prefix = $suffix = $pattern = '';
        $len = strlen($section);
        $seenPattern = false;
        for ($i = 0; $i < $len; $i++) {
            $ch = $section[$i];
            $lit = null;
            if ($ch === '"') {
                $end = strpos($section, '"', $i + 1);
                $end = $end === false ? $len : $end;
                $lit = substr($section, $i + 1, $end - $i - 1);
                $i = $end;
            } elseif ($ch === '\\' && $i + 1 < $len) {
                $lit = $section[++$i];
            } elseif ($ch === '[') {                           // [Red], [$-x] : ignorés
                $end = strpos($section, ']', $i);
                $i = $end === false ? $len : $end;
                continue;
            } elseif ($ch === '_' || $ch === '*') {
                $i++;
                continue;
            }
            if ($lit !== null) {
                if ($seenPattern) $suffix .= $lit; else $prefix .= $lit;
                continue;
            }
            $pattern .= $ch;
            if (trim($ch) !== '') $seenPattern = true;
        }
        return [trim($pattern), $prefix, $suffix];
    }

    private static function numeric(float $value, string $pattern): string
    {
        $percent = str_contains($pattern, '%');
        if ($percent) $value *= 100;
        $pattern = str_replace('%', '', $pattern);
        [$int, $dec] = array_pad(explode('.', $pattern, 2), 2, '');
        $minDec = substr_count($dec, '0');
        $maxDec = $minDec + substr_count($dec, '#');
        $minInt = substr_count($int, '0');
        $thousands = str_contains($int, ',');

        $rounded = round($value, $maxDec, PHP_ROUND_HALF_UP);
        $s = number_format(abs($rounded), $maxDec, '.', '');
        [$ip, $dp] = array_pad(explode('.', $s, 2), 2, '');
        $dp = rtrim($dp, '0');
        if (strlen($dp) < $minDec) $dp = str_pad($dp, $minDec, '0');
        if ($ip === '0' && $minInt === 0) $ip = '';
        $ip = str_pad($ip, $minInt, '0', STR_PAD_LEFT);
        if ($thousands && $ip !== '') $ip = number_format((float)$ip, 0, '.', ',');
        $out = $ip . ($dp !== '' ? '.' . $dp : '');
        if ($out === '') $out = '0';
        $neg = $rounded < 0 && (float)$out != 0.0;
        return ($neg ? '-' : '') . $out . ($percent ? '%' : '');
    }

    /** Format General : au plus 10 chiffres significatifs, décimales retirées jusqu'à ce que le nombre tienne. */
    private static function general(float $value, float $maxEm): string
    {
        if (floor($value) == $value && abs($value) < 1e11) {
            return number_format($value, 0, '.', '');
        }
        $intLen = strlen((string)(int)abs($value));
        for ($decimals = max(0, 10 - $intLen); $decimals >= 0; $decimals--) {
            $s = number_format(round($value, $decimals, PHP_ROUND_HALF_UP), $decimals, '.', '');
            if (str_contains($s, '.')) $s = rtrim(rtrim($s, '0'), '.');
            if ($s === '-0') $s = '0';
            if (self::widthEm($s) <= $maxEm || $decimals === 0) return $s;
        }
        return $s;
    }

    private static function dateTime(float $serial, string $pattern): string
    {
        $days = (int)floor($serial);
        $seconds = (int)round(($serial - $days) * 86400);
        if ($seconds >= 86400) { $days++; $seconds -= 86400; }
        $date = (new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC')))->modify("+$days days");
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        $hasTime = (bool)preg_match('/h/i', $pattern);
        $tokens = [];
        // Remplacement des jetons, « mm » après « h » = minutes
        $out = preg_replace_callback('/yyyy|yy|dd|d|hh|h|mm|m|ss|s/i', static function ($t) use (&$tokens, $date, $h, $m, $s, $hasTime) {
            $k = strtolower($t[0]);
            $prev = end($tokens);
            $tokens[] = $k;
            return match ($k) {
                'yyyy' => $date->format('Y'),
                'yy' => $date->format('y'),
                'dd' => $date->format('d'),
                'd' => $date->format('j'),
                'hh' => sprintf('%02d', $h),
                'h' => (string)$h,
                'mm' => ($hasTime && in_array($prev, ['h', 'hh'], true)) ? sprintf('%02d', $m) : $date->format('m'),
                'm' => ($hasTime && in_array($prev, ['h', 'hh'], true)) ? (string)$m : $date->format('n'),
                'ss' => sprintf('%02d', $s),
                's' => (string)$s,
            };
        }, $pattern);
        return (string)$out;
    }
}
