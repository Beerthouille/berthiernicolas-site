<?php
declare(strict_types=1);

namespace QNH;

// Session PHP réelle. Cookie limité au dossier du site, HttpOnly, Secure en HTTPS.
// Admin : « qnh_admin », SameSite=Strict. Élève : « qnh_eleve », SameSite=Lax (on peut arriver d'un lien d'e-mail).
final class PhpSession implements Session
{
    public function __construct(
        private readonly string $path,
        private readonly bool $secure,
        private readonly string $name = 'qnh_admin',
        private readonly string $sameSite = 'Strict',
    ) {
    }

    public function get(string $key): mixed { $this->start(); return $_SESSION[$key] ?? null; }
    public function set(string $key, mixed $value): void { $this->start(); $_SESSION[$key] = $value; }
    public function regenerate(): void { $this->start(); session_regenerate_id(true); }
    public function exists(): bool { return session_status() === PHP_SESSION_ACTIVE || isset($_COOKIE[$this->name]); }

    public function destroy(): void
    {
        $this->start();
        $_SESSION = [];
        session_destroy();
        setcookie($this->name, '', ['expires' => 1, 'path' => $this->path, 'secure' => $this->secure, 'httponly' => true, 'samesite' => $this->sameSite]);
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        session_name($this->name);
        session_set_cookie_params(['lifetime' => 0, 'path' => $this->path, 'secure' => $this->secure, 'httponly' => true, 'samesite' => $this->sameSite]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }
}
