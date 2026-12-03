<?php
// Comptes élèves (var/accounts.json), par adresse e-mail : nom, adresse postale (reçus), mot de passe (empreinte seulement).
// Inscription par e-mail + mot de passe (compte « unverified » jusqu'au clic sur le lien reçu), ou première connexion par code
// e-mail (adresse déjà prouvée). Il faut un compte complet pour préparer une réservation, et une adresse vérifiée pour la valider.
// Comptes d'avant le 30 nov. 2026 : pas de clé « unverified », donc vérifiés (créés par code e-mail).
declare(strict_types=1);

namespace QNH;

final class Accounts
{
    public const PASSWORD_MIN = 10;
    private const LIMITS = ['first' => 60, 'last' => 60, 'line1' => 120, 'line2' => 120, 'postcode' => 12, 'city' => 80, 'country' => 60];
    public const VERIFY_TTL_S = 7 * 86400;   // lien de vérification valable 7 jours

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

    /** Inscription : compte avec mot de passe seulement (nom et adresse ensuite), adresse à vérifier. false : l'adresse a déjà un compte. */
    public function create(string $email, string $password, \DateTimeImmutable $now, ?string $vid = null): bool
    {
        $key = self::key($email);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        return $this->store->update('accounts', function (array &$all) use ($key, $hash, $now, $vid) {
            if (isset($all[$key])) return false;
            $all[$key] = ['created' => $now->format(DATE_ATOM), 'password_hash' => $hash, 'unverified' => true] + ($vid !== null ? ['vid' => $vid] : []);
            return true;
        });
    }

    /** Adresse e-mail prouvée (lien cliqué, ou connexion par code) : seule condition en plus pour réserver ou acheter. */
    public function verified(string $email): bool
    {
        $a = $this->find($email);
        return $a !== null && empty($a['unverified']);
    }

    public function markVerified(string $email): void
    {
        $key = self::key($email);
        $this->store->update('accounts', function (array &$all) use ($key) {
            if (isset($all[$key])) unset($all[$key]['unverified'], $all[$key]['verify_hash'], $all[$key]['verify_expires']);
        });
    }

    /** Nouveau jeton pour le lien de vérification (seule son empreinte est gardée). null : déjà vérifié, ou un envoi il y a moins d'une minute. */
    public function issueVerify(string $email, int $now): ?string
    {
        $key = self::key($email);
        $token = bin2hex(random_bytes(32));
        $ok = $this->store->update('accounts', function (array &$all) use ($key, $token, $now) {
            $a = $all[$key] ?? null;
            if ($a === null || empty($a['unverified']) || $now - (int)($a['verify_sent'] ?? 0) < 60) return false;
            $all[$key]['verify_hash'] = hash('sha256', $token);
            $all[$key]['verify_expires'] = $now + self::VERIFY_TTL_S;
            $all[$key]['verify_sent'] = $now;
            return true;
        });
        return $ok ? $token : null;
    }

    /** Lien cliqué : jeton juste et pas expiré => adresse vérifiée. */
    public function checkVerify(string $email, string $token, int $now): bool
    {
        $a = $this->find($email);
        if ($a === null) return false;
        if (empty($a['unverified'])) return true;   // déjà vérifiée (second clic)
        if (!is_string($a['verify_hash'] ?? null) || (int)($a['verify_expires'] ?? 0) < $now || !hash_equals($a['verify_hash'], hash('sha256', $token))) return false;
        $this->markVerified($email);
        return true;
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

    // ---------- Newsletter : seulement avec l'accord de l'élève (case non cochée d'office), preuve gardée ----------

    /** Abonné aux actualités ? */
    public function newsOn(string $email): bool
    {
        return isset($this->find($email)['news']);
    }

    /**
     * Abonnement ou désabonnement. Preuve de l'accord : date et texte exact de la case cochée ($how), ou d'où vient le
     * désabonnement. Le jeton du lien « se désabonner » (sans l'adresse dans l'URL) est créé une fois et gardé.
     */
    public function setNews(string $email, bool $on, \DateTimeImmutable $now, string $how): void
    {
        $key = self::key($email);
        $this->store->update('accounts', function (array &$all) use ($key, $on, $now, $how) {
            if (!isset($all[$key]) || isset($all[$key]['news']) === $on) return;
            if ($on) {
                $all[$key]['news'] = ['at' => $now->format(DATE_ATOM), 'consent' => $how];
                $all[$key]['news_token'] ??= bin2hex(random_bytes(16));
                unset($all[$key]['news_off']);
            } else {
                unset($all[$key]['news']);
                $all[$key]['news_off'] = ['at' => $now->format(DATE_ATOM), 'how' => $how];
            }
        });
    }

    /** @return array<string, array> abonnés (adresse => compte) */
    public function subscribers(): array
    {
        return array_filter($this->store->read('accounts'), fn($a) => isset($a['news']) && empty($a['unverified']));   // adresse confirmée seulement : jamais d'envoi à une adresse mal tapée
    }

    /** Adresse liée au jeton d'un lien « se désabonner », ou null. */
    public function byNewsToken(string $token): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
        foreach ($this->store->read('accounts') as $email => $a) {
            if (is_string($a['news_token'] ?? null) && hash_equals($a['news_token'], $token)) return (string)$email;
        }
        return null;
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
