<?php
// Tous les e-mails du site, en anglais : à l'élève comme à Nicolas.
declare(strict_types=1);

namespace QNH;

final class Notices
{
    /** @param \Closure(string): View $viewFor vue dans une langue (textes, dates) */
    public function __construct(private readonly Mailer $mailer, private readonly array $config, private readonly \Closure $viewFor)
    {
    }

    /** Réservation confirmée (appel découverte, séance payée par carte ou par heures de pack). */
    public function bookingConfirmed(array $b): void
    {
        $v = ($this->viewFor)($b['lang']);
        $vars = [
            'first' => $b['first'],
            'when' => $v->when($b['start']),
            'minutes' => (string)$b['minutes'],
            'hours' => (string)$b['hours'],
            'subject' => $b['subject_label'] ?? strip_tags($v->t('book.subject_none')),
            'ics' => $this->absolute('/api/agenda?ref=' . $b['id']),
            'cancel' => (string)$v->offer->cancelHours(),
        ];
        $kind = $b['type'] === 'intro' ? 'intro' : 'lesson';
        $this->mailer->send($b['email'], self::plain($v->t("mail.{$kind}_subject", $vars)), self::plain($v->t("mail.{$kind}_body", $vars)), $this->config['contact_email']);

        $what = $b['type'] === 'intro' ? 'Setup call' : $b['hours'] . '-hour session';
        $paid = match ($b['pay'] ?? null) {
            'card' => 'paid by card (' . self::euros($b['price_cents'] ?? 0) . ')',
            'credits' => 'paid with ' . $b['hours'] . ' pack hour(s)',
            default => 'free',
        };
        $this->mailer->send($this->config['notify_email'], "$what: {$b['first']} {$b['last']}, " . $v->when($b['start']), implode("\n", [
            "$what ({$b['minutes']} min), $paid",
            $v->when($b['start']) . ' (Paris time)',
            'Student: ' . $b['first'] . ' ' . $b['last'] . ' <' . $b['email'] . '>',
            'Subject: ' . ($b['subject_label'] ?? '—'),
            '',
            'Level and goal:',
            $b['goal'] !== '' ? $b['goal'] : '—',
            '',
            'Calendar: ' . $vars['ics'],
        ]), $b['email']);
    }

    /** Rappel avant une séance : « before » (on peut encore changer, jusqu'à {deadline}) ou « soon » (dans 2 h). */
    public function reminder(array $b, string $kind): void
    {
        $v = ($this->viewFor)($b['lang']);
        $start = new \DateTimeImmutable($b['start'], new \DateTimeZone($this->config['timezone']));
        $what = $b['type'] === 'intro' ? $v->t('mail.flight_what_intro') : $v->t('mail.flight_what_lesson', ['hours' => (string)$b['hours'], 'subject' => (string)($b['subject_label'] ?? '')]);
        $vars = [
            'first' => $b['first'], 'when' => $v->when($b['start']), 'short' => preg_replace('/ \d{4} at /', ' at ', $v->when($b['start'])), 'time' => $start->format('H:i'), 'what' => str_replace(' ()', '', $what),
            'deadline' => $v->when($start->modify('-' . $v->offer->cancelHours() . ' hours')->format('Y-m-d\TH:i')),
            'ics' => $this->absolute('/api/agenda?ref=' . $b['id']),
            'account' => $this->absolute('/' . Routes::path('account', $b['lang'])),
        ];
        $this->mailer->send($b['email'], self::plain($v->t("mail.remind_{$kind}_subject", $vars)), self::plain($v->t("mail.remind_{$kind}_body", $vars)), $this->config['contact_email']);
    }

    /**
     * Newsletter à un abonné (ou essai à Nicolas : $token null). Lien de désabonnement en bas et en-têtes List-Unsubscribe
     * (bouton « se désabonner » de Gmail, Apple Mail…, désabonnement en un clic RFC 8058).
     */
    public function newsletter(string $email, string $subject, string $body, ?string $token): bool
    {
        $v = ($this->viewFor)('en');
        $link = $this->absolute('/' . Routes::path('news_unsubscribe') . '?t=' . ($token ?? 'test'));
        $text = rtrim($body) . "\n\n" . $v->t('mail.news_footer', ['link' => $link]);
        $headers = $token === null ? [] : ['List-Unsubscribe' => "<$link>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'];
        return $this->mailer->send($email, $token === null ? "[Test] $subject" : $subject, $text, $this->config['contact_email'], $headers);
    }

    public function packPaid(array $order, int $balance): void
    {
        $v = ($this->viewFor)($order['lang']);
        $vars = ['first' => $order['first'], 'hours' => (string)$order['hours'], 'balance' => (string)$balance, 'book' => $this->absolute('/' . Routes::path('book', $order['lang']) . '?type=lesson')];
        $this->mailer->send($order['email'], self::plain($v->t('mail.pack_subject', $vars)), self::plain($v->t('mail.pack_body', $vars)), $this->config['contact_email']);
        $this->mailer->send($this->config['notify_email'], "{$order['hours']}-hour pack bought: {$order['first']} {$order['last']}",
            "{$order['hours']}-hour pack, " . self::euros($order['price_cents']) . " paid by card.\n"
            . "Student: {$order['first']} {$order['last']} <{$order['email']}>\nHours balance: $balance h", $order['email']);
    }

    public function adminCode(string $code): void
    {
        $this->mailer->send($this->config['notify_email'], "QNH admin code: $code",
            "Your QNH admin sign-in code: $code\n\nValid for 15 minutes. If this wasn't you, change your Firebase account password.");
    }

    /** Inscription : lien pour vérifier l'adresse (nécessaire seulement pour réserver ou acheter). */
    public function verifyEmail(string $email, string $link): void
    {
        $v = ($this->viewFor)('en');
        $this->mailer->send($email, self::plain($v->t('mail.verify_subject')), self::plain($v->t('mail.verify_body', ['link' => $link])), $this->config['contact_email']);
    }

    public function loginCode(string $email, string $lang, string $code): void
    {
        $v = ($this->viewFor)($lang);
        $this->mailer->send($email, self::plain($v->t('mail.login_subject', ['code' => $code])), self::plain($v->t('mail.login_body', ['code' => $code])));
    }

    /** Annulation par l'élève (dans les délais) ou par Nicolas depuis l'admin : e-mail à l'élève, avis à Nicolas. */
    public function cancelled(array $b, string $refund, bool $byNicolas = false): void
    {
        $v = ($this->viewFor)($b['lang']);
        $what = strip_tags($v->t($b['type'] === 'intro' ? 'book.type_intro' : 'book.type_lesson' . $b['hours']));
        // Appel gratuit : rien à rembourser, donc rien à en dire à l'élève
        $vars = ['first' => $b['first'], 'when' => $v->when($b['start']), 'what' => lcfirst($what),
            'refund' => $refund === 'none' ? '' : ' (' . strip_tags($v->t('account.refund.' . $refund)) . ')'];
        $vars['book'] = $this->absolute('/' . Routes::path('book', 'en') . '?type=' . $b['type']);
        $body = $byNicolas ? 'mail.admin_cancel_body' : 'mail.cancel_body';
        $this->mailer->send($b['email'], self::plain($v->t('mail.cancel_subject', $vars)), self::plain($v->t($body, $vars)), $this->config['contact_email']);
        $this->mailer->send($this->config['notify_email'], ($byNicolas ? 'You cancelled' : 'Cancelled by the student') . ": {$b['first']} {$b['last']}, " . $v->when($b['start']),
            "$what cancelled, slot freed: " . $v->when($b['start']) . "\nRefund: " . strip_tags($v->t('account.refund.' . $refund)), $b['email']);
    }

    /** Séance déplacée par l'élève. */
    public function moved(array $b, string $from): void
    {
        $v = ($this->viewFor)($b['lang']);
        $vars = ['first' => $b['first'], 'when' => $v->when($b['start']), 'from' => $v->when($from), 'ics' => $this->absolute('/api/agenda?ref=' . $b['id'])];
        $this->mailer->send($b['email'], self::plain($v->t('mail.moved_subject', $vars)), self::plain($v->t('mail.moved_body', $vars)), $this->config['contact_email']);
        $this->mailer->send($this->config['notify_email'], "Session moved: {$b['first']} {$b['last']}",
            'Before: ' . $v->when($from) . "\nNow: " . $v->when($b['start']) . ' (Paris time)', $b['email']);
    }

    public function messageToNicolas(string $email, string $name, string $text): void
    {
        $this->mailer->send($this->config['notify_email'], "Message from $name (student area)",
            "$text\n\n— $name <$email>\nReply from the admin (Messages) so the answer shows in their student area: " . rtrim($this->config['app_url'] ?? $this->config['site_url'], '/') . '/' . Routes::path('admin_messages'), $email);
    }

    /** $session : message d'après-séance (« After our setup call of … »), avec son propre objet et sa mise en page */
    public function messageToStudent(string $email, string $lang, string $text, ?string $session = null): void
    {
        $v = ($this->viewFor)($lang);
        $vars = ['text' => $text, 'session' => (string)$session, 'link' => $this->absolute('/' . Routes::path('account', $lang))];
        $this->mailer->send($email, self::plain($v->t($session !== null ? 'mail.recap_subject' : 'mail.message_subject')), self::plain($v->t($session !== null ? 'mail.recap_body' : 'mail.message_body', $vars)), $this->config['contact_email']);
    }

    /** Nouvel avis à valider. */
    public function reviewPending(array $r, bool $verified): void
    {
        $this->mailer->send($this->config['notify_email'], "New review to approve: {$r['first']}, {$r['rating']}/5",
            $r['text'] . "\n\n— {$r['first']}" . ($r['school'] !== '' ? ", {$r['school']}" : '') . " <{$r['email']}>, "
            . ($verified ? 'verified student (had a session)' : 'not verified (no session with this email)')
            . "\n\nPublish or refuse it in the admin: " . rtrim($this->config['app_url'] ?? $this->config['site_url'], '/') . '/' . Routes::path('admin_reviews'), $r['email']);
    }

    /** Avis refusé ou retiré : son auteur reçoit la raison (obligation d'informer, Code de la consommation). */
    public function reviewRejected(array $r, string $reason): void
    {
        $v = ($this->viewFor)('en');
        $vars = ['first' => $r['first'], 'reason' => $reason, 'link' => $this->absolute('/' . Routes::path('review') . '#conditions')];
        $this->mailer->send($r['email'], self::plain($v->t('mail.review_subject')), self::plain($v->t('mail.review_body', $vars)), $this->config['contact_email']);
    }

    /** Paiement reçu alors que le créneau avait été repris : Nicolas doit agir. */
    public function conflict(array $b, string $why): void
    {
        $en = ($this->viewFor)('en');
        $this->mailer->send($this->config['notify_email'], "ACTION NEEDED: QNH payment without a slot ({$b['first']} {$b['last']})", implode("\n", [
            $why,
            'Slot requested: ' . $en->when($b['start']) . " ({$b['minutes']} min)",
            'Student: ' . $b['first'] . ' ' . $b['last'] . ' <' . $b['email'] . '>',
            'Payment: ' . json_encode($b['payment'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            '',
            'Offer the student another slot, or refund them (Stripe, or pack hours in the admin).',
        ]), $b['email']);
    }

    /**
     * Séance annulée par un vol de Nicolas : excuses, ce que devient le paiement, 3 créneaux en un clic, tous les créneaux,
     * et, si payée par carte, le lien « être remboursé ».
     * @param list<array{start: string, query: string}> $slots @param ?string $refundQuery
     */
    public function flightCancelled(array $b, array $slots, ?string $refundQuery): void
    {
        $v = ($this->viewFor)($b['lang']);
        $page = fn(string $query) => $this->absolute('/' . Routes::path('account_flight', $b['lang']) . $query);
        $hours = (int)($b['flight']['hours'] ?? 0);
        $credit = match (true) {
            $hours === 0 => '',
            ($b['flight']['card_cents'] ?? 0) > 0 => $v->t('mail.flight_credit_card', ['hours' => (string)$hours]),
            default => $v->t('mail.flight_credit_pack', ['hours' => (string)$hours]),
        };
        // « - date » puis « lien » : le Mailer en fait une ligne-bouton par créneau
        $list = $slots === []
            ? $v->t('mail.flight_no_slot')
            : $v->t($hours > 0 ? 'mail.flight_slots_paid' : 'mail.flight_slots_free') . "\n" . implode("\n", array_map(fn($s) => '- ' . $v->when($s['start']) . "\n  " . $page($s['query']), $slots));
        $what = $b['type'] === 'intro' ? $v->t('mail.flight_what_intro') : $v->t('mail.flight_what_lesson', ['hours' => (string)$b['hours'], 'subject' => (string)($b['subject_label'] ?? '')]);
        $vars = [
            'first' => $b['first'], 'when' => $v->when($b['start']), 'what' => str_replace(' ()', '', $what),
            'credit' => $credit, 'slots' => $list,
            'all' => $this->absolute('/' . Routes::path('book', $b['lang']) . '?type=' . $b['type']),
            'refund' => $refundQuery === null ? '' : $v->t('mail.flight_refund', ['link' => $page($refundQuery)]),
        ];
        $kind = $b['type'] === 'intro' ? 'intro' : 'lesson';
        $body = preg_replace("/\n{3,}/", "\n\n", self::plain($v->t('mail.flight_body', $vars)));   // lignes vides des parties absentes
        $this->mailer->send($b['email'], self::plain($v->t("mail.flight_subject_$kind", $vars)), $body, $this->config['contact_email']);
    }

    /**
     * Vol SIEPA qui touche des séances réservées : Nicolas est prévenu une fois ; rien n'est envoyé aux élèves avant sa confirmation.
     * @param array{key: string, start: string, end: string, note: string} $w @param list<array> $touched
     */
    public function flightPending(array $w, array $touched): void
    {
        $en = ($this->viewFor)('en');
        $link = rtrim($this->config['app_url'] ?? $this->config['site_url'], '/') . '/' . Routes::path('admin') . '?week=' . substr($w['start'], 0, 10) . '&f=' . $w['key'] . '#detail';
        $n = count($touched);
        $this->mailer->send($this->config['notify_email'], "SIEPA flight on " . $en->when($w['start']) . ": $n session" . ($n > 1 ? 's' : '') . ' to confirm', implode("\n", [
            'A new flight is on your SIEPA schedule. Bookings are already closed for this time, from ' . substr($w['start'], 11) . ' to ' . $en->when($w['end']) . ' (margins included).',
            '',
            'Flight: ' . $w['note'],
            '',
            "Booked in this time:\n" . implode("\n", array_map(fn($b) => '- ' . substr($b['start'], 11, 5) . ' ' . $b['first'] . ' ' . $b['last'] . ($b['status'] === 'held' ? ' (payment in progress)' : ''), $touched)),
            '',
            'Nobody has been told yet. Check and confirm on the calendar: ' . $link,
        ]));
    }

    private static function euros(int $cents): string
    {
        return '€' . number_format($cents / 100, 2, '.', ',');
    }

    private function absolute(string $path): string
    {
        return rtrim($this->config['site_url'], '/') . $path;
    }

    private static function plain(string $s): string
    {
        return html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
