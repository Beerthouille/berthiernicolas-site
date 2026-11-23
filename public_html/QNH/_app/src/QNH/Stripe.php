<?php
// Stripe Checkout (paiement unique) : l'élève paie sur la page de Stripe (carte, Apple Pay, Google Pay).
// Clé « sk_test_… » : paiements fictifs ; « sk_live_… » : vrais paiements.
// Le serveur ne fait jamais confiance au navigateur : l'état payé est relu chez Stripe
// (retour de paiement) ou reçu par webhook signé.
declare(strict_types=1);

namespace QNH;

final class Stripe
{
    /** @param ?callable $http (méthode, chemin, paramètres) -> [code HTTP, corps] ; remplacé dans les tests */
    public function __construct(private readonly string $secret, private readonly string $webhookSecret = '', private $http = null)
    {
    }

    public function configured(): bool { return $this->secret !== ''; }

    /**
     * Session de paiement. $cents en centimes d'euro, $ref = notre identifiant (réservation ou commande).
     * @return array{id: string, url: string}
     */
    public function checkout(int $cents, string $name, string $ref, string $email, string $successUrl, string $cancelUrl, int $expiresAt, string $locale): array
    {
        $r = $this->call('POST', '/v1/checkout/sessions', [
            'mode' => 'payment',
            'client_reference_id' => $ref,
            'customer_email' => $email,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'expires_at' => $expiresAt,
            'locale' => $locale === 'en' ? 'en' : 'fr',
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => 'eur',
                'unit_amount' => $cents,
                'product_data' => ['name' => mb_substr($name, 0, 250)],
            ]]],
            // receipt_email : Stripe envoie le reçu de paiement (promis par les CGV), quel que soit le réglage du compte
            'payment_intent_data' => ['metadata' => ['qnh_ref' => $ref], 'description' => mb_substr($name, 0, 250), 'receipt_email' => $email],
            'metadata' => ['qnh_ref' => $ref],
        ]);
        return ['id' => (string)$r['id'], 'url' => (string)$r['url']];
    }

    /** @return array{paid: bool, expired: bool, ref: string, amount: int, currency: string, payment_intent: ?string} */
    public function session(string $id): array
    {
        if (!preg_match('/^cs_[A-Za-z0-9_]+$/', $id)) throw new \InvalidArgumentException('Session Stripe invalide');
        $s = $this->call('GET', '/v1/checkout/sessions/' . rawurlencode($id));
        return self::summary($s);
    }

    /** Ferme une session non payée (paiement abandonné). Sans effet si elle est déjà payée ou close. */
    public function expire(string $id): void
    {
        try {
            $this->call('POST', '/v1/checkout/sessions/' . rawurlencode($id) . '/expire');
        } catch (\RuntimeException) {
            // déjà expirée ou payée : rien à faire
        }
    }

    /** Rembourse un paiement (en totalité si $cents vaut le montant payé). Renvoie l'identifiant du remboursement. */
    public function refund(string $paymentIntent, int $cents): string
    {
        if (!preg_match('/^pi_[A-Za-z0-9_]+$/', $paymentIntent)) throw new \InvalidArgumentException('Paiement Stripe invalide');
        $r = $this->call('POST', '/v1/refunds', ['payment_intent' => $paymentIntent, 'amount' => $cents]);
        return (string)$r['id'];
    }

    /**
     * Vérifie la signature d'un webhook (en-tête Stripe-Signature) et renvoie l'événement décodé.
     * @throws \RuntimeException signature absente, fausse ou trop ancienne
     */
    public function webhookEvent(string $payload, string $signature, int $now, int $tolerance = 300): array
    {
        if ($this->webhookSecret === '') throw new \RuntimeException('Secret du webhook non configuré');
        $t = null;
        $sigs = [];
        foreach (explode(',', $signature) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') $t = (int)$v;
            if ($k === 'v1') $sigs[] = $v;
        }
        if ($t === null || $sigs === []) throw new \RuntimeException('Signature Stripe absente');
        if (abs($now - $t) > $tolerance) throw new \RuntimeException('Signature Stripe trop ancienne');
        $expected = hash_hmac('sha256', "$t.$payload", $this->webhookSecret);
        foreach ($sigs as $s) {
            if (hash_equals($expected, $s)) {
                $event = json_decode($payload, true);
                if (!is_array($event)) throw new \RuntimeException('Événement illisible');
                return $event;
            }
        }
        throw new \RuntimeException('Signature Stripe invalide');
    }

    public static function summary(array $s): array
    {
        return [
            'id' => (string)($s['id'] ?? ''),
            'paid' => ($s['payment_status'] ?? '') === 'paid',
            'expired' => ($s['status'] ?? '') === 'expired',
            'ref' => (string)($s['client_reference_id'] ?? ''),
            'amount' => (int)($s['amount_total'] ?? 0),
            'currency' => strtolower((string)($s['currency'] ?? '')),
            'payment_intent' => isset($s['payment_intent']) && is_string($s['payment_intent']) ? $s['payment_intent'] : null,
        ];
    }

    private function call(string $method, string $path, array $params = []): array
    {
        if ($this->secret === '') throw new \RuntimeException('Stripe n\'est pas configuré');
        [$code, $raw] = $this->http !== null ? ($this->http)($method, $path, $params) : $this->send($method, $path, $params);
        $data = json_decode($raw, true);
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException("Stripe $method $path : HTTP $code " . mb_substr((string)($data['error']['message'] ?? $raw), 0, 300));
        }
        return is_array($data) ? $data : [];
    }

    /** @return array{0: int, 1: string} */
    private function send(string $method, string $path, array $params): array
    {
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $ch = curl_init('https://api.stripe.com' . $path . ($method === 'GET' && $query !== '' ? "?$query" : ''));
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->secret, 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
        ];
        if ($method !== 'GET') $opts[CURLOPT_POSTFIELDS] = $query;
        // PHP de développement sous Windows : certificats du magasin Windows (comme Navlog)
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) throw new \RuntimeException('Stripe : ' . curl_error($ch));
        return [$code, (string)$raw];
    }
}
