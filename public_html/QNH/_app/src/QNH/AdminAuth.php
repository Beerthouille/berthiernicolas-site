<?php
// Connexion de l'admin en deux étapes : compte Firebase de Nicolas (e-mail + mot de passe, voir Firebase.php),
// puis code à 6 chiffres envoyé à l'adresse de Nicolas. Limite d'essais, expiration après inactivité, jeton CSRF.
declare(strict_types=1);

namespace QNH;

final class AdminAuth
{
    private const IDLE_S = PhpSession::LIFETIME_S;   // 30 jours sans visite ; la connexion garde mot de passe + code e-mail
    private const STEP_S = 600;     // 10 min pour saisir le code après le mot de passe

    public function __construct(
        private readonly Session $session,
        private readonly RateLimit $limit,
        private readonly Firebase $firebase,
        private readonly ?EmailCodes $codes = null,
        private readonly ?\Closure $sendCode = null,   // (code) => envoi à Nicolas
    ) {
    }

    public function configured(): bool
    {
        return $this->firebase->configured();
    }

    /** Étape 1. 'code' (code envoyé) | 'wrong' | 'limited' | 'unset' | 'unavailable' */
    public function login(string $email, string $password, string $ip, int $now): string
    {
        if (!$this->configured()) return 'unset';
        if (!$this->limit->hit('admin-login', $ip, 5, 900, $now)) return 'limited';
        $res = $this->firebase->checkAdmin(trim($email), $password);
        if ($res !== 'ok') return $res;
        $this->session->regenerate();
        $this->session->set('admin_step', $now);
        if ($this->codes !== null && $this->sendCode !== null) ($this->sendCode)($this->codes->issue('admin', 'admin-login', $now));
        return 'code';
    }

    public function awaitingCode(int $now): bool
    {
        $t = $this->session->get('admin_step');
        return is_int($t) && $now - $t <= self::STEP_S;
    }

    /** Étape 2. 'ok' | 'wrong' | 'expired' | 'locked' */
    public function confirm(string $code, int $now): string
    {
        if (!$this->awaitingCode($now) || $this->codes === null) return 'expired';
        $res = $this->codes->check('admin', 'admin-login', $code, $now);
        if ($res !== 'ok') return $res;
        $this->session->regenerate();
        $this->session->set('admin_step', null);
        $this->session->set('admin', ['since' => $now, 'seen' => $now]);
        $this->session->set('csrf', bin2hex(random_bytes(16)));
        return 'ok';
    }

    public function check(int $now): bool
    {
        $a = $this->session->get('admin');
        if (!is_array($a) || $now - (int)$a['seen'] > self::IDLE_S) return false;
        $a['seen'] = $now;
        $this->session->set('admin', $a);
        return true;
    }

    public function logout(): void
    {
        $this->session->destroy();
    }

    public function csrf(): string
    {
        $t = $this->session->get('csrf');
        if (!is_string($t)) {
            $t = bin2hex(random_bytes(16));
            $this->session->set('csrf', $t);
        }
        return $t;
    }

    public function csrfOk(mixed $token): bool
    {
        $t = $this->session->get('csrf');
        return is_string($t) && is_string($token) && hash_equals($t, $token);
    }
}
