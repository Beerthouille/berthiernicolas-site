<?php
// Construction des routes comme la feuille Route maker (colonnes S..X) :
// départ → procédure de sortie → [TOC] → points tournants → [TOD] → procédure d'entrée → arrivée.
declare(strict_types=1);

namespace Navlog;

final class RouteBuilder
{
    public const TOC = 'TOC';
    public const TOD = 'TOD';

    public function __construct(private readonly RefData $ref)
    {
    }

    /**
     * Un bloc (trajet ou dégagement).
     * @param list<string> $turningPoints
     * @return list<string>
     */
    public function buildBlock(string $departure, string $exit, array $turningPoints, string $entry, string $arrival, bool $withTocTod): array
    {
        $departure = trim($departure);
        if ($departure === '') {
            return [];
        }
        $exitPoints = [];
        $entryPoints = [];
        foreach ($this->ref->ctrRoutes as $r) {
            $use = strtoupper($r['use']);
            if (trim($exit) !== '' && self::same($r['airfield'], $departure) && self::same($r['name'], $exit) && $use !== 'ENTRY') {
                array_push($exitPoints, ...$r['points']);
            }
            if (trim($entry) !== '' && self::same($r['airfield'], $arrival) && self::same($r['name'], $entry) && $use !== 'EXIT') {
                // Points dans l'ordre de vol ; une procédure BOTH est écrite dans le sens de la sortie,
                // donc retournée pour l'entrée (CHOOSECOLS(…;3;2;1) d'Excel)
                array_push($entryPoints, ...($use === 'ENTRY' ? $r['points'] : array_reverse($r['points'])));
            }
        }
        $route = array_values(array_filter(array_map('trim', $turningPoints), static fn($p) => $p !== ''));
        $hasTocTod = $withTocTod && $route !== [];

        $all = [$departure, ...$exitPoints];
        if ($hasTocTod) {
            $all[] = self::TOC;
        }
        array_push($all, ...$route);
        if ($hasTocTod) {
            $all[] = self::TOD;
        }
        array_push($all, ...[...$entryPoints, trim($arrival)]);
        return array_values(array_filter($all, static fn($p) => trim((string)$p) !== ''));
    }

    /**
     * Nav complète = trajet + dégagement (le dégagement repart de la destination).
     * @param array{departure: string, exit?: string, points?: list<string>, entry?: string, arrival: string} $trip
     * @param array{exit?: string, points?: list<string>, entry?: string, arrival?: string}|null $alternate
     * @return array{waypoints: list<string>, tripLegs: int, totalLegs: int, altStart: ?int, departure: string}
     */
    public function buildNav(array $trip, ?array $alternate): array
    {
        $a = $this->buildBlock($trip['departure'], $trip['exit'] ?? '', $trip['points'] ?? [], $trip['entry'] ?? '', $trip['arrival'], true);
        $d = $alternate === null ? [] : $this->buildBlock(
            $trip['arrival'], $alternate['exit'] ?? '', $alternate['points'] ?? [], $alternate['entry'] ?? '', $alternate['arrival'] ?? '', false
        );
        $nav = ($a === [] || count($d) < 2) ? $a : [...$a, ...array_slice($d, 1)];
        $tripLegs = max(0, count($a) - 1);
        $totalLegs = max(0, count($nav) - 1);
        return [
            'waypoints' => $nav,
            'tripLegs' => $tripLegs,
            'totalLegs' => $totalLegs,
            'altStart' => $totalLegs > $tripLegs ? $tripLegs + 1 : null,
            'departure' => trim($trip['departure']),
        ];
    }

    public static function isMarker(string $name): bool
    {
        $n = strtoupper(trim($name));
        return $n === self::TOC || $n === self::TOD;
    }

    private static function same(string $a, string $b): bool
    {
        return RefData::key($a) === RefData::key($b);
    }
}
