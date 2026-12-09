<?php
// =====================================================================
// Messages des élèves, lus dans l'admin (onglet Messages) : waypoint ou ville
// manquant (« Suggest it »), et bugs / soucis signalés (« Found a bug? »).
// Fichier : _app/var/data/suggestions.json (jamais touché par le déploiement).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Suggestions
{
    public const PER_DAY = 10;      // par élève, contre les envois en boucle
    private const KEEP = 500;

    private string $file;

    public function __construct(string $varDir)
    {
        $this->file = $varDir . '/data/suggestions.json';
    }

    /**
     * @throws \InvalidArgumentException message affiché sur la page
     * @return array<string, string> la suggestion enregistrée
     */
    public function add(string $who, string $place, string $near, string $note, ?\DateTimeImmutable $at = null): array
    {
        $place = self::clean($place);
        $near = self::clean($near);
        $note = self::clean($note);
        if (mb_strlen($place) < 2 || mb_strlen($place) > 80) {
            throw new \InvalidArgumentException('Name of the waypoint or town: 2 to 80 characters.');
        }
        if (mb_strlen($near) > 80 || mb_strlen($note) > 300) {
            throw new \InvalidArgumentException('Text too long.');
        }
        return $this->store($who, ['place' => $place, 'near' => $near, 'note' => $note], $at);
    }

    /**
     * Bug ou souci signalé par un élève (« Found a bug? ») : même boîte Messages, type « bug ».
     * $where : écran et version de la page, ajoutés par la page (aide à reproduire). $sop : valeur qui ne suit pas les SOP.
     * @throws \InvalidArgumentException message affiché sur la page
     * @return array<string, string> le message enregistré
     */
    /** Sujets du formulaire « Report a problem » (clé envoyée par la page => titre dans l'admin). */
    public const TOPICS = [
        'bug' => 'Bug report', 'sop' => 'SOP mismatch', 'map' => 'Map or route', 'weather' => 'Weather: wind, TAF, NOTAM',
        'pdf' => 'PDF: download, printing, sheets', 'account' => 'Account or payment', 'idea' => 'Idea', 'other' => 'Other',
    ];
    /** Détails techniques gardés avec un signalement (clé => longueur maximale). */
    private const DETAILS = ['version' => 80, 'look' => 20, 'theme' => 20, 'browser' => 300, 'screen' => 80, 'alerts' => 600, 'errors' => 600];
    private const FLIGHT_MAX = 30_000;   // vol joint (JSON), au-delà il n'est pas gardé

    /**
     * Signalement d'un élève : sujet (TOPICS), écran de la page, détails techniques (DETAILS)
     * et, s'il l'a coché, son vol en cours (form + legValues) pour reproduire le problème.
     */
    public function report(string $who, string $message, string $where = '', ?\DateTimeImmutable $at = null, string $topic = 'bug', array $details = [], ?array $flight = null): array
    {
        $message = trim((string)preg_replace(['/\r\n?/', '/[\x00-\x09\x0B-\x1F\x7F<>]+/u', '/\n{3,}/'], ["\n", ' ', "\n\n"], $message));
        $where = self::clean($where);
        if (mb_strlen($message) < 5) {
            throw new \InvalidArgumentException('Tell us a bit more about the problem (5 characters minimum).');
        }
        if (mb_strlen($message) > 1000) {
            throw new \InvalidArgumentException('Message too long (1000 characters maximum).');
        }
        $fields = ['kind' => 'bug', 'place' => self::TOPICS[$topic] ?? self::TOPICS['bug'], 'near' => mb_substr($where, 0, 120), 'note' => $message];
        $kept = [];
        foreach (self::DETAILS as $key => $max) {
            if (isset($details[$key]) && is_scalar($details[$key]) && ($v = self::clean((string)$details[$key])) !== '') $kept[$key] = mb_substr($v, 0, $max);
        }
        if ($kept !== []) $fields['details'] = $kept;
        if (is_array($flight['form']['flight'] ?? null)) unset($flight['form']['flight']['signature'], $flight['form']['flight']['signatureImage']);   // jamais la signature
        $json = $flight === null ? false : json_encode($flight, JSON_UNESCAPED_UNICODE);
        if ($json !== false && strlen($json) <= self::FLIGHT_MAX) $fields['flight'] = $flight;
        return $this->store($who, $fields, $at);
    }

    /** Ajoute un message (au plus PER_DAY par élève sur 24 h), les plus anciens partent au-delà de KEEP. */
    private function store(string $who, array $fields, ?\DateTimeImmutable $at): array
    {
        $at ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $list = $this->read();
        $since = $at->modify('-1 day')->format('Y-m-d\TH:i:s\Z');
        $today = array_filter($list, static fn($s) => $s['who'] === $who && $s['t'] > $since);
        if (count($today) >= self::PER_DAY) {
            throw new \InvalidArgumentException('Thanks! You already sent many messages today, try again tomorrow.');
        }
        $item = ['id' => bin2hex(random_bytes(6)), 't' => $at->format('Y-m-d\TH:i:s\Z'), 'who' => $who]
            + $fields + ['status' => 'new'];
        $list[] = $item;
        // On garde les plus récentes ; les suggestions traitées partent en premier
        if (count($list) > self::KEEP) {
            usort($list, static fn($a, $b) => [$a['status'] === 'new', $a['t']] <=> [$b['status'] === 'new', $b['t']]);
            $list = array_slice($list, count($list) - self::KEEP);
        }
        $this->write($list);
        return $item;
    }

    /** @return list<array<string, string>> de la plus récente à la plus ancienne */
    public function all(): array
    {
        $list = $this->read();
        usort($list, static fn($a, $b) => strcmp($b['t'], $a['t']));
        return $list;
    }

    public function countNew(): int
    {
        return count(array_filter($this->read(), static fn($s) => $s['status'] === 'new'));
    }

    public function setStatus(string $id, string $status): bool
    {
        if (!in_array($status, ['new', 'done'], true)) {
            throw new \InvalidArgumentException('Unknown status');
        }
        $list = $this->read();
        $found = false;
        foreach ($list as &$s) {
            if ($s['id'] === $id) { $s['status'] = $status; $found = true; }
        }
        unset($s);
        if ($found) $this->write($list);
        return $found;
    }

    public function delete(string $id): bool
    {
        $list = $this->read();
        $kept = array_values(array_filter($list, static fn($s) => $s['id'] !== $id));
        if (count($kept) === count($list)) return false;
        $this->write($kept);
        return true;
    }

    private static function clean(string $s): string
    {
        return trim((string)preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', $s));
    }

    private function read(): array
    {
        if (!is_file($this->file)) return [];
        $data = json_decode((string)file_get_contents($this->file), true);
        return is_array($data['suggestions'] ?? null) ? $data['suggestions'] : [];
    }

    private function write(array $list): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the data folder');
        }
        $tmp = "$dir/.suggestions." . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode(['suggestions' => array_values($list)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false || !rename($tmp, $this->file)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot write suggestions.json');
        }
    }
}
