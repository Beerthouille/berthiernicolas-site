<?php
// =====================================================================
// Chiffres du tableau des départs de la page de connexion : documents de vol
// émis (tous les PDF téléchargés ; compteur qui ne baisse jamais, démarré
// depuis le journal), élèves dont le compte est utilisable, aérodromes
// publiés. Rien de personnel. Fichier : _app/var/data/stats.json.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

use Navlog\RefData;

final class Stats
{
    private string $file;

    public function __construct(string $varDir, private readonly UsageLog $log)
    {
        $this->file = $varDir . '/data/stats.json';
    }

    /** @return array{docs: int, students: int, airports: int} */
    public function public(StudentAccounts $accounts, RefData $ref): array
    {
        $now = new \DateTimeImmutable('now');
        return [
            'docs' => $this->docs(),
            'students' => count(array_filter($accounts->all(), static fn($s) => StudentAccounts::isActive($s, $now))),
            'airports' => count(array_filter($ref->allPoints(), static fn($p) => $p['type'] === 'Aerodrome')),
        ];
    }

    public function docs(): int
    {
        $data = is_file($this->file) ? json_decode((string)file_get_contents($this->file), true) : null;
        if (is_int($data['docs'] ?? null)) return $data['docs'];
        $n = $this->log->countDownloads();                  // premier appel : repris du journal
        $this->write($n);
        return $n;
    }

    /** Un PDF de plus (navs, fiches M&B, tout ou M&B standard). */
    public function addDocument(): void
    {
        $this->write($this->docs() + 1);
    }

    private function write(int $docs): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return;   // le compteur ne bloque jamais le site
        @file_put_contents($this->file, json_encode(['docs' => $docs]) . "\n", LOCK_EX);
    }
}
