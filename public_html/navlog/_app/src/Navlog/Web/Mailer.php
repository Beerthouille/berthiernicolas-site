<?php
// =====================================================================
// E-mails du site (abonnement, résiliation, mot de passe oublié), en texte
// simple (les webmails retirent les styles). Envoi par mail() chez IONOS,
// expéditeur contact@berthiernicolas.fr ; en développement (serveur PHP
// local) ou si $outbox est donné, le message est écrit dans un fichier.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class Mailer
{
    public function __construct(private readonly string $from, private readonly ?string $outbox = null)
    {
    }

    public function send(string $to, string $subject, string $text): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
            return false;
        }
        $headers = [
            'From' => "Navlog Maker <{$this->from}>",
            'Reply-To' => $this->from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
        ];
        $body = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $text . "\n\n-- \nNavlog Maker · berthiernicolas.fr\n"));
        if ($this->outbox !== null) {
            @mkdir($this->outbox, 0700, true);
            $name = $this->outbox . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.txt';
            $head = implode("\r\n", array_map(static fn($k, $v) => "$k: $v", array_keys($headers), $headers));
            return file_put_contents($name, "To: $to\r\nSubject: $subject\r\n$head\r\n\r\n$body") !== false;
        }
        return mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $body, $headers, '-f' . $this->from);
    }
}
