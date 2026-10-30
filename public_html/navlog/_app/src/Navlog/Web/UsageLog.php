<?php
// =====================================================================
// Journal d'utilisation du site, pour l'admin : qui (numéro du code
// d'accès), quand, quoi (page ouverte, PDF téléchargé : avion, date du
// vol, route). Ni adresse IP, ni masses, ni nom.
// Un fichier par mois (usage-AAAA-MM.jsonl, une ligne JSON par événement),
// dans _app/var/logs ; les mois plus vieux que la durée de conservation
// sont effacés automatiquement.
// SOP Trainer a son propre journal, à côté (sop-AAAA-MM.jsonl) : page
// ouverte, chapitre lu, réponse d'entraînement, examen blanc.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class UsageLog
{
    public const ACTIONS = ['open', 'download'];
    public const SOP_ACTIONS = ['open', 'read', 'answer', 'exam'];

    /** $name : « usage » (Navlog Maker) ou « sop » (SOP Trainer), début du nom des fichiers */
    public function __construct(private readonly string $dir, private readonly int $keepMonths = 12, private readonly string $name = 'usage')
    {
    }

    /** Journal de SOP Trainer (même dossier, mêmes 12 mois). */
    public static function sop(string $dir): self
    {
        return new self($dir, 12, 'sop');
    }

    /** @param array<string, scalar|null> $details */
    public function add(string $who, string $action, array $details = [], ?\DateTimeImmutable $at = null): void
    {
        if (!in_array($action, $this->name === 'sop' ? self::SOP_ACTIONS : self::ACTIONS, true)) {
            throw new \InvalidArgumentException("Unknown action $action");
        }
        $at ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            return;                                            // le journal ne doit jamais bloquer le site
        }
        $line = json_encode(['t' => $at->format('Y-m-d\TH:i:s\Z'), 'who' => $who, 'action' => $action] + $details,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        @file_put_contents($this->file($at), $line . "\n", FILE_APPEND | LOCK_EX);
        $this->purge($at);
    }

    /**
     * Ce qu'on garde d'un téléchargement : quoi, avion, date du vol, route, code élève saisi.
     * @param array $input entrée du FlightPlanner (InputParser)
     * @return array<string, string>
     */
    public static function flightDetails(array $input, string $parts): array
    {
        $leg = static function (?array $nav): string {
            if ($nav === null) return '';
            $s = $nav['trip']['departure'] . ' → ' . $nav['trip']['arrival'];
            $alt = $nav['alternate']['arrival'] ?? '';
            return $alt !== '' ? "$s (alt $alt)" : $s;
        };
        return array_filter([
            'parts' => $parts,
            'reg' => (string)($input['registration'] ?? ''),
            'flightDate' => (string)($input['flight']['date'] ?? ''),
            'route' => implode(' / ', array_filter([$leg($input['outbound'] ?? null), $leg($input['inbound'] ?? null)])),
            'studentCode' => (string)($input['flight']['studentCode'] ?? ''),
        ], static fn($v) => $v !== '');
    }

    /**
     * Événements des derniers jours, du plus récent au plus ancien.
     * @return list<array<string, mixed>>
     */
    public function recent(int $days, int $limit = 5000, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $since = $now->modify("-$days days");
        $events = [];
        // Mois concernés, du plus récent au plus ancien
        for ($m = $now->modify('first day of this month'); $m >= $since->modify('first day of this month'); $m = $m->modify('-1 month')) {
            $file = $this->file($m);
            if (!is_file($file)) continue;
            foreach (array_reverse(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line) {
                $e = json_decode($line, true);
                if (!is_array($e) || !isset($e['t'])) continue;
                if (new \DateTimeImmutable($e['t']) < $since) continue;
                $events[] = $e;
                if (count($events) >= $limit) return $events;
            }
        }
        return $events;
    }

    /**
     * Résumé par élève : visites, téléchargements, dernière activité, dernier vol.
     * @param list<array<string, mixed>> $events du plus récent au plus ancien
     * @return list<array<string, mixed>>
     */
    public static function byStudent(array $events): array
    {
        $out = [];
        foreach ($events as $e) {
            $who = (string)$e['who'];
            $s = &$out[$who];
            $s ??= ['who' => $who, 'opens' => 0, 'navlogs' => 0, 'wb' => 0, 'last' => $e['t'], 'first' => $e['t'], 'lastFlight' => null];
            $s['first'] = $e['t'];                             // parcours du récent vers l'ancien
            if ($e['action'] === 'open') {
                $s['opens']++;
            } else {
                $parts = $e['parts'] ?? 'all';
                if ($parts === 'nav' || $parts === 'all') $s['navlogs']++;   // « standard » : fiche M&B seule
                if ($parts !== 'nav') $s['wb']++;
                $s['lastFlight'] ??= trim(($e['reg'] ?? '') . ' · ' . ($e['route'] ?? ''), ' ·');
            }
            unset($s);
        }
        $list = array_values($out);
        usort($list, static fn($a, $b) => strcmp($b['last'], $a['last']));
        return $list;
    }

    /** PDF téléchargés (navs, fiches M&B, tout, M&B standard) dans tout le journal conservé : point de départ du compteur public. */
    public function countDownloads(): int
    {
        $n = 0;
        foreach (glob("{$this->dir}/{$this->name}-*.jsonl") ?: [] as $f) {
            foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if ((json_decode($line, true)['action'] ?? '') === 'download') $n++;
            }
        }
        return $n;
    }

    private function file(\DateTimeInterface $at): string
    {
        return "{$this->dir}/{$this->name}-" . $at->format('Y-m') . '.jsonl';
    }

    private function purge(\DateTimeImmutable $now): void
    {
        $limit = "{$this->name}-" . $now->modify('first day of this month')->modify("-{$this->keepMonths} months")->format('Y-m') . '.jsonl';
        foreach (glob("{$this->dir}/{$this->name}-*.jsonl") ?: [] as $f) {
            if (strcmp(basename($f), $limit) < 0) @unlink($f);
        }
    }
}
