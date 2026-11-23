<?php
// E-mails en texte simple, envoyés par mail() chez IONOS (même principe que Navlog).
// En développement (serveur PHP local, tests) ou si $outbox est donné : écrits dans un fichier.
declare(strict_types=1);

namespace QNH;

final class Mailer
{
    public function __construct(private readonly string $from, private readonly string $fromName, private readonly ?string $outbox = null)
    {
    }

    public function send(string $to, string $subject, string $text, ?string $replyTo = null): bool
    {
        // Pas de saut de ligne dans les en-têtes : empêche l'injection d'en-têtes par un champ du formulaire
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject . ($replyTo ?? ''))) return false;
        if ($replyTo !== null && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $replyTo = null;
        $headers = [
            'From' => "{$this->fromName} <{$this->from}>",
            'Reply-To' => $replyTo ?? $this->from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
        ];
        $body = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $text));
        if ($this->outbox !== null) {
            if (!is_dir($this->outbox)) mkdir($this->outbox, 0700, true);
            // hrtime : les fichiers se trient dans l'ordre d'envoi, même dans la même seconde
            $name = $this->outbox . '/' . gmdate('Ymd-His') . '-' . sprintf('%020d', hrtime(true)) . '-' . bin2hex(random_bytes(2)) . '.txt';
            $dump = "To: $to\nSubject: $subject\n" . implode("\n", array_map(fn($k, $v) => "$k: $v", array_keys($headers), $headers)) . "\n\n$text\n";
            return file_put_contents($name, $dump) !== false;
        }
        $encoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        return mail($to, $encoded, $body, $headers, '-f' . $this->from);
    }
}
