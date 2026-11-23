<?php
// Paiements : séance par carte (Stripe Checkout), séance par heures de pack (code e-mail), achat de pack.
// Toute confirmation vient du serveur : session Stripe relue (retour de paiement) ou webhook signé.
// Chaque étape est rejouable sans effet double (même paiement reçu par le retour ET par le webhook).
declare(strict_types=1);

namespace QNH;

final class Payments
{
    public function __construct(
        private readonly Bookings $bookings,
        private readonly Store $store,
        private readonly Credits $credits,
        private readonly Stripe $stripe,
        private readonly Notices $notices,
        private readonly array $offer,
    ) {
    }

    public function cardEnabled(): bool { return $this->stripe->configured(); }

    // ---------- Séance payée par carte ----------

    /** Ouvre le paiement Stripe d'une réservation en attente ; renvoie l'adresse de la page de paiement. */
    public function startCard(array $b, string $returnBase, string $label, \DateTimeImmutable $now): string
    {
        $session = $this->stripe->checkout(
            (int)$b['price_cents'], $label, $b['id'], $b['email'],
            "$returnBase?ref={$b['id']}&paid=1", "$returnBase?ref={$b['id']}&cancel=1",
            $now->modify('+31 minutes')->getTimestamp(), $b['lang'],
        );
        $this->bookings->setSession($b['id'], $session['id']);
        return $session['url'];
    }

    /** L'élève a quitté la page de paiement : session fermée, créneau libéré. */
    public function abandon(array $b, \DateTimeImmutable $now): void
    {
        if (($b['status'] ?? '') !== 'held') return;
        if (($b['session'] ?? '') !== '' && $this->stripe->configured()) $this->stripe->expire($b['session']);
        $this->bookings->release($b['id'], $now);
    }

    /**
     * Relit une session Stripe et applique le paiement (réservation ou pack).
     * @return string confirmed | already | conflict | unpaid | mismatch | unknown
     */
    public function settle(string $sessionId, \DateTimeImmutable $now): string
    {
        $s = $this->stripe->session($sessionId);
        if (!$s['paid']) return 'unpaid';

        $b = $this->bookings->bySession($sessionId);
        if ($b !== null) {
            $payment = ['method' => 'card', 'session' => $s['id'], 'intent' => $s['payment_intent'], 'amount' => $s['amount']];
            if ($s['amount'] !== (int)$b['price_cents'] || $s['currency'] !== 'eur') {
                $this->notices->conflict($b + ['payment' => $payment], "Montant payé ({$s['amount']} centimes) différent du prix attendu ({$b['price_cents']}).");
                return 'mismatch';
            }
            $res = $this->bookings->confirm($b['id'], $payment, $now);
            $after = $this->bookings->find($b['id']);
            if ($res === 'confirmed') $this->notices->bookingConfirmed($after);
            if ($res === 'conflict' && $b['status'] !== 'conflict') $this->notices->conflict($after, 'Paiement reçu après expiration de la retenue, et le créneau a été repris entre-temps.');
            return $res;
        }

        $order = $this->orderBySession($sessionId);
        if ($order !== null) return $this->fulfillOrder($order['id'], $s, $now);
        return 'unknown';
    }

    /**
     * Après une annulation (par l'élève dans les délais, ou par Nicolas) : heures de pack rendues,
     * paiement par carte remboursé chez Stripe. Si Stripe refuse, Nicolas est prévenu pour le faire à la main.
     * @return string credits_refunded | card_refunded | card_refund_needed | none
     */
    public function afterCancel(array $b, \DateTimeImmutable $now): string
    {
        $method = $b['payment']['method'] ?? null;
        if ($method === 'credits') {
            $this->credits->add($b['email'], (int)$b['payment']['hours'], 'refund', $b['id'], $now);
            return 'credits_refunded';
        }
        if ($method !== 'card') return 'none';
        try {
            $refund = $this->stripe->refund((string)($b['payment']['intent'] ?? ''), (int)$b['payment']['amount']);
            $this->bookings->note($b['id'], ['refund' => ['id' => $refund, 'amount' => (int)$b['payment']['amount'], 'at' => $now->format(DATE_ATOM)]]);
            return 'card_refunded';
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            error_log('QNH remboursement Stripe : ' . $e->getMessage());
            $this->notices->conflict($b, 'Annulation : le remboursement automatique Stripe a échoué. Rembourse l\'élève à la main dans Stripe.');
            return 'card_refund_needed';
        }
    }

    /** Élève connecté (adresse déjà prouvée) : séance payée directement avec ses heures de pack. */
    public function confirmCreditsDirect(array $b, \DateTimeImmutable $now): string
    {
        if (!$this->credits->spend($b['email'], (int)$b['hours'], $b['id'], $now)) {
            $this->bookings->release($b['id'], $now);
            return 'insufficient';
        }
        $res = $this->bookings->confirm($b['id'], ['method' => 'credits', 'hours' => (int)$b['hours']], $now);
        if ($res === 'conflict') {
            $this->credits->add($b['email'], (int)$b['hours'], 'refund', $b['id'], $now);
            return 'conflict';
        }
        $this->notices->bookingConfirmed($this->bookings->find($b['id']));
        return 'confirmed';
    }

    /** Rembourse un paiement par carte. Renvoie l'identifiant Stripe du remboursement. @throws \RuntimeException */
    public function refundCard(string $intent, int $cents): string
    {
        return $this->stripe->refund($intent, $cents);
    }

    public function credits(): Credits { return $this->credits; }

    /** Commandes de packs payées d'une adresse (reçus). */
    /** Toutes les commandes d'heures (admin : audience). */
    public function orders(): array
    {
        $out = [];
        foreach ($this->store->read('orders') as $id => $o) $out[] = ['id' => $id] + $o;
        return $out;
    }

    public function ordersFor(string $email): array
    {
        $out = [];
        foreach ($this->store->read('orders') as $id => $o) if ($o['email'] === mb_strtolower($email) && $o['status'] === 'paid') $out[] = ['id' => $id] + $o;
        usort($out, fn($a, $b) => strcmp($b['created'], $a['created']));
        return $out;
    }

    // ---------- Packs ----------

    /** @throws BookingError */
    public function createOrder(array $in, string $lang, \DateTimeImmutable $now): array
    {
        // Pack fixe (5 h, 10 h…) ou heures à la carte : le prix vient toujours d'ici, jamais du formulaire
        $custom = ($in['pack'] ?? '') === 'custom';
        $hours = (int)($custom ? ($in['hours'] ?? 0) : ($in['pack'] ?? 0));
        if ($custom) {
            $c = (new Offer($this->offer))->custom($hours);
            $pack = $c === null ? null : ['hours' => $hours, 'price' => $c['total']];
        } else {
            $pack = array_values(array_filter($this->offer['packs'], fn($p) => (int)$p['hours'] === $hours))[0] ?? null;
        }
        $first = trim(preg_replace('/\s+/u', ' ', (string)($in['first'] ?? '')) ?? '');
        $last = trim(preg_replace('/\s+/u', ' ', (string)($in['last'] ?? '')) ?? '');
        $email = mb_strtolower(trim((string)($in['email'] ?? '')));
        $errors = [];
        if (trim((string)($in['website'] ?? '')) !== '') $errors['form'] = 'spam';
        if ($pack === null) $errors['pack'] = $custom ? 'custom_hours' : 'pack';
        if ($first === '' || mb_strlen($first) > Bookings::LIMITS['name']) $errors['first'] = 'first';
        if ($last === '' || mb_strlen($last) > Bookings::LIMITS['name']) $errors['last'] = 'last';
        if (mb_strlen($email) > Bookings::LIMITS['email'] || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'email';
        if (!isset($in['terms'])) $errors['terms'] = 'terms';
        if ($errors !== []) throw new BookingError($errors);
        $id = bin2hex(random_bytes(12));
        $order = ['kind' => 'pack', 'custom' => $custom, 'hours' => $hours, 'price_cents' => (int)$pack['price'] * 100, 'first' => $first, 'last' => $last,
            'email' => $email, 'lang' => $lang, 'status' => 'pending', 'created' => $now->format(DATE_ATOM)];
        $this->store->update('orders', function (array &$all) use ($id, $order) { $all[$id] = $order; });
        return ['id' => $id] + $order;
    }

    public function startPack(array $order, string $returnBase, string $label, \DateTimeImmutable $now): string
    {
        $session = $this->stripe->checkout($order['price_cents'], $label, $order['id'], $order['email'],
            "$returnBase?order={$order['id']}&paid=1", "$returnBase?order={$order['id']}&cancel=1",
            $now->modify('+31 minutes')->getTimestamp(), $order['lang']);
        $this->store->update('orders', function (array &$all) use ($order, $session) { $all[$order['id']]['session'] = $session['id']; });
        return $session['url'];
    }

    public function order(string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $id)) return null;
        $o = $this->store->read('orders')[$id] ?? null;
        return $o === null ? null : ['id' => $id] + $o;
    }

    public function balance(string $email): int { return $this->credits->balance($email); }

    private function orderBySession(string $session): ?array
    {
        foreach ($this->store->read('orders') as $id => $o) if (($o['session'] ?? null) === $session) return ['id' => $id] + $o;
        return null;
    }

    private function fulfillOrder(string $id, array $s, \DateTimeImmutable $now): string
    {
        $res = $this->store->update('orders', function (array &$all) use ($id, $s, $now) {
            $o = $all[$id];
            if ($o['status'] === 'paid') return 'already';
            if ($s['amount'] !== (int)$o['price_cents'] || $s['currency'] !== 'eur') return 'mismatch';
            $all[$id]['status'] = 'paid';
            $all[$id]['payment'] = ['session' => $s['id'], 'intent' => $s['payment_intent'], 'amount' => $s['amount'], 'at' => $now->format(DATE_ATOM)];
            return 'confirmed';
        });
        $o = $this->order($id);
        if ($res === 'confirmed') {
            $this->credits->add($o['email'], (int)$o['hours'], 'pack', $id, $now);
            $this->notices->packPaid($o, $this->credits->balance($o['email']));
        }
        if ($res === 'mismatch') {
            $this->notices->conflict(['first' => $o['first'], 'last' => $o['last'], 'email' => $o['email'], 'start' => $o['created'], 'minutes' => 0, 'payment' => $s],
                "Pack : montant payé ({$s['amount']} centimes) différent du prix attendu ({$o['price_cents']}).");
        }
        return $res;
    }

    // ---------- Webhook ----------

    /** @return int statut HTTP à renvoyer à Stripe */
    public function webhook(string $payload, string $signature, \DateTimeImmutable $now): int
    {
        try {
            $event = $this->stripe->webhookEvent($payload, $signature, $now->getTimestamp());
        } catch (\RuntimeException) {
            return 400;
        }
        $obj = $event['data']['object'] ?? [];
        $sid = is_string($obj['id'] ?? null) ? $obj['id'] : '';
        switch ($event['type'] ?? '') {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                $this->settle($sid, $now);
                break;
            case 'checkout.session.expired':
                $b = $this->bookings->bySession($sid);
                if ($b !== null) $this->bookings->release($b['id'], $now);
                $o = $this->orderBySession($sid);
                if ($o !== null && $o['status'] === 'pending') {
                    $this->store->update('orders', function (array &$all) use ($o) { $all[$o['id']]['status'] = 'expired'; });
                }
                break;
        }
        return 200;
    }
}
