<?php

$sourceUrl = 'https://api.skello.io/users/2069075/feeds/ics/0_75092899921_425.ics';


function transformSummary(string $summary): string
{
    $summary = trim($summary);

    if (preg_match('/^Shift:\s*Receptionniste$/i', $summary)) {
        return '👩🏼‍💻 Réceptionniste';
    }

    if (preg_match('/^Shift:\s*Chef(fe)?\s+de\s+r(?:é|e)ception$/i', $summary)) {
        return '👩🏼‍💻 Cheffe de réception';
    }

    if (preg_match('/^Shift:\s*Formation$/i', $summary)) {
        return '📚 Formation';
    }

    return $summary;
}



$rawIcs = @file_get_contents($sourceUrl);

if ($rawIcs === false || trim($rawIcs) === '') {
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: inline; filename="skello-clean-error.ics"');

    echo "BEGIN:VCALENDAR\r\n";
    echo "VERSION:2.0\r\n";
    echo "PRODID:-//berthiernicolas.fr//Skello Proxy Error//FR\r\n";
    echo "X-ERROR:Could not fetch Skello ICS\r\n";
    echo "END:VCALENDAR\r\n";
    exit;
}


$lines = preg_split("/\r\n|\n|\r/", $rawIcs);

$output = "";
$insideEvent = false;
$tempEvent = [];
$skipEvent = false;

foreach ($lines as $line) {

    // Detect start of VEVENT block
    if (trim($line) === 'BEGIN:VEVENT') {
        $insideEvent = true;
        $tempEvent = [];
        $skipEvent = false;
    }

    if ($insideEvent) {
        // Store line temporarily
        $tempEvent[] = $line;

        // Detect SUMMARY inside this event
        if (stripos($line, 'SUMMARY:') === 0) {
            $originalSummary = substr($line, strlen('SUMMARY:'));

            // If it's a rest day → mark to skip ENTIRE event
            if (preg_match('/Repos|Congé payé/i', $originalSummary)) {
                $skipEvent = true;
            } else {
                // Otherwise transform the summary
                $newSummary = transformSummary($originalSummary);
                $tempEvent[count($tempEvent)-1] = "SUMMARY:" . $newSummary;
            }
        }
    }

    // Detect end of VEVENT block
    if (trim($line) === 'END:VEVENT' && $insideEvent) {
        $insideEvent = false;

        // Only output the event if it's NOT a rest day
        if (!$skipEvent) {
            foreach ($tempEvent as $evLine) {
                $output .= $evLine . "\r\n";
            }
        }

        continue; 
    }

    // Lines outside events: copy normally
    if (!$insideEvent && trim($line) !== 'END:VEVENT' && trim($line) !== 'BEGIN:VEVENT') {
        $output .= $line . "\r\n";
    }
}


header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="skello-clean.ics"');

echo $output;
