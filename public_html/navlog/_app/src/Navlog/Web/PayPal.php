<?php
// =====================================================================
// API REST de PayPal : jeton OAuth ; abonnements (création, lecture,
// résiliation) et commandes à paiement unique (création, lecture,
// encaissement). « sandbox » ou « live » selon la config.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class PayPal implements PaymentGateway
{
    private ?string $token = null;

    public function __construct(
        private readonly string $mode,
        private readonly string $clientId,
        private readonly string $secret,
    ) {
    }

    public static function fromConfig(array $config): self
    {
        return new self((string)($config['paypalMode'] ?? 'sandbox'), (string)($config['paypalClientId'] ?? ''),
            (string)($config['paypalSecret'] ?? ''));
    }

    public function createSubscription(string $planId, string $customId, string $email, string $returnUrl, string $cancelUrl): array
    {
        $r = $this->call('POST', '/v1/billing/subscriptions', [
            'plan_id' => $planId,
            'custom_id' => $customId,
            'subscriber' => ['email_address' => $email],
            'application_context' => [
                'brand_name' => 'Navlog Maker',
                'locale' => 'en-GB',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'SUBSCRIBE_NOW',
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
            ],
        ]);
        foreach ($r['links'] ?? [] as $l) {
            if (($l['rel'] ?? '') === 'approve') return ['id' => (string)$r['id'], 'approveUrl' => (string)$l['href']];
        }
        throw new \RuntimeException('PayPal: no approval link');
    }

    public function getSubscription(string $id): array
    {
        $r = $this->call('GET', '/v1/billing/subscriptions/' . rawurlencode($id));
        return [
            'status' => (string)($r['status'] ?? ''),
            'customId' => (string)($r['custom_id'] ?? ''),
            'planId' => (string)($r['plan_id'] ?? ''),
            'nextBilling' => $r['billing_info']['next_billing_time'] ?? null,
        ];
    }

    public function cancelSubscription(string $id, string $reason): void
    {
        $this->call('POST', '/v1/billing/subscriptions/' . rawurlencode($id) . '/cancel', ['reason' => mb_substr($reason, 0, 120)]);
    }

    public function createOrder(string $amount, string $currency, string $customId, string $description, string $returnUrl, string $cancelUrl, string $email = ''): array
    {
        $r = $this->call('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'custom_id' => $customId,
                'description' => mb_substr($description, 0, 127),
                'amount' => ['currency_code' => $currency, 'value' => $amount],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'brand_name' => 'SOP Trainer',
                'locale' => 'en-GB',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'PAY_NOW',
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
            ]]],
        ]);
        foreach ($r['links'] ?? [] as $l) {
            if (in_array($l['rel'] ?? '', ['payer-action', 'approve'], true)) return ['id' => (string)$r['id'], 'approveUrl' => (string)$l['href']];
        }
        throw new \RuntimeException('PayPal: no approval link');
    }

    public function getOrder(string $id): array
    {
        return self::order($this->call('GET', '/v2/checkout/orders/' . rawurlencode($id)));
    }

    public function captureOrder(string $id): array
    {
        try {
            // Même identifiant de requête à chaque essai : PayPal n'encaisse jamais deux fois
            return self::order($this->call('POST', '/v2/checkout/orders/' . rawurlencode($id) . '/capture', [], ['PayPal-Request-Id: capture-' . $id]));
        } catch (\RuntimeException $e) {
            if (!str_contains($e->getMessage(), 'ORDER_ALREADY_CAPTURED')) throw $e;
            return $this->getOrder($id);
        }
    }

    /** Commande PayPal -> état, élève, montant (de l'encaissement s'il existe, sinon de la commande). */
    private static function order(array $r): array
    {
        $unit = $r['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? null;
        $amount = $capture['amount'] ?? $unit['amount'] ?? [];
        return [
            'status' => (string)($r['status'] ?? ''),
            'customId' => (string)($capture['custom_id'] ?? $unit['custom_id'] ?? ''),
            'amount' => (string)($amount['value'] ?? ''),
            'currency' => (string)($amount['currency_code'] ?? ''),
            'captureId' => $capture !== null && ($capture['status'] ?? '') === 'COMPLETED' ? (string)$capture['id'] : null,
        ];
    }

    /** Requête générique (aussi pour tools/paypal_setup.php). Corps [] envoyé comme objet vide {}. */
    public function call(string $method, string $path, ?array $body = null, array $extraHeaders = []): array
    {
        $headers = array_merge(['Content-Type: application/json', 'Authorization: Bearer ' . $this->accessToken()], $extraHeaders);
        $json = $body === null ? null : ($body === [] ? '{}' : json_encode($body, JSON_UNESCAPED_SLASHES));
        [$code, $raw] = $this->http($method, $path, $headers, $json);
        $data = json_decode($raw, true);
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException("PayPal $method $path: HTTP $code " . mb_substr($raw, 0, 300));
        }
        return is_array($data) ? $data : [];
    }

    private function accessToken(): string
    {
        if ($this->token !== null) return $this->token;
        if ($this->clientId === '' || $this->secret === '') throw new \RuntimeException('PayPal is not configured');
        [$code, $raw] = $this->http('POST', '/v1/oauth2/token', ['Content-Type: application/x-www-form-urlencoded'],
            'grant_type=client_credentials', $this->clientId . ':' . $this->secret);
        $token = json_decode($raw, true)['access_token'] ?? null;
        if ($code !== 200 || !is_string($token)) throw new \RuntimeException("PayPal token: HTTP $code");
        return $this->token = $token;
    }

    /** @return array{0: int, 1: string} */
    private function http(string $method, string $path, array $headers, ?string $body, ?string $userPwd = null): array
    {
        $base = $this->mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $ch = curl_init($base . $path);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
        ];
        if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
        if ($userPwd !== null) $opts[CURLOPT_USERPWD] = $userPwd;
        // PHP portable de développement sous Windows : certificats du magasin Windows
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) {
            throw new \RuntimeException('PayPal: ' . curl_error($ch));
        }
        return [$code, (string)$raw];
    }
}
