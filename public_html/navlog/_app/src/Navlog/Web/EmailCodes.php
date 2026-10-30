<?php
// =====================================================================
// E-mail d'un nouveau compte (abonnement, achat du SOP Trainer) vérifié
// avant PayPal : code à 6 chiffres envoyé à l'adresse, valable 30 min,
// 5 essais, renvoyé au plus une fois par minute. Les comptes existants
// ne passent jamais par ici.
// Fichier : _app/var/data/email-codes.json (empreintes seulement).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class EmailCodes
{
    public const TTL_S = 1800;
    public const MAX_TRIES = 5;
    public const RESEND_S = 60;

    private string $file;

    public function __construct(string $varDir, private readonly Mailer $mailer)
    {
        $this->file = $varDir . '/data/email-codes.json';
    }

    /**
     * Sans code : envoie un code à l'adresse ; avec : le vérifie. Rend la main seulement si le code est bon.
     * @throws FieldException champ « emailCode » + message affiché (code envoyé, faux ou expiré)
     */
    public function require(string $email, string $code, ?\DateTimeImmutable $now = null): void
    {
        $t = ($now ?? new \DateTimeImmutable())->getTimestamp();
        $email = trim($email);
        $key = strtolower($email);
        $code = (string)preg_replace('/\D/', '', $code);
        $ok = false;
        $send = null;
        $this->transaction(static function (array $all) use ($key, $code, $t, &$ok, &$send): array {
            $all = array_filter($all, static fn($c) => $c['expires'] > $t);
            $c = $all[$key] ?? null;
            if ($code !== '') {
                if ($c === null) return $all;
                $ok = $c['tries'] < self::MAX_TRIES && hash_equals($c['hash'], self::hash($key, $code));
                if (!$ok) $all[$key]['tries']++;
                return $all;
            }
            if ($c === null || $t - $c['sent'] >= self::RESEND_S) {
                $send = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $all[$key] = ['hash' => self::hash($key, $send), 'sent' => $t, 'expires' => $t + self::TTL_S, 'tries' => 0];
            }
            return $all;
        });
        if ($ok) return;
        if ($code !== '') {
            throw new FieldException('emailCode', 'This code is wrong or has expired. Check the latest email, or empty the code box and try again to get a new code.');
        }
        if ($send !== null && !$this->mailer->send($email, "Your code: $send",
            "Hello,\n\nYour code to confirm this email address on Navlog Maker / SOP Trainer: $send\n\n"
            . "It is valid for 30 minutes. If you did not ask for it, ignore this email.")) {
            throw new FieldException('email', 'We could not send an email to this address. Check it and try again.');
        }
        throw new FieldException('emailCode', "We sent a 6-digit code to $email. Enter it below to continue (check your spam folder).");
    }

    private static function hash(string $key, string $code): string
    {
        return hash('sha256', "$key|$code");
    }

    /** Lecture + modification + écriture sous verrou. */
    private function transaction(callable $change): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the data folder');
        }
        $fh = fopen($this->file, 'c+');
        if ($fh === false || !flock($fh, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock email-codes.json');
        }
        try {
            $data = json_decode((string)stream_get_contents($fh), true);
            $json = json_encode($change(is_array($data) ? $data : []), JSON_UNESCAPED_SLASHES);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, $json);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
