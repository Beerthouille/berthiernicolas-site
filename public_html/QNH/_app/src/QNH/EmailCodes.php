<?php
// Codes à 6 chiffres envoyés par e-mail pour prouver qu'on possède l'adresse (utiliser ses heures de pack,
// et en phase 4 se connecter à l'espace élève). 15 minutes, 5 essais, seule l'empreinte est gardée.
declare(strict_types=1);

namespace QNH;

final class EmailCodes
{
    private const TTL_S = 900;
    private const TRIES = 5;

    public function __construct(private readonly Store $store)
    {
    }

    /** Crée (ou remplace) le code pour cette adresse et cet usage ; renvoie le code à envoyer. */
    public function issue(string $email, string $purpose, int $now): string
    {
        $code = sprintf('%06d', random_int(0, 999999));
        $key = self::key($email, $purpose);
        $this->store->update('codes', function (array &$all) use ($key, $code, $now) {
            foreach ($all as $k => $c) if ($c['expires'] < $now) unset($all[$k]);   // ménage
            $all[$key] = ['hash' => hash('sha256', $key . '|' . $code), 'expires' => $now + self::TTL_S, 'tries' => 0];
        });
        return $code;
    }

    /** 'ok' (code consommé) | 'wrong' | 'expired' | 'locked' */
    public function check(string $email, string $purpose, string $code, int $now): string
    {
        $key = self::key($email, $purpose);
        $code = preg_replace('/\D/', '', $code) ?? '';
        return $this->store->update('codes', function (array &$all) use ($key, $code, $now) {
            $c = $all[$key] ?? null;
            if ($c === null || $c['expires'] < $now) { unset($all[$key]); return 'expired'; }
            if ($c['tries'] >= self::TRIES) return 'locked';
            if (hash_equals($c['hash'], hash('sha256', $key . '|' . $code))) { unset($all[$key]); return 'ok'; }
            $all[$key]['tries']++;
            return $all[$key]['tries'] >= self::TRIES ? 'locked' : 'wrong';
        });
    }

    private static function key(string $email, string $purpose): string
    {
        return $purpose . ':' . mb_strtolower(trim($email));
    }
}
