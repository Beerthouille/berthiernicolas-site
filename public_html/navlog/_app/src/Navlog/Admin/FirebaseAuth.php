<?php
// =====================================================================
// Vérifie un jeton Firebase (connexion de l'admin) auprès de Google, comme
// public_html/admin/mode-site.php : accounts:lookup puis comparaison de l'UID.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Admin;

final class FirebaseAuth
{
    private const LOOKUP = 'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=%s';

    /** @var callable(string $url, string $body, list<string> $headers): array{0: int, 1: string} */
    private $http;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $adminUid,
        private readonly string $referer = 'https://berthiernicolas.fr/',
        ?callable $http = null,
    ) {
        $this->http = $http ?? self::curl(...);
    }

    /** @return 'ok'|'denied'|'unavailable' */
    public function check(string $idToken): string
    {
        if ($idToken === '' || strlen($idToken) > 4096 || $this->apiKey === '' || $this->adminUid === '') {
            return 'denied';
        }
        [$status, $body] = ($this->http)(
            sprintf(self::LOOKUP, rawurlencode($this->apiKey)),
            (string)json_encode(['idToken' => $idToken]),
            ['Content-Type: application/json', 'Referer: ' . $this->referer],   // la clé est limitée au domaine du site
        );
        if ($status === 0) {
            return 'unavailable';
        }
        $uid = json_decode($body, true)['users'][0]['localId'] ?? null;
        return $status === 200 && is_string($uid) && hash_equals($this->adminUid, $uid) ? 'ok' : 'denied';
    }

    /** @return array{0: int, 1: string} */
    private static function curl(string $url, string $body, array $headers): array
    {
        $ch = curl_init($url);
        $opts = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
                 CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8];
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        return [$resp === false ? 0 : (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), (string)$resp];
    }
}
