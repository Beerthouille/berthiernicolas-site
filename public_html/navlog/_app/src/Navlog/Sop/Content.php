<?php
// =====================================================================
// SOP Trainer : chapitres d'étude et questions, écrits dans data/sop/*.md
// (format décrit dans data/sop/README.md). Chaque section et chaque question
// a un identifiant, sa source et une empreinte : modifiée, elle repasse
// « à relire » dans l'admin (voir Review).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Sop;

final class Content
{
    public const TYPES = ['choice', 'order', 'map', 'written', 'number', 'gen'];
    public const MAPS = ['area' => ['N', 'W', 'S', 'E', 'E1', 'TUN', 'LEBG'],
        'apron' => ['HPA', 'HPB', 'HPC', 'TWYD', 'P4', 'P5', 'P6', 'P7', 'P8', 'P9', 'P10', 'P11', 'P12', 'P13', 'HANGARS', 'FUEL'],
        'cta' => ['FIZ', 'N', 'NW', 'SW', 'S', 'SE']];
    public const GENERATORS = ['afis', 'ifr'];
    // Élément de relecture « en-tête du chapitre » (# Titre + summary:) : « intro:<chapitre> ». Le « : » n'est
    // jamais dans un identifiant de section ([a-z0-9-]) ni de question (ID) : pas de collision possible.
    public const INTRO = 'intro:';
    private const ID = '/^[a-z0-9][a-z0-9-]{1,60}$/';

    /** @var list<array> */
    private array $topics = [];
    /** @var list<string> */
    private array $errors = [];
    private array $config = [];

    public function __construct(string $dir)
    {
        $cfg = is_file("$dir/_config.json") ? json_decode((string)file_get_contents("$dir/_config.json"), true) : null;
        $this->config = is_array($cfg) ? $cfg : [];
        $files = glob("$dir/[0-9]*.md") ?: [];
        sort($files);
        foreach ($files as $file) {
            $this->parseFile(basename($file), str_replace("\r\n", "\n", (string)file_get_contents($file)));
        }
        $this->checkIds();
    }

    /** @return list<array> chapitres complets (pour l'admin et les tests) */
    public function topics(): array
    {
        return $this->topics;
    }

    /** @return list<string> erreurs de format (vides si tout va bien) */
    public function errors(): array
    {
        return $this->errors;
    }

    /** Examen blanc : nombre de questions, durée (min), note pour réussir (%). */
    public function exam(): array
    {
        $e = $this->config['exam'] ?? [];
        return ['count' => (int)($e['count'] ?? 40), 'minutes' => (int)($e['minutes'] ?? 60), 'pass' => (int)($e['pass'] ?? 75)];
    }

    /**
     * Contenu vu par les élèves : seulement les éléments approuvés ($ok(id, hash)) ;
     * un chapitre dont l'en-tête (titre + résumé) n'est pas approuvé, ou sans rien d'approuvé, disparaît.
     */
    public function published(callable $ok): array
    {
        $out = [];
        foreach ($this->topics as $t) {
            if (!$ok(self::INTRO . $t['id'], $t['hash'])) continue;
            $t['sections'] = array_values(array_filter($t['sections'], static fn($s) => $ok($s['id'], $s['hash'])));
            $t['questions'] = array_values(array_filter($t['questions'], static fn($q) => $ok($q['id'], $q['hash'])));
            if ($t['sections'] === [] && $t['questions'] === []) continue;
            $out[] = $t;
        }
        return $out;
    }

    /** Tous les éléments (en-têtes de chapitre + sections + questions) à relire : id => [hash, chapitre, genre, titre]. */
    public function items(): array
    {
        $items = [];
        foreach ($this->topics as $t) {
            $items[self::INTRO . $t['id']] = ['hash' => $t['hash'], 'topic' => $t['id'], 'kind' => 'intro', 'title' => $t['title']];
            foreach ($t['sections'] as $s) $items[$s['id']] = ['hash' => $s['hash'], 'topic' => $t['id'], 'kind' => 'section', 'title' => $s['title']];
            foreach ($t['questions'] as $q) $items[$q['id']] = ['hash' => $q['hash'], 'topic' => $t['id'], 'kind' => 'question', 'title' => $q['prompt']];
        }
        return $items;
    }

    // ----- Lecture d'un fichier -----

    private function parseFile(string $name, string $text): void
    {
        $parts = preg_split('/^## Questions[ \t]*$/m', $text, 2);
        $head = $parts[0];
        if (!preg_match('/^# (.+)$/m', $head, $m)) {
            $this->errors[] = "$name: missing '# Title'";
            return;
        }
        // En-tête du chapitre : lignes « clé: valeur » avant la première section ; son empreinte le fait relire s'il change
        $intro = preg_split('/^## /m', $head, 2)[0];
        $topic = ['id' => '', 'title' => trim($m[1]), 'summary' => '', 'file' => $name, 'hash' => self::hash($intro), 'sections' => [], 'questions' => []];
        foreach (explode("\n", $intro) as $line) {
            if (preg_match('/^(id|summary):\s*(.+)$/', $line, $mm)) $topic[$mm[1]] = trim($mm[2]);
        }
        if (!preg_match(self::ID, $topic['id'])) {
            $this->errors[] = "$name: missing or invalid 'id:'";
            return;
        }
        foreach (array_slice(preg_split('/^## /m', $head), 1) as $chunk) {
            $section = $this->parseSection($name, $topic['id'], $chunk);
            if ($section !== null) $topic['sections'][] = $section;
        }
        if (isset($parts[1])) {
            foreach (preg_split('/^(?=\? )/m', $parts[1]) as $chunk) {
                if (trim($chunk) === '') continue;
                $q = $this->parseQuestion($name, $topic['id'], $chunk);
                if ($q !== null) $topic['questions'][] = $q;
            }
        }
        $this->checkQuickChecks($name, $topic);
        $this->topics[] = $topic;
    }

    /** « check: » d'une section : questions du même chapitre, 3 au plus, chacune dans une seule section. */
    private function checkQuickChecks(string $file, array $topic): void
    {
        $ids = array_flip(array_column($topic['questions'], 'id'));
        $used = [];
        foreach ($topic['sections'] as $s) {
            if (count($s['check']) > 3) $this->errors[] = "$file: section '{$s['title']}' has more than 3 quick check questions";
            foreach ($s['check'] as $id) {
                if (!isset($ids[$id])) $this->errors[] = "$file: section '{$s['title']}' checks unknown question '$id'";
                if (isset($used[$id])) $this->errors[] = "$file: question '$id' is in two quick checks";
                $used[$id] = true;
            }
        }
    }

    private function parseSection(string $file, string $topic, string $chunk): ?array
    {
        $lines = explode("\n", rtrim($chunk));
        $title = trim(array_shift($lines));
        $id = '';
        if (preg_match('/^(.*?)\s*\{#([a-z0-9-]+)\}$/', $title, $m)) {
            [$title, $id] = [$m[1], $m[2]];
        }
        $id = $id !== '' ? $id : $topic . '-' . self::slug($title);
        $src = '';
        if (isset($lines[0]) && preg_match('/^src:\s*(.+)$/', $lines[0], $m)) {
            $src = trim($m[1]);
            array_shift($lines);
        }
        if ($src === '') $this->errors[] = "$file: section '$title' has no 'src:'";
        // Vérification rapide : « check: id, id » (questions posées en fin de section)
        $check = [];
        $lines = array_values(array_filter($lines, static function (string $line) use (&$check): bool {
            if (!preg_match('/^check:\s*(.*)$/', rtrim($line), $m)) return true;
            $check = [...$check, ...array_values(array_filter(array_map('trim', explode(',', $m[1])), static fn($v) => $v !== ''))];
            return false;
        }));
        $blocks = $this->blocks($file, $lines);
        if ($blocks === []) $this->errors[] = "$file: section '$title' is empty";
        // Section « points clés » : uniquement des lignes « key: », affichée en tête du chapitre
        $facts = $blocks !== [] && array_unique(array_column($blocks, 't')) === ['facts'];
        return ['id' => $id, 'title' => $title, 'src' => $src, 'facts' => $facts, 'blocks' => $blocks, 'check' => $check, 'hash' => self::hash($chunk)];
    }

    /** Paragraphes, listes, tableaux, notes, figures et échanges radio d'une section. */
    private function blocks(string $file, array $lines): array
    {
        $blocks = [];
        $cur = null;
        $flush = static function () use (&$blocks, &$cur): void {
            if ($cur !== null) $blocks[] = $cur;
            $cur = null;
        };
        foreach ($lines as $raw) {
            $line = rtrim($raw);
            if ($line === '') { $flush(); continue; }
            if (preg_match('/^\[map:([a-z]+)(?::([a-z0-9-]+))?\]$/', $line, $m)) {
                $flush();
                if (!isset(self::MAPS[$m[1]])) $this->errors[] = "$file: unknown map '$m[1]'";
                $blocks[] = ['t' => 'map', 'map' => $m[1], 'layer' => $m[2] ?? ''];
                continue;
            }
            if (preg_match('/^### (.+)$/', $line, $m)) {
                $flush();
                $blocks[] = ['t' => 'h', 'text' => trim($m[1])];
                continue;
            }
            if (preg_match('/^key:\s*(.*)$/', $line, $m)) {
                [$label, $value] = array_map('trim', array_pad(explode('|', $m[1], 2), 2, ''));
                if ($label === '' || $value === '') $this->errors[] = "$file: 'key:' line needs 'Label | value'";
                if ($cur === null || $cur['t'] !== 'facts') {
                    $flush();
                    $cur = ['t' => 'facts', 'items' => []];
                }
                $cur['items'][] = ['label' => $label, 'value' => $value];
                continue;
            }
            $kind = match (true) {
                (bool)preg_match('/^- /', $line) => 'ul',
                (bool)preg_match('/^\d+\. /', $line) => 'ol',
                str_starts_with($line, '|') => 'table',
                str_starts_with($line, '!> ') => 'warn',
                str_starts_with($line, '> ') => 'note',
                // « P: » / « A: » avec deux-points, « ~ » sans : une phrase qui commence par « A » reste un paragraphe
                (bool)preg_match('/^(?:[PA]: |~ )/', $line) => 'radio',
                default => 'p',
            };
            $type = $kind === 'warn' ? 'note' : $kind;
            if ($cur === null || $cur['t'] !== $type || ($type === 'note' && ($cur['warn'] ?? false) !== ($kind === 'warn'))) {
                $flush();
                $cur = match ($type) {
                    'ul', 'ol' => ['t' => $type, 'items' => []],
                    'table' => ['t' => 'table', 'rows' => []],
                    'note' => ['t' => 'note', 'text' => '', 'warn' => $kind === 'warn'],
                    'radio' => ['t' => 'radio', 'lines' => []],
                    default => ['t' => 'p', 'text' => ''],
                };
            }
            switch ($type) {
                case 'ul': $cur['items'][] = substr($line, 2); break;
                case 'ol': $cur['items'][] = preg_replace('/^\d+\. /', '', $line); break;
                case 'table':
                    if (preg_match('/^\|[\s:|-]+\|$/', $line)) break;          // ligne de séparation |---|
                    $cur['rows'][] = array_map('trim', explode('|', trim($line, '|')));
                    break;
                case 'note': $cur['text'] = trim($cur['text'] . ' ' . preg_replace('/^!?> /', '', $line)); break;
                case 'radio':
                    preg_match('/^([PA]|~):? (.*)$/', $line, $m);
                    $cur['lines'][] = ['who' => $m[1], 'text' => trim($m[2])];
                    break;
                default: $cur['text'] = trim($cur['text'] . ' ' . $line);
            }
        }
        $flush();
        return $blocks;
    }

    private function parseQuestion(string $file, string $topic, string $chunk): ?array
    {
        $lines = explode("\n", rtrim($chunk));
        $head = array_map('trim', explode('|', substr(array_shift($lines), 2)));
        [$id, $type, $src] = array_pad($head, 3, '');
        $where = "$file: question '$id'";
        if (!preg_match(self::ID, $id)) { $this->errors[] = "$file: invalid question id '$id'"; return null; }
        if (!in_array($type, self::TYPES, true)) { $this->errors[] = "$where: unknown type '$type'"; return null; }
        if ($src === '') $this->errors[] = "$where: no source";
        $q = ['id' => $id, 'topic' => $topic, 'type' => $type, 'src' => $src, 'prompt' => '', 'explain' => '', 'hash' => self::hash($chunk)];
        $prompt = [];
        $explain = [];
        $options = [];
        $answer = [];
        $order = [];
        $model = [];
        $checks = [];
        foreach ($lines as $raw) {
            $line = rtrim($raw);
            if ($line === '') continue;
            if (preg_match('/^= ?(.*)$/', $line, $m)) { $explain[] = $m[1]; continue; }
            if ($explain !== []) { $explain[] = $line; continue; }   // explication sur plusieurs lignes
            if ($type === 'choice' && preg_match('/^([+-]) (.+)$/', $line, $m)) {
                if ($m[1] === '+') $answer[] = count($options);
                $options[] = $m[2];
                continue;
            }
            if ($type === 'map' && preg_match('/^\+ ([A-Z0-9]+)$/', $line, $m)) { $answer[] = $m[1]; continue; }
            if ($type === 'order' && preg_match('/^\d+\. (.+)$/', $line, $m)) { $order[] = $m[1]; continue; }
            if (preg_match('/^(map|layer|model|check|answer|tol|unit|gen|data):\s*(.*)$/', $line, $m)) {
                match ($m[1]) {
                    'model' => $model[] = $m[2],
                    'check' => $checks[] = self::check($m[2]),
                    default => $q[$m[1]] = $m[2],
                };
                continue;
            }
            $prompt[] = $line;
        }
        $q['prompt'] = implode("\n", $prompt);
        $q['explain'] = implode("\n", $explain);
        if ($q['prompt'] === '') $this->errors[] = "$where: no question text";
        if ($q['explain'] === '') $this->errors[] = "$where: no explanation (= …)";
        switch ($type) {
            case 'choice':
                $q += ['options' => $options, 'answer' => $answer, 'multi' => count($answer) > 1];
                if (count($options) < 2 || $answer === []) $this->errors[] = "$where: needs at least 2 options and one '+'";
                if (count(array_unique($options)) !== count($options)) $this->errors[] = "$where: duplicate options";
                break;
            case 'order':
                $q['items'] = $order;
                if (count($order) < 3) $this->errors[] = "$where: needs at least 3 items";
                break;
            case 'map':
                $map = $q['map'] ?? '';
                $q += ['answer' => $answer, 'layer' => $q['layer'] ?? ''];
                if (!isset(self::MAPS[$map])) $this->errors[] = "$where: unknown map '$map'";
                elseif ($answer === [] || array_diff($answer, self::MAPS[$map]) !== []) $this->errors[] = "$where: answer must be spots of map '$map'";
                break;
            case 'written':
                $q += ['model' => implode("\n", $model), 'checks' => $checks];
                if ($model === [] || $checks === []) $this->errors[] = "$where: needs 'model:' and 'check:' lines";
                foreach ($checks as $c) {
                    if ($c['label'] === '' || $c['any'] === []) $this->errors[] = "$where: check line without label or variants";
                }
                break;
            case 'number':
                if (!is_numeric($q['answer'] ?? null)) $this->errors[] = "$where: 'answer:' must be a number";
                $q['answer'] = (float)($q['answer'] ?? 0);
                $q['tol'] = (float)($q['tol'] ?? 0);
                $q['unit'] = (string)($q['unit'] ?? '');
                break;
            case 'gen':
                $data = json_decode((string)($q['data'] ?? ''), true);
                if (!in_array($q['gen'] ?? '', self::GENERATORS, true)) $this->errors[] = "$where: unknown generator";
                if (!is_array($data)) $this->errors[] = "$where: 'data:' must be JSON";
                $q['data'] = is_array($data) ? $data : [];
                break;
        }
        return $q;
    }

    /** « Burgos Information = burgos information | burgos info » */
    private static function check(string $line): array
    {
        [$label, $variants] = array_pad(explode('=', $line, 2), 2, '');
        $any = array_values(array_filter(array_map('trim', explode('|', $variants)), static fn($v) => $v !== ''));
        return ['label' => trim($label), 'any' => $any];
    }

    private function checkIds(): void
    {
        $seen = [];
        foreach ($this->topics as $t) {
            if (isset($seen[$t['id']])) $this->errors[] = "duplicate chapter id '{$t['id']}'";
            $seen[$t['id']] = true;
            foreach ([...$t['sections'], ...$t['questions']] as $item) {
                if (isset($seen[$item['id']])) $this->errors[] = "duplicate id '{$item['id']}' ({$t['file']})";
                $seen[$item['id']] = true;
            }
        }
    }

    public static function slug(string $s): string
    {
        $s = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s), '-'));
        return substr($s, 0, 48);
    }

    private static function hash(string $chunk): string
    {
        return substr(md5(trim(preg_replace('/[ \t]+$/m', '', $chunk))), 0, 12);
    }
}
