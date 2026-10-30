<?php
// =====================================================================
// « My flights » : les vols d'un élève gardés sur le serveur (saisie de la
// page + dernière saisie envoyée pour les PDF), pour les rouvrir, les
// dupliquer ou retélécharger leurs PDF depuis n'importe quel appareil.
// Un fichier par élève : _app/var/data/flights/<numéro>.json.
// Effacés 12 mois après la date du vol (ou la dernière modification s'il
// n'y a pas de date) ; 200 vols au plus par élève (les plus anciens partent).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Flights
{
    public const MAX = 200;
    public const KEEP_MONTHS = 12;
    private const MAX_DRAFT = 80_000;
    private const MAX_PAYLOAD = 150_000;

    private string $dir;

    public function __construct(string $varDir)
    {
        $this->dir = $varDir . '/data/flights';
    }

    /** Liste (sans le détail de la saisie), vols les plus récents d'abord. */
    public function list(string $student, ?\DateTimeImmutable $now = null): array
    {
        $list = $this->transaction($student, fn(array $l) => $this->purge($l, $now));
        usort($list, static fn($a, $b) => [$b['date'], $b['updated']] <=> [$a['date'], $a['updated']]);
        return array_map(static fn($f) => array_intersect_key($f, array_flip(['id', 'date', 'reg', 'route', 'updated'])) + ['pdf' => isset($f['payload'])], $list);
    }

    public function get(string $student, string $id): ?array
    {
        foreach ($this->read($student) as $f) {
            if ($f['id'] === $id) return $f;
        }
        return null;
    }

    /**
     * Enregistre (ou met à jour) un vol. $payload : saisie complète envoyée pour les PDF, gardée pour les retélécharger.
     * @throws \InvalidArgumentException
     */
    public function save(string $student, string $id, mixed $draft, mixed $payload = null, ?\DateTimeImmutable $now = null): array
    {
        self::id($id);
        if (!is_array($draft) || !is_array($draft['form'] ?? null)) throw new \InvalidArgumentException('Nothing to save.');
        if (strlen((string)json_encode($draft)) > self::MAX_DRAFT) throw new \InvalidArgumentException('This flight is too big to be saved.');
        if ($payload !== null && (!is_array($payload) || strlen((string)json_encode($payload)) > self::MAX_PAYLOAD)) {
            throw new \InvalidArgumentException('This flight is too big to be saved.');
        }
        $now ??= new \DateTimeImmutable('now');
        $form = $draft['form'];
        $record = [
            'id' => $id,
            'date' => self::text($form['flight']['date'] ?? '', 10),
            'reg' => self::text($form['flight']['registration'] ?? '', 12),
            'route' => self::route($form),
            'updated' => StudentAccounts::iso($now),
            'draft' => ['form' => $form, 'legValues' => is_array($draft['legValues'] ?? null) ? $draft['legValues'] : []],
        ];
        $this->transaction($student, function (array $list) use ($record, $payload, $now): array {
            $found = false;
            foreach ($list as &$f) {
                if ($f['id'] !== $record['id']) continue;
                $f = $record + ['created' => $f['created'] ?? $record['updated']] + ($payload !== null ? ['payload' => $payload]
                    : (isset($f['payload']) ? ['payload' => $f['payload']] : []));
                $found = true;
            }
            unset($f);
            if (!$found) $list[] = $record + ['created' => $record['updated']] + ($payload !== null ? ['payload' => $payload] : []);
            $list = $this->purge($list, $now);
            if (count($list) > self::MAX) {                    // trop de vols : les moins récemment modifiés partent
                usort($list, static fn($a, $b) => strcmp($b['updated'], $a['updated']));
                $list = array_slice($list, 0, self::MAX);
            }
            return $list;
        });
        return array_intersect_key($record, array_flip(['id', 'date', 'reg', 'route', 'updated'])) + ['pdf' => $payload !== null];
    }

    public function delete(string $student, string $id): bool
    {
        $done = false;
        $this->transaction($student, static function (array $list) use ($id, &$done): array {
            $kept = array_values(array_filter($list, static fn($f) => $f['id'] !== $id));
            $done = count($kept) !== count($list);
            return $kept;
        });
        return $done;
    }

    /** Compte supprimé : tous ses vols aussi. */
    public function deleteAll(string $student): void
    {
        $file = $this->file($student);
        foreach ([$file, "$file.lock"] as $f) {
            if (is_file($f)) @unlink($f);
        }
    }

    /** Identifiant donné par la page (lettres, chiffres, tirets). */
    public static function id(string $id): string
    {
        if (!preg_match('/^[a-z0-9-]{8,40}$/', $id)) throw new \InvalidArgumentException('Unknown flight.');
        return $id;
    }

    /** « LEBG → LEVD (alt LELN) / LEVD → LEBG » */
    private static function route(array $form): string
    {
        $out = [];
        foreach (['outbound', 'inbound'] as $dir) {
            $t = $form[$dir]['trip'] ?? [];
            $dep = self::text($t['departure'] ?? '', 8);
            $arr = self::text($t['arrival'] ?? '', 8);
            if ($dep === '' || $arr === '') continue;
            $alt = self::text($form[$dir]['alternate']['arrival'] ?? '', 8);
            $out[] = "$dep → $arr" . ($alt !== '' ? " (alt $alt)" : '');
        }
        return implode(' / ', $out);
    }

    private static function text(mixed $v, int $max): string
    {
        return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
    }

    /** Vols de plus de 12 mois (date du vol, sinon dernière modification) : effacés. */
    private function purge(array $list, ?\DateTimeImmutable $now): array
    {
        $limit = ($now ?? new \DateTimeImmutable('now'))->modify('-' . self::KEEP_MONTHS . ' months')->format('Y-m-d');
        return array_values(array_filter($list, static fn($f) => ($f['date'] !== '' ? $f['date'] : substr($f['updated'], 0, 10)) >= $limit));
    }

    private function file(string $student): string
    {
        return $this->dir . '/' . StudentAccounts::number($student) . '.json';
    }

    private function read(string $student): array
    {
        $file = $this->file($student);
        if (!is_file($file)) return [];
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data['flights'] ?? null) ? $data['flights'] : [];
    }

    /** Lecture + modification + écriture sous verrou ; renvoie la liste écrite. */
    private function transaction(string $student, callable $change): array
    {
        $file = $this->file($student);
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot create the flights folder');
        }
        $lock = fopen($file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock the flights file');
        try {
            $before = $this->read($student);
            $list = array_values($change($before));
            if ($list !== $before) {
                $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
                $json = json_encode(['flights' => $list], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (file_put_contents($tmp, $json . "\n") === false || !rename($tmp, $file)) {
                    @unlink($tmp);
                    throw new \RuntimeException('Cannot write the flights file');
                }
            }
            return $list;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
