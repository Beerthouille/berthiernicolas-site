<?php
// =====================================================================
// Formules d'abonnement : mensuelle et 6 mois, chacune avec deux formules
// PayPal (« trial » : 7 jours gratuits puis prélèvement automatique ;
// « regular » : sans essai, pour un réabonnement). La mensuelle peut avoir
// une troisième formule « intro » (premier mois à moitié prix, puis prix
// normal) pour les acheteurs du SOP Trainer (tools/paypal_intro_plan.php).
// Lues dans config.php (paypalPlans, écrit par tools/paypal_setup.php).
// Ancienne config avec un seul paypalPlanId : formule mensuelle sans essai.
// Avec une clé Stripe : stripePlans (un prix Stripe par formule) et
// stripeIntroCoupon (bon de réduction Stripe « premier mois à -50 % »).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Plans
{
    public const TRIAL_DAYS = 7;
    private const KNOWN = ['monthly' => ['Monthly', 1], 'sixMonths' => ['6 months', 6]];

    /** @param array<string, array{price: string, months: int, trial: string, regular: string, intro?: string}> $plans */
    public function __construct(private readonly array $plans, private readonly string $currency = 'EUR', private readonly bool $introCoupon = false)
    {
    }

    public static function fromConfig(array $config): self
    {
        $plans = [];
        // Stripe (Payments) : un prix par formule ; l'essai et le code SOP Trainer passent dans l'identifiant (Stripe::createSubscription)
        if (Payments::provider($config) === 'stripe') {
            // Clé de test (sk_test_) : prix et bon du mode test de Stripe (autres identifiants que ceux du mode live)
            $test = !Payments::live($config) ? 'Test' : '';
            foreach ((array)($config["stripe{$test}Plans"] ?? []) as $key => $p) {
                if (!isset(self::KNOWN[$key]) || !is_array($p) || (string)($p['id'] ?? '') === '') continue;
                $coupon = $key === 'monthly' ? (string)($config["stripe{$test}IntroCoupon"] ?? '') : '';
                $plans[$key] = ['price' => number_format((float)($p['price'] ?? 0), 2, '.', ''), 'months' => self::KNOWN[$key][1],
                    'trial' => $p['id'] . '?trial=' . self::TRIAL_DAYS, 'regular' => (string)$p['id'],
                    'intro' => $coupon === '' ? '' : $p['id'] . '?coupon=' . rawurlencode($coupon)];
            }
            return new self($plans, strtoupper((string)($config['paypalCurrency'] ?? 'EUR')), true);
        }
        foreach ((array)($config['paypalPlans'] ?? []) as $key => $p) {
            if (!isset(self::KNOWN[$key]) || !is_array($p) || (string)($p['regular'] ?? '') === '') continue;
            $plans[$key] = ['price' => number_format((float)($p['price'] ?? 0), 2, '.', ''), 'months' => self::KNOWN[$key][1],
                'trial' => (string)($p['trial'] ?? ''), 'regular' => (string)$p['regular'], 'intro' => $key === 'monthly' ? (string)($p['intro'] ?? '') : ''];
        }
        if (!isset($plans['monthly']) && (string)($config['paypalPlanId'] ?? '') !== '') {
            $plans = ['monthly' => ['price' => number_format((float)($config['paypalPrice'] ?? 4.99), 2, '.', ''), 'months' => 1,
                'trial' => '', 'regular' => (string)$config['paypalPlanId']]] + $plans;
        }
        return new self($plans, strtoupper((string)($config['paypalCurrency'] ?? 'EUR')));
    }

    public function open(): bool
    {
        return $this->plans !== [];
    }

    public function has(string $key): bool
    {
        return isset($this->plans[$key]);
    }

    /** Identifiant PayPal : avec 7 jours d'essai si demandé et si la formule en a un. */
    public function paypalId(string $key, bool $trial): string
    {
        $p = $this->plans[$key] ?? throw new \InvalidArgumentException('Choose a plan.');
        return $trial && $p['trial'] !== '' ? $p['trial'] : $p['regular'];
    }

    public function hasTrial(string $key): bool
    {
        return ($this->plans[$key]['trial'] ?? '') !== '';
    }

    /** Formule « premier mois à moitié prix » (code SOP Trainer) créée chez PayPal ? Mensuelle seulement. */
    public function hasIntro(): bool
    {
        return ($this->plans['monthly']['intro'] ?? '') !== '';
    }

    public function introId(): string
    {
        return $this->hasIntro() ? $this->plans['monthly']['intro'] : throw new \InvalidArgumentException('The discount is not available yet.');
    }

    /** Prix du premier mois avec le code : moitié du prix mensuel (« 2.50 € »). */
    public function introPrice(): string
    {
        $p = (float)($this->plans['monthly']['price'] ?? 0);
        // Bon Stripe -50 % : Stripe arrondit la réduction (4.99 -> 2.50 de moins), l'élève paie le reste (2.49)
        $intro = $this->introCoupon ? $p - round($p / 2, 2) : round($p / 2, 2);
        return $p <= 0 ? '' : self::money(number_format($intro, 2, '.', ''), $this->currency);
    }

    private static function money(string $value, string $currency): string
    {
        return $currency === 'EUR' ? "$value €" : "$value $currency";
    }

    public function months(?string $key): int
    {
        return self::KNOWN[$key ?? 'monthly'][1] ?? 1;
    }

    public function name(?string $key): string
    {
        return self::KNOWN[$key ?? 'monthly'][0] ?? 'Monthly';
    }

    /** « 4.99 € » */
    public function price(?string $key): string
    {
        $p = $this->plans[$key ?? 'monthly']['price'] ?? '';
        return $p === '' ? '' : self::money($p, $this->currency);
    }

    /** « 4.99 € per month », « 24.99 € every 6 months » */
    public function label(?string $key): string
    {
        return $this->price($key) . ($this->months($key) === 1 ? ' per month' : ' every ' . $this->months($key) . ' months');
    }

    /** Ce que la page affiche à l'inscription. */
    public function public(): array
    {
        $monthly = (float)($this->plans['monthly']['price'] ?? 0);
        $out = [];
        foreach ($this->plans as $key => $p) {
            $full = $monthly * $p['months'];
            $out[] = ['key' => $key, 'name' => $this->name($key), 'price' => $this->price($key), 'months' => $p['months'],
                'label' => $this->label($key), 'trial' => $p['trial'] !== '',
                'introPrice' => $key === 'monthly' && $this->hasIntro() ? $this->introPrice() : null,
                // 6 mois au lieu de 6 × le mois : économie arrondie au mois (« Save 1 month »)
                'savedMonths' => $p['months'] > 1 && $monthly > 0 ? (int)round(($full - (float)$p['price']) / $monthly) : 0];
        }
        return $out;
    }
}
