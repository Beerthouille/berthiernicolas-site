<?php
// Avis laissés sur le site (var/reviews.json). Tout avis attend la validation de Nicolas avant d'être publié ;
// il peut le refuser ou supprimer un avis publié depuis l'admin (Avis).
declare(strict_types=1);

namespace QNH;

final class Reviews
{
    public const TEXT_MIN = 20;
    public const TEXT_MAX = 1000;

    public function __construct(private readonly Store $store)
    {
    }

    /**
     * Champs propres et erreurs (champ => clé de texte review.err.*) d'un avis envoyé par le formulaire.
     * @return array{0: array{first: string, school: string, rating: int, text: string, email: string}, 1: array<string, string>}
     */
    public static function check(array $in): array
    {
        $f = [
            'first' => trim((string)($in['first'] ?? '')),
            'school' => trim((string)($in['school'] ?? '')),
            'rating' => (int)($in['rating'] ?? 0),
            'text' => trim(str_replace("\r", '', (string)($in['text'] ?? ''))),
            'email' => mb_strtolower(trim((string)($in['email'] ?? ''))),
        ];
        $e = [];
        if ($f['first'] === '' || mb_strlen($f['first']) > 40 || preg_match('/[<>\n]/', $f['first'])) $e['first'] = 'first';
        if (mb_strlen($f['school']) > 60 || preg_match('/[<>\n]/', $f['school'])) $e['school'] = 'school';
        if ($f['rating'] < 1 || $f['rating'] > 5) $e['rating'] = 'rating';
        if (mb_strlen($f['text']) < self::TEXT_MIN || mb_strlen($f['text']) > self::TEXT_MAX) $e['text'] = 'text';
        if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($f['email']) > 254) $e['email'] = 'email';
        if (empty($in['conditions'])) $e['conditions'] = 'conditions';
        if (trim((string)($in['website'] ?? '')) !== '') $e['form'] = 'spam';   // champ piège invisible
        return [$f, $e];
    }

    /** Nouvel avis, en attente de validation. Renvoie son identifiant. */
    public function add(array $f, \DateTimeImmutable $now): string
    {
        $id = bin2hex(random_bytes(8));
        $this->store->update('reviews', function (array &$all) use ($id, $f, $now) {
            $all[$id] = $f + ['status' => 'pending', 'at' => $now->format(DATE_ATOM)];
        });
        return $id;
    }

    /** @return list<array> tous les avis, le plus récent d'abord, avec leur 'id' */
    public function all(): array
    {
        $out = [];
        foreach ($this->store->read('reviews') as $id => $r) $out[] = ['id' => (string)$id] + $r;
        usort($out, fn($a, $b) => strcmp($b['at'], $a['at']));
        return $out;
    }

    /** @return list<array> avis publiés, le plus récent d'abord */
    public function published(): array
    {
        return array_values(array_filter($this->all(), fn($r) => $r['status'] === 'published'));
    }

    public function publish(string $id, \DateTimeImmutable $now): bool
    {
        return (bool)$this->store->update('reviews', function (array &$all) use ($id, $now) {
            if (($all[$id]['status'] ?? null) !== 'pending') return false;
            $all[$id]['status'] = 'published';
            $all[$id]['published'] = $now->format(DATE_ATOM);
            return true;
        });
    }

    /** Refus ou suppression : l'avis disparaît. Renvoie l'avis supprimé (pour prévenir son auteur), ou null. */
    public function remove(string $id): ?array
    {
        return $this->store->update('reviews', function (array &$all) use ($id) {
            $r = $all[$id] ?? null;
            unset($all[$id]);
            return $r;
        });
    }
}
