<?php
// Disponibilités : une semaine type (plages par jour) + des exceptions par date (fermé, ou
// d'autres plages). Calcule les heures de début libres pour une durée donnée. Aucune écriture ici.
declare(strict_types=1);

namespace QNH;

final class Schedule
{
    /**
     * @param array $rules ['weekly' => ['1' => ['18:00-21:00'], … '7' => []], 'exceptions' => ['2026-12-24' => [], …]]
     * @param array $settings step, min_notice_hours, horizon_days, buffer_minutes (voir config/offer.php)
     */
    public function __construct(private readonly array $rules, private readonly array $settings, private readonly \DateTimeZone $tz)
    {
    }

    /**
     * « 18:00-21:00, 9h-12h » => ['09:00-12:00', '18:00-21:00'] (triées, fusionnées si elles se touchent).
     * @throws \InvalidArgumentException texte illisible ou plage vide
     */
    public static function parseRanges(string $text): array
    {
        $text = trim($text);
        if ($text === '' || in_array(mb_strtolower($text), ['-', 'fermé', 'ferme', 'closed'], true)) return [];
        $ranges = [];
        foreach (preg_split('/[,;\n]+/', $text) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            if (!preg_match('/^(\d{1,2})(?:[:h](\d{2})?)?\s*[-–à]\s*(\d{1,2})(?:[:h](\d{2})?)?$/u', $part, $m)) {
                throw new \InvalidArgumentException("Plage illisible : « $part » (exemple : 18:00-21:00)");
            }
            $a = (int)$m[1] * 60 + (int)($m[2] ?? 0);
            $b = (int)$m[3] * 60 + (int)($m[4] ?? 0);
            if ((int)$m[3] === 24 && (int)($m[4] ?? 0) === 0) $b = 1440;
            if ($a >= $b || $b > 1440 || (int)($m[2] ?? 0) > 59 || (int)($m[4] ?? 0) > 59) {
                throw new \InvalidArgumentException("Plage impossible : « $part »");
            }
            $ranges[] = [$a, $b];
        }
        usort($ranges, fn($x, $y) => $x[0] <=> $y[0]);
        $merged = [];
        foreach ($ranges as $r) {
            if ($merged !== [] && $r[0] <= $merged[count($merged) - 1][1]) {
                $merged[count($merged) - 1][1] = max($merged[count($merged) - 1][1], $r[1]);
            } else {
                $merged[] = $r;
            }
        }
        return array_map(fn($r) => self::hm($r[0]) . '-' . self::hm($r[1]), $merged);
    }

    /** Plages du jour (minutes depuis minuit), exception comprise. */
    public function rangesFor(string $date): array
    {
        $exceptions = $this->rules['exceptions'] ?? [];
        $list = array_key_exists($date, $exceptions)
            ? $exceptions[$date]
            : ($this->rules['weekly'][(string)self::date($date, $this->tz)->format('N')] ?? []);
        return array_map(function (string $r) {
            [$a, $b] = explode('-', $r);
            return [self::minutes($a), self::minutes($b)];
        }, $list);
    }

    /**
     * Heures de début libres (« HH:MM ») pour $minutes, jour par jour, de aujourd'hui à l'horizon.
     * @param list<array{start: string, minutes: int}> $busy créneaux déjà pris (réservations actives)
     * @return array<string, list<string>> date => heures (jours sans heure libre omis)
     */
    public function freeSlots(int $minutes, array $busy, \DateTimeImmutable $now, ?string $from = null): array
    {
        $now = $now->setTimezone($this->tz);
        $earliest = $now->modify('+' . (int)$this->settings['min_notice_hours'] . ' hours');
        $first = $this->firstDay($now, $from);
        $out = [];
        for ($d = 0; $d <= (int)$this->settings['horizon_days']; $d++) {
            $date = $first->modify("+$d days")->format('Y-m-d');
            $times = $this->freeOn($date, $minutes, $busy, $earliest);
            if ($times !== []) $out[$date] = $times;
        }
        return $out;
    }

    /** Le créneau $date $time de $minutes est-il réservable maintenant ? */
    public function isFree(string $date, string $time, int $minutes, array $busy, \DateTimeImmutable $now, ?string $from = null): bool
    {
        $now = $now->setTimezone($this->tz);
        $last = $this->firstDay($now, $from)->modify('+' . (int)$this->settings['horizon_days'] . ' days')->format('Y-m-d');
        if (!self::validDate($date) || $date > $last || ($from !== null && $date < $from)) return false;
        $earliest = $now->modify('+' . (int)$this->settings['min_notice_hours'] . ' hours');
        return in_array($time, $this->freeOn($date, $minutes, $busy, $earliest), true);
    }

    /** @return list<string> */
    private function freeOn(string $date, int $minutes, array $busy, \DateTimeImmutable $earliest): array
    {
        $step = max(5, (int)$this->settings['step']);
        $buffer = (int)$this->settings['buffer_minutes'];
        $day = self::date($date, $this->tz);
        // Occupations touchant ce jour, en minutes depuis minuit, marge comprise. Une occupation peut commencer la veille
        // ou finir le lendemain (vol sur plusieurs jours) ; « pad » remplace la pause (0 pour un vol bloqué par Nicolas).
        $taken = [];
        foreach ($busy as $b) {
            $start = new \DateTimeImmutable($b['start'], $this->tz);
            $end = $start->modify('+' . (int)$b['minutes'] . ' minutes');
            if ($end->format('Y-m-d') < $date || $start->format('Y-m-d') > $date) continue;
            $pad = (int)($b['pad'] ?? $buffer);
            $s = $start->format('Y-m-d') === $date ? self::minutes($start->format('H:i')) : -1;
            $e = $end->format('Y-m-d') === $date ? self::minutes($end->format('H:i')) : 1441;
            $taken[] = [$s - $pad, $e + $pad];
        }
        $times = [];
        foreach ($this->rangesFor($date) as [$a, $b]) {
            for ($t = $a; $t + $minutes <= $b; $t += $step) {
                if ($day->setTime(intdiv($t, 60), $t % 60) < $earliest) continue;
                foreach ($taken as [$x, $y]) {
                    if ($t < $y && $t + $minutes > $x) continue 2;
                }
                $times[] = self::hm($t);
            }
        }
        return $times;
    }

    public static function validDate(string $d): bool
    {
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    }

    /** Premier jour réservable : aujourd'hui, ou $from (date d'ouverture) s'il est plus tard. */
    private function firstDay(\DateTimeImmutable $now, ?string $from): \DateTimeImmutable
    {
        $today = $now->setTime(0, 0);
        return $from !== null && self::validDate($from) && $from > $today->format('Y-m-d') ? self::date($from, $this->tz) : $today;
    }

    private static function date(string $d, \DateTimeZone $tz): \DateTimeImmutable
    {
        return new \DateTimeImmutable($d . ' 00:00', $tz);
    }

    private static function minutes(string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm));
        return $h * 60 + $m;
    }

    private static function hm(int $min): string
    {
        return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
    }
}
