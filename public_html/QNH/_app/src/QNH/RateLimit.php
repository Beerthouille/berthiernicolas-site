<?php
// Limite le nombre d'actions par adresse IP (réservations, connexions admin) sur une fenêtre glissante.
// Les adresses ne sont gardées que sous forme d'empreinte.
declare(strict_types=1);

namespace QNH;

final class RateLimit
{
    public function __construct(private readonly Store $store)
    {
    }

    /** Compte une tentative et dit si elle reste sous la limite. */
    public function hit(string $bucket, string $ip, int $max, int $windowS, int $now): bool
    {
        $key = $bucket . ':' . substr(hash('sha256', $ip), 0, 20);
        return $this->store->update('ratelimit', function (array &$d) use ($key, $max, $windowS, $now) {
            foreach ($d as $k => $times) {                         // ménage des entrées périmées
                $d[$k] = array_values(array_filter($times, fn($t) => $t > $now - $windowS));
                if ($d[$k] === []) unset($d[$k]);
            }
            $times = $d[$key] ?? [];
            if (count($times) >= $max) return false;
            $times[] = $now;
            $d[$key] = $times;
            return true;
        });
    }
}
