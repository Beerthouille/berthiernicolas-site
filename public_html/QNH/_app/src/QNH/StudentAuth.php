<?php
// Connexion à l'espace élève : e-mail + mot de passe, ou code à 6 chiffres reçu par e-mail (première fois, mot de passe
// oublié). Les réponses ne révèlent jamais si une adresse a un compte.
declare(strict_types=1);

namespace QNH;

final class StudentAuth
{
    private const IDLE_S = PhpSession::LIFETIME_S;   // 30 jours sans visite, puis reconnexion

    public function __construct(
        private readonly Session $session,
        private readonly EmailCodes $codes,
        private readonly RateLimit $limit,
        private readonly Accounts $accounts,
        private readonly Notices $notices,
    ) {
    }

    /** Code envoyé à toute adresse valide (nouvel élève compris). 'sent' | 'invalid' | 'limited' */
    public function requestCode(string $email, string $lang, string $ip, int $now): string
    {
        $email = mb_strtolower(trim($email));
        if (mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'invalid';
        if (!$this->limit->hit('login-ip', $ip, 10, 3600, $now) || !$this->limit->hit('login-mail', $email, 3, 900, $now)) return 'limited';
        $this->session->set('student_pending', $email);
        $this->notices->loginCode($email, $lang, $this->codes->issue($email, 'login', $now));
        return 'sent';
    }

    /** Inscription : compte créé et élève connecté tout de suite ; l'adresse se vérifie ensuite (lien par e-mail).
     *  'ok' | 'invalid' | 'password' | 'exists' | 'limited' */
    public function signup(string $email, string $password, string $ip, int $now, ?string $vid = null): string
    {
        $email = mb_strtolower(trim($email));
        if (mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'invalid';
        if (mb_strlen($password) < Accounts::PASSWORD_MIN || strlen($password) > 200) return 'password';
        if (!$this->limit->hit('signup-ip', $ip, 5, 3600, $now)) return 'limited';
        if (!$this->accounts->create($email, $password, new \DateTimeImmutable('@' . $now), $vid)) return 'exists';
        $this->start($email, 'password', $now);
        return 'ok';
    }

    /** 'ok' | 'wrong' (adresse ou mot de passe, sans dire lequel) | 'limited' */
    public function loginPassword(string $email, string $password, string $ip, int $now): string
    {
        $email = mb_strtolower(trim($email));
        if (!$this->limit->hit('pw-ip', $ip, 10, 900, $now) || !$this->limit->hit('pw-mail', $email, 5, 900, $now)) return 'limited';
        if (!$this->accounts->verify($email, $password)) return 'wrong';
        $this->start($email, 'password', $now);
        return 'ok';
    }

    /** Comment l'élève s'est connecté : 'code' (peut choisir un nouveau mot de passe sans l'ancien) | 'password' */
    public function via(): ?string
    {
        $s = $this->session->exists() ? $this->session->get('student') : null;
        return is_array($s) ? ($s['via'] ?? 'code') : null;
    }

    public function pending(): ?string
    {
        $p = $this->session->exists() ? $this->session->get('student_pending') : null;
        return is_string($p) ? $p : null;
    }

    /** 'ok' | 'wrong' | 'expired' | 'locked' */
    public function login(string $code, int $now): string
    {
        $email = $this->pending();
        if ($email === null) return 'expired';
        $res = $this->codes->check($email, 'login', $code, $now);
        if ($res !== 'ok') return $res;
        $this->accounts->markVerified($email);   // le code reçu prouve l'adresse
        $this->start($email, 'code', $now);
        return 'ok';
    }

    private function start(string $email, string $via, int $now): void
    {
        $this->session->regenerate();
        $this->session->set('student_pending', null);
        $this->session->set('student', ['email' => $email, 'seen' => $now, 'via' => $via]);
        $this->session->set('student_csrf', bin2hex(random_bytes(16)));
    }

    public function restart(): void
    {
        if ($this->session->exists()) $this->session->set('student_pending', null);
    }

    /** Adresse de l'élève connecté, ou null. Ne crée jamais de session. */
    public function current(int $now): ?string
    {
        if (!$this->session->exists()) return null;
        $s = $this->session->get('student');
        if (!is_array($s) || $now - (int)$s['seen'] > self::IDLE_S) return null;
        $s['seen'] = $now;
        $this->session->set('student', $s);
        return $s['email'];
    }

    public function logout(): void
    {
        $this->session->destroy();
    }

    public function csrf(): string
    {
        $t = $this->session->get('student_csrf');
        if (!is_string($t)) {
            $t = bin2hex(random_bytes(16));
            $this->session->set('student_csrf', $t);
        }
        return $t;
    }

    public function csrfOk(mixed $token): bool
    {
        $t = $this->session->exists() ? $this->session->get('student_csrf') : null;
        return is_string($t) && is_string($token) && hash_equals($t, $token);
    }
}
