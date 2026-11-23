<?php
// Tous les e-mails du site : à l'élève dans sa langue, à Nicolas en français.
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

        $fr = ($this->viewFor)('fr');
        $what = $b['type'] === 'intro' ? 'Appel découverte' : 'Séance de ' . $b['hours'] . ' h';
        $paid = match ($b['pay'] ?? null) {
            'card' => 'payée par carte (' . number_format(($b['price_cents'] ?? 0) / 100, 2, ',', ' ') . ' €)',
            'credits' => 'payée avec ' . $b['hours'] . ' h de pack',
            default => 'gratuit',
        };
        $this->mailer->send($this->config['notify_email'], "$what : {$b['first']} {$b['last']}, " . $fr->when($b['start']), implode("\n", [
            "$what ({$b['minutes']} min), $paid",
            $fr->when($b['start']) . ' (heure de Paris)',
            'Élève : ' . $b['first'] . ' ' . $b['last'] . ' <' . $b['email'] . '>',
            'Matière : ' . ($b['subject_label'] ?? '—'),
            'Langue : ' . $b['lang'],
            '',
            'Niveau et objectif :',
            $b['goal'] !== '' ? $b['goal'] : '—',
            '',
            'Agenda : ' . $vars['ics'],
        ]), $b['email']);
    }

    public function packPaid(array $order, int $balance): void
    {
        $v = ($this->viewFor)($order['lang']);
        $vars = ['first' => $order['first'], 'hours' => (string)$order['hours'], 'balance' => (string)$balance, 'book' => $this->absolute('/' . Routes::path('book', $order['lang']) . '?type=lesson')];
        $this->mailer->send($order['email'], self::plain($v->t('mail.pack_subject', $vars)), self::plain($v->t('mail.pack_body', $vars)), $this->config['contact_email']);
        $this->mailer->send($this->config['notify_email'], "Pack de {$order['hours']} h acheté : {$order['first']} {$order['last']}",
            "Pack de {$order['hours']} h, " . number_format($order['price_cents'] / 100, 2, ',', ' ') . " € payés par carte.\n"
            . "Élève : {$order['first']} {$order['last']} <{$order['email']}>\nSolde d'heures : $balance h", $order['email']);
    }

    public function adminCode(string $code): void
    {
        $this->mailer->send($this->config['notify_email'], "Code admin QNH : $code",
            "Code de connexion à l'admin QNH : $code\n\nValable 15 minutes. Si ce n'est pas toi, change le mot de passe de ton compte Firebase.");
    }

    public function loginCode(string $email, string $lang, string $code): void
    {
        $v = ($this->viewFor)($lang);
        $this->mailer->send($email, self::plain($v->t('mail.login_subject', ['code' => $code])), self::plain($v->t('mail.login_body', ['code' => $code])));
    }

    /** Annulation par l'élève (dans les délais) : confirmation à l'élève, avis à Nicolas. */
    public function studentCancelled(array $b, string $refund): void
    {
        $v = ($this->viewFor)($b['lang']);
        $vars = ['first' => $b['first'], 'when' => $v->when($b['start']), 'refund' => strip_tags($v->t('account.refund.' . $refund))];
        $this->mailer->send($b['email'], self::plain($v->t('mail.cancel_subject', $vars)), self::plain($v->t('mail.cancel_body', $vars)), $this->config['contact_email']);
        $fr = ($this->viewFor)('fr');
        $this->mailer->send($this->config['notify_email'], "Annulation par l'élève : {$b['first']} {$b['last']}, " . $fr->when($b['start']),
            "Créneau libéré : " . $fr->when($b['start']) . "\nRemboursement : " . strip_tags($fr->t('account.refund.' . $refund)), $b['email']);
    }

    /** Séance déplacée par l'élève. */
    public function moved(array $b, string $from): void
    {
        $v = ($this->viewFor)($b['lang']);
        $vars = ['first' => $b['first'], 'when' => $v->when($b['start']), 'from' => $v->when($from), 'ics' => $this->absolute('/api/agenda?ref=' . $b['id'])];
        $this->mailer->send($b['email'], self::plain($v->t('mail.moved_subject', $vars)), self::plain($v->t('mail.moved_body', $vars)), $this->config['contact_email']);
        $fr = ($this->viewFor)('fr');
        $this->mailer->send($this->config['notify_email'], "Séance déplacée : {$b['first']} {$b['last']}",
            'Avant : ' . $fr->when($from) . "\nMaintenant : " . $fr->when($b['start']) . ' (heure de Paris)', $b['email']);
    }

    public function messageToNicolas(string $email, string $name, string $text): void
    {
        $this->mailer->send($this->config['notify_email'], "Message de $name (espace élève)",
            "$text\n\n— $name <$email>\nRéponds depuis l'admin (Messages) pour que la réponse apparaisse dans son espace : " . $this->absolute('/admin/messages'), $email);
    }

    public function messageToStudent(string $email, string $lang, string $text): void
    {
        $v = ($this->viewFor)($lang);
        $vars = ['text' => $text, 'link' => $this->absolute('/' . Routes::path('account', $lang))];
        $this->mailer->send($email, self::plain($v->t('mail.message_subject')), self::plain($v->t('mail.message_body', $vars)), $this->config['contact_email']);
    }

    /** Paiement reçu alors que le créneau avait été repris : Nicolas doit agir. */
    public function conflict(array $b, string $why): void
    {
        $fr = ($this->viewFor)('fr');
        $this->mailer->send($this->config['notify_email'], "À TRAITER : paiement QNH sans créneau ({$b['first']} {$b['last']})", implode("\n", [
            $why,
            'Créneau demandé : ' . $fr->when($b['start']) . " ({$b['minutes']} min)",
            'Élève : ' . $b['first'] . ' ' . $b['last'] . ' <' . $b['email'] . '>',
            'Paiement : ' . json_encode($b['payment'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            '',
            'Propose un autre créneau à l\'élève, ou rembourse-le (Stripe, ou heures de pack dans l\'admin).',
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
        $list = $slots === []
            ? $v->t('mail.flight_no_slot')
            : $v->t($hours > 0 ? 'mail.flight_slots_paid' : 'mail.flight_slots_free') . "\n" . implode("\n", array_map(fn($s) => '- ' . $v->when($s['start']) . "\n  " . $page($s['query']), $slots));
        $vars = [
            'first' => $b['first'], 'when' => $v->when($b['start']),
            'credit' => $credit, 'slots' => $list,
            'all' => $this->absolute('/' . Routes::path('book', $b['lang']) . '?type=' . $b['type']),
            'refund' => $refundQuery === null ? '' : $v->t('mail.flight_refund', ['link' => $page($refundQuery)]),
        ];
        $kind = $b['type'] === 'intro' ? 'intro' : 'lesson';
        $body = preg_replace("/\n{3,}/", "\n\n", self::plain($v->t('mail.flight_body', $vars)));   // lignes vides des parties absentes
        $this->mailer->send($b['email'], self::plain($v->t("mail.flight_subject_$kind", $vars)), $body, $this->config['contact_email']);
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
