<?php
// Réservation refusée : champ => clé du message (textes « book.err.* »).
declare(strict_types=1);

namespace QNH;

final class BookingError extends \RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Réservation refusée : ' . implode(', ', array_keys($errors)));
    }
}
