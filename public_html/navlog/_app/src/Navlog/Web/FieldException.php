<?php
// Saisie refusée, avec le champ du formulaire à signaler (current, password, email).
declare(strict_types=1);

namespace Navlog\Web;

final class FieldException extends \InvalidArgumentException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
