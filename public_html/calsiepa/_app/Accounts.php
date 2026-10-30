<?php
// =====================================================================
// Comptes : un fichier JSON par élève dans var/users/, mot de passe SIEPA
// chiffré (AES-256-GCM). Le jeton des liens est dérivé du compte : se
// reconnecter redonne les mêmes liens. Le fichier porte l'empreinte du jeton,
// donc lire le dossier ne donne pas les adresses des calendriers.
// shortcut: un lien divulgué ne se change pas seul, ajouter un compteur par compte si le besoin arrive.
// La clé est sur le même serveur : protège une sauvegarde de var/ seule, pas un serveur compromis.
// =====================================================================
declare(strict_types=1);

namespace Calsiepa;

final class Accounts
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $varDir, private readonly string $hexKey)
    {
    }

    public function token(string $oaci, string $user): string
    {
        return hash_hmac('sha256', "feed\0" . strtoupper(trim($oaci)) . "\0" . strtolower(trim($user)), $this->key());
    }

    public function load(string $token): ?array
    {
        $file = $this->file($token);
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    public function save(string $token, array $account): void
    {
        $file = $this->file($token);
        if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0700, true) && !is_dir(dirname($file))) {
            throw new \RuntimeException('Cannot create the accounts folder');
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, json_encode($account, JSON_UNESCAPED_UNICODE), LOCK_EX) === false || !rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot save the account');
        }
        chmod($file, 0600);
    }

    public function delete(string $token): void
    {
        @unlink($this->file($token));
        @unlink($this->file($token) . '.lock');
    }

    public function lockFile(string $token): string
    {
        return $this->file($token) . '.lock';
    }

    /** Le fichier du compte sert de données associées : un secret copié sur un autre compte ne se déchiffre pas. */
    public function encrypt(string $token, array $credentials): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt(json_encode($credentials), self::CIPHER, $this->key(), OPENSSL_RAW_DATA, $iv, $tag, hash('sha256', $token));
        if ($cipher === false) {
            throw new \RuntimeException('Cannot encrypt');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $token, string $secret): array
    {
        $raw = (string) base64_decode($secret, true);
        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), hash('sha256', $token));
        if ($plain === false) {
            throw new \RuntimeException('Cannot decrypt');
        }
        return json_decode($plain, true);
    }

    /** Échecs de connexion par adresse IP : 10 par quart d'heure, comme le Navlog Maker. */
    public function tooManyFailures(string $ip, bool $recordFailure = false): bool
    {
        $dir = $this->varDir . '/limits';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $file = $dir . '/' . hash('sha256', $ip) . '.json';
        $now = time();
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($state) || $now - ($state['since'] ?? 0) > 900) {
            $state = ['since' => $now, 'count' => 0];
        }
        if ($recordFailure) {
            $state['count']++;
            file_put_contents($file, json_encode($state), LOCK_EX);
        }
        return $state['count'] >= 10;
    }

    private function file(string $token): string
    {
        return $this->varDir . '/users/' . hash('sha256', $token) . '.json';
    }

    private function key(): string
    {
        $key = hex2bin($this->hexKey);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('Invalid encryption key in config.php');
        }
        return $key;
    }
}
