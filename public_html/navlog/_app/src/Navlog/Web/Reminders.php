<?php
// =====================================================================
// E-mails programmés, une seule fois par compte :
//   - astuces, le lendemain de l'inscription (ou de l'e-mail donné au premier
//     changement de mot de passe d'un compte offert) : champ mail.tipsAfter ;
//   - fin d'essai, 2 jours avant le premier prélèvement (PayPal relu avant :
//     pas d'e-mail si l'essai est déjà résilié).
// Pas de cron obligatoire : la page lance run() au plus toutes les 10 minutes
// (runIfDue) ; api/cron.php fait la même chose depuis une tâche planifiée.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Reminders
{
    public const EVERY_S = 600;
    public const TRIAL_NOTICE_DAYS = 2;

    public function __construct(
        private readonly StudentAccounts $accounts,
        private readonly Subscriptions $subs,
        private readonly Mailer $mailer,
        private readonly Plans $plans,
        private readonly string $siteUrl,
        private readonly string $varDir,
    ) {
    }

    /** Au plus une fois toutes les 10 minutes (fichier _app/var/data/reminders.json). */
    public function runIfDue(?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable('now');
        $file = $this->varDir . '/data/reminders.json';
        $last = is_file($file) ? (int)(json_decode((string)file_get_contents($file), true)['lastRun'] ?? 0) : 0;
        if ($now->getTimestamp() - $last < self::EVERY_S) return 0;
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0700, true)) return 0;
        @file_put_contents($file, json_encode(['lastRun' => $now->getTimestamp()]) . "\n", LOCK_EX);
        return $this->run($now);
    }

    /** @return int e-mails envoyés */
    public function run(?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable('now');
        $sent = 0;
        foreach ($this->accounts->records() as $s) {
            if (empty($s['email']) || !StudentAccounts::isActive($s, $now)) continue;
            $tipsAfter = $s['mail']['tipsAfter'] ?? null;
            if ($tipsAfter !== null && !isset($s['mail']['tips']) && new \DateTimeImmutable($tipsAfter) <= $now
                && $this->claim($s['student'], 'tips', $now)) {
                $this->mailer->send($s['email'], '3 tips for your next flight with Navlog Maker', $this->tipsText());
                $sent++;
            }
            $ends = $s['paid']['trialEnds'] ?? null;
            if ($ends !== null && ($s['paid']['trial'] ?? false) && !isset($s['mail']['trialEnd'])
                && ($s['paid']['status'] ?? '') === 'active' && $this->trialEndsSoon($ends, $now)) {
                $s = $this->subs->refresh($s, true, $now);      // résilié chez PayPal entre-temps ? pas d'e-mail
                if (($s['paid']['status'] ?? '') === 'active' && $this->claim($s['student'], 'trialEnd', $now)) {
                    $this->mailer->send($s['email'], 'Your Navlog Maker free trial ends on ' . Subscriptions::day($s['paid']['trialEnds']),
                        $this->trialEndText($s));
                    $sent++;
                }
            }
        }
        return $sent;
    }

    private function trialEndsSoon(string $ends, \DateTimeImmutable $now): bool
    {
        $end = new \DateTimeImmutable($ends);
        return $end > $now && $end <= $now->modify('+' . self::TRIAL_NOTICE_DAYS . ' days');
    }

    /** Marque l'e-mail comme envoyé avant de l'envoyer : deux requêtes en même temps n'en envoient qu'un. */
    private function claim(string $student, string $what, \DateTimeImmutable $now): bool
    {
        $mine = false;
        $this->accounts->update($student, static function (array $r) use ($what, $now, &$mine): array {
            if (isset($r['mail'][$what])) return $r;
            $r['mail'][$what] = StudentAccounts::iso($now);
            $mine = true;
            return $r;
        });
        return $mine;
    }

    private function tipsText(): string
    {
        return implode("\n", [
            'Hello,',
            '',
            'Three quick tips for your next flight with Navlog Maker:',
            '',
            '1. Click your route on the map: departure, CTR exit, waypoints, arrival, then your alternate.',
            '   Right-click (or long press on a phone) removes a point.',
            '2. Prepare your navlogs the day before, and download the M&B sheets on the day of the flight:',
            '   they come with the latest TAF.',
            '3. Your flights are saved in "My flights", on any device: reopen one, duplicate it for the next',
            '   flight, or download its PDFs again.',
            '',
            'Open Navlog Maker:',
            $this->siteUrl,
            '',
            'Know someone still doing their navlogs by hand? Share Navlog Maker with them:',
            $this->siteUrl,
        ]);
    }

    private function trialEndText(array $s): string
    {
        $p = $s['paid'];
        $minutes = TimeSaved::minutes($s['saved'] ?? null);
        return implode("\n", array_merge([
            'Hello,',
            '',
            'Your ' . Plans::TRIAL_DAYS . '-day free trial of Navlog Maker ends on ' . Subscriptions::day($p['trialEnds']) . '.',
            'PayPal will take your first payment of ' . $this->plans->price($p['plan'] ?? null) . ' on ' . Subscriptions::day($p['nextBilling'] ?? $p['trialEnds'])
                . ' (' . $this->plans->label($p['plan'] ?? null) . ').',
        ], $minutes > 0 ? ['', 'Time saved with Navlog Maker so far: ' . TimeSaved::format($minutes) . '.'] : [], [
            '',
            'Happy with it? Nothing to do, your access continues.',
            'Not for you? Sign in and click "Cancel subscription" before ' . Subscriptions::day($p['trialEnds']) . ': you will not be charged.',
            $this->siteUrl . '?manage=1',
        ]));
    }
}
