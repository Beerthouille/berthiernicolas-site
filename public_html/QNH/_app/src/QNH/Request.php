<?php
// La requête reçue, réduite à ce dont le site a besoin (facile à fabriquer dans les tests).
declare(strict_types=1);

namespace QNH;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $uri,
        public readonly string $scriptName,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly string $ip = '0.0.0.0',
        public readonly ?string $origin = null,
        public readonly string $host = 'localhost',
        public readonly bool $https = false,
        public readonly string $body = '',
        public readonly ?string $stripeSignature = null,
        public readonly array $cookies = [],
        public readonly string $userAgent = '',
        public readonly string $referer = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $_SERVER['REQUEST_URI'] ?? '/',
            $_SERVER['SCRIPT_NAME'] ?? '/index.php',
            $_GET,
            $_POST,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_ORIGIN'] ?? null,
            $_SERVER['HTTP_HOST'] ?? 'localhost',
            ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off',
            ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? (string)file_get_contents('php://input', false, null, 0, 1 << 20) : '',
            $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? null,
            $_COOKIE,
            mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300),
            mb_substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 500),
        );
    }

    /** Un formulaire envoyé depuis un autre site est refusé (protection CSRF des formulaires publics). */
    public function sameOrigin(): bool
    {
        if ($this->origin === null || $this->origin === 'null') return $this->origin === null;
        return parse_url($this->origin, PHP_URL_HOST) === explode(':', $this->host)[0];
    }
}
