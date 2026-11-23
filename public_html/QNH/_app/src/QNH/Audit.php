<?php
// Journal des actions de l'admin (var/audit.json, 1000 dernières) : qui a fait quoi, quand, d'où.
declare(strict_types=1);

namespace QNH;

final class Audit
{
    private const KEEP = 1000;

    public function __construct(private readonly Store $store)
    {
    }

    public function log(string $action, string $detail, string $ip, \DateTimeImmutable $now): void
    {
        $entry = ['at' => $now->format(DATE_ATOM), 'action' => $action, 'detail' => mb_substr($detail, 0, 300), 'ip' => substr(hash('sha256', $ip), 0, 10)];
        $this->store->update('audit', function (array &$all) use ($entry) {
            $all[] = $entry;
            if (count($all) > self::KEEP) $all = array_slice($all, -self::KEEP);
        });
    }

    /** Les plus récentes d'abord. */
    public function recent(int $n = 50): array
    {
        return array_reverse(array_slice($this->store->read('audit'), -$n));
    }
}
