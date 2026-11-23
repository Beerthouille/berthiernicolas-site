<?php
// Heures de pack, par adresse e-mail (var/credits.json) : solde + historique.
// Chaque mouvement porte une référence (commande, réservation) : rejouer un mouvement ne compte jamais deux fois.
declare(strict_types=1);

namespace QNH;

final class Credits
{
    public function __construct(private readonly Store $store)
    {
    }

    public function balance(string $email): int
    {
        return (int)($this->store->read('credits')[self::key($email)]['balance'] ?? 0);
    }

    /** Historique (le plus récent d'abord). */
    public function history(string $email): array
    {
        return array_reverse($this->store->read('credits')[self::key($email)]['entries'] ?? []);
    }

    /** Ajoute des heures (achat de pack, remboursement d'une séance annulée). false si déjà fait. */
    public function add(string $email, int $hours, string $reason, string $ref, \DateTimeImmutable $now): bool
    {
        return $this->move($email, $hours, $reason, $ref, $now);
    }

    /** Utilise des heures. false si le solde est insuffisant ou si c'est déjà fait. */
    public function spend(string $email, int $hours, string $ref, \DateTimeImmutable $now): bool
    {
        return $this->move($email, -$hours, 'booking', $ref, $now);
    }

    /** Ajustement à la main par Nicolas (+ ou −), avec une note. false si le solde deviendrait négatif. */
    public function adjust(string $email, int $delta, string $note, \DateTimeImmutable $now): bool
    {
        return $this->move($email, $delta, 'admin', 'admin-' . $now->format('YmdHis') . '-' . bin2hex(random_bytes(3)) . ($note !== '' ? ' ' . mb_substr($note, 0, 80) : ''), $now);
    }

    private function move(string $email, int $delta, string $reason, string $ref, \DateTimeImmutable $now): bool
    {
        if ($delta === 0) return false;
        $key = self::key($email);
        return $this->store->update('credits', function (array &$all) use ($key, $delta, $reason, $ref, $now) {
            $acc = $all[$key] ?? ['balance' => 0, 'entries' => []];
            foreach ($acc['entries'] as $e) {
                if ($e['ref'] === $ref && $e['reason'] === $reason) return false;
            }
            if ($acc['balance'] + $delta < 0) return false;
            $acc['balance'] += $delta;
            $acc['entries'][] = ['at' => $now->format(DATE_ATOM), 'delta' => $delta, 'reason' => $reason, 'ref' => $ref];
            $all[$key] = $acc;
            return true;
        });
    }

    private static function key(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
