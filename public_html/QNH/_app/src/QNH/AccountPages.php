<?php
// Espace élève : connexion par code e-mail, séances (annuler, déplacer), heures de pack, paiements, messages.
// Chaque action vérifie que la réservation appartient bien à l'adresse connectée.
declare(strict_types=1);

namespace QNH;

final class AccountPages
{
    public function __construct(
        private readonly View $v,
        private readonly Bookings $bookings,
        private readonly Payments $payments,
        private readonly Messages $messages,
        private readonly Notices $notices,
        private readonly StudentAuth $auth,
        private readonly \Closure $clock,
        private readonly \Closure $render,     // (View, template, data, status, headers) => réponse
        private readonly Flights $flights,
        private readonly Accounts $accounts,
    ) {
    }

    /** Adresse de retour acceptée seulement si elle reste sur ce site (« /QNH/reserver?… »), jamais vers un autre. */
    private function safeNext(string $next): string
    {
        $base = $this->v->base . '/';
        return str_starts_with($next, $base) && !str_contains($next, '//') && !str_contains($next, '\\') && !preg_match('/[\x00-\x1f\x7f]/', $next) && strlen($next) <= 500 ? $next : '';
    }

    /** Après connexion : compléter le compte si besoin, sinon revenir où l'élève allait (ou son espace). */
    /** Lien de vérification de l'adresse (seulement si elle ne l'est pas encore ; une fois par minute au plus). */
    private function sendVerify(string $email, string $next, int $now): void
    {
        $token = $this->accounts->issueVerify($email, $now);
        if ($token === null) return;
        $q = ['e' => $email, 't' => $token] + ($next !== '' ? ['next' => $next] : []);
        $this->notices->verifyEmail($email, $this->v->absolute('account_verify') . '?' . http_build_query($q));
    }

    /** Clic sur le lien de l'e-mail (connecté ou non, sur n'importe quel appareil) : retour à la réservation commencée. */
    private function verify(Request $r, \DateTimeImmutable $now): array
    {
        $next = $this->safeNext((string)($r->query['next'] ?? ''));
        $ok = $this->accounts->checkVerify((string)($r->query['e'] ?? ''), (string)($r->query['t'] ?? ''), $now->getTimestamp());
        if ($ok && $next !== '') return [303, App::securityHeaders() + ['Cache-Control' => 'no-store', 'Location' => $next], ''];
        return $this->redirect('account', '?done=' . ($ok ? 'verified' : 'verify_invalid'));
    }

    private function afterSignIn(string $next): array
    {
        $email = (string)$this->auth->current((($this->clock)())->getTimestamp());
        if (!$this->accounts->complete($email)) return $this->redirect('account_profile', $next !== '' ? '?' . http_build_query(['next' => $next]) : '');
        return $next !== '' ? [303, App::securityHeaders() + ['Cache-Control' => 'no-store', 'Location' => $next], ''] : $this->redirect('account');
    }

    /**
     * « Mon compte » : nom, adresse postale, mot de passe. Obligatoire la première fois (avant de réserver).
     * Nouveau mot de passe : l'ancien est demandé, sauf si l'élève vient de se connecter par code (mot de passe oublié).
     */
    private function profile(Request $r, string $email, \DateTimeImmutable $now, string $next): array
    {
        $account = $this->accounts->find($email);
        $first = $account === null || !is_string($account['password_hash'] ?? null);
        $known = $this->bookings->forEmail($email)[0] ?? $this->payments->ordersFor($email)[0] ?? null;   // élève d'avant les comptes
        $form = ['news_on' => isset($account['news'])] + ($account ?? []) + ['first' => $known['first'] ?? '', 'last' => $known['last'] ?? '', 'line1' => '', 'line2' => '', 'postcode' => '', 'city' => '', 'country' => ''];
        $data = ['email' => $email, 'first' => $first, 'form' => $form, 'errors' => [], 'next' => $next, 'needCurrent' => !$first && $this->auth->via() === 'password',
            'done' => (string)($r->query['done'] ?? ''), 'csrf' => $this->auth->csrf()];
        if ($r->method !== 'POST' || ($r->post['action'] ?? '') !== 'profile') return $this->page('account/profile', $data);

        $newPassword = (string)($r->post['password'] ?? '');
        [$clean, $errors] = Accounts::validate($r->post, $first || $newPassword !== '');
        if (!$first && $newPassword !== '' && $data['needCurrent'] && !$this->accounts->verify($email, (string)($r->post['current'] ?? ''))) $errors['current'] = 'current';
        if ($errors) return $this->page('account/profile', ['form' => ['news_on' => isset($r->post['news'])] + $clean + $form, 'errors' => $errors] + $data, 422);
        $this->accounts->save($email, $clean, $now, Tracker::vid($r));
        // Actualités : la preuve de l'accord est le texte exact de la case cochée
        $this->accounts->setNews($email, isset($r->post['news']), $now, isset($r->post['news']) ? strip_tags($this->v->t('account.f.news')) : 'account details');
        if ($next !== '') return [303, App::securityHeaders() + ['Cache-Control' => 'no-store', 'Location' => $next], ''];
        return $this->redirect($first ? 'account' : 'account_profile', '?done=' . ($first ? 'welcome' : 'profile'));
    }

    public function handle(string $page, Request $r): array
    {
        $now = ($this->clock)();
        $email = $this->auth->current($now->getTimestamp());
        $post = $r->method === 'POST';
        $action = (string)($r->post['action'] ?? '');

        if ($post && !$r->sameOrigin()) return $this->redirect('account');
        if ($page === 'account_flight') return $this->flight($r, $now);   // lien signé de l'e-mail : pas besoin d'être connecté
        if ($page === 'account_verify') return $this->verify($r, $now);   // idem : lien de vérification de l'adresse

        // ---------- Pas connecté : e-mail + mot de passe, ou code par e-mail (première fois, mot de passe oublié) ----------
        // « next » : page où revenir ensuite (réservation commencée, achat d'heures), seulement une adresse de ce site.
        $next = $this->safeNext((string)($r->post['next'] ?? $r->query['next'] ?? ''));
        if ($email === null) {
            if ($page !== 'account') return $this->redirect('account');
            $login = fn(string $step, ?string $error, string $mail, int $status = 200) => $this->page('account/login', ['step' => $step, 'error' => $error, 'email' => $mail, 'next' => $next,
                'reset' => isset($r->query['reset']), 'done' => (string)($r->query['done'] ?? ''), 'news' => isset($r->post['news'])], $status);
            $mail = (string)($r->post['email'] ?? '');
            if ($post && $action === 'signup') {
                // Inscription : compte et connexion tout de suite ; l'adresse se vérifie par lien, seulement exigé pour réserver
                $res = $this->auth->signup($mail, (string)($r->post['password'] ?? ''), $r->ip, $now->getTimestamp(), Tracker::vid($r));
                if ($res !== 'ok') return $login('signup', $res, $mail, $res === 'limited' ? 429 : 422);
                if (isset($r->post['news'])) $this->accounts->setNews(mb_strtolower(trim($mail)), true, $now, strip_tags($this->v->t('account.f.news')));
                $this->sendVerify(mb_strtolower(trim($mail)), $next, $now->getTimestamp());
                return $this->afterSignIn($next);
            }
            if ($post && $action === 'password') {
                $res = $this->auth->loginPassword($mail, (string)($r->post['password'] ?? ''), $r->ip, $now->getTimestamp());
                if ($res === 'ok') return $this->afterSignIn($next);
                return $login('password', $res, $mail, $res === 'limited' ? 429 : 401);
            }
            if ($post && $action === 'request') {
                $res = $this->auth->requestCode($mail, $this->v->lang, $r->ip, $now->getTimestamp());
                if ($res !== 'sent') return $login('email', $res, $mail, 422);
                return $login('code', null, (string)$this->auth->pending());
            }
            if ($post && $action === 'login') {
                $res = $this->auth->login((string)($r->post['code'] ?? ''), $now->getTimestamp());
                if ($res === 'ok') return $this->afterSignIn($next);
                return $login($res === 'wrong' ? 'code' : 'email', $res, $this->auth->pending() ?? '', 422);
            }
            if ($post && $action === 'restart') $this->auth->restart();
            $pending = $post && $action === 'restart' ? null : $this->auth->pending();
            $step = $pending ? 'code' : ($post && $action === 'restart' || isset($r->query['code']) ? 'email' : (isset($r->query['signup']) ? 'signup' : 'password'));
            return $login($step, null, $pending ?? '');
        }

        // ---------- Connecté ----------
        if ($post && !$this->auth->csrfOk($r->post['_csrf'] ?? null)) return $this->redirect('account', '?done=expired');
        if ($post && $action === 'logout') {
            $this->auth->logout();
            return $this->redirect('account');
        }
        if ($post && $action === 'resend_verify') {
            $this->sendVerify($email, $next, $now->getTimestamp());
            return $next !== '' ? [303, App::securityHeaders() + ['Cache-Control' => 'no-store', 'Location' => $next . (str_contains($next, '?') ? '&' : '?') . 'verify=sent'], ''] : $this->redirect('account', '?done=verify_sent');
        }
        // Compte à compléter (nom, adresse, mot de passe) avant tout le reste
        if ($page === 'account_profile' || !$this->accounts->complete($email)) return $this->profile($r, $email, $now, $next);

        if ($page === 'account_move') return $this->move($r, $email, $now);
        if ($page === 'account_receipt') return $this->receipt($r, $email);

        if ($post) {
            switch ($action) {
                case 'cancel':
                    $b = $this->owned((string)($r->post['id'] ?? ''), $email);
                    if ($b === null || !$this->bookings->changeable($b, $now)) return $this->redirect('account', '?done=too_late');
                    $before = $this->bookings->cancel($b['id'], 'student', $now);
                    if ($before === null) return $this->redirect('account', '?done=too_late');
                    $refund = $this->payments->afterCancel($before, $now);
                    $this->notices->cancelled($before, $refund);
                    return $this->redirect('account', '?done=cancelled_' . $refund);
                case 'message':
                    try {
                        $this->messages->post($email, 'student', (string)($r->post['text'] ?? ''), $now);
                    } catch (\InvalidArgumentException) {
                        return $this->redirect('account', '?done=message_invalid#messages');
                    }
                    $this->notices->messageToNicolas($email, $this->name($email), (string)$r->post['text']);
                    return $this->redirect('account', '?done=message_sent#messages');
            }
        }
        return $this->dashboard($email, $now, (string)($r->query['done'] ?? ''));
    }

    private function dashboard(string $email, \DateTimeImmutable $now, string $done): array
    {
        $upcoming = $past = $pending = [];
        foreach ($this->bookings->forEmail($email) as $b) {
            $end = (new \DateTimeImmutable($b['start'], $now->getTimezone()))->modify("+{$b['minutes']} minutes");
            if ($b['status'] === 'held') { if (Bookings::isActive($b, $now)) $pending[] = $b; continue; }
            if (in_array($b['status'], ['confirmed', 'conflict'], true) && $end > $now) $upcoming[] = $b;
            else $past[] = $b;
        }
        usort($upcoming, fn($a, $b) => strcmp($a['start'], $b['start']));
        $unread = $this->messages->unread($email, 'student');
        $this->messages->markRead($email, 'student', $now);
        return $this->page('account/dashboard', [
            'email' => $email,
            'first' => explode(' ', $this->name($email))[0],
            'upcoming' => $upcoming,
            'pending' => $pending,
            'past' => array_slice($past, 0, 20),
            'balance' => $this->payments->credits()->balance($email),
            'history' => array_slice($this->payments->credits()->history($email), 0, 20),
            'orders' => $this->payments->ordersFor($email),
            'thread' => $this->messages->thread($email),
            'unread' => $unread,
            'done' => $done,
            'now' => $now,
            'changeable' => fn(array $b) => $this->bookings->changeable($b, $now),
            'flightLink' => fn(array $b, string $action) => $this->v->url('account_flight') . $this->flights->query($b, $action, ''),
            'csrf' => $this->auth->csrf(),
        ]);
    }

    private function move(Request $r, string $email, \DateTimeImmutable $now): array
    {
        $b = $this->owned((string)($r->post['id'] ?? $r->query['id'] ?? ''), $email);
        if ($b === null || !$this->bookings->changeable($b, $now)) return $this->redirect('account', '?done=too_late');
        $error = null;
        $date = (string)($r->query['day'] ?? '');
        if ($r->method === 'POST') {
            [$date, $time] = array_pad(explode('|', (string)($r->post['slot'] ?? ''), 2), 2, '');
            $from = $b['start'];
            $res = $this->bookings->move($b['id'], $date, $time, $now);
            if ($res === 'moved') {
                $this->notices->moved($this->bookings->find($b['id']), $from);
                return $this->redirect('account', '?done=moved');
            }
            $error = $res;
        }
        $slots = $this->bookings->slotsToMove($b, $now);
        $day = isset($slots[$date]) ? $date : (string)array_key_first($slots);   // jour demandé (ou celui du créneau refusé), sinon le premier libre
        return $this->page('account/move', ['booking' => $b, 'slots' => $slots, 'day' => $day, 'error' => $error, 'csrf' => $this->auth->csrf()], $error ? 422 : 200);
    }

    /** Reçu imprimable d'un paiement (séance par carte ou pack). */
    private function receipt(Request $r, string $email): array
    {
        $id = (string)($r->query['id'] ?? '');
        $b = $this->owned($id, $email);
        if ($b !== null && ($b['payment']['method'] ?? null) === 'card') {
            return $this->page('account/receipt', ['item' => $b, 'kind' => 'booking', 'address' => Accounts::address($this->accounts->find($email))]);
        }
        foreach ($this->payments->ordersFor($email) as $o) {
            if ($o['id'] === $id) return $this->page('account/receipt', ['item' => $o, 'kind' => 'pack', 'address' => Accounts::address($this->accounts->find($email))]);
        }
        return $this->redirect('account');
    }

    private function owned(string $id, string $email): ?array
    {
        $b = $this->bookings->find($id);
        return $b !== null && $b['email'] === $email ? $b : null;
    }

    /** Prénom et nom tirés de la dernière réservation ou commande. */
    private function name(string $email): string
    {
        $b = $this->accounts->find($email) ?? $this->bookings->forEmail($email)[0] ?? $this->payments->ordersFor($email)[0] ?? null;
        return $b ? trim($b['first'] . ' ' . $b['last']) : $email;
    }

    /**
     * Séance annulée par un vol (lien signé de l'e-mail ou de l'espace) : ouvrir le lien montre la proposition,
     * seul le bouton agit. a=rebook : réserver le créneau proposé ; a=refund : rembourser la carte au lieu du crédit.
     */
    private function flight(Request $r, \DateTimeImmutable $now): array
    {
        $src = $r->method === 'POST' ? $r->post : $r->query;
        $id = (string)($src['b'] ?? '');
        $action = (string)($src['a'] ?? '');
        $slot = (string)($src['slot'] ?? '');
        $token = (string)($src['t'] ?? '');
        $b = $this->bookings->find($id);
        if ($b === null || ($b['cancelled']['by'] ?? null) !== 'flight' || !$this->flights->validLink($id, $action, $slot, $token)) {
            return $this->page('account/flight', ['b' => null, 'result' => 'invalid'], 404);
        }
        $data = ['b' => $b, 'action' => $action, 'slot' => $slot, 'token' => $token, 'result' => null, 'new' => null, 'others' => []];
        $others = fn() => array_values(array_filter($this->flights->suggestions($b, $now, 4), fn($s) => $s['start'] !== $slot));
        if ($r->method === 'POST') {
            if ($action === 'rebook') [$data['result'], $data['new']] = $this->flights->rebook($id, $slot, $now);
            else $data['result'] = $this->flights->refund($id, $now);
            if ($data['result'] === 'taken') $data['others'] = $others();
            return $this->page('account/flight', ['b' => $this->bookings->find($id)] + $data, in_array($data['result'], ['confirmed', 'refunded'], true) ? 200 : 409);
        }
        $state = $b['flight']['state'] ?? '';
        if (!in_array($state, $action === 'refund' ? ['credited'] : ['credited', 'free'], true)) {
            $data['result'] = 'gone';
            if ($state === 'rebooked') $data['new'] = $this->bookings->find((string)($b['flight']['rebooked_as'] ?? ''));
        } elseif ($action === 'rebook' && !in_array(substr($slot, 11), $this->bookings->freeSlots($b['type'], (int)$b['hours'], $now)[substr($slot, 0, 10)] ?? [], true)) {
            $data['result'] = 'taken';
            $data['others'] = $others();
        }
        return $this->page('account/flight', $data);
    }

    private function page(string $template, array $data, int $status = 200): array
    {
        return ($this->render)($this->v, $template, $data, $status, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    private function redirect(string $page, string $suffix = ''): array
    {
        return [303, App::securityHeaders() + ['Cache-Control' => 'no-store', 'Location' => $this->v->url($page) . $suffix], ''];
    }
}
