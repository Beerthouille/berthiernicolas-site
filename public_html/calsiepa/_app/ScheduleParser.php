<?php
// =====================================================================
// Lecture du HTML de SIEPA. Vols et simulateurs : heures UTC (« Hs.ZULU »).
// Cours théoriques : heures locales d'Espagne. Chaque événement sort en UTC
// (les changements d'heure sont donc gérés). Sans grille du mois dans la
// réponse : exception, pour ne jamais effacer un mois à cause d'une erreur.
// =====================================================================
declare(strict_types=1);

namespace Calsiepa;

final class ScheduleParser
{
    /** @return list<array{id: string, ym: string, start: string, end: string, summary: string, location: string, description: string}> */
    public static function flights(string $html, int $year, int $month, string $tag): array
    {
        $xpath = self::month($html);
        $events = [];
        foreach ($xpath->query('//div[starts-with(@id,"DP_")]//li[starts-with(@id,"li_")]') as $li) {
            $id = substr($li->getAttribute('id'), 3);
            $times = self::text($xpath, './/div[@name="li_Hora"]', $li);
            $aircraft = self::text($xpath, './/div[@name="li_Mat"]', $li);
            $students = self::text($xpath, './/div[@name="li_Alums"]', $li);
            $instructor = self::text($xpath, './/div[@name="li_Inst"]', $li);
            $lesson = preg_match('/\(([^)]+)\)/', $students, $m) ? $m[1] : $students;
            $solo = preg_match('/^SOLO\b/i', $instructor) === 1;

            $summary = ($tag === 'S' ? '🖥️ ' : '✈️ ') . implode(' · ', array_filter([$aircraft, $lesson, $solo ? 'SOLO' : '']));
            $notes = array_filter([
                'Lesson: ' . $lesson,
                $solo ? 'Solo' : 'Instructor: ' . $instructor,
                strcasecmp($li->getAttribute('title'), 'SOLO') === 0 ? '' : $li->getAttribute('title'),
            ]);
            $event = self::event(($tag === 'S' ? 'sim-' : 'flight-') . $id, $li, $times, $year, $month, 'UTC', $summary, '', implode("\n", $notes));
            if ($event !== null) {
                $events[] = $event;
            }
        }
        return $events;
    }

    /** @return list<array{id: string, ym: string, start: string, end: string, summary: string, location: string, description: string}> */
    public static function classes(string $html, int $year, int $month): array
    {
        $xpath = self::month($html);
        $events = [];
        foreach ($xpath->query('//div[starts-with(@id,"DP_")]//li[.//div[starts-with(@id,"promo_li_")]]') as $li) {
            $id = substr($xpath->query('.//div[starts-with(@id,"promo_li_")]', $li)->item(0)->getAttribute('id'), 9);
            $parts = explode(' - ', self::text($xpath, './/div[@name="div_Profe"]', $li), 2);
            $notes = 'Teacher: ' . $parts[0] . (isset($parts[1]) ? "\nGroup: " . $parts[1] : '');
            $event = self::event(
                'class-' . $id,
                $li,
                self::text($xpath, './/*[contains(concat(" ",@class," ")," hora_li ")]', $li),
                $year,
                $month,
                'Europe/Madrid',
                '📚 ' . self::text($xpath, './/div[@name="div_asigName"]', $li),
                self::text($xpath, './/div[@name="div_Aula"]', $li),
                $notes
            );
            if ($event !== null) {
                $events[] = $event;
            }
        }
        return $events;
    }

    /** @return array<string, string> valeur => libellé, sans l'option vide « *** Select *** » */
    public static function options(string $html, string $selectName): array
    {
        $xpath = self::dom($html);
        $options = [];
        foreach ($xpath->query('//select[@name="' . $selectName . '"]/option[@value!=""]') as $option) {
            $options[$option->getAttribute('value')] = self::clean($option->textContent);
        }
        return $options;
    }

    public static function firstValue(string $html, string $name): string
    {
        $node = self::dom($html)->query('//input[@name="' . $name . '"]')->item(0);
        return $node === null ? '' : trim($node->getAttribute('value'));
    }

    /** @return list<array{0: string, 1: string}> [cours, promotion] */
    public static function courseTabs(string $html): array
    {
        $xpath = self::dom($html);
        $tabs = [];
        foreach ($xpath->query('//*[starts-with(@name,"btn6_")]') as $tab) {
            $text = self::clean($tab->textContent);
            $cut = strrpos($text, ' - ');
            if ($cut !== false) {
                $tabs[substr($text, 0, $cut) . '|' . substr($text, $cut + 3)] = [substr($text, 0, $cut), substr($text, $cut + 3)];
            }
        }
        return array_values($tabs);
    }

    private static function event(string $id, \DOMElement $li, string $times, int $year, int $month, string $zone, string $summary, string $location, string $description): ?array
    {
        $cell = $li;
        while ($cell instanceof \DOMElement && !str_starts_with($cell->getAttribute('id'), 'DP_')) {
            $cell = $cell->parentNode;
        }
        $day = $cell instanceof \DOMElement ? (int) substr($cell->getAttribute('id'), 3) : 0;
        if (!checkdate($month, $day, $year) || !preg_match('/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/', $times, $m)) {
            return null;
        }
        $tz = new \DateTimeZone($zone);
        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $start = new \DateTimeImmutable("$date {$m[1]}:{$m[2]}", $tz);
        $end = new \DateTimeImmutable("$date {$m[3]}:{$m[4]}", $tz);
        if ($end <= $start) {
            $end = $end->modify('+1 day');
        }
        $utc = new \DateTimeZone('UTC');
        return [
            'id' => $id,
            'ym' => sprintf('%04d-%02d', $year, $month),
            'start' => $start->setTimezone($utc)->format('Ymd\THis\Z'),
            'end' => $end->setTimezone($utc)->format('Ymd\THis\Z'),
            'summary' => $summary,
            'location' => $location,
            'description' => $description,
        ];
    }

    private static function month(string $html): \DOMXPath
    {
        if (!str_contains($html, 'numWeek_')) {
            throw new SiepaException('SIEPA did not return a month calendar.');
        }
        return self::dom($html);
    }

    private static function dom(string $html): \DOMXPath
    {
        if (!mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        }
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new \DOMXPath($doc);
    }

    private static function text(\DOMXPath $xpath, string $query, \DOMNode $context): string
    {
        $node = $xpath->query($query, $context)->item(0);
        return $node === null ? '' : self::clean($node->textContent);
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', $text)));
    }
}
