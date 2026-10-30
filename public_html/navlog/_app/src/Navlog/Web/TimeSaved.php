<?php
// =====================================================================
// Compteur « Time saved » de chaque élève, gardé dans son compte (champ
// « saved »). Par vol (date + avion + route) :
//   20 min × navs + 3 min × fiches M&B − 5 min (temps passé sur l'outil),
//   aller-retour + 1 fiche = 38 min, + 2 fiches = 41 min ;
//   M&B standard (sans nav) : 3 min par fiche.
// Un même vol téléchargé plusieurs fois (navs la veille, M&B le jour J) ne
// compte qu'une fois : on garde le plus grand nombre de navs et de fiches.
// Les vols de plus de 13 mois sortent de la liste, leurs minutes restent
// dans « base ». Au premier usage, le compteur repart du journal d'activité.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class TimeSaved
{
    public const NAV_MIN = 20;
    public const MB_MIN = 3;
    public const TOOL_MIN = 5;
    private const KEEP_DAYS = 400;

    /** Minutes gagnées en tout. */
    public static function minutes(?array $saved): int
    {
        $n = (int)($saved['base'] ?? 0);
        foreach ($saved['flights'] ?? [] as $f) $n += self::flight($f);
        return $n;
    }

    /** « 47 min », « 3 h 47 min », « 2 days 5 h » */
    public static function format(int $minutes): string
    {
        if ($minutes < 60) return "$minutes min";
        if ($minutes < 1440) return intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min';
        $days = intdiv($minutes, 1440);
        return $days . ($days > 1 ? ' days ' : ' day ') . intdiv($minutes % 1440, 60) . ' h';
    }

    /**
     * Un téléchargement de plus.
     * @param ?array $saved champ « saved » du compte (null : pas encore de compteur)
     */
    public static function add(?array $saved, string $key, int $navs, int $mbs, bool $standard, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now');
        $saved ??= ['base' => 0, 'flights' => []];
        $key = mb_substr($key, 0, 200);
        $old = $saved['flights'][$key] ?? ['nav' => 0, 'mb' => 0, 'std' => $standard];
        $saved['flights'][$key] = ['nav' => max($old['nav'], $navs), 'mb' => max($old['mb'], $mbs), 'std' => $standard,
            'at' => StudentAccounts::iso($now)];
        // Vols anciens : leurs minutes passent dans « base », la liste ne grandit pas sans fin
        $limit = $now->modify('-' . self::KEEP_DAYS . ' days');
        foreach ($saved['flights'] as $k => $f) {
            if (new \DateTimeImmutable($f['at'] ?? 'now') < $limit) {
                $saved['base'] = (int)($saved['base'] ?? 0) + self::flight($f);
                unset($saved['flights'][$k]);
            }
        }
        return $saved;
    }

    /**
     * Compteur repris du journal d'activité (téléchargements de cet élève), au premier usage.
     * @param list<array<string, mixed>> $events journal, du plus récent au plus ancien
     */
    public static function fromLog(array $events, string $student): array
    {
        $saved = ['base' => 0, 'flights' => []];
        foreach (array_reverse($events) as $e) {
            if (($e['who'] ?? '') !== $student || ($e['action'] ?? '') !== 'download') continue;
            $parts = (string)($e['parts'] ?? 'all');
            $dirs = str_contains((string)($e['route'] ?? ''), ' / ') ? 2 : 1;       // aller / retour
            $navs = (int)($e['navs'] ?? (in_array($parts, ['all', 'nav'], true) ? $dirs : 0));
            $mbs = (int)($e['mbs'] ?? ($parts === 'standard' ? 1 : (in_array($parts, ['all', 'wb'], true) ? $dirs : 0)));
            $saved = self::add($saved, self::key($e), $navs, $mbs, $parts === 'standard', new \DateTimeImmutable((string)$e['t']));
        }
        return $saved;
    }

    /** Clé d'un vol : date + avion + route (+ « standard »). */
    public static function key(array $details): string
    {
        return implode('|', [$details['flightDate'] ?? '', $details['reg'] ?? '', $details['route'] ?? '', ($details['parts'] ?? '') === 'standard' ? 'std' : '']);
    }

    private static function flight(array $f): int
    {
        $mb = self::MB_MIN * (int)($f['mb'] ?? 0);
        return ($f['std'] ?? false) ? $mb : max(0, self::NAV_MIN * (int)($f['nav'] ?? 0) + $mb - self::TOOL_MIN);
    }
}
