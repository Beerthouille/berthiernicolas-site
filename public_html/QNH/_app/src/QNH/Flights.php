<?php
// Vols de Nicolas : il bloque une période (planning de vol). Chaque séance prévue dedans est annulée, ce qui a été payé
// devient du crédit (carte → heures remboursables, heures de pack → rendues), et l'élève reçoit 3 créneaux proches
// (réservables d'un clic, sans nouveau paiement) et, s'il a payé par carte, un lien « être remboursé ».
// Liens signés (HMAC) : ils prouvent qu'on a reçu l'e-mail. Les ouvrir ne fait rien ; seul le bouton de la page agit
// (les messageries ouvrent les liens toutes seules pour les vérifier).
declare(strict_types=1);

namespace QNH;

final class Flights
{
    public const MAX_DAYS = 14;

    public function __construct(
        private readonly Bookings $bookings,
        private readonly Payments $payments,
        private readonly Notices $notices,
        private readonly Store $store,
        private readonly \DateTimeZone $tz,
    ) {
    }

    /**
     * Vérifie une période saisie par Nicolas. Renvoie [début, fin] au format « AAAA-MM-JJTHH:MM ».
     * @throws \InvalidArgumentException message en français
     */
    public function period(string $fromDate, string $fromTime, string $toDate, string $toTime, \DateTimeImmutable $now): array
    {
        if (!Schedule::validDate($fromDate) || !Schedule::validDate($toDate) || !preg_match('/^\d{2}:\d{2}$/', $fromTime) || !preg_match('/^\d{2}:\d{2}$/', $toTime)) {
            throw new \InvalidArgumentException('Give the start and end of the flight (date and time).');
        }
        $start = new \DateTimeImmutable("{$fromDate}T$fromTime", $this->tz);
        $end = new \DateTimeImmutable("{$toDate}T$toTime", $this->tz);
        if ($end <= $start) throw new \InvalidArgumentException('The end must be after the start.');
        if ($end <= $now) throw new \InvalidArgumentException('This period is already over.');
        if ($start->modify('+' . self::MAX_DAYS . ' days') < $end) throw new \InvalidArgumentException('A period of ' . self::MAX_DAYS . ' days at most (otherwise, close the days in the calendar).');
        return [$start->format('Y-m-d\TH:i'), $end->format('Y-m-d\TH:i')];
    }

    /** Séances qui seraient annulées (aperçu avant de confirmer). */
    public function affected(string $start, string $end, \DateTimeImmutable $now): array
    {
        return $this->bookings->overlapping($start, $end, $now);
    }

    /**
     * Bloque la période, annule les séances dedans et prévient chaque élève.
     * @return array{id: string, cancelled: list<array>, stopped: list<array>} séances annulées, paiements en cours arrêtés
     */
    public function block(string $start, string $end, string $note, \DateTimeImmutable $now, ?string $siepa = null): array
    {
        $id = $this->bookings->addBlock($start, $end, $note, $now, $siepa);   // d'abord : plus personne ne peut réserver dedans
        $cancelled = $stopped = [];
        foreach ($this->bookings->overlapping($start, $end, $now) as $b) {
            if ($b['status'] === 'held') {
                // Paiement en cours : arrêté. S'il aboutit quand même, la réservation passe « à reprogrammer » (confirm()).
                $this->payments->abandon($b, $now);
                $stopped[] = $b;
                continue;
            }
            $snap = $this->bookings->cancel($b['id'], 'flight', $now);
            if ($snap === null) continue;
            $method = $snap['payment']['method'] ?? null;
            $hours = $snap['type'] === 'lesson' ? (int)$snap['hours'] : 0;
            $flight = ['state' => $hours > 0 ? 'credited' : 'free', 'block' => $id, 'hours' => $hours,
                'card_cents' => $method === 'card' ? (int)$snap['payment']['amount'] : 0, 'intent' => $method === 'card' ? (string)($snap['payment']['intent'] ?? '') : ''];
            if ($hours > 0) $this->payments->credits()->add($snap['email'], $hours, 'flight', $snap['id'], $now);
            $this->bookings->note($snap['id'], ['flight' => $flight]);
            $b = $this->bookings->find($snap['id']);
            $this->notices->flightCancelled($b, $this->suggestions($b, $now), $flight['card_cents'] > 0 && $flight['intent'] !== '' ? $this->query($b, 'refund', '') : null);
            $cancelled[] = $b;
        }
        return ['id' => $id, 'cancelled' => $cancelled, 'stopped' => $stopped];
    }

    /**
     * Jusqu'à 3 créneaux libres de même durée, sur 3 jours différents, au plus près de l'heure que l'élève avait choisie.
     * @return list<array{start: string, query: string}>
     */
    public function suggestions(array $b, \DateTimeImmutable $now, int $count = 3): array
    {
        $wanted = (int)substr($b['start'], 11, 2) * 60 + (int)substr($b['start'], 14, 2);
        $out = [];
        foreach ($this->bookings->freeSlots($b['type'], (int)$b['hours'], $now) as $date => $times) {
            usort($times, fn($x, $y) => abs(self::min($x) - $wanted) <=> abs(self::min($y) - $wanted) ?: $x <=> $y);
            $slot = "{$date}T{$times[0]}";
            $out[] = ['start' => $slot, 'query' => $this->query($b, 'rebook', $slot)];
            if (count($out) === $count) break;
        }
        return $out;
    }

    /** Lien signé vers la page « vol » : « ?b=…&a=rebook|refund&slot=…&t=… ». */
    public function query(array $b, string $action, string $slot): string
    {
        return '?' . http_build_query(array_filter(['b' => $b['id'], 'a' => $action, 'slot' => $slot, 't' => $this->sign($b['id'], $action, $slot)]));
    }

    public function validLink(string $id, string $action, string $slot, string $token): bool
    {
        return in_array($action, ['rebook', 'refund'], true) && $token !== '' && hash_equals($this->sign($id, $action, $slot), $token);
    }

    /**
     * Nouveau créneau, sans nouveau paiement (crédit de la séance annulée, ou appel gratuit).
     * @return array{0: string, 1: ?array} [confirmed | gone (déjà replacée / remboursée) | taken (créneau plus libre)
     *         | used (crédit déjà utilisé ailleurs), nouvelle réservation]
     */
    public function rebook(string $id, string $slot, \DateTimeImmutable $now): array
    {
        $b = $this->bookings->find($id);
        if ($b === null || !$this->bookings->flightStep($id, ['credited', 'free'], 'rebooking')) return ['gone', null];
        $state = $b['flight']['state'];
        [$date, $time] = array_pad(explode('T', $slot, 2), 2, '');
        $in = ['type' => $b['type'], 'hours' => (string)$b['hours'], 'subject' => $b['subject'], 'date' => $date, 'time' => $time,
            'first' => $b['first'], 'last' => $b['last'], 'email' => $b['email'], 'goal' => $b['goal'], 'website' => '', 'terms' => '1', 'pay' => 'credits'];
        try {
            $new = $this->bookings->create($in, $b['lang'], $now);
        } catch (BookingError) {
            $this->bookings->flightStep($id, ['rebooking'], $state);
            return ['taken', null];
        }
        if ($b['type'] === 'lesson') {
            $res = $this->payments->confirmCreditsDirect($new, $now);   // dépense les heures créditées ; e-mail de confirmation
            if ($res !== 'confirmed') {
                $this->bookings->flightStep($id, ['rebooking'], $state);
                return [$res === 'insufficient' ? 'used' : 'taken', null];
            }
        } else {
            $this->notices->bookingConfirmed($new);
        }
        $this->bookings->flightStep($id, ['rebooking'], 'rebooked', ['rebooked_as' => $new['id']]);
        return ['confirmed', $this->bookings->find($new['id'])];
    }

    /**
     * « Je préfère être remboursé » (séance payée par carte) : retire les heures créditées, puis rembourse la carte.
     * @return string refunded | gone | used (heures déjà utilisées) | failed (Stripe : heures rendues, Nicolas prévenu)
     */
    public function refund(string $id, \DateTimeImmutable $now): string
    {
        $b = $this->bookings->find($id);
        if ($b === null || ($b['flight']['card_cents'] ?? 0) <= 0 || !$this->bookings->flightStep($id, ['credited'], 'refunding')) return 'gone';
        $f = $b['flight'];
        // shortcut: le solde est commun à toutes les heures de l'élève ; s'il a utilisé ce crédit mais a d'autres heures de pack,
        // ce sont elles qui partent. Écart de quelques euros au plus (prix du pack) ; à revoir si les crédits deviennent nominatifs.
        // Une référence par essai : après un échec Stripe (heures rendues), un nouvel essai doit pouvoir les retirer de nouveau.
        // Le double clic, lui, est arrêté par l'état « refunding » ci-dessus.
        if (!$this->payments->credits()->spend($b['email'], (int)$f['hours'], "flight-refund-$id-" . bin2hex(random_bytes(4)), $now)) {
            $this->bookings->flightStep($id, ['refunding'], 'credited');
            return 'used';
        }
        try {
            $refund = $this->payments->refundCard($f['intent'], (int)$f['card_cents']);
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            error_log('QNH remboursement (vol) : ' . $e->getMessage());
            $this->payments->credits()->add($b['email'], (int)$f['hours'], 'flight', "flight-refund-undo-$id-" . $now->format('YmdHis'), $now);
            $this->bookings->flightStep($id, ['refunding'], 'credited');
            $this->notices->conflict($b, 'Flight: the student asked for a refund but Stripe refused it. Their hours were given back; refund them by hand in Stripe if they still want it.');
            return 'failed';
        }
        $this->bookings->flightStep($id, ['refunding'], 'refunded', ['refund' => ['id' => $refund, 'amount' => (int)$f['card_cents'], 'at' => $now->format(DATE_ATOM)]]);
        return 'refunded';
    }

    private function sign(string $id, string $action, string $slot): string
    {
        return substr(hash_hmac('sha256', "flight|$id|$action|$slot", $this->secret()), 0, 40);
    }

    /** Clé des liens, créée au premier usage dans var/secret.json (jamais envoyée, jamais dans git). */
    private function secret(): string
    {
        return $this->store->update('secret', function (array &$d) {
            if (!is_string($d['key'] ?? null) || strlen($d['key']) < 64) $d['key'] = bin2hex(random_bytes(32));
            return $d['key'];
        });
    }

    private static function min(string $hm): int
    {
        return (int)substr($hm, 0, 2) * 60 + (int)substr($hm, 3, 2);
    }
}
