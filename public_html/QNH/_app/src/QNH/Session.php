<?php
// Sessions (admin, espace élève). Démarrées seulement quand on s'en sert : un simple visiteur n'a aucun cookie.
declare(strict_types=1);

namespace QNH;

interface Session
{
    public function get(string $key): mixed;
    public function set(string $key, mixed $value): void;
    /** Nouvel identifiant de session (à la connexion : empêche la fixation de session). */
    public function regenerate(): void;
    public function destroy(): void;
    /** Une session existe déjà (cookie présent) : permet de la lire sans en créer une. */
    public function exists(): bool;
}
