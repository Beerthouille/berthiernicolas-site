<?php
// =====================================================================
// API de Stripe : paiement sur la page de Stripe (Checkout), où l'élève
// paie par carte, Apple Pay ou Google Pay. Même contrat que PayPal
// (PaymentGateway) : l'identifiant gardé est celui de la session Checkout
// (« cs_… ») ; l'abonnement Stripe (« sub_… ») est relu à travers elle.
//   - abonnement : Checkout « subscription » sur un prix Stripe ; l'essai
//     et la réduction du code SOP Trainer viennent de l'identifiant de
//     formule (Plans) : « price_123?trial=7 », « price_123?coupon=ABC » ;
//   - paiement unique (SOP Trainer) : Checkout « payment », encaissé par
//     Stripe dès que l'élève paie (captureOrder relit seulement).
// Clé « sk_test_… » : paiements fictifs ; « sk_live_… » : vrais paiements.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Stripe implements PaymentGateway
{
    /** @param ?callable $http (méthode, chemin, paramètres) -> [code HTTP, corps] ; remplacé dans les tests */
    public function __construct(private readonly string $secret, private $http = null)
    {
    }

    public static function fromConfig(array $config): self
    {
        return new self((string)($config['stripeSecret'] ?? ''));
    }

    public function configured(): bool
    {
        return $this->secret !== '';
    }

    public function live(): bool
    {
        return (bool)preg_match('/^(sk|rk)_live_/', $this->secret);
    }

    public function createSubscription(string $planId, string $customId, string $email, string $returnUrl, string $cancelUrl): array
    {
        [$price, $query] = array_pad(explode('?', $planId, 2), 2, '');
        parse_str($query, $opt);
        $params = self::checkout($customId, $returnUrl, $cancelUrl) + [
            'mode' => 'subscription',
            'customer_email' => $email,
            'line_items' => [['price' => $price, 'quantity' => 1]],
            'subscription_data' => ['metadata' => ['student' => $customId]],
        ];
        if ((int)($opt['trial'] ?? 0) > 0) $params['subscription_data']['trial_period_days'] = (int)$opt['trial'];
        if ((string)($opt['coupon'] ?? '') !== '') $params['discounts'] = [['coupon' => (string)$opt['coupon']]];
        $r = $this->call('POST', '/v1/checkout/sessions', $params);
        return ['id' => (string)$r['id'], 'approveUrl' => (string)$r['url']];
    }

    /** État au format de PayPal (ACTIVE, APPROVAL_PENDING, SUSPENDED, CANCELLED, EXPIRED), lu sur la session et son abonnement. */
    public function getSubscription(string $id): array
    {
        $s = $this->call('GET', '/v1/checkout/sessions/' . rawurlencode($id), ['expand' => ['subscription']]);
        $sub = is_array($s['subscription'] ?? null) ? $s['subscription'] : null;
        $item = $sub['items']['data'][0] ?? [];
        $status = $sub === null ? (($s['status'] ?? '') === 'expired' ? 'EXPIRED' : 'APPROVAL_PENDING') : match ($sub['status'] ?? '') {
            // Résilié par l'élève chez Stripe (fin de période) : comme une résiliation ici, accès jusqu'à la fin payée
            'active', 'trialing' => ($sub['cancel_at_period_end'] ?? false) ? 'CANCELLED' : 'ACTIVE',
            'past_due', 'unpaid', 'paused' => 'SUSPENDED',
            'canceled' => 'CANCELLED',
            'incomplete_expired' => 'EXPIRED',
            default => 'APPROVAL_PENDING',
        };
        // Prochain prélèvement : fin de l'essai, sinon fin de la période (sur l'abonnement ou, API récente, sur sa ligne)
        $next = ($sub['status'] ?? '') === 'trialing' ? ($sub['trial_end'] ?? null) : ($item['current_period_end'] ?? $sub['current_period_end'] ?? null);
        return [
            'status' => $status,
            'customId' => (string)($s['client_reference_id'] ?? ''),
            'planId' => (string)($item['price']['id'] ?? ''),
            'nextBilling' => is_int($next) ? gmdate('Y-m-d\TH:i:s\Z', $next) : null,
        ];
    }

    /** Plus de prélèvement : abonnement arrêté tout de suite (l'accès payé reste, compté ici) ; paiement pas fini : session fermée. */
    public function cancelSubscription(string $id, string $reason): void
    {
        $s = $this->call('GET', '/v1/checkout/sessions/' . rawurlencode($id));
        $sub = $s['subscription'] ?? null;
        if (is_string($sub) && $sub !== '') {
            $this->call('DELETE', '/v1/subscriptions/' . rawurlencode($sub), ['cancellation_details' => ['comment' => mb_substr($reason, 0, 500)]]);
        } elseif (($s['status'] ?? '') === 'open') {
            $this->call('POST', '/v1/checkout/sessions/' . rawurlencode($id) . '/expire');
        }
    }

    public function createOrder(string $amount, string $currency, string $customId, string $description, string $returnUrl, string $cancelUrl, string $email = ''): array
    {
        $r = $this->call('POST', '/v1/checkout/sessions', self::checkout($customId, $returnUrl, $cancelUrl) + [
            'mode' => 'payment',
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($currency),
                'unit_amount' => (int)round((float)$amount * 100),
                'product_data' => ['name' => mb_substr($description, 0, 250)],
            ]]],
            'payment_intent_data' => ['metadata' => ['student' => $customId]],
        ] + ($email === '' ? [] : ['customer_email' => $email]));   // déjà donné sur notre page : pas redemandé par Stripe
        return ['id' => (string)$r['id'], 'approveUrl' => (string)$r['url']];
    }

    /** État au format de PayPal : COMPLETED (payé), VOIDED (session expirée), CREATED (pas encore payé). */
    public function getOrder(string $id): array
    {
        $s = $this->call('GET', '/v1/checkout/sessions/' . rawurlencode($id));
        $paid = ($s['payment_status'] ?? '') === 'paid';
        return [
            'status' => $paid ? 'COMPLETED' : (($s['status'] ?? '') === 'expired' ? 'VOIDED' : 'CREATED'),
            'customId' => (string)($s['client_reference_id'] ?? ''),
            'amount' => number_format((int)($s['amount_total'] ?? 0) / 100, 2, '.', ''),
            'currency' => strtoupper((string)($s['currency'] ?? '')),
            'captureId' => $paid ? (string)($s['payment_intent'] ?? $s['id']) : null,
        ];
    }

    /** Stripe encaisse lui-même au paiement : l'état est seulement relu. */
    public function captureOrder(string $id): array
    {
        return $this->getOrder($id);
    }

    private static function checkout(string $customId, string $returnUrl, string $cancelUrl): array
    {
        return ['client_reference_id' => $customId, 'success_url' => $returnUrl, 'cancel_url' => $cancelUrl, 'locale' => 'en'];
    }

    /** Requête (paramètres en formulaire, tableaux « a[0][b]=… » comme Stripe les attend). */
    private function call(string $method, string $path, array $params = []): array
    {
        if ($this->secret === '') throw new \RuntimeException('Stripe is not configured');
        [$code, $raw] = $this->http !== null ? ($this->http)($method, $path, $params) : $this->send($method, $path, $params);
        $data = json_decode($raw, true);
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException("Stripe $method $path: HTTP $code " . mb_substr((string)($data['error']['message'] ?? $raw), 0, 300));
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
        // PHP portable de développement sous Windows : certificats du magasin Windows
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) throw new \RuntimeException('Stripe: ' . curl_error($ch));
        return [$code, (string)$raw];
    }
}
