<?php
// Échanges entre un élève et Nicolas (var/messages.json), un fil par adresse e-mail.
declare(strict_types=1);

namespace QNH;

final class Messages
{
    public const MAX = 2000;

    public function __construct(private readonly Store $store)
    {
    }

    /** @return list<array{from: string, text: string, at: string}> du plus ancien au plus récent */
    public function thread(string $email): array
    {
        return $this->store->read('messages')[self::key($email)]['items'] ?? [];
    }

    /** @throws \InvalidArgumentException texte vide ou trop long */
    public function post(string $email, string $from, string $text, \DateTimeImmutable $now): void
    {
        $text = trim(str_replace("\r", '', $text));
        if ($text === '' || mb_strlen($text) > self::MAX) throw new \InvalidArgumentException('message');
        if (!in_array($from, ['student', 'nicolas'], true)) throw new \InvalidArgumentException('from');
        $key = self::key($email);
        $this->store->update('messages', function (array &$all) use ($key, $from, $text, $now) {
            $all[$key]['items'][] = ['from' => $from, 'text' => $text, 'at' => $now->format(DATE_ATOM)];
            $all[$key]['read'][$from] = $now->format(DATE_ATOM);      // on a lu ce qu'on vient d'écrire
        });
    }

    public function markRead(string $email, string $who, \DateTimeImmutable $now): void
    {
        $key = self::key($email);
        $this->store->update('messages', function (array &$all) use ($key, $who, $now) {
            if (isset($all[$key])) $all[$key]['read'][$who] = $now->format(DATE_ATOM);
        });
    }

    /** Messages de l'autre personne arrivés après la dernière lecture de $who. */
    public function unread(string $email, string $who): int
    {
        $t = $this->store->read('messages')[self::key($email)] ?? null;
        return $t === null ? 0 : self::countUnread($t, $who);
    }

    /** Fils pour l'admin, le plus récent d'abord. */
    public function threads(): array
    {
        $out = [];
        foreach ($this->store->read('messages') as $email => $t) {
            $last = end($t['items']);
            $out[] = ['email' => $email, 'last' => $last, 'count' => count($t['items']), 'unread' => self::countUnread($t, 'nicolas')];
        }
        usort($out, fn($a, $b) => strcmp($b['last']['at'], $a['last']['at']));
        return $out;
    }

    private static function countUnread(array $t, string $who): int
    {
        $seen = $t['read'][$who] ?? '';
        return count(array_filter($t['items'], fn($m) => $m['from'] !== $who && $m['at'] > $seen));
    }

    private static function key(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
