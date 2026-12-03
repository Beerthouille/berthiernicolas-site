<?php
// Newsletters écrites par Nicolas dans l'admin (var/newsletters.json, id => envoi), envoyées seulement aux abonnés.
// Chaque destinataire est noté sous verrou avant l'envoi : un envoi interrompu (délai du serveur) reprend sans doublon,
// et un double clic sur « Envoyer » ne crée pas un second envoi.
declare(strict_types=1);

namespace QNH;

final class Newsletters
{
    public const SUBJECT_MAX = 150;
    public const BODY_MAX = 20000;

    public function __construct(private readonly Store $store)
    {
    }

    /** @return array<string, array> du plus récent au plus ancien */
    public function all(): array
    {
        $all = $this->store->read('newsletters');
        uasort($all, fn($a, $b) => strcmp($b['created'], $a['created']));
        return $all;
    }

    public function find(string $id): ?array
    {
        return $this->store->read('newsletters')[$id] ?? null;
    }

    /**
     * Nouvel envoi. Le même objet et le même texte déjà créés il y a moins de 10 min : on renvoie celui-là (double clic).
     * @throws \InvalidArgumentException objet ou texte vide ou trop long
     */
    public function create(string $subject, string $body, \DateTimeImmutable $now): string
    {
        [$subject, $body] = self::check($subject, $body);
        return $this->store->update('newsletters', function (array &$all) use ($subject, $body, $now) {
            foreach ($all as $id => $n) {
                if ($n['subject'] === $subject && $n['body'] === $body && $now->getTimestamp() - strtotime($n['created']) < 600) return (string)$id;
            }
            $id = bin2hex(random_bytes(6));
            $all[$id] = ['subject' => $subject, 'body' => $body, 'created' => $now->format(DATE_ATOM), 'sent' => [], 'done' => null];
            return $id;
        });
    }

    /** @return array{0: string, 1: string} objet et texte nettoyés @throws \InvalidArgumentException */
    public static function check(string $subject, string $body): array
    {
        $subject = trim(preg_replace('/\s+/u', ' ', $subject) ?? '');
        $body = trim(str_replace("\r", '', $body));
        if ($subject === '' || mb_strlen($subject) > self::SUBJECT_MAX) throw new \InvalidArgumentException('subject');
        if ($body === '' || mb_strlen($body) > self::BODY_MAX) throw new \InvalidArgumentException('body');
        return [$subject, $body];
    }

    /** Réserve un destinataire avant l'envoi. false : déjà servi par cet envoi. */
    public function claim(string $id, string $email, \DateTimeImmutable $now): bool
    {
        return $this->store->update('newsletters', function (array &$all) use ($id, $email, $now) {
            if (!isset($all[$id]) || isset($all[$id]['sent'][$email])) return false;
            $all[$id]['sent'][$email] = $now->format(DATE_ATOM);
            return true;
        });
    }

    /** Envoi terminé (chaque abonné du moment servi). */
    public function finish(string $id, \DateTimeImmutable $now): void
    {
        $this->store->update('newsletters', function (array &$all) use ($id, $now) {
            if (isset($all[$id])) $all[$id]['done'] = $now->format(DATE_ATOM);
        });
    }
}
