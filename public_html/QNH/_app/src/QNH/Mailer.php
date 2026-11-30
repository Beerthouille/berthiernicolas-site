<?php
// E-mails envoyés par mail() chez IONOS (même principe que Navlog) : le texte simple (repli) et la même chose en HTML,
// aux couleurs du site (fond nuit, QNH FORMATION, boutons verts). Le HTML est construit à partir du texte :
// « Libellé : https://… » seul sur sa ligne devient un bouton, « … : 123456 » un code mis en avant, les autres liens cliquables.
// En développement (serveur PHP local, tests) ou si $outbox est donné : écrits dans un fichier (.txt, et .html pour l'aperçu).
declare(strict_types=1);

namespace QNH;

final class Mailer
{
    private const INK = '#F2F5F7';
    private const MUTED = '#9AA7B3';
    private const GROUND = '#05080C';
    private const PANEL = '#0E151D';
    private const GREEN = '#3BE38A';
    private const LINK = '#38D9FF';
    private const HEAD = "Anton,Impact,'Arial Narrow',sans-serif";
    private const BODY = "B612,Verdana,Arial,sans-serif";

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
        ];
        if ($this->outbox !== null) {
            if (!is_dir($this->outbox)) mkdir($this->outbox, 0700, true);
            // hrtime : les fichiers se trient dans l'ordre d'envoi, même dans la même seconde
            $name = $this->outbox . '/' . gmdate('Ymd-His') . '-' . sprintf('%020d', hrtime(true)) . '-' . bin2hex(random_bytes(2));
            $dump = "To: $to\nSubject: $subject\n" . implode("\n", array_map(fn($k, $v) => "$k: $v", array_keys($headers), $headers)) . "\n\n$text\n";
            return file_put_contents("$name.txt", $dump) !== false && file_put_contents("$name.html", self::html($subject, $text)) !== false;
        }
        [$headers, $body] = self::compose($subject, $text, $headers);
        $encoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        return mail($to, $encoded, $body, $headers, '-f' . $this->from);
    }

    /** [en-têtes, corps] d'un message multipart/alternative : le texte simple d'abord, puis le HTML (préféré par les clients). */
    public static function compose(string $subject, string $text, array $headers): array
    {
        $boundary = 'qnh-' . bin2hex(random_bytes(12));
        $crlf = fn(string $s) => str_replace("\n", "\r\n", str_replace("\r\n", "\n", $s));
        $body = "This is a multi-part message in MIME format.\r\n\r\n"
            . "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($crlf($text)) . "\r\n\r\n"
            . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($crlf(self::html($subject, $text))) . "\r\n\r\n"
            . "--$boundary--\r\n";
        return [$headers + ['Content-Type' => "multipart/alternative; boundary=\"$boundary\""], $body];
    }

    /** Le texte de l'e-mail dans la mise en page QNH (tableaux et styles en ligne : ce que lisent Gmail, Outlook, Apple Mail). */
    public static function html(string $subject, string $text): string
    {
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Liens dans une phrase : cliquables, sans avaler la ponctuation finale
        $links = fn(string $s) => preg_replace('~https?://[^\s<]*[^\s<.,;:!?)]~', '<a href="$0" style="color:' . self::LINK . ';">$0</a>', $s);
        // Couleur et police sur chaque <p> : certains webmails imposent p { color:#000 } et ignorent l'héritage de la cellule
        $p = fn(string $html, string $style = '') => '<p style="margin:0 0 18px;font-family:' . self::BODY . ';font-size:16px;line-height:1.6;color:' . self::INK . ';' . $style . '">' . $html . '</p>';
        $button = fn(string $label, string $url) => '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 22px;"><tr>'
            . '<td bgcolor="' . self::GREEN . '" style="background:' . self::GREEN . ';">'
            . '<a href="' . $e($url) . '" style="display:inline-block;padding:14px 24px;font-family:' . self::BODY . ';font-size:16px;font-weight:bold;color:' . self::GROUND . ';text-decoration:none;">'
            . $e($label) . '</a></td></tr></table>';

        $out = '';
        foreach (preg_split("/\n{2,}/", trim(str_replace("\r\n", "\n", $text))) as $para) {
            $lines = explode("\n", $para);
            if (count($lines) === 1 && preg_match('~^(.*\S)\s+(https?://\S+)$~u', $lines[0], $m)) {
                // « Libellé : lien » : un bouton ; libellé trop long pour un bouton : la phrase, puis le bouton
                $label = rtrim($m[1], ' :');
                $out .= mb_strlen($label) <= 40 ? $button($label, $m[2]) : $p($e($label)) . $button('Open the link', $m[2]);
            } elseif (count($lines) === 1 && preg_match('~^(.*:)\s*(\d{6})$~u', $lines[0], $m)) {
                // Code de connexion : gros, espacé, en vert
                $out .= $p($e($m[1]), 'margin-bottom:8px;')
                    . '<p style="margin:0 0 22px;"><span style="display:inline-block;padding:12px 20px;background:' . self::GROUND . ';font-family:' . self::HEAD . ';font-size:40px;line-height:1;letter-spacing:8px;color:' . self::GREEN . ';">' . $m[2] . '</span></p>';
            } else {
                $out .= $p(implode('<br>', array_map(fn($l) => $links($e($l)), $lines)));
            }
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="dark"><meta name="supported-color-schemes" content="dark"><title>' . $e($subject) . '</title>'
            . '<link href="https://fonts.googleapis.com/css2?family=Anton&amp;family=B612:wght@400;700&amp;display=swap" rel="stylesheet"></head>'
            . '<body style="margin:0;padding:0;background:' . self::GROUND . ';">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . self::GROUND . '" style="background:' . self::GROUND . ';"><tr><td align="center" style="padding:28px 12px;">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">'
            . '<tr><td style="padding:0 4px 16px;font-family:' . self::HEAD . ';font-size:32px;line-height:1;text-transform:uppercase;color:' . self::INK . ';">'
            . 'QNH <span style="color:' . self::GREEN . ';">FORMATION</span></td></tr>'
            . '<tr><td bgcolor="' . self::GREEN . '" style="height:4px;line-height:4px;font-size:0;background:' . self::GREEN . ';">&nbsp;</td></tr>'
            . '<tr><td bgcolor="' . self::PANEL . '" style="padding:32px 28px 14px;background:' . self::PANEL . ';font-family:' . self::BODY . ';font-size:16px;line-height:1.6;color:' . self::INK . ';">'
            . $out . '</td></tr>'
            // shortcut: adresse du site écrite en dur (le Mailer ne connaît pas la config) ; à passer au constructeur si un autre domaine arrive
            . '<tr><td style="padding:18px 4px;font-family:' . self::BODY . ';font-size:13px;line-height:1.5;color:' . self::MUTED . ';">'
            . 'QNH Formation · ATPL and PPL theory, one-on-one · <a href="https://berthiernicolas.fr/" style="color:' . self::MUTED . ';">berthiernicolas.fr</a></td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
