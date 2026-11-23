<?php
// Fichier d'agenda (.ics) d'une réservation confirmée : « Ajouter à mon agenda ».
declare(strict_types=1);

namespace QNH;

final class Ics
{
    public static function event(array $b, string $title, string $description, \DateTimeZone $tz, \DateTimeImmutable $now): string
    {
        $start = (new \DateTimeImmutable($b['start'], $tz))->setTimezone(new \DateTimeZone('UTC'));
        $end = $start->modify("+{$b['minutes']} minutes");
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//QNH Formation//Reservations//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . $b['id'] . '@qnh-formation',
            'DTSTAMP:' . $now->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'DTSTART:' . $start->format('Ymd\THis\Z'),
            'DTEND:' . $end->format('Ymd\THis\Z'),
            'SUMMARY:' . self::escape($title),
            'DESCRIPTION:' . self::escape($description),
            'END:VEVENT',
            'END:VCALENDAR',
        ];
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    private static function escape(string $s): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $s);
    }

    /** Lignes de 75 octets maximum (RFC 5545), sans couper un caractère UTF-8. */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) $cut--;
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line;
    }
}
