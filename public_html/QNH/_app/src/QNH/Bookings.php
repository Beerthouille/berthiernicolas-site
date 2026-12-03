<?php
// Réservations : calcul des créneaux libres, création (vérifiée sous verrou), annulation.
// Fichiers : var/availability.json (règles) et var/bookings.json (id => réservation).
//
// Statuts : confirmed (appel découverte, ou séance payée), held (séance en attente de paiement,
// bloquée jusqu'à « expires »), cancelled, expired, conflict (payée trop tard : le créneau avait été repris,
// Nicolas doit reprogrammer ou rembourser). Seules confirmed et held non expirée occupent l'agenda.
// Paiement d'une séance (« pay ») : card (Stripe) ou credits (heures de pack, code e-mail).
declare(strict_types=1);

namespace QNH;

final class Bookings
{
    public const LIMITS = ['name' => 60, 'email' => 120, 'goal' => 1000];

    /** @param array $offer config/offer.php  @param array $subjects data/subjects.php */
    public function __construct(
        private readonly Store $store,
        private readonly array $offer,
        private readonly array $subjects,
        private readonly \DateTimeZone $tz,
    ) {
    }

    public function rules(): array
    {
        $r = $this->store->read('availability');
        return ['weekly' => $r['weekly'] ?? [], 'exceptions' => $r['exceptions'] ?? []];
    }

    public function saveRules(array $weekly, array $exceptions): void
    {
        ksort($exceptions);
        $this->store->update('availability', function (array &$d) use ($weekly, $exceptions) {
            $d['weekly'] = $weekly;
            $d['exceptions'] = $exceptions;
        });
    }

    /** Horaires habituels de Nicolas (un jour ouvert d'un clic prend ces horaires). */
    public const DEFAULT_RANGES = ['10:00-22:00'];

    public function defaultRanges(): array
    {
        return $this->store->read('availability')['default'] ?? self::DEFAULT_RANGES;
    }

    /** Semaine type : horaires habituels + jours ouverts (1 = lundi … 7 = dimanche). Les exceptions passées sont retirées. */
    public function saveWeek(array $ranges, array $openDays, string $today): void
    {
        $this->store->update('availability', function (array &$d) use ($ranges, $openDays, $today) {
            $d['default'] = $ranges;
            foreach (range(1, 7) as $n) $d['weekly'][(string)$n] = in_array($n, $openDays, true) ? $ranges : [];
            $d['exceptions'] = array_filter($d['exceptions'] ?? [], fn($date) => $date >= $today, ARRAY_FILTER_USE_KEY);
        });
    }

    /** Un clic sur un jour : ouvert (horaires habituels) ↔ fermé. Renvoie true si le jour est maintenant ouvert. */
    public function toggleDay(string $date): bool
    {
        $n = (new \DateTimeImmutable($date, $this->tz))->format('N');
        return $this->store->update('availability', function (array &$d) use ($date, $n) {
            $d['exceptions'] ??= [];
            $weekly = $d['weekly'][$n] ?? [];
            $now = array_key_exists($date, $d['exceptions'] ?? []) ? $d['exceptions'][$date] : $weekly;
            $open = $now === [];
            // Retour à la semaine type quand elle donne déjà le bon état, sinon exception pour ce jour
            if (($weekly !== []) === $open) unset($d['exceptions'][$date]);
            else $d['exceptions'][$date] = $open ? ($d['default'] ?? self::DEFAULT_RANGES) : [];
            ksort($d['exceptions']);
            return $open;
        });
    }

    /** Horaires d'un jour précis ([] = fermé). Identiques à la semaine type : l'exception disparaît. */
    public function setDayHours(string $date, array $ranges): void
    {
        $n = (new \DateTimeImmutable($date, $this->tz))->format('N');
        $this->store->update('availability', function (array &$d) use ($date, $n, $ranges) {
            $d['exceptions'] ??= [];
            if ($ranges === ($d['weekly'][$n] ?? [])) unset($d['exceptions'][$date]);
            else $d['exceptions'][$date] = $ranges;
            ksort($d['exceptions']);
        });
    }

    public function schedule(): Schedule
    {
        return new Schedule($this->rules(), $this->offer['booking'], $this->tz);
    }

    /** Séances payantes : pas avant la date d'ouverture (config/offer.php lessons_from). L'appel gratuit, dès maintenant. */
    private function opensOn(string $type): ?string
    {
        return $type === 'lesson' ? ($this->offer['lessons_from'] ?? null) : null;
    }

    /** Durée en minutes d'une prestation ; null si le type ou la durée n'existe pas. */
    public function minutesFor(string $type, int $hours): ?int
    {
        return match (true) {
            $type === 'intro' => (int)$this->offer['intro_minutes'],
            $type === 'lesson' && in_array($hours, array_map('intval', $this->offer['durations']), true) => $hours * 60,
            default => null,
        };
    }

    /** @return array<string, list<string>> date => heures libres */
    public function freeSlots(string $type, int $hours, \DateTimeImmutable $now): array
    {
        $minutes = $this->minutesFor($type, $hours);
        if ($minutes === null) return [];
        return $this->schedule()->freeSlots($minutes, $this->busy($this->store->read('bookings'), $now), $now, $this->opensOn($type));
    }

    /** Libellé d'une matière (« atpl-031 » => « 031 — Masse et centrage »), null si inconnue. */
    public function subjectLabel(string $key, string $lang): ?string
    {
        if (!preg_match('/^(ppl|atpl)-(\d{2,3})$/', $key, $m)) return null;
        foreach ($this->subjects[$m[1]] ?? [] as $s) {
            if ($s[0] === $m[2]) return strtoupper($m[1]) . ' ' . $s[0] . ' — ' . $s[$lang === 'en' ? 2 : 1][0];
        }
        return null;
    }

    /**
     * Crée une réservation après avoir tout revérifié, sous verrou.
     * @throws BookingError
     */
    public function create(array $in, string $lang, \DateTimeImmutable $now): array
    {
        $type = (string)($in['type'] ?? '');
        $hours = (int)($in['hours'] ?? 0);
        $date = (string)($in['date'] ?? '');
        $time = (string)($in['time'] ?? '');
        $subject = $type === 'intro' ? '' : (string)($in['subject'] ?? '');   // appel découverte : pas de matière
        $first = self::clean($in['first'] ?? '');
        $last = self::clean($in['last'] ?? '');
        $email = mb_strtolower(trim((string)($in['email'] ?? '')));
        $goal = trim(str_replace("\r", '', (string)($in['goal'] ?? '')));
        $pay = $type === 'lesson' ? (($in['pay'] ?? 'card') === 'credits' ? 'credits' : 'card') : null;

        $errors = [];
        if (trim((string)($in['website'] ?? '')) !== '') $errors['form'] = 'spam';     // champ piège invisible
        $minutes = $this->minutesFor($type, $hours);
        if ($minutes === null) $errors['type'] = 'type';
        $subjectLabel = $subject === '' ? null : $this->subjectLabel($subject, $lang);
        if ($subject !== '' && $subjectLabel === null) $errors['subject'] = 'subject';
        if ($type === 'lesson' && $subject === '') $errors['subject'] = 'subject_required';
        if (!Schedule::validDate($date) || !preg_match('/^\d{2}:\d{2}$/', $time)) $errors['slot'] = 'slot_required';
        if ($first === '' || mb_strlen($first) > self::LIMITS['name']) $errors['first'] = 'first';
        if ($last === '' || mb_strlen($last) > self::LIMITS['name']) $errors['last'] = 'last';
        if (mb_strlen($email) > self::LIMITS['email'] || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'email';
        if (mb_strlen($goal) > self::LIMITS['goal']) $errors['goal'] = 'goal';
        if ($type === 'lesson' && !isset($in['terms'])) $errors['terms'] = 'terms';    // vente : CGV acceptées
        if ($errors !== []) throw new BookingError($errors);

        $schedule = $this->schedule();
        $holdMin = (int)$this->offer['booking'][$pay === 'credits' ? 'credits_hold_minutes' : 'hold_minutes'];
        $price = $pay === 'card' ? $hours * (int)$this->offer['hourly'] * 100 : 0;
        return $this->store->update('bookings', function (array &$all) use ($schedule, $type, $hours, $minutes, $date, $time, $subject, $subjectLabel, $first, $last, $email, $goal, $lang, $now, $pay, $holdMin, $price) {
            self::expireHolds($all, $now);
            if (!$schedule->isFree($date, $time, $minutes, $this->busy($all, $now), $now, $this->opensOn($type))) {
                throw new BookingError(['slot' => 'taken']);
            }
            $id = bin2hex(random_bytes(12));
            $held = $type !== 'intro';
            $all[$id] = [
                'type' => $type,
                'hours' => $type === 'intro' ? 0 : $hours,
                'minutes' => $minutes,
                'start' => "{$date}T{$time}",
                'subject' => $subject,
                'subject_label' => $subjectLabel,
                'first' => $first,
                'last' => $last,
                'email' => $email,
                'goal' => $goal,
                'lang' => $lang,
                'pay' => $pay,
                'price_cents' => $price,
                'status' => $held ? 'held' : 'confirmed',
                'expires' => $held ? $now->modify("+$holdMin minutes")->format(DATE_ATOM) : null,
                'created' => $now->format(DATE_ATOM),
            ];
            return ['id' => $id] + $all[$id];
        });
    }

    /** Lie la session Stripe à la réservation (retrouvée ensuite par bySession). */
    public function setSession(string $id, string $session): void
    {
        $this->store->update('bookings', function (array &$all) use ($id, $session) {
            if (isset($all[$id])) $all[$id]['session'] = $session;
        });
    }

    public function bySession(string $session): ?array
    {
        foreach ($this->store->read('bookings') as $id => $b) {
            if (($b['session'] ?? null) === $session) return ['id' => $id] + $b;
        }
        return null;
    }

    /**
     * Paiement reçu : confirme la réservation. Même si la retenue a expiré entre-temps, elle est
     * confirmée tant que personne d'autre n'occupe le créneau ; sinon statut « conflict ».
     * @return string confirmed | already | conflict | missing
     */
    public function confirm(string $id, array $payment, \DateTimeImmutable $now): string
    {
        return $this->store->update('bookings', function (array &$all) use ($id, $payment, $now) {
            if (!isset($all[$id])) return 'missing';
            $b = $all[$id];
            if ($b['status'] === 'confirmed') return 'already';
            if ($b['status'] === 'conflict') return 'conflict';
            $start = new \DateTimeImmutable($b['start'], $this->tz);
            $end = $start->modify("+{$b['minutes']} minutes");
            $clash = false;
            foreach ($this->blocks() as $k) {
                if (new \DateTimeImmutable($k['start'], $this->tz) < $end && new \DateTimeImmutable($k['end'], $this->tz) > $start) { $clash = true; break; }
            }
            foreach ($all as $oid => $o) {
                if ($clash) break;
                if ($oid === $id || !self::isActive($o, $now)) continue;
                $os = new \DateTimeImmutable($o['start'], $this->tz);
                if ($os < $end && $os->modify("+{$o['minutes']} minutes") > $start) { $clash = true; break; }
            }
            $all[$id]['payment'] = $payment + ['at' => $now->format(DATE_ATOM)];
            $all[$id]['status'] = $clash ? 'conflict' : 'confirmed';
            $all[$id]['expires'] = null;
            return $all[$id]['status'];
        });
    }

    /** Ajoute des informations à une réservation (remboursement…). */
    public function note(string $id, array $fields): void
    {
        $this->store->update('bookings', function (array &$all) use ($id, $fields) {
            if (isset($all[$id])) $all[$id] = $fields + $all[$id];
        });
    }

    /** Paiement abandonné par l'élève : libère une réservation encore en attente. */
    public function release(string $id, \DateTimeImmutable $now): bool
    {
        return $this->store->update('bookings', function (array &$all) use ($id, $now) {
            if (($all[$id]['status'] ?? null) !== 'held') return false;
            $all[$id]['status'] = 'expired';
            $all[$id]['released'] = $now->format(DATE_ATOM);
            return true;
        });
    }

    /** Réservations payées trop tard (créneau repris) : à traiter par Nicolas. */
    public function conflicts(): array
    {
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) if ($b['status'] === 'conflict') $out[] = ['id' => $id] + $b;
        return $out;
    }

    /** Toutes les réservations (admin). */
    public function all(): array
    {
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) $out[] = ['id' => $id] + $b;
        return $out;
    }

    /** Réservations passées ou annulées, de la plus récente à la plus ancienne (admin). */
    public function past(\DateTimeImmutable $now, int $limit): array
    {
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) {
            if (in_array($b['status'], ['held', 'expired'], true)) continue;
            $end = (new \DateTimeImmutable($b['start'], $this->tz))->modify("+{$b['minutes']} minutes");
            if ($end < $now || $b['status'] === 'cancelled') $out[] = ['id' => $id] + $b;
        }
        usort($out, fn($a, $b) => strcmp($b['start'], $a['start']));
        return array_slice($out, 0, $limit);
    }

    /** Réservations qui commencent entre $from (inclus) et $to (exclu), « AAAA-MM-JJ », triées ; sans les retenues expirées (calendrier admin). */
    public function between(string $from, string $to, \DateTimeImmutable $now): array
    {
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) {
            if ($b['start'] < $from || $b['start'] >= $to || $b['status'] === 'expired' || ($b['status'] === 'held' && !self::isActive($b, $now))) continue;
            $out[] = ['id' => $id] + $b;
        }
        usort($out, fn($a, $b) => strcmp($a['start'], $b['start']));
        return $out;
    }

    /** Toutes les réservations d'une adresse (sauf retenues expirées), de la plus récente à la plus ancienne. */
    public function forEmail(string $email): array
    {
        $email = mb_strtolower(trim($email));
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) {
            if ($b['email'] === $email && $b['status'] !== 'expired') $out[] = ['id' => $id] + $b;
        }
        usort($out, fn($a, $b) => strcmp($b['start'], $a['start']));
        return $out;
    }

    /** Appel découverte gratuit : une seule fois par élève (réservé, à venir ou passé ; annulé ne compte pas). */
    public function introUsed(string $email): bool
    {
        foreach ($this->forEmail($email) as $b) {
            if ($b['type'] === 'intro' && $b['status'] === 'confirmed') return true;
        }
        return false;
    }

    /** Avis « élève vérifié » : cette adresse a eu au moins une séance ou un appel (confirmé, déjà commencé). */
    public function hadSession(string $email, \DateTimeImmutable $now): bool
    {
        $at = $now->setTimezone($this->tz)->format('Y-m-d\TH:i');
        foreach ($this->forEmail($email) as $b) {
            if ($b['status'] === 'confirmed' && $b['start'] <= $at && !isset($b['noshow'])) return true;   // absent : pas « vérifié »
        }
        return false;
    }

    /** Annulation ou report possible par l'élève : réservation confirmée et au moins N heures avant (CGV). */
    public function changeable(array $b, \DateTimeImmutable $now): bool
    {
        if ($b['status'] !== 'confirmed') return false;
        $limit = (new \DateTimeImmutable($b['start'], $this->tz))->modify('-' . (int)$this->offer['cancel_hours'] . ' hours');
        return $now <= $limit;
    }

    /** Créneaux libres pour déplacer une réservation (même durée ; son propre créneau compte comme libre). */
    public function slotsToMove(array $b, \DateTimeImmutable $now): array
    {
        $all = $this->store->read('bookings');
        unset($all[$b['id']]);
        return $this->schedule()->freeSlots((int)$b['minutes'], $this->busy($all, $now), $now, $this->opensOn($b['type']));
    }

    /**
     * Déplace une réservation confirmée. Élève : seulement si changeable() ; Nicolas ($force) : à tout moment.
     * @return string moved | too_late | taken | missing
     */
    public function move(string $id, string $date, string $time, \DateTimeImmutable $now, bool $force = false): string
    {
        $schedule = $this->schedule();
        return $this->store->update('bookings', function (array &$all) use ($id, $date, $time, $now, $schedule, $force) {
            if (!isset($all[$id])) return 'missing';
            $b = ['id' => $id] + $all[$id];
            if ($force ? $b['status'] !== 'confirmed' : !$this->changeable($b, $now)) return 'too_late';
            $others = $all;
            unset($others[$id]);
            if (!$schedule->isFree($date, $time, (int)$b['minutes'], $this->busy($others, $now), $now, $force ? null : $this->opensOn($b['type']))) return 'taken';
            $all[$id]['moves'][] = ['from' => $b['start'], 'to' => "{$date}T{$time}", 'at' => $now->format(DATE_ATOM)];
            $all[$id]['start'] = "{$date}T{$time}";
            return 'moved';
        });
    }

    /**
     * Élève absent (« no-show ») : marqué ou retiré par Nicolas, seulement sur une séance confirmée déjà commencée.
     * La séance reste due (payée, heures utilisées) ; elle sert à repérer les absences répétées.
     */
    public function noShow(string $id, bool $on, \DateTimeImmutable $now): bool
    {
        $at = $now->setTimezone($this->tz)->format('Y-m-d\TH:i');
        return $this->store->update('bookings', function (array &$all) use ($id, $on, $now, $at) {
            if (($all[$id]['status'] ?? null) !== 'confirmed' || $all[$id]['start'] > $at) return false;
            if ($on) $all[$id]['noshow'] = $now->format(DATE_ATOM);
            else unset($all[$id]['noshow']);
            return true;
        });
    }

    /** Séances confirmées terminées depuis moins de $days jours, élève venu, sans message d'après-séance (admin : « à écrire »). */
    public function recapsToWrite(\DateTimeImmutable $now, int $days = 7): array
    {
        $now = $now->setTimezone($this->tz);
        $since = $now->modify("-$days days")->format('Y-m-d\TH:i');
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) {
            if ($b['status'] !== 'confirmed' || isset($b['noshow']) || isset($b['recap']) || $b['start'] < $since) continue;
            if ((new \DateTimeImmutable($b['start'], $this->tz))->modify("+{$b['minutes']} minutes") > $now) continue;
            $out[] = ['id' => $id] + $b;
        }
        usort($out, fn($x, $y) => strcmp($x['start'], $y['start']));
        return $out;
    }

    /**
     * Rappels à envoyer maintenant, réservés sous verrou (deux visites en même temps n'envoient jamais deux fois).
     * « before » : 12 h avant la fin du report gratuit (cancel_hours), pour que l'élève puisse encore changer ; pas si la
     * réservation est plus récente que ce moment, ni une fois ce délai passé. « soon » : dans les 2 h avant le début, jamais après.
     * Le rappel est noté avec l'heure de la séance : une séance déplacée a de nouveau ses rappels.
     * Pas de rappel pour une séance dans un vol SIEPA pas encore confirmé (elle va sans doute être annulée).
     * @return list<array{kind: string, booking: array}>
     */
    public function claimReminders(\DateTimeImmutable $now): array
    {
        $cancelH = (int)$this->offer['cancel_hours'];
        $due = function (array $b) use ($now, $cancelH): ?string {
            if ($b['status'] !== 'confirmed') return null;
            $start = new \DateTimeImmutable($b['start'], $this->tz);
            if ($now >= $start) return null;
            $created = new \DateTimeImmutable($b['created']);
            $soon = $start->modify('-2 hours');
            if ($now >= $soon) return ($b['reminded']['soon'] ?? null) !== $b['start'] && $created < $soon ? 'soon' : null;
            $before = $start->modify('-' . ($cancelH + 12) . ' hours');
            $deadline = $start->modify("-$cancelH hours");
            return $now >= $before && $now < $deadline && $created < $before && ($b['reminded']['before'] ?? null) !== $b['start'] ? 'before' : null;
        };
        $all = $this->store->read('bookings');
        if (array_filter($all, fn($b) => $due($b) !== null) === []) return [];   // rien à faire : pas d'écriture à chaque visite
        $windows = Siepa::windowsFrom($this->store->read('siepa')['events'] ?? [], $this->flightMargins(), $now, $this->tz);
        return $this->store->update('bookings', function (array &$all) use ($due, $windows) {
            $out = [];
            foreach ($all as $id => $b) {
                $kind = $due($b);
                if ($kind === null) continue;
                $end = (new \DateTimeImmutable($b['start'], $this->tz))->modify("+{$b['minutes']} minutes")->format('Y-m-d\TH:i');
                if (array_filter($windows, fn($w) => $w['start'] < $end && $b['start'] < $w['end']) !== []) continue;
                $all[$id]['reminded'][$kind] = $b['start'];
                $out[] = ['kind' => $kind, 'booking' => ['id' => $id] + $all[$id]];
            }
            return $out;
        });
    }

    public function find(string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $id)) return null;
        $b = $this->store->read('bookings')[$id] ?? null;
        return $b === null ? null : ['id' => $id] + $b;
    }

    /** Réservations à venir (ou en cours), triées, hors annulées et expirées. */
    public function upcoming(\DateTimeImmutable $now): array
    {
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) {
            if (!self::isActive($b, $now)) continue;
            $end = (new \DateTimeImmutable($b['start'], $this->tz))->modify("+{$b['minutes']} minutes");
            if ($end < $now) continue;
            $out[] = ['id' => $id] + $b;
        }
        usort($out, fn($a, $b) => strcmp($a['start'], $b['start']));
        return $out;
    }

    /**
     * Annule (libère le créneau). Renvoie la réservation telle qu'elle était (pour rembourser),
     * ou null si elle n'existe pas ou n'est plus active.
     */
    public function cancel(string $id, string $by, \DateTimeImmutable $now): ?array
    {
        return $this->store->update('bookings', function (array &$all) use ($id, $by, $now) {
            if (!isset($all[$id]) || !(self::isActive($all[$id], $now) || $all[$id]['status'] === 'conflict')) return null;
            $before = ['id' => $id] + $all[$id];
            $all[$id]['status'] = 'cancelled';
            $all[$id]['cancelled'] = ['at' => $now->format(DATE_ATOM), 'by' => $by];
            return $before;
        });
    }

    public static function isActive(array $b, \DateTimeImmutable $now): bool
    {
        return $b['status'] === 'confirmed'
            || ($b['status'] === 'held' && $b['expires'] !== null && new \DateTimeImmutable($b['expires']) > $now);
    }

    /** @return list<array{start: string, minutes: int}> */
    /** Temps occupé : réservations actives (pause comprise) + vols bloqués par Nicolas (sans pause). */
    private function busy(array $all, \DateTimeImmutable $now): array
    {
        $busy = [];
        foreach ($all as $b) {
            if (self::isActive($b, $now)) $busy[] = ['start' => $b['start'], 'minutes' => (int)$b['minutes']];
        }
        foreach ($this->blocks() as $k) $busy[] = ['start' => $k['start'], 'minutes' => self::span($k['start'], $k['end'], $this->tz), 'pad' => 0];
        // Vols SIEPA pas encore confirmés : la réservation ferme dès qu'ils apparaissent
        foreach (Siepa::windowsFrom($this->store->read('siepa')['events'] ?? [], $this->flightMargins(), $now, $this->tz) as $w) {
            $busy[] = ['start' => $w['start'], 'minutes' => self::span($w['start'], $w['end'], $this->tz), 'pad' => 0];
        }
        return $busy;
    }

    private static function span(string $start, string $end, \DateTimeZone $tz): int
    {
        return intdiv((new \DateTimeImmutable($end, $tz))->getTimestamp() - (new \DateTimeImmutable($start, $tz))->getTimestamp(), 60);
    }

    // ---------- Vols / indisponibilités (bloqués par Nicolas) ----------

    /** @return array<string, array{start: string, end: string, note: string, created: string}> par identifiant, triés */
    public function blocks(): array
    {
        $blocks = $this->store->read('availability')['blocks'] ?? [];
        uasort($blocks, fn($x, $y) => $x['start'] <=> $y['start']);
        return $blocks;
    }

    /** Marges autour d'un vol SIEPA, en minutes : [avant, après]. */
    public function flightMargins(): array
    {
        return [(int)($this->offer['siepa']['before'] ?? 90), (int)($this->offer['siepa']['after'] ?? 90)];
    }

    /** Enregistre un vol (début et fin « AAAA-MM-JJTHH:MM »). Renvoie son identifiant. $siepa : fenêtre SIEPA confirmée. */
    public function addBlock(string $start, string $end, string $note, \DateTimeImmutable $now, ?string $siepa = null): string
    {
        $id = bin2hex(random_bytes(8));
        $this->store->update('availability', function (array &$d) use ($id, $start, $end, $note, $now, $siepa) {
            $d['blocks'][$id] = ['start' => $start, 'end' => $end, 'note' => $note, 'created' => $now->format(DATE_ATOM)] + ($siepa ? ['siepa' => $siepa] : []);
        });
        return $id;
    }

    /** Retire un vol (le temps redevient libre ; les séances annulées le restent). Les vols passés partent aussi. */
    public function removeBlock(string $id, \DateTimeImmutable $now): bool
    {
        $nowText = $now->format('Y-m-d\TH:i');
        return $this->store->update('availability', function (array &$d) use ($id, $nowText) {
            $found = isset($d['blocks'][$id]);
            unset($d['blocks'][$id]);
            $d['blocks'] = array_filter($d['blocks'] ?? [], fn($k) => $k['end'] > $nowText);
            return $found;
        });
    }

    /**
     * Séance annulée pour un vol : passe son état « flight.state » de l'un de $from à $to (sous verrou : un double clic
     * ne fait jamais deux fois la même chose). $extra est ajouté à « flight ». false si l'état n'était pas dans $from.
     */
    public function flightStep(string $id, array $from, string $to, array $extra = []): bool
    {
        return $this->store->update('bookings', function (array &$all) use ($id, $from, $to, $extra) {
            $b = $all[$id] ?? null;
            if ($b === null || ($b['cancelled']['by'] ?? null) !== 'flight' || !in_array($b['flight']['state'] ?? null, $from, true)) return false;
            $all[$id]['flight'] = ['state' => $to] + $extra + $b['flight'];
            return true;
        });
    }

    /** Réservations actives (confirmées ou en cours de paiement) qui chevauchent [début, fin[. */
    public function overlapping(string $start, string $end, \DateTimeImmutable $now): array
    {
        $from = new \DateTimeImmutable($start, $this->tz);
        $to = new \DateTimeImmutable($end, $this->tz);
        $out = [];
        foreach ($this->store->read('bookings') as $id => $b) {
            if (!self::isActive($b, $now)) continue;
            $bs = new \DateTimeImmutable($b['start'], $this->tz);
            if ($bs < $to && $bs->modify("+{$b['minutes']} minutes") > $from) $out[] = ['id' => $id] + $b;
        }
        usort($out, fn($x, $y) => $x['start'] <=> $y['start']);
        return $out;
    }

    private static function expireHolds(array &$all, \DateTimeImmutable $now): void
    {
        foreach ($all as &$b) {
            if ($b['status'] === 'held' && !self::isActive($b, $now)) $b['status'] = 'expired';
        }
    }

    private static function clean(mixed $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string)$s) ?? '');
    }
}
