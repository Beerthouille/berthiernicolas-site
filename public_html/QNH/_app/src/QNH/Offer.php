<?php
// Calculs d'affichage de l'offre (prix par heure, économies des packs).
declare(strict_types=1);

namespace QNH;

final class Offer
{
    public function __construct(private readonly array $o)
    {
    }

    public function hourly(): int { return (int)$this->o['hourly']; }
    public function introMinutes(): int { return (int)$this->o['intro_minutes']; }
    public function cancelHours(): int { return (int)$this->o['cancel_hours']; }
    /** Date d'ouverture des séances payantes (« 2027-02-01 »), ou null */
    public function lessonsFrom(): ?string { return $this->o['lessons_from'] ?? null; }
    public function holdMinutes(): int { return (int)$this->o['booking']['hold_minutes']; }
    public function creditsHoldMinutes(): int { return (int)$this->o['booking']['credits_hold_minutes']; }
    /** @return list<int> */
    public function durations(): array { return array_map('intval', $this->o['durations']); }

    /** Packs du plus petit au plus grand, avec prix par heure et économie par rapport au tarif unitaire. */
    public function packs(): array
    {
        $packs = array_map(fn(array $p) => [
            'hours' => (int)$p['hours'],
            'price' => (int)$p['price'],
            'per_hour' => $p['price'] / $p['hours'],
            'saving' => (int)$p['hours'] * $this->hourly() - (int)$p['price'],
        ], $this->o['packs']);
        usort($packs, fn($a, $b) => $a['hours'] <=> $b['hours']);
        return $packs;
    }

    public function customMin(): int { return (int)$this->o['custom']['min']; }
    public function customMax(): int { return (int)$this->o['custom']['max']; }

    /** Paliers à la carte, triés : [['from' => 1, 'rate' => 30, 'to' => 4], …] (« to » : dernière heure du palier). */
    public function tiers(): array
    {
        $tiers = array_map(fn(array $t) => ['from' => (int)$t['from'], 'rate' => (int)$t['rate']], $this->o['custom']['tiers']);
        usort($tiers, fn($a, $b) => $a['from'] <=> $b['from']);
        foreach ($tiers as $i => &$t) $t['to'] = isset($tiers[$i + 1]) ? $tiers[$i + 1]['from'] - 1 : $this->customMax();
        return $tiers;
    }

    /**
     * Prix à la carte pour $hours heures. null si hors limites.
     * @return ?array{hours: int, rate: int, total: int, saving: int}
     */
    public function custom(int $hours): ?array
    {
        if ($hours < $this->customMin() || $hours > $this->customMax()) return null;
        $rate = $this->hourly();
        foreach ($this->tiers() as $t) if ($hours >= $t['from']) $rate = $t['rate'];
        return ['hours' => $hours, 'rate' => $rate, 'total' => $rate * $hours, 'saving' => ($this->hourly() - $rate) * $hours];
    }

    /** Prix horaire le plus bas d'un pack (le tarif à la carte des très gros volumes n'est pas annoncé comme « dès »). */
    public function lowestPerHour(): float
    {
        return min([(float)$this->hourly(), ...array_column($this->packs(), 'per_hour')]);
    }

    /** « 27 € », « 27,50 € » (fr) ou « €27 », « €27.50 » (en). */
    public static function money(float $amount, string $lang): string
    {
        $dec = fmod($amount, 1.0) == 0.0 ? 0 : 2;
        return $lang === 'en'
            ? '€' . number_format($amount, $dec, '.', ',')
            : number_format($amount, $dec, ',', "\u{202F}") . "\u{00A0}€";
    }
}
