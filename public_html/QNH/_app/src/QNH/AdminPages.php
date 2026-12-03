<?php
// Administration (en français) : connexion en deux étapes, réservations (à venir, passées, déplacer, annuler),
// élèves (fiche, heures de pack), disponibilités, messages, réglages, journal.
// Toute action qui modifie quelque chose est un POST avec jeton CSRF, et elle est inscrite au journal.
declare(strict_types=1);

namespace QNH;

final class AdminPages
{
    public const DAYS = ['1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '7' => 'Sunday'];
    private const UNSET = 'Firebase sign-in is not set up: firebase_api_key and admin_uid in _app/config/config.php.';

    public function __construct(
        private readonly View $v,
        private readonly Bookings $bookings,
        private readonly Payments $payments,
        private readonly Messages $messages,
        private readonly Notices $notices,
        private readonly AdminAuth $auth,
        private readonly Audit $audit,
        private readonly Settings $settings,
        private readonly array $offer,
        private readonly \Closure $clock,
        private readonly Flights $flights,
        private readonly Accounts $accounts,
        private readonly Tracker $tracker,
        private readonly Reviews $reviews,
        private readonly Siepa $siepa,
        private readonly Newsletters $newsletters,
    ) {
    }

    public function handle(string $page, Request $r): array
    {
        $now = ($this->clock)();
        $ts = $now->getTimestamp();
        $post = $r->method === 'POST';
        $action = (string)($r->post['action'] ?? '');
        if ($post && (!$r->sameOrigin() || !$this->auth->csrfOk($r->post['_csrf'] ?? null))) {
            return $this->render('login', ['step' => 'password', 'error' => 'Session expired, start again.'], 403);
        }

        if ($page === 'admin_logout') {
            if ($post) {
                $this->audit->log('logout', '', $r->ip, $now);
                $this->auth->logout();
            }
            return $this->redirect('admin');
        }

        if (!$this->auth->check($ts)) {
            if ($page !== 'admin') return $this->redirect('admin');
            if ($post && $action === 'login') {
                $res = $this->auth->login((string)($r->post['email'] ?? ''), (string)($r->post['password'] ?? ''), $r->ip, $ts);
                $this->audit->log('login_password', $res, $r->ip, $now);
                if ($res === 'code') return $this->render('login', ['step' => 'code', 'error' => null]);
                $msg = ['wrong' => 'Wrong email or password.', 'limited' => 'Too many tries. Try again in 15 minutes.', 'unset' => self::UNSET,
                    'unavailable' => 'Firebase is not responding: try again in a moment.'][$res];
                return $this->render('login', ['step' => 'password', 'error' => $msg], ['limited' => 429, 'unavailable' => 503][$res] ?? 401);
            }
            if ($post && $action === 'code') {
                $res = $this->auth->confirm((string)($r->post['code'] ?? ''), $ts);
                $this->audit->log('login_code', $res, $r->ip, $now);
                if ($res === 'ok') return $this->redirect('admin');
                $msg = ['wrong' => 'Wrong code.', 'expired' => 'Code expired: sign in again.', 'locked' => 'Too many tries: sign in again.'][$res];
                return $this->render('login', ['step' => $res === 'wrong' ? 'code' : 'password', 'error' => $msg], 401);
            }
            return $this->render('login', [
                'step' => $this->auth->awaitingCode($ts) ? 'code' : 'password',
                'error' => $this->auth->configured() ? null : self::UNSET,
            ]);
        }

        return match ($page) {
            'admin_availability' => $this->availability($r, $now),
            'admin_messages' => $this->messagesPage($r, $now),
            'admin_students' => $this->students($r, $now),
            'admin_move' => $this->moveBooking($r, $now),
            'admin_settings' => $this->settingsPage($r, $now),
            'admin_audience' => $this->audience($r, $now),
            'admin_newsletter' => $this->newsletterPage($r, $now),
            'admin_reviews' => $this->reviewsPage($r, $now),
            default => $this->dashboard($r, $now),
        };
    }

    private function dashboard(Request $r, \DateTimeImmutable $now): array
    {
        if ($r->method === 'POST' && ($r->post['action'] ?? '') === 'cancel') {
            $before = $this->bookings->cancel((string)($r->post['id'] ?? ''), 'admin', $now);
            if ($before === null) return $this->redirect('admin', '?done=missing');
            $refund = $this->payments->afterCancel($before, $now);
            $this->notices->cancelled($before, $refund, true);   // l'élève est prévenu, Nicolas garde une trace
            $this->audit->log('cancel', "{$before['id']} {$before['email']} {$before['start']} → $refund", $r->ip, $now);
            $week = (string)($r->post['week'] ?? '');
            return $this->redirect('admin', '?' . (Schedule::validDate($week) ? "week=$week&" : '') . 'done=' . ['credits_refunded' => 'cancelled_credits', 'card_refunded' => 'cancelled_card_refunded', 'card_refund_needed' => 'cancelled_card', 'none' => 'cancelled'][$refund]);
        }
        $postWeek = (string)($r->post['week'] ?? '');
        $back = Schedule::validDate($postWeek) ? "week=$postWeek&" : '';
        if ($r->method === 'POST' && ($r->post['action'] ?? '') === 'confirm_flight') {
            // Vol SIEPA confirmé par Nicolas : le flux « vol » habituel (annulation, crédit, 3 créneaux par e-mail)
            $key = (string)($r->post['key'] ?? '');
            $w = $this->proposedFlights($now)[$key] ?? null;
            if ($w === null) return $this->redirect('admin', "?{$back}done=flight_gone");
            $res = $this->flights->block($w['start'], $w['end'], 'SIEPA: ' . $w['note'], $now, $key);
            $names = implode(', ', array_map(fn($b) => "{$b['first']} {$b['last']}", $res['cancelled'])) ?: 'none';
            $this->audit->log('flight', "SIEPA flight confirmed {$w['start']} → {$w['end']}: sessions cancelled: $names", $r->ip, $now);
            return $this->redirect('admin', '?week=' . substr($w['start'], 0, 10) . '&done=flight_confirmed&n=' . count($res['cancelled']));
        }
        if ($r->method === 'POST' && ($r->post['action'] ?? '') === 'unblock') {
            $ok = $this->bookings->removeBlock((string)($r->post['id'] ?? ''), $now);
            if ($ok) $this->audit->log('flight', 'Flight removed from the calendar: the time is free again', $r->ip, $now);
            return $this->redirect('admin', "?{$back}done=" . ($ok ? 'flight_freed' : 'flight_gone'));
        }
        // Après la séance : élève absent (et retour en arrière), ou message de Nicolas (fil de messages + e-mail)
        $act = $r->method === 'POST' ? (string)($r->post['action'] ?? '') : '';
        if ($act === 'noshow' || $act === 'noshow_undo' || $act === 'recap') {
            $b = $this->bookings->find((string)($r->post['id'] ?? ''));
            if ($b === null) return $this->redirect('admin', "?{$back}done=missing");
            $there = "?{$back}b={$b['id']}&done=";
            if ($act === 'recap') {
                $text = trim(str_replace("\r", '', (string)($r->post['text'] ?? '')));
                $ended = (new \DateTimeImmutable($b['start'], $now->getTimezone()))->modify("+{$b['minutes']} minutes") <= $now;
                if ($b['status'] !== 'confirmed' || !$ended || isset($b['noshow']) || isset($b['recap'])) return $this->redirect('admin', $there . 'recap_no#detail');
                if ($text === '') return $this->redirect('admin', $there . 'recap_empty#detail');
                $what = $b['type'] === 'intro' ? 'setup call' : (int)$b['hours'] . ' h session' . (($b['subject_label'] ?? '') !== '' ? " ({$b['subject_label']})" : '');
                $session = 'After our ' . $what . ' of ' . preg_replace('/ \d{4} at .*$/', '', $this->v->when($b['start']));
                $full = "$session:\n\n$text";   // dans le fil de messages de l'élève
                try {
                    $this->messages->post($b['email'], 'nicolas', $full, $now);
                } catch (\InvalidArgumentException) {
                    return $this->redirect('admin', $there . 'recap_empty#detail');
                }
                $this->bookings->note($b['id'], ['recap' => $now->format(DATE_ATOM)]);
                $this->notices->messageToStudent($b['email'], $b['lang'], $text, $session);
                $this->audit->log('recap', "{$b['id']} {$b['email']} {$b['start']}", $r->ip, $now);
                return $this->redirect('admin', $there . 'recap_sent#detail');
            }
            $ok = $this->bookings->noShow($b['id'], $act === 'noshow', $now);
            if ($ok) $this->audit->log('noshow', ($act === 'noshow' ? 'marked' : 'removed') . " {$b['id']} {$b['email']} {$b['start']}", $r->ip, $now);
            return $this->redirect('admin', $there . ($ok ? $act : 'noshow_no') . '#detail');
        }
        if ($r->method === 'POST' && ($r->post['action'] ?? '') === 'siepa_refresh') {
            $this->siepa->refresh($now, true);
            return $this->redirect('admin', "?{$back}done=siepa_checked");
        }
        $tz = $now->getTimezone();
        $today = $now->format('Y-m-d');
        $asked = (string)($r->query['week'] ?? '');
        $monday = new \DateTimeImmutable(Schedule::validDate($asked) ? $asked : $today, $tz);
        $monday = $monday->modify('-' . ((int)$monday->format('N') - 1) . ' days')->setTime(0, 0);
        $week = $monday->format('Y-m-d');
        $sunday = $monday->modify('+6 days');
        $nowMin = $now->format('Y-m-d\TH:i');
        $schedule = $this->bookings->schedule();
        // Vols : ceux de SIEPA pas encore confirmés (« proposed ») et ceux déjà bloqués (à la main, ou SIEPA confirmés)
        $proposed = $this->proposedFlights($now);
        $windows = $this->siepa->windows($now);
        $blocks = [];
        foreach ($proposed as $key => $w) $blocks[] = ['start' => $w['start'], 'end' => $w['end'], 'note' => $w['note'], 'kind' => 'proposed', 'id' => $key, 'changed' => false];
        foreach ($this->bookings->blocks() as $id => $k) {
            $changed = isset($k['siepa']) && $k['end'] > $now->format('Y-m-d\TH:i')
                && array_filter($windows, fn($w) => $w['start'] < $k['end'] && $k['start'] < $w['end']) === [];
            $blocks[] = ['start' => $k['start'], 'end' => $k['end'], 'note' => $k['note'], 'kind' => 'block', 'id' => $id, 'changed' => $changed];
        }
        $all = $this->bookings->between($week, $monday->modify('+7 days')->format('Y-m-d'), $now);

        // Plage d'heures affichée : 08:00–22:00, élargie aux heures d'ouverture et aux séances de la semaine
        [$from, $to] = [8 * 60, 22 * 60];
        $days = [];
        for ($d = $monday; $d <= $sunday; $d = $d->modify('+1 day')) {
            $date = $d->format('Y-m-d');
            $list = array_values(array_filter($all, fn($b) => substr($b['start'], 0, 10) === $date));
            $ranges = $schedule->rangesFor($date);
            foreach ($ranges as [$a, $c]) [$from, $to] = [min($from, $a), max($to, $c)];
            foreach ($list as $b) {
                $s = self::minuteOf($b['start']);
                [$from, $to] = [min($from, $s), max($to, min(1440, $s + (int)$b['minutes']))];
            }
            $flights = [];
            foreach ($blocks as $k) {
                if ($k['start'] >= "{$date}T24:00" || $k['end'] <= "{$date}T00:00") continue;
                $flights[] = ['start' => $k['start'] < "{$date}T00:00" ? 0 : self::minuteOf($k['start']),
                    'end' => $k['end'] >= $d->modify('+1 day')->format('Y-m-d') . 'T00:00' ? 1440 : self::minuteOf($k['end'])] + $k;
            }
            $days[] = ['date' => $date, 'ranges' => $ranges, 'flights' => $flights, 'bookings' => $list, 'today' => $date === $today];
        }
        [$from, $to] = [intdiv($from, 60) * 60, (int)ceil($to / 60) * 60];

        foreach ($days as &$day) {
            // Heures fermées dans la plage affichée
            $closed = [];
            $at = $from;
            foreach ($day['ranges'] as [$a, $c]) {
                if ($a > $at) $closed[] = [$at, $a];
                $at = max($at, $c);
            }
            if ($at < $to) $closed[] = [$at, $to];
            $day['closed'] = $closed;
            $day['flights'] = array_values(array_filter(array_map(fn($f) => ['start' => max($from, $f['start']), 'end' => min($to, $f['end'])] + $f, $day['flights']), fn($f) => $f['end'] > $f['start']));
            // Deux séances qui se chevauchent (créneau payé alors que pris) : côte à côte, la plus récente à droite
            $active = array_filter($day['bookings'], fn($b) => $b['status'] !== 'cancelled');
            foreach ($day['bookings'] as $i => &$b) {
                $b['lane'] = '';
                if ($b['status'] === 'cancelled') continue;
                $s = self::minuteOf($b['start']);
                foreach ($active as $j => $o) {
                    $os = self::minuteOf($o['start']);
                    if ($j !== $i && $os < $s + $b['minutes'] && $s < $os + $o['minutes']) { $b['lane'] = ($b['status'] === 'conflict' || ($o['status'] !== 'conflict' && $j < $i)) ? 'right' : 'left'; break; }
                }
            }
            unset($b);
            $day['booked'] = array_sum(array_map(fn($b) => (int)$b['minutes'], array_filter($day['bookings'], fn($b) => in_array($b['status'], ['confirmed', 'held'], true))));
        }
        unset($day);

        $focus = (string)($r->query['day'] ?? '');
        if ($focus < $week || $focus > $sunday->format('Y-m-d')) $focus = $today >= $week && $today <= $sunday->format('Y-m-d') ? $today : $week;
        $selected = $this->bookings->find((string)($r->query['b'] ?? ''));
        if ($selected !== null && $selected['status'] === 'expired') $selected = null;
        // Vol choisi : ses séances, celles qui recevront l'e-mail si Nicolas confirme
        $flight = null;
        foreach ($blocks as $k) if ($k['id'] === (string)($r->query['f'] ?? '')) $flight = $k;
        if ($flight !== null) $flight['touched'] = $flight['kind'] === 'proposed' ? $this->bookings->overlapping($flight['start'], $flight['end'], $now) : [];
        $last = $now->modify('+' . (int)$this->offer['booking']['horizon_days'] . ' days')->format('Y-m-d');
        $next = $monday->modify('+7 days')->format('Y-m-d');
        return $this->render('dashboard', [
            'week' => $week, 'days' => $days, 'from' => $from, 'to' => $to, 'focus' => $focus,
            'prev' => $monday->modify('-7 days')->format('Y-m-d'), 'next' => $next <= $last ? $next : null,
            'thisWeek' => $today >= $week && $today <= $sunday->format('Y-m-d'),
            'nowMinute' => $today >= $week && $today <= $sunday->format('Y-m-d') ? self::minuteOf($nowMin) : null,
            'nowIso' => $nowMin, 'selected' => $selected, 'flight' => $flight, 'siepa' => $this->siepa->enabled() ? $this->siepa->status() : null,
            'cancelled' => array_values(array_filter($all, fn($b) => $b['status'] === 'cancelled')),
            'conflicts' => $this->bookings->conflicts(),
            'toWrite' => $this->bookings->recapsToWrite($now),
            'unread' => array_sum(array_column($this->messages->threads(), 'unread')),
            'done' => $r->query['done'] ?? null,
        ]);
    }

    /** Vols SIEPA à venir pas encore confirmés, par clé. */
    private function proposedFlights(\DateTimeImmutable $now): array
    {
        $confirmed = array_column($this->bookings->blocks(), 'siepa');
        $out = [];
        foreach ($this->siepa->windows($now) as $w) if (!in_array($w['key'], $confirmed, true)) $out[$w['key']] = $w;
        return $out;
    }

    /** « AAAA-MM-JJTHH:MM » => minutes depuis minuit. */
    private static function minuteOf(string $iso): int
    {
        return (int)substr($iso, 11, 2) * 60 + (int)substr($iso, 14, 2);
    }

    /** Couleur de matière du quiz : ATPL « atpl-021 » => ['021', false] ; PPL => matière ATPL voisine + true ; aucune => null. */
    public static function subjectColour(string $key): ?array
    {
        if (preg_match('/^atpl-(\d{3})$/', $key, $m)) return [$m[1], false];
        $ppl = ['01' => '010', '02' => '090', '03' => '050', '04' => '040', '05' => '081', '06' => '021', '07' => '061', '08' => '033', '09' => '070'];
        return preg_match('/^ppl-(\d{2})$/', $key, $m) && isset($ppl[$m[1]]) ? [$ppl[$m[1]], true] : null;
    }

    /** Déplacer une réservation (Nicolas : sans la limite des 24 h). */
    private function moveBooking(Request $r, \DateTimeImmutable $now): array
    {
        $b = $this->bookings->find((string)($r->post['id'] ?? $r->query['id'] ?? ''));
        if ($b === null || $b['status'] !== 'confirmed') return $this->redirect('admin', '?done=missing');
        $error = null;
        $date = (string)($r->query['day'] ?? '');
        if ($r->method === 'POST') {
            [$date, $time] = array_pad(explode('|', (string)($r->post['slot'] ?? ''), 2), 2, '');
            $res = $this->bookings->move($b['id'], $date, $time, $now, true);
            if ($res === 'moved') {
                $this->audit->log('move', "{$b['id']} {$b['email']} {$b['start']} → {$date}T{$time}", $r->ip, $now);
                if (isset($r->post['notify'])) $this->notices->moved($this->bookings->find($b['id']), $b['start']);
                return $this->redirect('admin', '?week=' . $date . '&b=' . $b['id'] . '&done=moved#detail');   // la semaine où elle est partie
            }
            $error = $res === 'taken' ? 'This slot is not free (or too soon, or outside your availability).' : 'The session could not be moved.';
        }
        $slots = $this->bookings->slotsToMove($b, $now);
        $day = isset($slots[$date]) ? $date : (string)array_key_first($slots);
        return $this->render('move', ['booking' => $b, 'slots' => $slots, 'day' => $day, 'error' => $error], $error ? 422 : 200);
    }

    /** Élèves : liste, puis fiche (réservations, heures de pack, ajustement). */
    private function students(Request $r, \DateTimeImmutable $now): array
    {
        $credits = $this->payments->credits();
        $email = mb_strtolower(trim((string)($r->post['email'] ?? $r->query['email'] ?? '')));
        if ($r->method === 'POST' && ($r->post['action'] ?? '') === 'credits' && $email !== '') {
            $delta = (int)($r->post['delta'] ?? 0);
            $note = trim((string)($r->post['note'] ?? ''));
            $ok = $delta !== 0 && abs($delta) <= 50 && filter_var($email, FILTER_VALIDATE_EMAIL) && $credits->adjust($email, $delta, $note, $now);
            if ($ok) $this->audit->log('credits', "$email " . ($delta > 0 ? '+' : '') . "$delta h ($note)", $r->ip, $now);
            return $this->redirect('admin_students', '?email=' . rawurlencode($email) . '&done=' . ($ok ? 'credits' : 'credits_invalid'));
        }
        if ($email !== '') {
            $bookings = $this->bookings->forEmail($email);
            $orders = $this->payments->ordersFor($email);
            $account = $this->accounts->find($email);
            $last = $account ?? $bookings[0] ?? $orders[0] ?? null;
            return $this->render('student', [
                'email' => $email, 'name' => $last ? $last['first'] . ' ' . $last['last'] : $email, 'account' => $account,
                'bookings' => $bookings, 'orders' => $orders, 'balance' => $credits->balance($email),
                'history' => $credits->history($email), 'unread' => $this->messages->unread($email, 'nicolas'),
                'done' => $r->query['done'] ?? null,
            ]);
        }
        $rows = [];
        foreach ($this->bookings->all() as $b) {
            if ($b['status'] === 'expired') continue;
            $row = &$rows[$b['email']];
            $row ??= ['email' => $b['email'], 'name' => '', 'sessions' => 0, 'next' => null, 'last' => ''];
            if ($b['created'] >= $row['last']) { $row['name'] = $b['first'] . ' ' . $b['last']; $row['last'] = $b['created']; }
            if ($b['status'] === 'confirmed') {
                $row['sessions']++;
                if ($b['start'] >= $now->format('Y-m-d\TH:i') && ($row['next'] === null || $b['start'] < $row['next'])) $row['next'] = $b['start'];
            }
            unset($row);
        }
        // Comptes créés sans réservation encore (nouveaux élèves) ; le nom du compte prime
        foreach ($this->accounts->all() as $mail => $acc) {
            $rows[$mail] ??= ['email' => $mail, 'name' => '', 'sessions' => 0, 'next' => null, 'last' => $acc['created'] ?? ''];
            $rows[$mail]['name'] = trim(($acc['first'] ?? '') . ' ' . ($acc['last'] ?? '')) ?: $rows[$mail]['name'];
        }
        foreach ($rows as &$row) {
            $row['balance'] = $credits->balance($row['email']);
            $row['unread'] = $this->messages->unread($row['email'], 'nicolas');
        }
        unset($row);
        usort($rows, fn($a, $b) => strcmp($b['last'], $a['last']));
        return $this->render('students', ['rows' => $rows]);
    }

    /**
     * Audience (visiteurs qui ont accepté la mesure) : par jour, par provenance avec réservations et chiffre d'affaires,
     * pages, visiteurs récents avec IP et parcours, export CSV. Provenance = première visite connue du visiteur (13 mois).
     */
    private function audience(Request $r, \DateTimeImmutable $now): array
    {
        $days = (int)($r->query['days'] ?? 30);
        if (!in_array($days, [7, 30, 90, 365], true)) $days = 30;
        $from = $now->modify('-' . ($days - 1) . ' days')->setTime(0, 0);
        $views = $this->tracker->views($from, $now);

        if (($r->query['export'] ?? '') === 'csv') {
            $out = fopen('php://temp', 'r+');
            // une cellule remplie par un visiteur et commençant par = + - @ (ou tab/retour) deviendrait une formule dans Excel : on la neutralise
            $safe = fn($c) => is_string($c) && $c !== '' && str_contains("=+-@\t\r", $c[0]) ? "'" . $c : $c;
            fputcsv($out, ['date', 'visitor', 'ip', 'page', 'address', 'source', 'utm_source', 'utm_medium', 'utm_campaign', 'device', 'browser'], ';', '"', '');
            foreach ($views as $v) {
                $d = Tracker::device($v['ua'] ?? '');
                fputcsv($out, array_map($safe, [$v['t'], $v['vid'], $v['ip'], $v['page'], $v['path'], Tracker::source($v), $v['utm_source'] ?? '', $v['utm_medium'] ?? '', $v['utm_campaign'] ?? '', $d['kind'], $d['browser']]), ';', '"', '');
            }
            rewind($out);
            $csv = "\u{FEFF}" . stream_get_contents($out);   // BOM : accents corrects dans Excel
            $this->audit->log('audience', "CSV export ($days days)", $r->ip, $now);
            return [200, App::securityHeaders() + self::privateHeaders() + ['Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="qnh-audience-' . $now->format('Y-m-d') . ".csv\""], $csv];
        }

        $first = [];   // première page connue de chaque visiteur (provenance)
        foreach ($this->tracker->views($now->modify('-13 months'), $now) as $v) $first[$v['vid']] ??= $v;
        $sourceOf = fn(string $vid, array $fallback) => Tracker::source($first[$vid] ?? $fallback);
        $campaignOf = fn(string $vid) => (string)($first[$vid]['utm_campaign'] ?? '');

        $visitors = $daily = $pages = [];
        foreach ($views as $v) {
            $x = &$visitors[$v['vid']];
            $x ??= ['vid' => $v['vid'], 'first' => $v['t'], 'pages' => 0, 'source' => $sourceOf($v['vid'], $v), 'campaign' => $campaignOf($v['vid'])];
            $x['pages']++;
            $x['last'] = $v['t'];
            $x['ip'] = $v['ip'];
            $x['device'] = Tracker::device($v['ua'] ?? '');
            unset($x);
            $day = substr($v['t'], 0, 10);
            $daily[$day]['views'] = ($daily[$day]['views'] ?? 0) + 1;
            $daily[$day]['visitors'][$v['vid']] = true;
            $pages[$v['path']] = ($pages[$v['path']] ?? 0) + 1;
        }
        $counts = $this->tracker->counts($from, $now);
        foreach ($counts['views'] as $day => $byPage) $daily[$day]['anon'] = array_sum($byPage);
        krsort($daily);
        arsort($pages);

        // Réservations et achats faits par ces visiteurs pendant la période ; chiffre d'affaires = paiements carte gardés
        $conv = [];
        $add = function (string $vid, int $cents, bool $booking) use (&$conv, $sourceOf, $campaignOf) {
            $key = $sourceOf($vid, []) . '|' . $campaignOf($vid);
            $conv[$key]['bookings'] = ($conv[$key]['bookings'] ?? 0) + ($booking ? 1 : 0);
            $conv[$key]['orders'] = ($conv[$key]['orders'] ?? 0) + ($booking ? 0 : 1);
            $conv[$key]['revenue'] = ($conv[$key]['revenue'] ?? 0) + $cents;
        };
        $fromText = $from->format('Y-m-d');
        foreach ($this->bookings->all() as $b) {
            if (!isset($b['vid']) || substr($b['created'], 0, 10) < $fromText || in_array($b['status'], ['expired', 'held'], true)) continue;
            $kept = ($b['payment']['method'] ?? null) === 'card' && !isset($b['refund']) && ($b['flight']['state'] ?? '') !== 'refunded';
            $add($b['vid'], $kept ? (int)$b['payment']['amount'] : 0, true);
        }
        foreach ($this->payments->orders() as $o) {
            if (!isset($o['vid']) || $o['status'] !== 'paid' || substr($o['created'], 0, 10) < $fromText) continue;
            $add($o['vid'], (int)$o['price_cents'], false);
        }
        $sources = [];
        foreach ($visitors as $x) {
            $key = $x['source'] . '|' . $x['campaign'];
            $sources[$key]['visitors'] = ($sources[$key]['visitors'] ?? 0) + 1;
        }
        foreach ($conv as $key => $c) $sources[$key] = ($sources[$key] ?? ['visitors' => 0]) + $c;
        uasort($sources, fn($a, $b) => [($b['revenue'] ?? 0), $b['visitors']] <=> [($a['revenue'] ?? 0), $a['visitors']]);

        // Parcours d'un visiteur
        $vid = (string)($r->query['vid'] ?? '');
        $journey = null;
        if (preg_match('/^[a-f0-9]{20}$/', $vid)) {
            $journey = ['vid' => $vid, 'source' => $sourceOf($vid, []), 'views' => array_values(array_filter($this->tracker->views($now->modify('-13 months'), $now), fn($v) => $v['vid'] === $vid)),
                'bookings' => array_values(array_filter($this->bookings->all(), fn($b) => ($b['vid'] ?? '') === $vid)),
                'orders' => array_values(array_filter($this->payments->orders(), fn($o) => ($o['vid'] ?? '') === $vid)),
                'accounts' => array_keys(array_filter($this->accounts->all(), fn($a) => ($a['vid'] ?? '') === $vid))];
        }
        $recent = array_values($visitors);
        usort($recent, fn($a, $b) => strcmp($b['last'], $a['last']));
        $choices = ['yes' => 0, 'no' => 0];
        foreach ($counts['choices'] as $byChoice) foreach (['yes', 'no'] as $c) $choices[$c] += $byChoice[$c] ?? 0;

        return $this->render('audience', ['days' => $days, 'daily' => $daily, 'pages' => array_slice($pages, 0, 15, true), 'sources' => $sources,
            'recent' => array_slice($recent, 0, 50), 'journey' => $journey, 'choices' => $choices,
            'totals' => ['visitors' => count($visitors), 'views' => count($views), 'anon' => array_sum(array_column($daily, 'anon')),
                'bookings' => array_sum(array_column($conv, 'bookings')), 'orders' => array_sum(array_column($conv, 'orders')), 'revenue' => array_sum(array_column($conv, 'revenue'))]]);
    }

    private function settingsPage(Request $r, \DateTimeImmutable $now): array
    {
        if ($r->method === 'POST') {
            $errors = $this->settings->save($r->post, $this->offer);
            if ($errors === []) {
                $this->audit->log('settings', json_encode($this->settings->saved(), JSON_UNESCAPED_UNICODE), $r->ip, $now);
                return $this->redirect('admin_settings', '?saved=1');
            }
            return $this->render('settings', ['offer' => $this->offer, 'form' => $r->post, 'errors' => $errors, 'saved' => false, 'audit' => $this->audit->recent()], 422);
        }
        return $this->render('settings', ['offer' => $this->offer, 'form' => null, 'errors' => [], 'saved' => isset($r->query['saved']), 'audit' => $this->audit->recent()]);
    }

    /**
     * Disponibilités : horaires habituels + jours ouverts chaque semaine, puis un calendrier où un clic ouvre ou ferme
     * un jour ; le jour choisi montre ses réservations et peut avoir d'autres horaires. Fonctionne sans JavaScript.
     */
    private function availability(Request $r, \DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');
        // Jusqu'où les élèves peuvent réserver : à partir de la date d'ouverture des séances si elle est encore à venir
        $from = max($today, (string)($this->offer['lessons_from'] ?? ''));
        $last = (new \DateTimeImmutable($from, $now->getTimezone()))->modify('+' . (int)$this->offer['booking']['horizon_days'] . ' days')->format('Y-m-d');
        if ($r->method !== 'POST') return $this->availabilityPage($r, $now, $today, $last);

        $action = isset($r->post['toggle']) ? 'toggle' : (string)($r->post['action'] ?? '');
        if ($action === 'block_preview' || $action === 'block_confirm') {
            $form = array_map(fn($k) => trim((string)($r->post[$k] ?? '')), ['from_date' => 'from_date', 'from_time' => 'from_time', 'to_date' => 'to_date', 'to_time' => 'to_time', 'note' => 'note']);
            $form['note'] = mb_substr($form['note'], 0, 80);
            try {
                [$start, $end] = $this->flights->period($form['from_date'], $form['from_time'], $form['to_date'], $form['to_time'], $now);
            } catch (\InvalidArgumentException $e) {
                return $this->availabilityPage($r, $now, $today, $last, ['block' => $e->getMessage()], null, ['blockForm' => $form]);
            }
            if ($action === 'block_preview') {
                return $this->availabilityPage($r, $now, $today, $last, [], null, ['blockForm' => $form, 'preview' => $this->flights->affected($start, $end, $now)]);
            }
            $res = $this->flights->block($start, $end, $form['note'], $now);
            $names = implode(', ', array_map(fn($b) => "{$b['first']} {$b['last']} ({$b['start']})", $res['cancelled'])) ?: 'no session';
            $this->audit->log('flight', "Flight $start → $end" . ($form['note'] !== '' ? " ({$form['note']})" : '') . ": sessions cancelled: $names" . ($res['stopped'] ? ', ' . count($res['stopped']) . ' payment(s) in progress stopped' : ''), $r->ip, $now);
            return $this->redirect('admin_availability', '?' . http_build_query(['done' => 'blocked', 'n' => count($res['cancelled'])]));
        }
        if ($action === 'block_delete') {
            $ok = $this->bookings->removeBlock((string)($r->post['id'] ?? ''), $now);
            if ($ok) $this->audit->log('flight', 'Flight removed: the time is free again', $r->ip, $now);
            return $this->redirect('admin_availability', $ok ? '?done=unblocked' : '');
        }
        if ($action === 'week') {
            $from = (string)($r->post['from'] ?? '');
            $to = (string)($r->post['to'] ?? '');
            $days = array_values(array_intersect(array_map('intval', (array)($r->post['days'] ?? [])), range(1, 7)));
            try {
                $ranges = Schedule::parseRanges("$from-$to");
                if ($ranges === []) throw new \InvalidArgumentException('Say from what time to what time you work.');
            } catch (\InvalidArgumentException $e) {
                return $this->availabilityPage($r, $now, $today, $last, ['week' => $e->getMessage()]);
            }
            $this->bookings->saveWeek($ranges, $days, $today);
            $names = implode(', ', array_map(fn($d) => self::DAYS[(string)$d], $days)) ?: 'no day';
            $this->audit->log('availability', "Usual week: {$ranges[0]}, $names", $r->ip, $now);
            return $this->redirect('admin_availability', '?done=week');
        }

        $date = (string)($r->post['toggle'] ?? $r->post['date'] ?? '');
        if (!Schedule::validDate($date) || $date < $today || $date > $last) {
            return $this->availabilityPage($r, $now, $today, $last, ['day' => 'This day cannot be changed (past, or beyond the bookable period).']);
        }
        // Back to the same month, the pop-up closed; the day's tile flashes (changed)
        $back = fn(string $done) => $this->redirect('admin_availability', '?' . http_build_query(['month' => substr($date, 0, 7), 'done' => $done, 'changed' => $date]));
        if ($action === 'toggle') {
            $open = $this->bookings->toggleDay($date);
            $this->audit->log('availability', "$date " . ($open ? 'open' : 'closed'), $r->ip, $now);
            return $back($open ? 'opened' : 'closed');
        }
        if ($action === 'hours' || $action === 'reset' || $action === 'close') {
            $weekly = $this->bookings->rules()['weekly'][(new \DateTimeImmutable($date, $now->getTimezone()))->format('N')] ?? [];
            try {
                $ranges = match ($action) {
                    'reset' => $weekly,
                    'close' => [],
                    default => Schedule::parseRanges(isset($r->post['from']) ? self::frames($r->post) : (string)($r->post['ranges'] ?? '')),
                };
            } catch (\InvalidArgumentException $e) {
                return $this->availabilityPage($r, $now, $today, $last, ['day' => $e->getMessage()], $date);
            }
            $this->bookings->setDayHours($date, $ranges);
            $this->audit->log('availability', "$date: " . ($ranges === [] ? 'closed' : implode(', ', $ranges)), $r->ip, $now);
            return $back($action);
        }
        return $this->redirect('admin_availability');
    }

    /** Time frames of the day editor (from[] / to[], « 09:00 ») => « 09:00-12:00, 15:00-22:00 » for Schedule::parseRanges. Empty rows are skipped. */
    private static function frames(array $post): string
    {
        $from = array_values((array)($post['from'] ?? []));
        $to = array_values((array)($post['to'] ?? []));
        $parts = [];
        foreach ($from as $i => $a) {
            $a = trim((string)$a);
            $b = trim((string)($to[$i] ?? ''));
            if ($a === '' && $b === '') continue;
            if ($a === '' || $b === '') throw new \InvalidArgumentException('Each time frame needs a start and an end time.');
            $parts[] = "$a-$b";
        }
        return implode(', ', $parts);
    }

    private function availabilityPage(Request $r, \DateTimeImmutable $now, string $today, string $last, array $errors = [], ?string $day = null, array $extra = []): array
    {
        $rules = $this->bookings->rules();
        $default = $this->bookings->defaultRanges();
        $day ??= (string)($r->query['day'] ?? '');
        if (!Schedule::validDate($day) || $day < $today || $day > $last) $day = null;
        $month = (string)($r->query['month'] ?? substr($day ?? $today, 0, 7));
        if (!preg_match('/^\d{4}-\d{2}$/', $month) || $month < substr($today, 0, 7) || $month > substr($last, 0, 7)) $month = substr($today, 0, 7);
        $first = new \DateTimeImmutable("$month-01", $now->getTimezone());

        $booked = [];
        foreach ($this->bookings->upcoming($now) as $b) $booked[substr($b['start'], 0, 10)][] = $b;
        $rangesOn = fn(string $date) => array_key_exists($date, $rules['exceptions'])
            ? $rules['exceptions'][$date]
            : ($rules['weekly'][(new \DateTimeImmutable($date, $now->getTimezone()))->format('N')] ?? []);
        $blocks = $this->bookings->blocks();
        $flightOn = fn(string $date) => array_values(array_filter($blocks, fn($k) => substr($k['start'], 0, 10) <= $date && $k['end'] > "{$date}T00:00"));
        $cells = [];
        for ($d = $first; $d->format('Y-m') === $month; $d = $d->modify('+1 day')) {
            $date = $d->format('Y-m-d');
            $ranges = $rangesOn($date);
            $cells[] = ['date' => $date, 'd' => (int)$d->format('j'), 'ranges' => $ranges, 'exception' => array_key_exists($date, $rules['exceptions']),
                'editable' => $date >= $today && $date <= $last, 'today' => $date === $today, 'booked' => count($booked[$date] ?? []), 'flight' => $flightOn($date) !== []];
        }
        $prev = $first->modify('-1 month')->format('Y-m');
        $next = $first->modify('+1 month')->format('Y-m');
        return $this->render('availability', array_replace([
            'default' => $default,
            'openDays' => array_values(array_filter(range(1, 7), fn($n) => ($rules['weekly'][(string)$n] ?? []) !== [])),
            'month' => $month, 'monthStart' => $first, 'cells' => $cells, 'lead' => (int)$first->format('N') - 1,
            'prev' => $prev >= substr($today, 0, 7) ? $prev : null, 'next' => $next <= substr($last, 0, 7) ? $next : null,
            'day' => $day, 'dayRanges' => $day ? $rangesOn($day) : [], 'dayException' => $day !== null && array_key_exists($day, $rules['exceptions']),
            'dayBookings' => $day ? ($booked[$day] ?? []) : [],
            'changed' => $changed = Schedule::validDate((string)($r->query['changed'] ?? '')) ? (string)$r->query['changed'] : null,
            'changedBooked' => $changed ? count($booked[$changed] ?? []) : 0,
            'dayFlights' => $day ? $flightOn($day) : [],
            'blocks' => array_filter($blocks, fn($k) => $k['end'] > $now->format('Y-m-d\TH:i')),
            'blockForm' => ['from_date' => $today, 'from_time' => '', 'to_date' => $today, 'to_time' => '', 'note' => ''],
            'preview' => null,
            'cancelledCount' => (int)($r->query['n'] ?? 0),
            'errors' => $errors, 'done' => $r->query['done'] ?? null,
        ], $extra), $errors ? 422 : 200);
    }

    private function messagesPage(Request $r, \DateTimeImmutable $now): array
    {
        $email = mb_strtolower(trim((string)($r->post['email'] ?? $r->query['email'] ?? '')));
        if ($r->method === 'POST' && $email !== '') {
            $text = (string)($r->post['text'] ?? '');
            try {
                $this->messages->post($email, 'nicolas', $text, $now);
            } catch (\InvalidArgumentException) {
                return $this->redirect('admin_messages', '?email=' . rawurlencode($email) . '&done=invalid');
            }
            $last = $this->bookings->forEmail($email)[0] ?? $this->payments->ordersFor($email)[0] ?? null;
            $this->notices->messageToStudent($email, 'en', $text);   // site in English only
            $this->audit->log('message', $email, $r->ip, $now);
            return $this->redirect('admin_messages', '?email=' . rawurlencode($email) . '&done=sent');
        }
        $threads = $this->messages->threads();
        $names = [];
        foreach ($threads as $t) {
            $last = $this->bookings->forEmail($t['email'])[0] ?? $this->payments->ordersFor($t['email'])[0] ?? null;
            $names[$t['email']] = $last ? $last['first'] . ' ' . $last['last'] : $t['email'];
        }
        $thread = $email !== '' ? $this->messages->thread($email) : [];
        if ($email !== '') $this->messages->markRead($email, 'nicolas', $now);
        return $this->render('messages', ['threads' => $threads, 'names' => $names, 'email' => $email, 'thread' => $thread, 'done' => $r->query['done'] ?? null]);
    }

    /** Avis : publier ceux en attente, refuser ou retirer (l'auteur reçoit la raison quand elle est donnée). */
    private function reviewsPage(Request $r, \DateTimeImmutable $now): array
    {
        if ($r->method === 'POST') {
            $id = (string)($r->post['id'] ?? '');
            $action = (string)($r->post['action'] ?? '');
            if ($action === 'publish' && $this->reviews->publish($id, $now)) {
                $this->audit->log('review_publish', $id, $r->ip, $now);
                return $this->redirect('admin_reviews', '?done=published');
            }
            if ($action === 'remove' && ($gone = $this->reviews->remove($id)) !== null) {
                $reason = trim(mb_substr((string)($r->post['reason'] ?? ''), 0, 500));
                if ($reason !== '') $this->notices->reviewRejected($gone, $reason);
                $this->audit->log('review_remove', $id, $r->ip, $now);
                return $this->redirect('admin_reviews', '?done=' . ($reason !== '' ? 'removed_told' : 'removed'));
            }
            return $this->redirect('admin_reviews');
        }
        $all = array_map(fn($x) => $x + ['verified' => $this->bookings->hadSession($x['email'], $now)], $this->reviews->all());
        return $this->render('reviews', ['pending' => array_values(array_filter($all, fn($x) => $x['status'] === 'pending')),
            'published' => array_values(array_filter($all, fn($x) => $x['status'] === 'published')), 'done' => $r->query['done'] ?? null]);
    }

    /** Newsletter : écrire, s'envoyer un essai, envoyer aux abonnés (ceux qui ont coché la case dans leur compte). */
    private function newsletterPage(Request $r, \DateTimeImmutable $now): array
    {
        $subs = $this->accounts->subscribers();
        $form = ['subject' => (string)($r->post['subject'] ?? ''), 'body' => (string)($r->post['body'] ?? '')];
        $page = fn(array $extra = [], int $status = 200) => $this->render('newsletter', $extra + ['subscribers' => $subs, 'sent' => $this->newsletters->all(),
            'form' => $form, 'note' => null, 'done' => $r->query['done'] ?? null, 'n' => (int)($r->query['n'] ?? 0)], $status);
        $action = $r->method === 'POST' ? (string)($r->post['action'] ?? '') : '';
        if ($action === '') return $page();
        if ($action === 'resume') {
            $id = (string)($r->post['id'] ?? '');
            $n = $this->newsletters->find($id);
            if ($n === null || $n['done'] !== null) return $this->redirect('admin_newsletter');
            return $this->redirect('admin_newsletter', '?done=sent&n=' . $this->sendNewsletter($id, $n, $subs, $now, $r));
        }
        try {
            [$subject, $body] = Newsletters::check($form['subject'], $form['body']);
        } catch (\InvalidArgumentException $e) {
            return $page(['note' => ['error', $e->getMessage() === 'subject' ? 'Write a subject (up to ' . Newsletters::SUBJECT_MAX . ' characters).' : 'Write the message.']], 422);
        }
        if ($action === 'test') {
            $ok = $this->notices->newsletter($this->v->config['notify_email'], $subject, $body, null);
            return $page(['note' => $ok ? ['success', 'Test sent to your own address. Check it, then send it to your subscribers.'] : ['error', 'The test could not be sent.']]);
        }
        if ($action !== 'send') return $page();
        if ($subs === []) return $page(['note' => ['error', 'Nobody has subscribed yet: nothing was sent.']], 422);
        $id = $this->newsletters->create($subject, $body, $now);
        return $this->redirect('admin_newsletter', '?done=sent&n=' . $this->sendNewsletter($id, $this->newsletters->find($id), $subs, $now, $r));
    }

    /** Envoie à chaque abonné pas encore servi par cet envoi (réservé sous verrou d'abord). Renvoie le nombre d'e-mails partis. */
    private function sendNewsletter(string $id, array $n, array $subs, \DateTimeImmutable $now, Request $r): int
    {
        if (function_exists('set_time_limit')) @set_time_limit(300);
        $count = 0;
        foreach ($subs as $email => $a) {
            if (!$this->newsletters->claim($id, (string)$email, $now)) continue;
            if ($this->notices->newsletter((string)$email, $n['subject'], $n['body'], (string)$a['news_token'])) $count++;
        }
        $this->newsletters->finish($id, $now);
        $this->audit->log('newsletter', "« {$n['subject']} » sent to $count subscriber(s)", $r->ip, $now);
        return $count;
    }

    private function render(string $template, array $data, int $status = 200): array
    {
        $data += ['csrf' => $this->auth->csrf()];
        $pending = $template === 'login' ? 0 : count(array_filter($this->reviews->all(), fn($x) => $x['status'] === 'pending'));
        $body = $this->v->render('admin/layout', ['content' => $this->v->render("admin/$template", $data), 'template' => $template, 'csrf' => $data['csrf'], 'pendingReviews' => $pending]);
        return [$status, App::securityHeaders() + self::privateHeaders() + ['Content-Type' => 'text/html; charset=UTF-8'], $body];
    }

    private function redirect(string $page, string $suffix = ''): array
    {
        return [303, App::securityHeaders() + self::privateHeaders() + ['Location' => $this->v->url($page) . $suffix], ''];
    }

    private static function privateHeaders(): array
    {
        return ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow'];
    }
}
