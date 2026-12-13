<?php
// =====================================================================
// SOP Trainer : relecture du contenu dans l'admin. Chaque élément (en-tête de
// chapitre « intro:<id> », section ou question) est « ok » ou « fix » (+ note) pour une empreinte donnée :
// s'il change dans data/sop, il repasse à relire. Les élèves ne voient que
// les éléments « ok » dont l'empreinte est la bonne.
// Fichier : _app/var/data/sop/review.json.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Sop;

use Navlog\Web\StudentAccounts;

final class Review
{
    public const STATUSES = ['ok', 'fix', 'todo'];
    private string $file;

    public function __construct(string $varDir)
    {
        $this->file = $varDir . '/data/sop/review.json';
    }

    /** @return array<string, array{hash: string, status: string, note: string, at: string}> */
    public function all(): array
    {
        if (!is_file($this->file)) return [];
        $data = json_decode((string)file_get_contents($this->file), true);
        return is_array($data['items'] ?? null) ? $data['items'] : [];
    }

    /** Approuvé pour cette version de l'élément ? */
    public function approver(): callable
    {
        $all = $this->all();
        return static fn(string $id, string $hash): bool => ($all[$id]['status'] ?? '') === 'ok' && ($all[$id]['hash'] ?? '') === $hash;
    }

    /**
     * Statut de plusieurs éléments d'un coup ; $items : id => hash actuel (Content::items()).
     * @param list<array{id: string, status: string, note?: string}> $changes
     * @throws \InvalidArgumentException
     */
    public function set(array $changes, array $items, ?\DateTimeImmutable $now = null): void
    {
        foreach ($changes as $c) {
            if (!is_array($c) || !is_string($c['id'] ?? null) || !isset($items[$c['id']])) throw new \InvalidArgumentException('Unknown item.');
            if (!in_array($c['status'] ?? '', self::STATUSES, true)) throw new \InvalidArgumentException('Unknown status.');
            if (!is_string($c['note'] ?? '') || mb_strlen($c['note'] ?? '') > 2000) throw new \InvalidArgumentException('Note too long.');
        }
        $at = StudentAccounts::iso($now);
        $this->transaction(static function (array $all) use ($changes, $items, $at): array {
            foreach ($changes as $c) {
                $id = $c['id'];
                if ($c['status'] === 'todo') {
                    unset($all[$id]);
                    continue;
                }
                $all[$id] = ['hash' => $items[$id]['hash'], 'status' => $c['status'], 'note' => trim((string)($c['note'] ?? '')), 'at' => $at];
            }
            return $all;
        });
    }

    /**
     * Vue de l'admin : statut actuel de chaque élément (« todo » si jamais relu ou modifié depuis).
     * @return array<string, array{status: string, note: string, at: ?string, changed: bool}>
     */
    public function state(array $items): array
    {
        $all = $this->all();
        $out = [];
        foreach ($items as $id => $item) {
            $r = $all[$id] ?? null;
            $same = $r !== null && $r['hash'] === $item['hash'];
            $out[$id] = [
                'status' => $same ? $r['status'] : 'todo',
                'note' => (string)($r['note'] ?? ''),
                'at' => $r['at'] ?? null,
                'changed' => $r !== null && !$same,     // relu, puis modifié dans data/sop
            ];
        }
        return $out;
    }

    private function transaction(callable $change): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Cannot create the sop folder');
        $lock = fopen($this->file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock the review file');
        try {
            $all = $change($this->all());
            $tmp = $this->file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            $json = json_encode(['items' => (object)$all], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (file_put_contents($tmp, $json . "\n") === false || !rename($tmp, $this->file)) {
                @unlink($tmp);
                throw new \RuntimeException('Cannot write the review file');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
