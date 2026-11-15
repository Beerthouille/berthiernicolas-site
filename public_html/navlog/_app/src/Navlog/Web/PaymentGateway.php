<?php
// Ce dont les paiements ont besoin chez le prestataire (PayPal, ou un faux pour les tests) :
// abonnements Navlog Maker et paiement unique du SOP Trainer.
declare(strict_types=1);

namespace Navlog\Web;

interface PaymentGateway
{
    /** @return array{id: string, approveUrl: string} abonnement créé sur la formule $planId, à faire approuver par l'élève */
    public function createSubscription(string $planId, string $customId, string $email, string $returnUrl, string $cancelUrl): array;

    /** @return array{status: string, customId: string, planId: string, nextBilling: ?string} */
    public function getSubscription(string $id): array;

    public function cancelSubscription(string $id, string $reason): void;

    /**
     * Paiement unique (commande) de $amount $currency, à faire approuver par l'élève ($email : déjà donné, pas redemandé).
     * @return array{id: string, approveUrl: string}
     */
    public function createOrder(string $amount, string $currency, string $customId, string $description, string $returnUrl, string $cancelUrl, string $email = ''): array;

    /**
     * État d'une commande : CREATED, APPROVED (payée par l'élève, pas encore encaissée), COMPLETED (encaissée), VOIDED…
     * @return array{status: string, customId: string, amount: string, currency: string, captureId: ?string}
     */
    public function getOrder(string $id): array;

    /**
     * Encaisse une commande approuvée (sans effet sur une commande déjà encaissée : son état est renvoyé).
     * @return array{status: string, customId: string, amount: string, currency: string, captureId: ?string}
     */
    public function captureOrder(string $id): array;
}
