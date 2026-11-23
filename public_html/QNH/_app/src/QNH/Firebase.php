<?php
// Connexion de l'admin avec le compte Firebase de Nicolas (le même que pour l'admin du site et Navlog).
// Le serveur demande à Google si l'e-mail et le mot de passe sont justes, puis n'accepte que l'UID de
// Nicolas : un autre compte Firebase valide est refusé. Rien n'est gardé de Firebase après la vérification.
declare(strict_types=1);

namespace QNH;

final class Firebase
{
    private const SIGN_IN = 'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword?key=%s';

    /** @var callable(string $url, string $body, list<string> $headers): array{0: int, 1: string} */
    private $http;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $adminUid,
        private readonly string $referer,   // la clé n'est acceptée que depuis le domaine du site
        ?callable $http = null,
    ) {
        $this->http = $http ?? self::curl(...);
    }

    public function configured(): bool { return $this->apiKey !== '' && $this->adminUid !== ''; }

    /** @return 'ok'|'wrong'|'unavailable' */
    public function checkAdmin(string $email, string $password): string
    {
        if (!$this->configured() || $email === '' || $password === '' || strlen($email) > 254 || strlen($password) > 4096) return 'wrong';
        [$status, $body] = ($this->http)(
            sprintf(self::SIGN_IN, rawurlencode($this->apiKey)),
            (string)json_encode(['email' => $email, 'password' => $password, 'returnSecureToken' => false]),
            ['Content-Type: application/json', 'Referer: ' . $this->referer],
        );
        $data = json_decode($body, true);
        if ($status === 200) {
            $uid = $data['localId'] ?? null;
            return is_string($uid) && hash_equals($this->adminUid, $uid) ? 'ok' : 'wrong';
        }
        // 400 = identifiants refusés par Firebase ; le reste (réseau, clé refusée, panne) = indisponible
        if ($status === 400) return 'wrong';
        error_log('QNH Firebase : HTTP ' . $status . ' ' . mb_substr((string)($data['error']['message'] ?? $body), 0, 200));
        return 'unavailable';
    }

    /** @return array{0: int, 1: string} */
    private static function curl(string $url, string $body, array $headers): array
    {
        $ch = curl_init($url);
        $opts = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
                 CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5];
        // PHP de développement sous Windows : certificats du magasin Windows (comme Stripe.php)
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        return [$resp === false ? 0 : (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), (string)$resp];
    }
}
