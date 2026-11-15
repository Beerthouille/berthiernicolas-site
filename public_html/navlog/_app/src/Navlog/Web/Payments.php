<?php
// =====================================================================
// Prestataire de paiement : Stripe pour tout nouveau paiement dès que
// config.php a une clé Stripe ; PayPal sinon. Les abonnements et achats
// déjà faits chez PayPal restent chez PayPal (relus, résiliés là-bas) :
// l'identifiant gardé dit chez qui (« cs_… » = session Stripe Checkout).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Payments implements PaymentGateway
{
    public function __construct(private readonly PaymentGateway $paypal, private readonly ?PaymentGateway $stripe = null)
    {
    }

    public static function fromConfig(array $config): self
    {
        $stripe = Stripe::fromConfig($config);
        return new self(PayPal::fromConfig($config), $stripe->configured() ? $stripe : null);
    }

    /** « stripe » ou « paypal » : qui encaisse les nouveaux paiements. */
    public static function provider(array $config): string
    {
        return (string)($config['stripeSecret'] ?? '') !== '' ? 'stripe' : 'paypal';
    }

    /** Vrais paiements (Stripe sk_live_, PayPal live) ? Sinon mode test. */
    public static function live(array $config): bool
    {
        return self::provider($config) === 'stripe' ? Stripe::fromConfig($config)->live() : ($config['paypalMode'] ?? '') === 'live';
    }

    /** Nouveaux paiements possibles ; jamais de vrais paiements depuis le PC (un essai serait payé). */
    public static function open(array $config, bool $local): bool
    {
        $configured = self::provider($config) === 'stripe' || ($config['paypalClientId'] ?? '') !== '';
        return $configured && !($local && self::live($config));
    }

    public static function isStripe(string $id): bool
    {
        return str_starts_with($id, 'cs_');
    }

    private function for(string $id): PaymentGateway
    {
        return self::isStripe($id) ? ($this->stripe ?? throw new \RuntimeException('Stripe is not configured')) : $this->paypal;
    }

    private function new(): PaymentGateway
    {
        return $this->stripe ?? $this->paypal;
    }

    public function createSubscription(string $planId, string $customId, string $email, string $returnUrl, string $cancelUrl): array
    {
        return $this->new()->createSubscription($planId, $customId, $email, $returnUrl, $cancelUrl);
    }

    public function getSubscription(string $id): array
    {
        return $this->for($id)->getSubscription($id);
    }

    public function cancelSubscription(string $id, string $reason): void
    {
        $this->for($id)->cancelSubscription($id, $reason);
    }

    public function createOrder(string $amount, string $currency, string $customId, string $description, string $returnUrl, string $cancelUrl, string $email = ''): array
    {
        return $this->new()->createOrder($amount, $currency, $customId, $description, $returnUrl, $cancelUrl, $email);
    }

    public function getOrder(string $id): array
    {
        return $this->for($id)->getOrder($id);
    }

    public function captureOrder(string $id): array
    {
        return $this->for($id)->captureOrder($id);
    }
}
