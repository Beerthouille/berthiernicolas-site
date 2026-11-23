<?php
// Comptes élèves (var/accounts.json), par adresse e-mail : nom, adresse postale (reçus), mot de passe (empreinte seulement).
// Le compte est créé après la première connexion par code e-mail ; il faut un compte complet pour réserver ou acheter.
declare(strict_types=1);

namespace QNH;

final class Accounts
{
    public const PASSWORD_MIN = 10;
    private const LIMITS = ['first' => 60, 'last' => 60, 'line1' => 120, 'line2' => 120, 'postcode' => 12, 'city' => 80, 'country' => 60];

    public function __construct(private readonly Store $store)
    {
    }

    public function find(string $email): ?array
    {
        $a = $this->store->read('accounts')[self::key($email)] ?? null;
        return $a === null ? null : ['email' => self::key($email)] + $a;
    }

    /** Compte utilisable pour réserver : nom, adresse et mot de passe renseignés. */
    public function complete(string $email): bool
    {
        $a = $this->find($email);
        return $a !== null && is_string($a['password_hash'] ?? null) && ($a['first'] ?? '') !== '' && ($a['line1'] ?? '') !== '';
    }

    /** @return array<string, array> tous les comptes (admin) */
    public function all(): array
    {
        return $this->store->read('accounts');
    }

    /**
     * Vérifie les champs d'un formulaire (nom, adresse ; mot de passe si $password).
     * @return array{0: array, 1: array<string, string>} [valeurs nettoyées, erreurs champ => code]
     */
    public static function validate(array $in, bool $password): array
    {
        $clean = [];
        $errors = [];
        foreach (self::LIMITS as $k => $max) {
            $v = trim(preg_replace('/\s+/u', ' ', (string)($in[$k] ?? '')) ?? '');
            $clean[$k] = $v;
            if (mb_strlen($v) > $max || preg_match('/[<>]/', $v)) $errors[$k] = 'invalid';
            elseif ($v === '' && $k !== 'line2') $errors[$k] = 'required';
        }
        if ($password) {
            $p = (string)($in['password'] ?? '');
            if (mb_strlen($p) < self::PASSWORD_MIN || strlen($p) > 200) $errors['password'] = 'password';
            $clean['password'] = $p;
        }
        return [$clean, $errors];
    }

    /** Enregistre nom et adresse (champs déjà vérifiés), et le mot de passe s'il est donné. */
    public function save(string $email, array $clean, \DateTimeImmutable $now, ?string $vid = null): void
    {
        $key = self::key($email);
        $hash = isset($clean['password']) && $clean['password'] !== '' ? password_hash($clean['password'], PASSWORD_DEFAULT) : null;
        unset($clean['password']);
        $this->store->update('accounts', function (array &$all) use ($key, $clean, $hash, $now, $vid) {
            $a = ($all[$key] ?? ['created' => $now->format(DATE_ATOM)]);
            $a = array_intersect_key($clean, self::LIMITS) + $a;
            if ($hash !== null) $a['password_hash'] = $hash;
            if ($vid !== null && !isset($a['vid'])) $a['vid'] = $vid;   // visiteur qui a créé le compte (mesure d'audience)
            $a['updated'] = $now->format(DATE_ATOM);
            $all[$key] = $a;
        });
    }

    /** Mot de passe juste ? (comparaison en temps constant même pour une adresse inconnue) */
    public function verify(string $email, string $password): bool
    {
        $hash = $this->find($email)['password_hash'] ?? null;
        if (!is_string($hash)) {
            password_verify($password, '$2y$12$b.eVcYYSdMJu.gVRtKmt6eghA.1oA9V1C3xE2.2bXRyFvfXlaWGwS');   // même durée qu'un vrai compte
            return false;
        }
        return strlen($password) <= 200 && password_verify($password, $hash);
    }

    /** Adresse sur une ligne (reçus, admin). */
    public static function address(?array $a): string
    {
        if ($a === null) return '';
        return implode(', ', array_filter([$a['line1'] ?? '', $a['line2'] ?? '', trim(($a['postcode'] ?? '') . ' ' . ($a['city'] ?? '')), $a['country'] ?? '']));
    }

    private static function key(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
