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
        // Essai compté AVANT la vérification (sous verrou) : des essais lancés en parallèle se voient les uns les autres.
        // Bon mot de passe : l'essai est rendu, donc seuls les échecs comptent (une classe derrière la même adresse IP
        // de l'école peut se connecter autant qu'elle veut).
        if (!$this->allowed('login', $ip, self::MAX_FAILURES, self::WINDOW_S)) return 'blocked';
        if (!$this->allowed('account', $account, self::MAX_ACCOUNT_FAILURES, self::ACCOUNT_WINDOW_S)) {
            $this->release('login', $ip, self::WINDOW_S);
            return 'blocked';
        }
        if ($this->students->verify(trim($student), $password)) {
            $this->release('login', $ip, self::WINDOW_S);
            $this->release('account', $account, self::ACCOUNT_WINDOW_S);
            return 'ok';
        }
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
        $file = $this->file($bucket, $key);
        if (!$count && !is_file($file)) return true;
        // Pas de dossier pour les compteurs : pas de limite (comme avant), plutôt que de bloquer tout le monde
        if (!is_dir($this->varDir) && !@mkdir($this->varDir, 0700, true) && !is_dir($this->varDir)) return true;
        $ok = $this->withHits($file, $windowS, static function (array $hits, int $now) use ($max, $count): array {
            if (count($hits) >= $max) return [false, null];
            return [true, $count ? [...$hits, $now] : null];
        });
        if ($count && random_int(1, 50) === 1) $this->purge();
        return $ok;
    }

    /** Essai compté d'avance puis réussi : rendu. */
    private function release(string $bucket, string $key, int $windowS): void
    {
        $this->withHits($this->file($bucket, $key), $windowS, static function (array $hits): array {
            array_pop($hits);
            return [true, $hits];
        });
    }

    private function file(string $bucket, string $key): string
    {
        return $this->varDir . "/access-$bucket-" . hash('sha256', $key) . '.json';
    }

    /**
     * Lecture, contrôle et écriture du compteur sous un même verrou (sinon des requêtes parallèles lisent
     * toutes l'ancien compte et chacune n'ajoute qu'un essai). $change(hits, now) -> [résultat, nouveaux hits ou null].
     */
    private function withHits(string $file, int $windowS, callable $change): bool
    {
        $fh = @fopen($file, 'c+');
        if ($fh === false) return true;                    // compteur impossible à ouvrir : pas de limite (comme avant)
        try {
            flock($fh, LOCK_EX);
            $now = time();
            $hits = json_decode((string)stream_get_contents($fh), true);
            $hits = array_values(array_filter(is_array($hits) ? $hits : [], static fn($t) => is_int($t) && $t > $now - $windowS));
            [$ok, $new] = $change($hits, $now);
            if ($new !== null) {
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, json_encode(array_values($new)));
                fflush($fh);
            }
            return $ok;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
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
