<?php
// =====================================================================
// Achat du SOP Trainer : paiement unique (commande PayPal), accès à vie.
//   1. start()   : l'élève choisit numéro, e-mail, mot de passe (ou se connecte
//                  à son compte existant) -> champ « sop » en attente + commande
//                  PayPal à approuver ;
//   2. confirm() : retour de PayPal -> commande relue et encaissée par le
//                  serveur (montant, devise, élève vérifiés) ; payé = accès,
//                  reçu par e-mail avec le code de réduction Navlog Maker,
//                  connexion directe ;
//   3. refresh() : achat resté en attente (page fermée au retour) : relu et
//                  encaissé à la prochaine connexion.
// Un compte qui n'a que l'achat n'a pas Navlog Maker (StudentAccounts::isActive) ;
// son code personnel (StudentAccounts::sopCode) donne le premier mois à moitié prix.
// L'administrateur peut aussi donner (« admin ») ou retirer (« revoked », après un
// remboursement fait chez PayPal) l'accès à la main.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class SopPurchases
{
    public const ABANDONED_S = 7200;     // achat commencé puis abandonné : le numéro se libère après 2 h
    public const RECHECK_S = 20;         // commande relue au plus toutes les 20 s (hors retour de PayPal)

    public function __construct(
        private readonly StudentAccounts $accounts,
        private readonly PaymentGateway $gateway,
        private readonly Mailer $mailer,
        private readonly string $sopUrl,
        private readonly string $navlogUrl,
        private readonly Plans $plans,
        private readonly string $price = '10.00',
        private readonly string $currency = 'EUR',
        private readonly ?EmailCodes $emailCodes = null,   // nouveau compte : e-mail vérifié avant PayPal
    ) {
    }

    public static function priceFromConfig(array $config): string
    {
        return number_format((float)($config['sopPrice'] ?? 10), 2, '.', '');
    }

    /** « 10.00 € » */
    public function priceLabel(): string
    {
        return $this->currency === 'EUR' ? "{$this->price} €" : "{$this->price} {$this->currency}";
    }

    /**
     * Achat par un nouveau compte (numéro, e-mail, mot de passe choisis) ou par un compte existant (bon mot de passe ;
     * son e-mail est gardé).
     * @return array{approveUrl: string, resume: string} page PayPal + code de reprise gardé par la page
     * @throws \InvalidArgumentException message affiché
     */
    public function start(string $student, string $email, string $password, bool $terms, ?\DateTimeImmutable $now = null, string $emailCode = ''): array
    {
        $now ??= new \DateTimeImmutable('now');
        if (!$terms) {
            throw new \InvalidArgumentException('Please accept the Terms of sale.');
        }
        $old = $this->accounts->get(trim($student));
        $student = $old !== null ? $old['student'] : StudentAccounts::signupNumber($student);
        $mine = $old !== null && $this->accounts->verify($student, $password);
        if ($old !== null) $old = $this->accounts->get($student);   // ancien compte : mot de passe converti par verify()
        $seen = $old === null ? null : json_encode($old);
        if ($old !== null && !$mine) {
            // Achat commencé par quelqu'un d'autre puis abandonné (compte sans abonnement) : payé finalement ? sinon le numéro se libère
            $abandoned = !isset($old['paid']) && !StudentAccounts::wasOffered($old) && in_array($old['sop']['status'] ?? '', ['pending', 'cancelled'], true)
                && $now->getTimestamp() - strtotime($old['sop']['created'] ?? 'now') > self::ABANDONED_S;
            if ($abandoned) {
                $old = $this->refresh($old, true, $now);
                $seen = json_encode($old);
                $abandoned = ($old['sop']['status'] ?? '') !== 'paid';
            }
            if (!$abandoned) {
                throw new \InvalidArgumentException('This student code already has an account. Enter its password, or use "Forgot password?".');
            }
            $old = null;
        }
        if ($old !== null) {
            if (StudentAccounts::freeSop($old, $now)) {
                throw new \InvalidArgumentException('SOP Trainer is offered on your account: just sign in.');
            }
            if (($old['sop']['status'] ?? '') === 'paid') {
                throw new \InvalidArgumentException('You already have SOP Trainer: just sign in.');
            }
            if (StudentAccounts::sopAccess($old, $now)) {                  // reste : abonnement Navlog Maker en cours
                throw new \InvalidArgumentException('SOP Trainer is included in your Navlog Maker subscription: just sign in.');
            }
        } else {
            StudentAccounts::password($password, StudentAccounts::MIN_LENGTH_SELF);
        }
        $email = (string)($old['email'] ?? '') !== '' ? (string)$old['email'] : trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            throw new \InvalidArgumentException('Enter a valid email address.');
        }
        if ($this->accounts->emailTaken($email, $student)) {
            throw new \InvalidArgumentException('This email address is already used by another account. Sign in to that account, or use "Forgot password?".');
        }

        if ($old === null) $this->emailCodes?->require($email, $emailCode, $now);   // nouveau compte : code reçu par e-mail
        $back = $this->sopUrl . '?paypal=%s&student=' . rawurlencode($student);
        $order = $this->gateway->createOrder($this->price, $this->currency, $student, "SOP Trainer, lifetime access (student code $student)",
            sprintf($back, 'return'), sprintf($back, 'cancel'), $email);
        $resume = bin2hex(random_bytes(16));
        $iso = StudentAccounts::iso($now);
        $record = ($old ?? [
            'student' => $student,
            'hash' => password_hash(trim($password), PASSWORD_DEFAULT),
            'updated' => $iso,
            'ver' => 1,
            'ownPassword' => $iso,                               // choisi par l'élève : pas de changement forcé
        ]) + ['email' => $email];
        $record['email'] = $email;
        $record['sop'] = ['status' => 'pending', 'orderId' => $order['id'], 'created' => $iso, 'amount' => $this->price,
            'currency' => $this->currency, 'checkedAt' => $iso];
        $record['sopResume'] = hash('sha256', $resume);
        // Rien n'a changé entre-temps (deux achats en même temps sur le même numéro : un seul passe)
        if (!$this->accounts->put($record, static fn(?array $cur) => ($cur === null ? null : json_encode($cur)) === $seen)) {
            throw new \InvalidArgumentException('This student code was just taken. Try again.');
        }
        return ['approveUrl' => $order['approveUrl'], 'resume' => $resume];
    }

    /** Achat en attente : commande relue chez PayPal, encaissée si l'élève l'a approuvée ; renvoie le compte à jour. */
    public function refresh(array $s, bool $force = false, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now');
        $p = $s['sop'] ?? null;
        if ($p === null || ($p['status'] ?? '') !== 'pending' || empty($p['orderId'])) return $s;
        if (!$force && $now->getTimestamp() - strtotime($p['checkedAt'] ?? '2000-01-01') < self::RECHECK_S) return $s;

        $change = ['checkedAt' => StudentAccounts::iso($now)];
        try {
            $o = $this->gateway->getOrder($p['orderId']);
            if ($o['status'] === 'APPROVED') $o = $this->gateway->captureOrder($p['orderId']);
            if ($o['customId'] !== ($p['customId'] ?? $s['student'])) throw new \RuntimeException('Order of another student');
            if ($o['status'] === 'COMPLETED' && $o['captureId'] !== null) {
                $right = abs((float)$o['amount'] - (float)$p['amount']) < 0.005 && strtoupper($o['currency']) === strtoupper((string)$p['currency']);
                if (!$right) error_log("[sop] order {$p['orderId']}: paid {$o['amount']} {$o['currency']} instead of {$p['amount']} {$p['currency']}");
                $change += $right ? ['status' => 'paid', 'paidAt' => StudentAccounts::iso($now), 'captureId' => $o['captureId'], 'by' => Payments::isStripe($p['orderId']) ? 'stripe' : 'paypal']
                    : ['status' => 'mismatch'];
            } elseif ($o['status'] === 'VOIDED') {
                $change['status'] = 'cancelled';
            }
        } catch (\RuntimeException $e) {
            error_log('[sop] ' . $e->getMessage());
        }
        $id = $p['orderId'];
        $this->accounts->update($s['student'], static function (array $r) use ($change, $id): array {
            if (($r['sop']['orderId'] ?? '') !== $id || ($r['sop']['status'] ?? '') !== 'pending') return $r;
            $r['sop'] = $change + $r['sop'];
            return $r;
        });
        return $this->accounts->get($s['student']) ?? $s;
    }

    /**
     * Retour de PayPal : achat payé ? Seule la page qui a lancé le paiement (code de reprise) reçoit l'état et un
     * jeton de connexion ; sinon rien n'est dit sur ce numéro (paid = null).
     * @return array{paid: ?bool, token: ?string}
     */
    public function confirm(string $student, string $resume, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now');
        $s = $this->accounts->get(trim($student));
        if ($s === null || !isset($s['sop'])) return ['paid' => null, 'token' => null];
        $mine = $resume !== '' && isset($s['sopResume']) && hash_equals($s['sopResume'], hash('sha256', $resume));
        $s = $this->refresh($s, true, $now);
        $paid = ($s['sop']['status'] ?? '') === 'paid';
        if ($paid) $this->welcomeOnce($s);
        if (!$mine) return ['paid' => null, 'token' => null];
        if (!$paid) return ['paid' => false, 'token' => null];
        $this->accounts->update($s['student'], static function (array $r): array {
            unset($r['sopResume']);                          // code de reprise à usage unique
            return $r;
        });
        return ['paid' => true, 'token' => $this->accounts->token($s['student'], $now)];
    }

    /** Accès donné à la main (paiement reçu autrement, geste commercial). */
    public function grant(string $student, ?\DateTimeImmutable $now = null): void
    {
        $s = $this->accounts->get($student) ?? throw new \InvalidArgumentException('Unknown student code.');
        if (StudentAccounts::freeSop($s)) throw new \InvalidArgumentException('SOP Trainer is already offered on this account.');
        $iso = StudentAccounts::iso($now);
        $this->accounts->update($s['student'], static function (array $r) use ($iso): array {
            $r['sop'] = ['status' => 'paid', 'paidAt' => $iso, 'by' => 'admin'] + array_intersect_key($r['sop'] ?? [], array_flip(['orderId', 'captureId', 'amount', 'currency', 'welcomed']));
            unset($r['sopResume']);
            return $r;
        });
    }

    /** Accès retiré (après un remboursement fait chez PayPal). Le code de réduction ne marche plus. */
    public function revoke(string $student, ?\DateTimeImmutable $now = null): void
    {
        $s = $this->accounts->get($student) ?? throw new \InvalidArgumentException('Unknown student code.');
        if (!isset($s['sop'])) throw new \InvalidArgumentException('This account has not bought SOP Trainer.');
        $iso = StudentAccounts::iso($now);
        $this->accounts->update($s['student'], static function (array $r) use ($iso): array {
            $r['sop'] = ['status' => 'revoked', 'revokedAt' => $iso] + $r['sop'];
            unset($r['sopResume']);
            return $r;
        });
    }

    /** Reçu et code de réduction, une fois par achat. */
    private function welcomeOnce(array $s): void
    {
        if (!empty($s['sop']['welcomed'])) return;
        $code = $this->accounts->sopCode($s['student']);
        $intro = $this->plans->hasIntro() ? $this->plans->introPrice() : '';
        $this->mailer->send((string)($s['email'] ?? ''), 'Your SOP Trainer purchase', implode("\n", array_merge([
            'Hello,',
            '',
            'Thank you for buying SOP Trainer: your lifetime access is active.',
            '',
            'RECEIPT',
            'Product: SOP Trainer (berthiernicolas.fr/sop), lifetime access',
            "Amount paid: {$this->priceLabel()}, Spanish VAT (IVA) included",
            'Date: ' . Subscriptions::day($s['sop']['paidAt'] ?? null),
            "Student code: {$s['student']}",
            'Payment reference: ' . ($s['sop']['captureId'] ?? $s['sop']['orderId'] ?? '—'),
            'Seller: Berthier Flight Digital, Burgos, Spain (contact@berthiernicolas.fr)',
            '',
            'Sign in with your student code and password:',
            $this->sopUrl,
            '',
            'YOUR NAVLOG MAKER GIFT',
            "Code: $code",
        ], [
            'Half price on your first month of Navlog Maker' . ($intro !== '' ? " ($intro instead of {$this->plans->price('monthly')})" : '') . '.',
            "Subscribe on {$this->navlogUrl} with the same student code and password, choose the monthly plan and enter the code.",
            'It works once, on your account only, with no time limit.',
        ])));
        $this->accounts->update($s['student'], static function (array $r): array {
            $r['sop']['welcomed'] = true;
            return $r;
        });
    }
}
