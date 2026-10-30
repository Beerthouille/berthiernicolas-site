<?php
// =====================================================================
// SOP Trainer : activité pour l'admin, tirée du journal sop-AAAA-MM.jsonl
// (UsageLog::sop) et des achats gardés dans les comptes.
// Les réponses d'entraînement sont regroupées en séances : réponses d'un
// même élève à moins de 30 min d'écart, sans autre action entre elles.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Sop;

final class Activity
{
    public const SESSION_GAP_S = 1800;

    /**
     * Lignes du journal, de la plus récente à la plus ancienne :
     *   open | read {topic} | exam {score, pass, n, min} | buy {by}
     *   practice {from, n, score %, topics: chapitres du plus au moins travaillé}
     * @param list<array<string, mixed>> $events journal, du plus récent au plus ancien
     * @param array<string, string> $questionTopics question => chapitre
     * @param list<array{t: string, who: string, by: string}> $buys achats payés
     * @return list<array<string, mixed>>
     */
    public static function rows(array $events, array $questionTopics, array $buys = []): array
    {
        $rows = [];
        $open = [];                                        // élève => index de sa séance en cours (en remontant le temps)
        foreach ($events as $e) {
            $who = (string)($e['who'] ?? '');
            $action = (string)($e['action'] ?? '');
            if ($action !== 'answer') {
                unset($open[$who]);
                $rows[] = array_intersect_key($e, array_flip(['t', 'who', 'action', 'topic', 'score', 'pass', 'n', 'min']));
                continue;
            }
            $score = max(0.0, min(1.0, (float)($e['s'] ?? 0)));
            $topic = $questionTopics[(string)($e['q'] ?? '')] ?? null;
            $i = $open[$who] ?? null;
            if ($i !== null && strtotime($rows[$i]['from']) - strtotime($e['t']) <= self::SESSION_GAP_S) {
                $rows[$i]['from'] = $e['t'];
                $rows[$i]['n']++;
                $rows[$i]['sum'] += $score;
            } else {
                $rows[] = ['t' => $e['t'], 'from' => $e['t'], 'who' => $who, 'action' => 'practice', 'n' => 1, 'sum' => $score, 'count' => []];
                $i = $open[$who] = array_key_last($rows);
            }
            if ($topic !== null) $rows[$i]['count'][$topic] = ($rows[$i]['count'][$topic] ?? 0) + 1;
        }
        foreach ($rows as &$r) {
            if ($r['action'] !== 'practice') continue;
            arsort($r['count']);
            $r['score'] = (int)round(100 * $r['sum'] / $r['n']);
            $r['points'] = round($r['sum'], 2);                // pour la moyenne par élève, sans double arrondi
            $r['topics'] = array_keys($r['count']);
            unset($r['sum'], $r['count']);
        }
        unset($r);
        foreach ($buys as $b) $rows[] = ['t' => $b['t'], 'who' => $b['who'], 'action' => 'buy', 'by' => $b['by']];
        usort($rows, static fn($a, $b) => strtotime($b['t']) <=> strtotime($a['t']));
        return $rows;
    }

    /**
     * Résumé par élève sur la période.
     * @param list<array<string, mixed>> $rows sortie de rows()
     * @return list<array<string, mixed>>
     */
    public static function byStudent(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $s = &$out[$r['who']];
            $s ??= ['who' => $r['who'], 'opens' => 0, 'read' => 0, 'sessions' => 0, 'answered' => 0, 'points' => 0.0,
                'exams' => 0, 'passed' => 0, 'best' => null, 'lastExam' => null, 'bought' => null, 'last' => $r['t']];
            switch ($r['action']) {
                case 'open': $s['opens']++; break;
                case 'read': $s['read']++; break;
                case 'buy': $s['bought'] ??= $r['t']; break;
                case 'practice':
                    $s['sessions']++;
                    $s['answered'] += $r['n'];
                    $s['points'] += $r['points'];
                    break;
                case 'exam':
                    $s['exams']++;
                    if ($r['pass'] ?? false) $s['passed']++;
                    $s['best'] = max($s['best'] ?? 0, (int)$r['score']);
                    $s['lastExam'] ??= (int)$r['score'];          // lignes du plus récent au plus ancien
                    break;
            }
            unset($s);
        }
        return array_values(array_map(static function (array $s): array {
            $s['accuracy'] = $s['answered'] ? (int)round(100 * $s['points'] / $s['answered']) : null;
            unset($s['points']);
            return $s;
        }, $out));
    }
}
