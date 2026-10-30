<?php
// =====================================================================
// Connexion des élèves : numéro d'élève + mot de passe -> jeton signé,
// renvoyé ensuite par la page dans l'en-tête X-Access-Code.
// Au-delà de 10 essais ratés en 15 min, l'adresse IP est bloquée ; au-delà de
// 30 essais ratés en 1 h sur un même numéro (depuis n'importe où), ce numéro aussi.
// Les inscriptions et demandes de réinitialisation ont leurs propres limites.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Access
{
    private const MAX_FAILURES = 10;
    private const WINDOW_S = 900;
    // Même numéro d'élève essayé depuis beaucoup d'adresses (attaque répartie) : 30 échecs par heure au plus
    private const MAX_ACCOUNT_FAILURES = 30;
    private const ACCOUNT_WINDOW_S = 3600;

    public function __construct(private readonly string $varDir, private readonly StudentAccounts $students)
    {
    }

    /** @return 'ok'|'denied'|'blocked' */
    public function login(string $student, string $password, string $ip): string
    {
        $account = 'student:' . strtolower(trim($student));
        if (!$this->allowed('login', $ip, self::MAX_FAILURES, self::WINDOW_S, false)
            || !$this->allowed('account', $account, self::MAX_ACCOUNT_FAILURES, self::ACCOUNT_WINDOW_S, false)) {
            return 'blocked';
        }
        if ($this->students->verify(trim($student), $password)) {
            return 'ok';
        }
        $this->allowed('login', $ip, self::MAX_FAILURES, self::WINDOW_S, true);
        $this->allowed('account', $account, self::MAX_ACCOUNT_FAILURES, self::ACCOUNT_WINDOW_S, true);
        usleep(300_000);
        return 'denied';
    }

    /** Élève d'un jeton valide, sinon null (compte supprimé, mot de passe changé, jeton expiré ou faux). */
    public function studentOf(string $token): ?string
    {
        return $token === '' ? null : $this->students->studentForToken($token);
    }

    /**
     * Limite par clé (adresse IP, numéro d'élève…) : au plus $max fois par fenêtre. $count = false : simple contrôle.
     * @return bool encore permis
     */
    public function allowed(string $bucket, string $key, int $max, int $windowS, bool $count = true): bool
    {
        $file = $this->varDir . "/access-$bucket-" . hash('sha256', $key) . '.json';
        $now = time();
        $hits = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
        $hits = array_values(array_filter($hits, static fn($t) => is_int($t) && $t > $now - $windowS));
        if (count($hits) >= $max) return false;
        if ($count) {
            $hits[] = $now;
            if (is_dir($this->varDir) || @mkdir($this->varDir, 0700, true)) {
                @file_put_contents($file, json_encode($hits), LOCK_EX);
            }
            if (random_int(1, 50) === 1) $this->purge($now);
        }
        return true;
    }

    /** Compteurs d'adresses IP inactifs depuis plus d'un jour : effacés (un fichier par adresse, sinon ils s'accumulent). */
    public function purge(?int $now = null): int
    {
        $removed = 0;
        foreach (glob($this->varDir . '/access-*.json') ?: [] as $f) {
            if (@filemtime($f) < ($now ?? time()) - 86400 && @unlink($f)) $removed++;
        }
        return $removed;
    }
}
