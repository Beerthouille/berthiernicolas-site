<?php
// Fichier iCalendar (RFC 5545) d'un abonnement : heures en UTC, identifiant stable par événement.
declare(strict_types=1);

namespace Calsiepa;

final class Ics
{
    public static function render(string $name, array $events, ?string $warning, \DateTimeImmutable $now, int $refreshMinutes): string
    {
        $stamp = $now->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//berthiernicolas.fr//calsiepa//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escape($name),
            "REFRESH-INTERVAL;VALUE=DURATION:PT{$refreshMinutes}M",
            "X-PUBLISHED-TTL:PT{$refreshMinutes}M",
        ];
        foreach ($events as $event) {
            array_push($lines, 'BEGIN:VEVENT', 'UID:' . $event['id'] . '@calsiepa.berthiernicolas.fr', "DTSTAMP:$stamp",
                'DTSTART:' . $event['start'], 'DTEND:' . $event['end'], 'SUMMARY:' . self::escape($event['summary']));
            if ($event['location'] !== '') {
                $lines[] = 'LOCATION:' . self::escape($event['location']);
            }
            if ($event['description'] !== '') {
                $lines[] = 'DESCRIPTION:' . self::escape($event['description']);
            }
            $lines[] = 'END:VEVENT';
        }
        if ($warning !== null) {
            array_push($lines, 'BEGIN:VEVENT', 'UID:warning@calsiepa.berthiernicolas.fr', "DTSTAMP:$stamp",
                'DTSTART;VALUE=DATE:' . $now->format('Ymd'), 'SUMMARY:' . self::escape('⚠️ SIEPA calendar stopped updating'),
                'DESCRIPTION:' . self::escape($warning), 'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private static function escape(string $text): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $text);
    }

    // Lignes de 75 octets au plus, sans couper un caractère UTF-8.
    private static function fold(string $line): string
    {
        $out = '';
        $length = 0;
        foreach (mb_str_split($line, 1, 'UTF-8') as $char) {
            $size = strlen($char);
            if ($length + $size > 75) {
                $out .= "\r\n ";
                $length = 1;
            }
            $out .= $char;
            $length += $size;
        }
        return $out;
    }
}
