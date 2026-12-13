<?php
// =====================================================================
// SOP Trainer : progression d'un élève, gardée sur le serveur pour le
// suivre d'un appareil à l'autre (et vue par l'admin, élève par élève).
// Un fichier par élève : _app/var/data/sop/progress/<numéro>.json
//   read   chapitre => date de lecture
//   q      question => { n essais, ok total des points, last dernier score 0..1, at }
//   exams  30 derniers examens blancs { at, score %, pass, n, min, topics: chapitre => [points, total], started? ms }
// =====================================================================
declare(strict_types=1);

namespace Navlog\Sop;

use Navlog\Web\StudentAccounts;

final class Progress
{
    public const MAX_EXAMS = 30;
    private string $dir;

    public function __construct(string $varDir)
    {
        $this->dir = $varDir . '/data/sop/progress';
    }

    public function get(string $student): array
    {
        $file = $this->file($student);
        $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        return self::shape(is_array($data) ? $data : []);
    }

    /** Chapitre lu (ou plus lu si $read = false). */
    public function read(string $student, string $topic, bool $read, ?\DateTimeImmutable $now = null): array
    {
        return $this->transaction($student, static function (array $p) use ($topic, $read, $now): array {
            if ($read) $p['read'][$topic] ??= StudentAccounts::iso($now);
            else unset($p['read'][$topic]);
            return $p;
        }, $now);
    }

    /**
     * Réponses d'entraînement : [[id, score 0..1], …] ; seules les questions connues ($known) comptent.
     * @param array<string, mixed> $known
     */
    public function answers(string $student, array $results, array $known, ?\DateTimeImmutable $now = null): array
    {
        $clean = [];
        foreach (array_slice($results, 0, 200) as $r) {
            $id = is_array($r) ? (string)($r['id'] ?? '') : '';
            if (!isset($known[$id]) || !is_numeric($r['score'] ?? null)) continue;
            $clean[] = [$id, max(0.0, min(1.0, (float)$r['score']))];
        }
        return $this->transaction($student, static function (array $p) use ($clean, $now): array {
            foreach ($clean as [$id, $score]) {
                $q = $p['q'][$id] ?? ['n' => 0, 'ok' => 0];
                $p['q'][$id] = ['n' => $q['n'] + 1, 'ok' => round($q['ok'] + $score, 2), 'last' => round($score, 2), 'at' => StudentAccounts::iso($now)];
            }
            return $p;
        }, $now);
    }

    /**
     * Examen blanc terminé : score calculé par la page, borné ici ; réussite décidée ici avec la note de l'examen
     * ($passMark %, Content::exam()['pass']), jamais celle envoyée par la page.
     * started : début de l'examen (ms, Date.now() de la page) ; un examen déjà reçu avec le même début (page qui
     * renvoie après une coupure) est ignoré : null. Sans started (ancienne page) : toujours enregistré.
     * @throws \InvalidArgumentException score, n ou min absent ou faux
     */
    public function exam(string $student, array $exam, array $knownTopics, int $passMark, ?\DateTimeImmutable $now = null): ?array
    {
        foreach (['score', 'n', 'min'] as $k) {
            if (!is_numeric($exam[$k] ?? null)) throw new \InvalidArgumentException("Exam: '$k' must be a number.");
        }
        if ((int)$exam['n'] < 1) throw new \InvalidArgumentException('Exam: no questions.');
        $topics = [];
        foreach ((is_array($exam['topics'] ?? null) ? $exam['topics'] : []) as $id => $pair) {
            if (!isset($knownTopics[$id]) || !is_array($pair) || !is_numeric($pair[0] ?? null) || !is_numeric($pair[1] ?? null)) continue;
            $total = max(0, min(200, (int)$pair[1]));
            $topics[$id] = [round(max(0, min($total, (float)$pair[0])), 2), $total];
        }
        $score = (int)round(max(0, min(100, (float)$exam['score'])));
        $started = is_numeric($exam['started'] ?? null) && (int)$exam['started'] > 0 ? (int)$exam['started'] : null;
        $record = [
            'at' => StudentAccounts::iso($now),
            'score' => $score,
            'pass' => $score >= $passMark,
            'n' => min(200, (int)$exam['n']),
            'min' => max(0, min(600, (int)$exam['min'])),
            'topics' => (object)$topics,
        ] + ($started !== null ? ['started' => $started] : []);
        return $this->transaction($student, static function (array $p) use ($record, $started): ?array {
            if ($started !== null && in_array($started, array_column($p['exams'], 'started'), true)) return null;
            $p['exams'][] = $record;
            $p['exams'] = array_slice($p['exams'], -self::MAX_EXAMS);
            return $p;
        }, $now);
    }

    /**
     * Résumé par élève pour l'admin.
     * @param array<string, string> $questionTopics question => chapitre
     * @return list<array>
     */
    public function summaries(array $questionTopics, int $chapters): array
    {
        $out = [];
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            $student = basename($file, '.json');
            $p = $this->get($student);
            $byTopic = [];
            $sum = $count = 0;
            foreach ($p['q'] as $id => $q) {
                if (!isset($questionTopics[$id])) continue;
                $t = $questionTopics[$id];
                $byTopic[$t] ??= [0, 0];
                $byTopic[$t][0] += $q['last'];
                $byTopic[$t][1]++;
                $sum += $q['last'];
                $count++;
            }
            $weak = null;
            foreach ($byTopic as $t => [$s, $n]) {
                if ($n < 5) continue;                              // trop peu de réponses pour juger
                $rate = $s / $n;
                if ($weak === null || $rate < $weak[1]) $weak = [$t, $rate];
            }
            $scores = array_column($p['exams'], 'score');
            $out[] = [
                'student' => $student,
                'read' => count($p['read']),
                'chapters' => $chapters,
                'answered' => $count,
                'accuracy' => $count ? (int)round(100 * $sum / $count) : null,
                'topics' => array_map(static fn($v) => ['rate' => (int)round(100 * $v[0] / $v[1]), 'n' => $v[1]], $byTopic),
                'weakest' => $weak ? ['topic' => $weak[0], 'rate' => (int)round(100 * $weak[1])] : null,
                'exams' => count($scores),
                'best' => $scores ? max($scores) : null,
                'last' => $scores ? end($scores) : null,
                'passed' => count(array_filter($p['exams'], static fn($e) => $e['pass'])),
                'updated' => $p['updated'],
            ];
        }
        usort($out, static fn($a, $b) => strcmp((string)$b['updated'], (string)$a['updated']));
        return $out;
    }

    /** Compte supprimé : sa progression aussi. */
    public function delete(string $student): void
    {
        $file = $this->file($student);
        foreach ([$file, "$file.lock"] as $f) {
            if (is_file($f)) @unlink($f);
        }
    }

    private static function shape(array $p): array
    {
        return [
            'read' => is_array($p['read'] ?? null) ? $p['read'] : [],
            'q' => is_array($p['q'] ?? null) ? $p['q'] : [],
            'exams' => is_array($p['exams'] ?? null) ? array_values($p['exams']) : [],
            'updated' => $p['updated'] ?? null,
        ];
    }

    private function file(string $student): string
    {
        return $this->dir . '/' . StudentAccounts::number($student) . '.json';
    }

    /** $change renvoie null : rien à écrire (null renvoyé). */
    private function transaction(string $student, callable $change, ?\DateTimeImmutable $now): ?array
    {
        $file = $this->file($student);
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot create the progress folder');
        }
        $lock = fopen($file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock the progress file');
        try {
            $p = $change($this->get($student));
            if ($p === null) return null;
            $p['updated'] = StudentAccounts::iso($now);
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            $json = json_encode(['read' => (object)$p['read'], 'q' => (object)$p['q'], 'exams' => $p['exams'], 'updated' => $p['updated']],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (file_put_contents($tmp, $json . "\n") === false || !rename($tmp, $file)) {
                @unlink($tmp);
                throw new \RuntimeException('Cannot write the progress file');
            }
            return self::shape(json_decode($json, true));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
