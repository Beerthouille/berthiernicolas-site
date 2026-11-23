<?php
// Données en fichiers JSON (_app/var), comme Navlog. Chaque modification se fait sous verrou
// exclusif : deux réservations simultanées sont traitées l'une après l'autre, jamais mélangées.
declare(strict_types=1);

namespace QNH;

final class Store
{
    public function __construct(private readonly string $dir)
    {
        if (!is_dir($dir)) mkdir($dir, 0700, true);
    }

    public function read(string $name): array
    {
        $file = $this->file($name);
        if (!is_file($file)) return [];
        $fh = fopen($file, 'rb');
        flock($fh, LOCK_SH);
        $raw = stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        return self::decode($raw, $file);
    }

    /**
     * Lit, modifie et réécrit un fichier sous verrou. $fn reçoit les données par référence
     * et renvoie un résultat ; si $fn lève une exception, rien n'est écrit.
     */
    public function update(string $name, callable $fn): mixed
    {
        $file = $this->file($name);
        $fh = fopen($file, 'c+b');
        if ($fh === false) throw new \RuntimeException("Impossible d'ouvrir $file");
        try {
            flock($fh, LOCK_EX);
            $data = self::decode(stream_get_contents($fh), $file);
            $result = $fn($data);
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, $json);
            fflush($fh);
            return $result;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function file(string $name): string
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $name)) throw new \InvalidArgumentException("Nom de fichier invalide : $name");
        return "{$this->dir}/$name.json";
    }

    private static function decode(string|false $raw, string $file): array
    {
        if ($raw === false || trim($raw) === '') return [];
        $data = json_decode($raw, true);
        // Un fichier illisible ne doit jamais être écrasé par un tableau vide : on s'arrête.
        if (!is_array($data)) throw new \RuntimeException("Fichier de données illisible : $file");
        return $data;
    }
}
