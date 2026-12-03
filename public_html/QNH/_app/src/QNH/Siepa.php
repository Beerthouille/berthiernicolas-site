<?php
// Vols SIEPA de Nicolas, lus dans son lien d'agenda calsiepa (secrets.php « siepa_feed », jamais dans git).
// Chaque vol ou simulateur devient une fenêtre (marge avant / après, réglables) qui ferme aussitôt la réservation.
// Rien n'est annulé ni envoyé aux élèves ici : Nicolas confirme le vol dans l'admin (Flights::block).
// Lu au plus toutes les 20 min, après la réponse (App::afterResponse) ; en cas d'échec, on garde les derniers vols connus.
declare(strict_types=1);

namespace QNH;

final class Siepa
{
    public const REFRESH_SECONDS = 1200;

    public function __construct(
        private readonly Store $store,
        private readonly Bookings $bookings,
        private readonly Notices $notices,
        private readonly string $url,
        private readonly \DateTimeZone $tz,
    ) {
    }

    public function enabled(): bool
    {
        return str_starts_with($this->url, 'https://');
    }

    /** @return array{fetched: ?int, error: ?string} dernière lecture (horodatage) et dernière erreur */
    public function status(): array
    {
        $d = $this->store->read('siepa');
        return ['fetched' => $d['fetched'] ?? null, 'error' => $d['error'] ?? null];
    }

    /** Relit le lien si la dernière lecture date de plus de 20 min (ou tout de suite si $force). */
    public function refresh(\DateTimeImmutable $now, bool $force = false): void
    {
        if (!$this->enabled()) return;
        $d = $this->store->read('siepa');
        $last = max((int)($d['fetched'] ?? 0), (int)($d['tried'] ?? 0));
        if (!$force && $now->getTimestamp() - $last < self::REFRESH_SECONDS) return;
        $this->store->update('siepa', function (array &$d) use ($now) { $d['tried'] = $now->getTimestamp(); });   // une seule lecture à la fois
        $ch = curl_init($this->url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === false || $code !== 200 || !str_contains((string)$body, 'BEGIN:VCALENDAR')) {
            $error = $body === false ? curl_error($ch) : "HTTP $code";
            $this->store->update('siepa', function (array &$d) use ($error) { $d['error'] = "The SIEPA calendar could not be read ($error). The last known flights are kept."; });
            return;
        }
        $this->ingest((string)$body, $now);
    }

    /** Enregistre les vols lus, puis prévient Nicolas une fois par nouvelle fenêtre qui touche des séances réservées. */
    public function ingest(string $ics, \DateTimeImmutable $now): void
    {
        $events = self::parse($ics, $this->tz);
        // calsiepa ajoute un événement « warning » quand SIEPA refuse le mot de passe enregistré : les vols ne sont plus à jour
        $warning = str_contains($ics, 'UID:warning@') ? 'calsiepa can no longer sign in to SIEPA (changed password?): connect again on calsiepa, the flights shown here may be out of date.' : null;
        $this->store->update('siepa', function (array &$d) use ($events, $now, $warning) {
            $d['events'] = $events;
            $d['fetched'] = $now->getTimestamp();
            $d['error'] = $warning;
        });
        $notified = $this->store->read('siepa')['notified'] ?? [];
        $confirmed = array_column($this->bookings->blocks(), 'siepa');
        foreach ($this->windows($now) as $w) {
            if (in_array($w['key'], $notified, true) || in_array($w['key'], $confirmed, true)) continue;
            $touched = $this->bookings->overlapping($w['start'], $w['end'], $now);
            if ($touched === []) continue;
            $this->notices->flightPending($w, $touched);
            $notified[] = $w['key'];
        }
        $this->store->update('siepa', function (array &$d) use ($notified) { $d['notified'] = array_slice(array_values(array_unique($notified)), -200); });
    }

    /** Fenêtres à venir (marges comprises, fusionnées si elles se touchent), « AAAA-MM-JJTHH:MM » heure de Paris. */
    public function windows(\DateTimeImmutable $now): array
    {
        return self::windowsFrom($this->store->read('siepa')['events'] ?? [], $this->bookings->flightMargins(), $now, $this->tz);
    }

    /**
     * @param list<array{start: string, end: string, summary: string}> $events
     * @return list<array{key: string, start: string, end: string, flights: list<array>, note: string}>
     */
    public static function windowsFrom(array $events, array $margins, \DateTimeImmutable $now, \DateTimeZone $tz): array
    {
        [$before, $after] = $margins;
        $nowText = $now->setTimezone($tz)->format('Y-m-d\TH:i');
        $out = [];
        usort($events, fn($a, $b) => strcmp($a['start'], $b['start']));
        foreach ($events as $e) {
            $start = (new \DateTimeImmutable($e['start'], $tz))->modify("-$before minutes")->format('Y-m-d\TH:i');
            $end = (new \DateTimeImmutable($e['end'], $tz))->modify("+$after minutes")->format('Y-m-d\TH:i');
            if ($end <= $nowText) continue;
            $last = count($out) - 1;
            if ($last >= 0 && $start <= $out[$last]['end']) {
                $out[$last]['end'] = max($out[$last]['end'], $end);
                $out[$last]['flights'][] = $e;
            } else {
                $out[] = ['start' => $start, 'end' => $end, 'flights' => [$e]];
            }
        }
        foreach ($out as &$w) {
            $w['key'] = substr(sha1($w['start'] . '|' . $w['end']), 0, 12);
            $w['note'] = implode(', ', array_map(fn($f) => trim(substr($f['start'], 11) . '–' . substr($f['end'], 11) . ' ' . $f['summary']), $w['flights']));
        }
        return $out;
    }

    /**
     * Les événements d'un fichier .ics (heures UTC « 20261126T080000Z »), en heure de Paris.
     * @return list<array{uid: string, start: string, end: string, summary: string}>
     */
    public static function parse(string $ics, \DateTimeZone $tz): array
    {
        $ics = preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $ics));   // lignes repliées
        $out = [];
        foreach (preg_split('/^BEGIN:VEVENT$/m', $ics) as $i => $block) {
            if ($i === 0) continue;
            $field = fn(string $name) => preg_match('/^' . $name . '(?:;[^:]*)?:(.*)$/m', $block, $m) ? trim($m[1]) : '';
            $start = self::time($field('DTSTART'), $tz);
            $end = self::time($field('DTEND'), $tz);
            if ($start === null || $end === null || $end <= $start) continue;
            $summary = str_replace(['\\,', '\\;', '\\n', '\\\\'], [',', ';', ' ', '\\'], $field('SUMMARY'));
            $out[] = ['uid' => $field('UID'), 'start' => $start, 'end' => $end, 'summary' => trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $summary))];
        }
        return $out;
    }

    private static function time(string $v, \DateTimeZone $tz): ?string
    {
        if (!preg_match('/^(\d{8})T(\d{4})\d{2}Z$/', $v, $m)) return null;
        return \DateTimeImmutable::createFromFormat('!Ymd\THi', $m[1] . 'T' . $m[2], new \DateTimeZone('UTC'))->setTimezone($tz)->format('Y-m-d\TH:i');
    }
}
