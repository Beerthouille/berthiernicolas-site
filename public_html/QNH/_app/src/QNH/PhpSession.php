<?php
declare(strict_types=1);

namespace QNH;

// Session PHP réelle. Cookie limité au dossier du site, HttpOnly, Secure en HTTPS, gardé 30 jours et relancé à chaque visite.
// Fichiers de session dans _app/var/sessions (sinon le ménage du serveur mutualisé les efface après ~24 min).
// Admin : « qnh_admin », SameSite=Strict. Élève : « qnh_eleve », SameSite=Lax (on peut arriver d'un lien d'e-mail).
final class PhpSession implements Session
{
    public const LIFETIME_S = 30 * 86400;

    public function __construct(
        private readonly string $path,
        private readonly bool $secure,
        private readonly string $name = 'qnh_admin',
        private readonly string $sameSite = 'Strict',
        private readonly ?string $saveDir = null,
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
        if ($this->saveDir !== null) {
            if (!is_dir($this->saveDir)) mkdir($this->saveDir, 0700, true);
            session_save_path($this->saveDir);
        }
        ini_set('session.gc_maxlifetime', (string)self::LIFETIME_S);
        session_set_cookie_params(['lifetime' => self::LIFETIME_S, 'path' => $this->path, 'secure' => $this->secure, 'httponly' => true, 'samesite' => $this->sameSite]);
        ini_set('session.use_strict_mode', '1');
        session_start();
        // PHP n'envoie le cookie qu'à la création : on le renvoie pour que les 30 jours repartent de cette visite
        if (isset($_COOKIE[$this->name]) && !headers_sent()) setcookie($this->name, session_id(), ['expires' => time() + self::LIFETIME_S, 'path' => $this->path, 'secure' => $this->secure, 'httponly' => true, 'samesite' => $this->sameSite]);
    }
}
