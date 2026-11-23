<?php
// Réglages modifiables depuis l'admin (var/settings.json), appliqués par-dessus config/offer.php.
// Seules les clés listées ici peuvent être changées, chacune dans des limites raisonnables.
declare(strict_types=1);

namespace QNH;

final class Settings
{
    /** clé => [min, max, libellé] (nombres entiers) */
    public const NUMBERS = [
        'hourly' => [10, 200, 'Tarif horaire (€)'],
        'intro_minutes' => [10, 60, 'Appel découverte (minutes)'],
        'cancel_hours' => [0, 168, 'Annulation gratuite jusqu\'à (heures avant)'],
        'booking.min_notice_hours' => [0, 168, 'Réservable au plus tôt (heures avant)'],
        'booking.horizon_days' => [7, 365, 'Réservable jusqu\'à (jours à l\'avance)'],
        'booking.buffer_minutes' => [0, 60, 'Pause entre deux séances (minutes)'],
    ];
    public const STEPS = [5, 15, 30, 60];

    public function __construct(private readonly Store $store)
    {
    }

    /** Offre effective : config/offer.php + réglages enregistrés. */
    public static function apply(array $offer, array $saved): array
    {
        foreach (self::NUMBERS as $key => $_) {
            $v = self::get($saved, $key);
            if (is_int($v)) self::put($offer, $key, $v);
        }
        if (in_array($saved['booking']['step'] ?? null, self::STEPS, true)) $offer['booking']['step'] = $saved['booking']['step'];
        if (isset($saved['packs']) && is_array($saved['packs'])) $offer['packs'] = $saved['packs'];
        if (isset($saved['custom']['tiers']) && is_array($saved['custom']['tiers']) && $saved['custom']['tiers'] !== []) $offer['custom']['tiers'] = $saved['custom']['tiers'];
        return $offer;
    }

    public function saved(): array
    {
        return $this->store->read('settings');
    }

    /**
     * Valide et enregistre. $in vient du formulaire : numbers[clé], step, pack_hours[], pack_price[], tier_from[], tier_rate[].
     * @return array<string, string> erreurs (vide = enregistré)
     */
    public function save(array $in, array $offer): array
    {
        $errors = [];
        $new = [];
        foreach (self::NUMBERS as $key => [$min, $max, $label]) {
            $raw = trim((string)($in['numbers'][$key] ?? ''));
            if (!preg_match('/^\d+$/', $raw) || (int)$raw < $min || (int)$raw > $max) {
                $errors[$key] = "$label : nombre entre $min et $max.";
                continue;
            }
            self::put($new, $key, (int)$raw);
        }
        $step = (int)($in['step'] ?? 0);
        if (!in_array($step, self::STEPS, true)) $errors['step'] = 'Intervalle entre deux heures de début : 5, 15, 30 ou 60 minutes.';
        else $new['booking']['step'] = $step;

        $packs = [];
        foreach ((array)($in['pack_hours'] ?? []) as $i => $h) {
            $h = trim((string)$h);
            $p = trim((string)($in['pack_price'][$i] ?? ''));
            if ($h === '' && $p === '') continue;
            if (!preg_match('/^\d+$/', $h) || !preg_match('/^\d+$/', $p) || (int)$h < 2 || (int)$h > 50 || (int)$p < 1 || (int)$p > 5000) {
                $errors["pack.$i"] = "Pack « $h h / $p € » : heures entre 2 et 50, prix en euros entiers.";
                continue;
            }
            $packs[(int)$h] = ['hours' => (int)$h, 'price' => (int)$p];
        }
        if ($packs === []) $errors['packs'] = 'Garde au moins un pack.';
        ksort($packs);
        $new['packs'] = array_values($packs);
        $hourly = (int)($new['hourly'] ?? $offer['hourly']);
        foreach ($new['packs'] as $p) {
            if ($p['price'] >= $p['hours'] * $hourly) $errors['packs'] = "Un pack doit coûter moins cher que les mêmes heures au tarif horaire ({$p['hours']} h × $hourly €).";
        }
        // Heures à la carte : « à partir de N heures => X € / h ». Sans paliers envoyés, ceux en place sont gardés.
        if (isset($in['tier_from'])) {
            $tiers = [];
            foreach ((array)$in['tier_from'] as $i => $f) {
                $f = trim((string)$f);
                $rate = trim((string)($in['tier_rate'][$i] ?? ''));
                if ($f === '' && $rate === '') continue;
                if (!preg_match('/^\d+$/', $f) || !preg_match('/^\d+$/', $rate) || (int)$f < 1 || (int)$f > (int)$offer['custom']['max'] || (int)$rate < 1) {
                    $errors["tier.$i"] = "Palier « dès $f h : $rate € » : heures entre 1 et {$offer['custom']['max']}, prix en euros entiers.";
                    continue;
                }
                $tiers[(int)$f] = ['from' => (int)$f, 'rate' => (int)$rate];
            }
            ksort($tiers);
            $tiers = array_values($tiers);
            if (($tiers[0]['from'] ?? 0) !== 1) $errors['tiers'] = 'Le premier palier commence à 1 heure.';
            foreach ($tiers as $i => $t) {
                if ($t['rate'] > $hourly) $errors['tiers'] = "Un palier ne peut pas coûter plus que le tarif horaire ($hourly € / h).";
                if ($i > 0 && $t['rate'] > $tiers[$i - 1]['rate']) $errors['tiers'] = "Plus d'heures ne peut pas coûter plus cher l'heure (palier dès {$t['from']} h).";
            }
            $new['custom']['tiers'] = $tiers;
        }
        if ($errors !== []) return $errors;
        $this->store->update('settings', function (array &$d) use ($new) { $d = $new; });
        return [];
    }

    public static function get(array $a, string $key): mixed
    {
        foreach (explode('.', $key) as $k) {
            if (!is_array($a) || !array_key_exists($k, $a)) return null;
            $a = $a[$k];
        }
        return $a;
    }

    private static function put(array &$a, string $key, mixed $value): void
    {
        $ref = &$a;
        foreach (explode('.', $key) as $k) $ref = &$ref[$k];
        $ref = $value;
    }
}
