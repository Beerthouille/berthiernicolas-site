<?php
// =====================================================================
// Mise à jour des calendriers, sans tâche planifiée : quand une application
// de calendrier demande un lien, ce calendrier est relu chez SIEPA s'il a passé
// son délai (vols 20 min, cours 2 h), avec une connexion neuve à chaque fois (reprise si SIEPA
// coupe la session en cours de lecture). En cas d'erreur l'ancien calendrier
// reste servi ; si SIEPA refuse le mot de passe, un seul essai par jour, pour
// ne pas bloquer le compte sans s'arrêter pour de bon sur un refus passager.
// Aucune connexion à SIEPA de 23 h à 6 h (heure d'Espagne) : le calendrier connu reste servi.
// =====================================================================
declare(strict_types=1);

namespace Calsiepa;

final class Sync
{
    public const REFRESH_SECONDS = ['flights' => 1200, 'classes' => 7200];
    private const REJECTED_RETRY_SECONDS = 86400;
    private const LOGIN_ATTEMPTS = 3;
    private const KEEP_SECONDS = 400 * 86400;

    /**
     * @param \Closure(): SiepaClient $newClient
     * @param ?\Closure(): \DateTimeImmutable $clock heure utilisée pour la pause de nuit (imposée dans les tests)
     */
    public function __construct(private readonly Accounts $accounts, private readonly \Closure $newClient, private readonly ?\Closure $clock = null)
    {
    }

    public static function isNight(\DateTimeImmutable $now): bool
    {
        $hour = (int) $now->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('G');
        return $hour >= 23 || $hour < 6;
    }

    /** Première connexion ou reconnexion : refuse si SIEPA refuse, garde l'historique et les mêmes liens. */
    public function connect(string $oaci, string $user, string $pass): string
    {
        $token = $this->accounts->token($oaci, $user);
        $account = $this->accounts->load($token) ?? ['events' => []];
        $account = $this->withLogin($oaci, $user, $pass, fn(SiepaClient $client): array => $this->fetch($client, array_merge($account, $client->detect()), array_keys(self::REFRESH_SECONDS)));
        $this->accounts->save($token, array_merge($account, [
            'secret' => $this->accounts->encrypt($token, ['oaci' => trim($oaci), 'user' => trim($user), 'pass' => $pass]),
            'lastTried' => ['flights' => time(), 'classes' => time()],
        ]));
        return $token;
    }

    /** @param 'flights'|'classes' $kind le calendrier demandé : l'autre garde son propre délai */
    public function refreshIfStale(string $token, array $account, string $kind): array
    {
        if ($this->isWaiting($account, $kind)) {
            return $account;
        }
        $lock = fopen($this->accounts->lockFile($token), 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return $account; // déjà en cours : le calendrier actuel suffit
        }
        try {
            $account = $this->accounts->load($token) ?? $account;
            if ($this->isWaiting($account, $kind)) {
                return $account;
            }
            $account['lastTried'][$kind] = time();
            $this->accounts->save($token, $account); // même si cette requête s'interrompt, pas de nouvel essai avant le délai
            try {
                $credentials = $this->accounts->decrypt($token, $account['secret']);
                $current = $account;
                $account = $this->withLogin($credentials['oaci'], $credentials['user'], $credentials['pass'], fn(SiepaClient $client): array => $this->fetch($client, $current, [$kind]));
            } catch (SiepaRejected $e) {
                $account['status'] = 'rejected';
                $account['error'] = $e->getMessage();
            } catch (\RuntimeException $e) { // SIEPA injoignable, session perdue, déchiffrement : l'ancien calendrier reste servi
                $account['error'] = $e->getMessage();
            }
            $this->accounts->save($token, $account);
            return $account;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function isWaiting(array $account, string $kind): bool
    {
        if (self::isNight($this->clock === null ? new \DateTimeImmutable() : ($this->clock)())) {
            return true;
        }
        $tried = $account['lastTried'] ?? [];
        if (($account['status'] ?? '') === 'rejected') { // une connexion refusée compte pour les deux calendriers
            return time() - max([0, ...array_values($tried)]) < self::REJECTED_RETRY_SECONDS;
        }
        return time() - ($tried[$kind] ?? 0) < self::REFRESH_SECONDS[$kind];
    }

    /** Session coupée par SIEPA en cours de route : nouvelle connexion, puis on recommence depuis le début. */
    private function withLogin(string $oaci, string $user, string $pass, \Closure $read): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $client = ($this->newClient)();
                $client->login($oaci, $user, $pass);
                return $read($client);
            } catch (SiepaSessionLost $e) {
                if ($attempt >= self::LOGIN_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    /** @return list<\DateTimeImmutable> mois en cours et suivant : la fenêtre avance seule, les mois passés restent enregistrés */
    public static function monthsToRead(\DateTimeImmutable $today): array
    {
        $first = $today->modify('first day of this month');
        return [$first, $first->modify('+1 month')];
    }

    /** Mois en cours et suivant, remplacés seulement si tout a été lu : une erreur ne vide jamais un mois. */
    private function fetch(SiepaClient $client, array $account, array $kinds): array
    {
        $fresh = array_fill_keys($kinds, []);
        $months = [];
        foreach (self::monthsToRead(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'))) as $date) {
            [$year, $month] = [(int) $date->format('Y'), (int) $date->format('n')];
            $months[] = $date->format('Y-m');
            if (in_array('flights', $kinds, true)) {
                foreach (['A', 'S'] as $tag) {
                    array_push($fresh['flights'], ...ScheduleParser::flights($client->flights($account['base'], $year, $month, $tag), $year, $month, $tag));
                }
            }
            if (in_array('classes', $kinds, true)) {
                foreach ($account['courses'] as $course) {
                    array_push($fresh['classes'], ...ScheduleParser::classes($client->classes($account['base'], $course['course'], $course['promo'], $year, $month), $year, $month));
                }
            }
        }

        $oldest = gmdate('Ymd\THis\Z', time() - self::KEEP_SECONDS);
        foreach ($fresh as $kind => $events) {
            $kept = array_filter($account['events'][$kind] ?? [], static fn(array $e): bool => !in_array($e['ym'], $months, true) && $e['end'] >= $oldest);
            $byId = [];
            foreach ([...$kept, ...$events] as $event) {
                $byId[$event['id']] = $event;
            }
            $account['events'][$kind] = array_values($byId);
        }
        $account['status'] = 'ok';
        $account['error'] = null;
        $account['lastSuccess'] = time();
        return $account;
    }
}
