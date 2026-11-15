<?php
// =====================================================================
// Abonnements payants (mensuels ou 6 mois, renouvelés automatiquement).
// Prestataire : Stripe pour les nouveaux, PayPal pour les anciens (Payments) ;
// « PayPal » ci-dessous = le prestataire, même contrat (PaymentGateway).
//   1. start()   : l'élève choisit numéro, e-mail, mot de passe et formule ->
//                  compte « pending » + abonnement PayPal à approuver ; un
//                  nouveau compte a 7 jours d'essai (formule PayPal « trial » :
//                  premier prélèvement automatique à J+7), un réabonnement non ;
//   2. confirm() : retour de PayPal -> abonnement lu chez PayPal ; actif =
//                  accès, e-mail de bienvenue, connexion directe ;
//   3. refresh() : à l'échéance, PayPal est relu : ACTIVE = accès prolongé
//                  jusqu'au prochain prélèvement (+1 jour de marge) ;
//                  résilié / suspendu = accès jusqu'à la fin de la période payée
//                  (ou de l'essai).
// Pas de webhook : l'état est relu chez PayPal quand il compte (connexion,
// fin de période), au plus toutes les 10 minutes.
// Comptes créés dans l'admin : sans « paid », illimités, jamais touchés ici.
// Acheteur du SOP Trainer : son code personnel (StudentAccounts::sopCode) donne
// une fois la formule « intro » (premier mois à moitié prix, sans essai) ;
// le code est marqué utilisé quand cet abonnement devient actif.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Subscriptions
{
    public const ABANDONED_S = 7200;     // paiement commencé puis abandonné : le numéro se libère après 2 h
    public const RECHECK_S = 600;        // PayPal relu au plus toutes les 10 min
    public const RESET_S = 3600;         // lien « mot de passe oublié » valable 1 h

    public function __construct(
        private readonly StudentAccounts $accounts,
        private readonly PaymentGateway $gateway,
        private readonly Mailer $mailer,
        private readonly string $siteUrl,
        private readonly Plans $plans,
        private readonly ?EmailCodes $emailCodes = null,   // nouveau compte : e-mail vérifié avant PayPal
    ) {
    }

    /**
     * Nouvel abonnement (avec essai), ou renouvellement d'un abonnement terminé (même numéro, même mot de passe, sans essai).
     * $code : code SOP Trainer de ce compte -> premier mois à moitié prix (mensuelle, une fois, à la place de l'essai).
     * $emailCode : code reçu par e-mail (nouveau compte, voir EmailCodes).
     * @return array{approveUrl: string, resume: string} page PayPal + code de reprise gardé par la page
     * @throws \InvalidArgumentException message affiché
     */
    public function start(string $student, string $email, string $password, string $plan = 'monthly', ?\DateTimeImmutable $now = null, string $code = '', string $emailCode = ''): array
    {
        $now ??= new \DateTimeImmutable('now');
        // Numéro déjà inscrit (réabonnement) : gardé tel quel, même hors des plages de l'école d'aujourd'hui
        $student = $this->accounts->get(trim($student)) !== null ? trim($student) : StudentAccounts::signupNumber($student);
        if (!$this->plans->has($plan)) {
            throw new \InvalidArgumentException('Choose a plan.');
        }
        $email = trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            throw new \InvalidArgumentException('Enter a valid email address.');
        }
        $old = $this->accounts->get($student);
        $mine = $old !== null && $this->accounts->verify($student, $password);
        if ($old !== null) $old = $this->accounts->get($student);   // ancien compte : mot de passe converti par verify()
        $seen = $old === null ? null : json_encode($old);
        if ($old !== null && !$mine) {
            $abandoned = !StudentAccounts::wasOffered($old) && ($old['paid']['status'] ?? '') === 'pending'
                && $now->getTimestamp() - strtotime($old['paid']['created'] ?? 'now') > self::ABANDONED_S;
            if ($abandoned) {                                  // payé finalement ? PayPal relu avant de libérer le numéro
                $old = $this->refresh($old, true, $now);
                $seen = json_encode($old);
                $abandoned = $old['paid']['status'] === 'pending';
            }
            if (!$abandoned) {
                throw new \InvalidArgumentException('This student code already has an account. Sign in, or use "Forgot password?".');
            }
            $old = null;                                       // inscription abandonnée par quelqu'un d'autre : on repart de zéro
        }
        if ($old !== null && StudentAccounts::freeNavlog($old, $now)) {
            throw new \InvalidArgumentException('Navlog Maker is offered on your account: just sign in.');
        }
        if ($old !== null && StudentAccounts::isActive($old, $now)) {
            throw new \InvalidArgumentException('Your subscription is still active: just sign in.');
        }
        if ($old === null) {
            StudentAccounts::password($password, StudentAccounts::MIN_LENGTH_SELF);
        }
        // Un e-mail = un compte (sinon un nouvel essai gratuit à chaque numéro inventé)
        if ($this->accounts->emailTaken($email, $student)) {
            throw new \InvalidArgumentException('This email address is already used by another account. Sign in to that account, or use "Forgot password?".');
        }
        // Code SOP Trainer : seulement sur le compte qui l'a acheté (bon mot de passe), une fois, formule mensuelle
        $intro = trim($code) !== '';
        if ($intro) {
            if ($old === null || !$mine || ($old['sop']['status'] ?? '') !== 'paid' || !$this->accounts->sopCodeMatches($student, $code)) {
                throw new \InvalidArgumentException('This code does not match this student code. It only works on the account that bought SOP Trainer, with its password.');
            }
            if (isset($old['navlogCode']['usedAt'])) {
                throw new \InvalidArgumentException('Your SOP Trainer code has already been used.');
            }
            if ($plan !== 'monthly') {
                throw new \InvalidArgumentException('The SOP Trainer code works on the monthly plan only.');
            }
            if (!$this->plans->hasIntro()) {
                throw new \InvalidArgumentException('The SOP Trainer discount is not available yet: subscribe without the code, or try again later.');
            }
        }
        // Essai : une seule fois par numéro (inscription abandonnée avant tout paiement : l'essai reste à prendre) ; jamais avec le code
        $trial = !$intro && !($old['trialUsed'] ?? false) && ($old === null || !isset($old['paid']['paidUntil'])) && $this->plans->hasTrial($plan);

        if ($old === null) $this->emailCodes?->require($email, $emailCode, $now);   // nouveau compte : code reçu par e-mail
        // Abonnement suspendu (prélèvement refusé) : arrêté avant le nouveau, sinon un nouvel essai de prélèvement ferait payer deux fois
        if (($old['paid']['status'] ?? '') === 'suspended') {
            try {
                $this->gateway->cancelSubscription($old['paid']['subscriptionId'], 'Replaced by a new subscription');
            } catch (\RuntimeException $e) {
                error_log('[navlog] ' . $e->getMessage());
            }
        }
        $back = $this->siteUrl . '?paypal=%s&student=' . rawurlencode($student);
        $sub = $this->gateway->createSubscription($intro ? $this->plans->introId() : $this->plans->paypalId($plan, $trial), $student, $email,
            sprintf($back, 'return'), sprintf($back, 'cancel'));
        $resume = bin2hex(random_bytes(16));
        $record = [
            'student' => $student,
            'hash' => $old['hash'] ?? password_hash(trim($password), PASSWORD_DEFAULT),
            'updated' => StudentAccounts::iso($now),
            'ver' => ($old['ver'] ?? 0) + 1,
            'email' => $email,
            'ownPassword' => $old['ownPassword'] ?? StudentAccounts::iso($now),   // choisi par l'élève : pas de changement forcé
            'paid' => ['subscriptionId' => $sub['id'], 'status' => 'pending', 'created' => StudentAccounts::iso($now),
                'plan' => $plan, 'trial' => $trial, 'intro' => $intro,
                'nextBilling' => null, 'paidUntil' => $old['paid']['paidUntil'] ?? null, 'checkedAt' => StudentAccounts::iso($now)],
            'resume' => hash('sha256', $resume),
        ] + array_intersect_key($old ?? [], array_flip(['seen', 'saved', 'mail', 'trialUsed', 'sop', 'navlogCode', 'sopResume', 'free', 'freeUntil']));
        // Rien n'a changé entre-temps (deux inscriptions en même temps sur le même numéro : une seule passe)
        $saved = $this->accounts->put($record, static fn(?array $cur) => ($cur === null ? null : json_encode($cur)) === $seen);
        if (!$saved) {
            throw new \InvalidArgumentException('This student code was just taken. Try again.');
        }
        return ['approveUrl' => $sub['approveUrl'], 'resume' => $resume];
    }

    /** Relit l'abonnement chez PayPal quand c'est utile ; renvoie le compte à jour. */
    public function refresh(array $s, bool $force = false, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now');
        $p = $s['paid'] ?? null;
        if ($p === null) return $s;
        $due = $p['status'] === 'pending'
            || (in_array($p['status'], ['active', 'suspended'], true) && !StudentAccounts::isActive($s, $now));
        $recent = $now->getTimestamp() - strtotime($p['checkedAt'] ?? '2000-01-01') < self::RECHECK_S;
        if (!$force && (!$due || $recent)) return $s;

        $change = ['checkedAt' => StudentAccounts::iso($now)];
        try {
            $info = $this->gateway->getSubscription($p['subscriptionId']);
            if ($info['customId'] !== ($p['customId'] ?? $s['student'])) throw new \RuntimeException('Subscription of another student');
            $change += match ($info['status']) {
                'ACTIVE' => self::active($info['nextBilling'], $now, $this->plans->months($p['plan'] ?? null)),
                'APPROVAL_PENDING', 'APPROVED' => ['status' => 'pending'],
                'SUSPENDED' => ['status' => 'suspended'],
                'CANCELLED' => ['status' => 'cancelled'],
                'EXPIRED' => ['status' => 'expired'],
                default => [],
            };
            // Essai : il finit au premier prélèvement annoncé par PayPal
            if (($p['trial'] ?? false) && !isset($p['trialEnds']) && ($change['status'] ?? '') === 'active') {
                $change['trialEnds'] = $change['nextBilling'];
            }
        } catch (\RuntimeException $e) {
            error_log('[navlog] ' . $e->getMessage());
        }
        $id = $p['subscriptionId'];
        $at = StudentAccounts::iso($now);
        $this->accounts->update($s['student'], static function (array $r) use ($change, $id, $at): array {
            if (($r['paid']['subscriptionId'] ?? '') !== $id) return $r;
            $r['paid'] = $change + $r['paid'];
            if (($r['paid']['trial'] ?? false) && ($r['paid']['status'] ?? '') === 'active') $r['trialUsed'] = true;
            // Code SOP Trainer : utilisé dès que l'abonnement à moitié prix est actif
            if (($r['paid']['intro'] ?? false) && ($r['paid']['status'] ?? '') === 'active') $r['navlogCode'] ??= ['usedAt' => $at, 'subscriptionId' => $id];
            return $r;
        });
        return $this->accounts->get($s['student']) ?? $s;
    }

    /**
     * Retour de PayPal : abonnement actif ? Seule la page qui a lancé le paiement (code de reprise)
     * reçoit l'état et un jeton de connexion ; sinon rien n'est dit sur ce numéro (active = null).
     * @return array{active: ?bool, token: ?string, nextBilling: ?string}
     */
    public function confirm(string $student, string $resume, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now');
        $s = $this->accounts->get($student);
        $mine = $s !== null && $resume !== '' && isset($s['resume']) && hash_equals($s['resume'], hash('sha256', $resume));
        if ($s === null || !isset($s['paid'])) return ['active' => null, 'token' => null, 'nextBilling' => null];
        $s = $this->refresh($s, true, $now);
        $active = StudentAccounts::isActive($s, $now);
        if (!$mine) {
            if ($active) $this->welcomeOnce($s, $now);
            return ['active' => null, 'token' => null, 'nextBilling' => null];
        }
        $token = null;
        if ($active) {
            $this->welcomeOnce($s, $now);
            $this->accounts->update($student, static function (array $r): array {
                unset($r['resume']);                         // code de reprise à usage unique
                return $r;
            });
            $token = $this->accounts->token($student, $now);
        }
        return ['active' => $active, 'token' => $token, 'nextBilling' => $s['paid']['nextBilling'] ?? null];
    }

    /** E-mail de bienvenue, une fois par abonnement ; les astuces suivent le lendemain (Reminders). */
    private function welcomeOnce(array $s, \DateTimeImmutable $now): void
    {
        $id = $s['paid']['subscriptionId'];
        if (($s['paid']['welcomed'] ?? '') === $id) return;
        $this->mailWelcome($s);
        $this->accounts->update($s['student'], static function (array $r) use ($id, $now): array {
            $r['paid']['welcomed'] = $id;
            if (!isset($r['mail']['tips'])) $r['mail']['tipsAfter'] ??= StudentAccounts::iso($now->modify('+1 day'));
            return $r;
        });
    }

    /** Résiliation depuis la page : plus de prélèvement, accès jusqu'à la fin de la période payée (ou de l'essai). */
    public function cancel(string $student, ?\DateTimeImmutable $now = null): array
    {
        $s = $this->accounts->get($student);
        if ($s === null || ($s['paid']['status'] ?? '') !== 'active') return $s ?? [];
        $this->gateway->cancelSubscription($s['paid']['subscriptionId'], 'Cancelled by the student on Navlog Maker');
        $this->accounts->update($student, static function (array $r): array {
            $r['paid']['status'] = 'cancelled';
            return $r;
        });
        $s = $this->accounts->get($student) ?? $s;
        $inTrial = self::inTrial($s, $now);
        $this->mailer->send((string)($s['email'] ?? ''), 'Your Navlog Maker subscription is cancelled', implode("\n", [
            'Hello,',
            '',
            "Your Navlog Maker subscription (student code {$s['student']}) is cancelled: you will not be charged" . ($inTrial ? '.' : ' again.'),
            'You keep access until ' . self::day($s['paid']['paidUntil'] ?? null) . ($inTrial ? ', the end of your free trial.' : '.'),
            '',
            'You can subscribe again at any time with the same student code and password:',
            $this->siteUrl,
        ]));
        return $s;
    }

    /** « Mot de passe oublié » : lien par e-mail si le compte en a un (réponse identique sinon). */
    public function forgot(string $student, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable('now');
        $s = $this->accounts->get(trim($student));
        if ($s === null || empty($s['email'])) return;
        if ($now->getTimestamp() - strtotime($s['reset']['at'] ?? '2000-01-01') < 120) return;   // un lien toutes les 2 min au plus
        $token = bin2hex(random_bytes(24));
        $this->accounts->update($s['student'], static function (array $r) use ($token, $now): array {
            $r['reset'] = ['hash' => hash('sha256', $token), 'at' => StudentAccounts::iso($now),
                'until' => StudentAccounts::iso($now->modify('+' . self::RESET_S . ' seconds'))];
            return $r;
        });
        $this->mailer->send($s['email'], 'Reset your Navlog Maker password', implode("\n", [
            'Hello,',
            '',
            "Someone asked to reset the password of student code {$s['student']} on Navlog Maker.",
            'Choose a new password with this link (valid for 1 hour):',
            $this->siteUrl . '?reset=' . $token . '&student=' . rawurlencode($s['student']),
            '',
            'If it was not you, ignore this email: your password does not change.',
        ]));
    }

    /**
     * Nouveau mot de passe depuis le lien reçu par e-mail.
     * @return ?string jeton de connexion si le compte est utilisable
     * @throws \InvalidArgumentException lien invalide ou mot de passe refusé
     */
    public function reset(string $student, string $token, string $password, ?\DateTimeImmutable $now = null): ?string
    {
        $now ??= new \DateTimeImmutable('now');
        $s = $this->accounts->get(trim($student));
        $r = $s['reset'] ?? null;
        if ($r === null || !hash_equals($r['hash'], hash('sha256', trim($token))) || new \DateTimeImmutable($r['until']) < $now) {
            throw new \InvalidArgumentException('This link is invalid or has expired: ask for a new one.');
        }
        $this->accounts->set($s['student'], $password, $now, StudentAccounts::MIN_LENGTH_SELF, true);
        $s = $this->accounts->get($s['student']);
        return StudentAccounts::isActive($s, $now) ? $this->accounts->token($s['student'], $now) : null;
    }

    /**
     * Ce que la page affiche (« My account ») : formule, essai, prochain prélèvement ; SOP Trainer acheté et,
     * tant qu'il n'a pas servi, le code de réduction (page déjà connectée ou mot de passe vérifié : c'est son compte).
     */
    public function view(array $s, ?\DateTimeImmutable $now = null): array
    {
        $sopPaid = ($s['sop']['status'] ?? '') === 'paid';
        // Navlog Maker offert : SOP Trainer offert aussi (free both), acheté, ou pas du tout
        if (StudentAccounts::freeNavlog($s, $now)) return ['plan' => 'unlimited', 'sop' => $sopPaid, 'sopFree' => StudentAccounts::freeSop($s, $now),
            'freeUntil' => $s['freeUntil'] ?? null];
        $sop = ['sop' => $sopPaid, 'sopCode' => $sopPaid && !isset($s['navlogCode']['usedAt']) ? $this->accounts->sopCode($s['student']) : null,
            'introPrice' => $this->plans->hasIntro() ? $this->plans->introPrice() : null, 'email' => $s['email'] ?? ''];
        // Accès offert pour un temps, fini, sans abonnement : page « renouveler », avec la date de fin de l'offre
        if (!isset($s['paid']) && isset($s['freeUntil'])) return ['plan' => 'offerEnded', 'paidUntil' => $s['freeUntil']] + $sop;
        if (!isset($s['paid'])) return ['plan' => 'sop'] + $sop;
        $p = $s['paid'];
        return ['plan' => 'paid', 'planKey' => $p['plan'] ?? 'monthly', 'planName' => $this->plans->name($p['plan'] ?? null),
            'price' => $this->plans->price($p['plan'] ?? null), 'priceLabel' => $this->plans->label($p['plan'] ?? null),
            'status' => $p['status'], 'nextBilling' => $p['nextBilling'] ?? null, 'paidUntil' => $p['paidUntil'] ?? null,
            'trialEnds' => self::inTrial($s, $now) ? $p['trialEnds'] : null,
            'provider' => Payments::isStripe((string)$p['subscriptionId']) ? 'stripe' : 'paypal'] + $sop;
    }

    /** Pendant l'essai gratuit (actif ou déjà résilié) ? */
    public static function inTrial(array $s, ?\DateTimeImmutable $now = null): bool
    {
        $ends = $s['paid']['trialEnds'] ?? null;
        return ($s['paid']['trial'] ?? false) && $ends !== null
            && in_array($s['paid']['status'] ?? '', ['active', 'cancelled'], true)
            && new \DateTimeImmutable($ends) > ($now ?? new \DateTimeImmutable('now'));
    }

    private static function active(?string $nextBilling, \DateTimeImmutable $now, int $months): array
    {
        $next = $nextBilling !== null ? new \DateTimeImmutable($nextBilling) : $now->modify("+$months month");
        $until = max($next, $now)->modify('+1 day');           // marge : le prélèvement peut prendre quelques heures
        return ['status' => 'active', 'nextBilling' => StudentAccounts::iso($next), 'paidUntil' => StudentAccounts::iso($until)];
    }

    private function mailWelcome(array $s): void
    {
        $plan = $s['paid']['plan'] ?? null;
        $trial = ($s['paid']['trial'] ?? false) && isset($s['paid']['trialEnds']);
        $intro = (bool)($s['paid']['intro'] ?? false);
        $this->mailer->send((string)($s['email'] ?? ''), 'Your Navlog Maker subscription is active', implode("\n", array_merge([
            'Hello,',
            '',
            $trial ? 'Welcome to Navlog Maker: your ' . Plans::TRIAL_DAYS . '-day free trial has started.' : 'Thank you for subscribing to Navlog Maker.',
            '',
            "Student code: {$s['student']}",
            $intro ? "Plan: first month {$this->plans->introPrice()} with your SOP Trainer code, then {$this->plans->label($plan)}, renewed automatically."
                : "Plan: {$this->plans->label($plan)}, renewed automatically.",
        ], $trial ? [
            'Free until ' . self::day($s['paid']['trialEnds']) . '. First payment: ' . self::day($s['paid']['nextBilling'] ?? null) . '.',
        ] : [
            'Next payment: ' . self::day($s['paid']['nextBilling'] ?? null),
        ], [
            '',
            'Sign in with your student code and password:',
            $this->siteUrl,
            '',
            $trial ? 'Not for you? Sign in and click "Cancel subscription" before the end of the trial: you will not be charged.'
                : 'To stop the subscription, sign in and click "Cancel subscription". You keep access until the end of the period already paid.',
        ])));
    }

    public static function day(?string $iso): string
    {
        return $iso === null ? '—' : (new \DateTimeImmutable($iso))->format('j M Y');
    }
}
