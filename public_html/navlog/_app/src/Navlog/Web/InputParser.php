<?php
// =====================================================================
// Vérifie et normalise ce que la page envoie.
// Renvoie l'entrée du FlightPlanner + les erreurs par champ
// (« outbound.legs.3.altitude » => message).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

use Navlog\Altitude;
use Navlog\RefData;

final class InputParser
{
    /** @var array<string, string> */
    private array $errors = [];

    public function __construct(private readonly RefData $ref)
    {
    }

    /** @return array{0: array, 1: array<string, string>} */
    public function parse(array $body): array
    {
        $this->errors = [];
        $f = is_array($body['flight'] ?? null) ? $body['flight'] : [];

        $flight = [
            'date' => $this->date($f['date'] ?? '', 'flight.date'),
            'callsignOut' => $this->text($f['callsignOut'] ?? '', 'flight.callsignOut', 12, true),
            'callsignIn' => $this->text($f['callsignIn'] ?? '', 'flight.callsignIn', 12, false),
            'registration' => $this->registration($f['registration'] ?? ''),
            'studentCode' => $this->text($f['studentCode'] ?? '', 'flight.studentCode', 20, false),
            'notam' => $this->text($f['notam'] ?? '', 'flight.notam', 40, false),
            'signature' => $this->signature($f['signature'] ?? ''),
            'signatureImage' => $this->signatureImage($f['signatureImage'] ?? ''),
        ];
        $outbound = $this->nav($body['outbound'] ?? [], 'outbound');
        $input = [
            'registration' => $flight['registration'],
            'pilotKg' => $this->number($f['pilotKg'] ?? null, 'flight.pilotKg', 30, 160, true),
            'instructorKg' => $this->number($f['instructorKg'] ?? 0, 'flight.instructorKg', 0, 160, false) ?? 0.0,
            'baggageKg' => $this->number($f['baggageKg'] ?? 0, 'flight.baggageKg', 0, 100, false) ?? 0.0,
            'wingLockersKg' => $this->number($f['wingLockersKg'] ?? 0, 'flight.wingLockersKg', 0, 20, false) ?? 0.0,
            'outbound' => $outbound,
            // Nav locale (retour au terrain de départ) : pas de nav retour
            'inbound' => self::needsInbound($outbound) ? $this->nav($body['inbound'] ?? [], 'inbound') : null,
            'flight' => $flight,
        ];
        return [$input, $this->errors];
    }

    /**
     * « Mass and balance standard » : seulement l'avion, les masses, la date, le code élève,
     * le NOTAM, la signature et l'aérodrome du TAF.
     * @return array{0: array, 1: array<string, string>}
     */
    public function parseStandard(array $body): array
    {
        $this->errors = [];
        $f = is_array($body['flight'] ?? null) ? $body['flight'] : [];
        $s = is_array($body['standard'] ?? null) ? $body['standard'] : [];
        $flight = [
            'date' => $this->date($f['date'] ?? '', 'flight.date'),
            'registration' => $this->registration($f['registration'] ?? ''),
            'studentCode' => $this->text($f['studentCode'] ?? '', 'flight.studentCode', 20, false),
            'notam' => $this->text($f['notam'] ?? '', 'flight.notam', 40, false),
            'signature' => $this->signature($f['signature'] ?? ''),
            'signatureImage' => $this->signatureImage($f['signatureImage'] ?? ''),
        ];
        $input = [
            'registration' => $flight['registration'],
            'pilotKg' => $this->number($f['pilotKg'] ?? null, 'flight.pilotKg', 30, 160, true),
            'instructorKg' => $this->number($f['instructorKg'] ?? 0, 'flight.instructorKg', 0, 160, false) ?? 0.0,
            'baggageKg' => $this->number($f['baggageKg'] ?? 0, 'flight.baggageKg', 0, 100, false) ?? 0.0,
            'wingLockersKg' => $this->number($f['wingLockersKg'] ?? 0, 'flight.wingLockersKg', 0, 20, false) ?? 0.0,
            'aerodrome' => $this->aerodrome($s['aerodrome'] ?? '', 'standard.aerodrome'),
            'flight' => $flight,
        ];
        return [$input, $this->errors];
    }

    /** Un retour n'existe que si la destination aller n'est pas le terrain de départ. */
    public static function needsInbound(?array $outbound): bool
    {
        $dep = $outbound['trip']['departure'] ?? '';
        $arr = $outbound['trip']['arrival'] ?? '';
        return $dep === '' || $arr === '' || strcasecmp($dep, $arr) !== 0;
    }

    private function nav(mixed $n, string $path): array
    {
        $n = is_array($n) ? $n : [];
        $trip = is_array($n['trip'] ?? null) ? $n['trip'] : [];
        $dep = $this->aerodrome($trip['departure'] ?? '', "$path.trip.departure");
        $arr = $this->aerodrome($trip['arrival'] ?? '', "$path.trip.arrival");
        $out = [
            'departureTime' => $this->time($n['departureTime'] ?? '', "$path.departureTime"),
            'trip' => [
                'departure' => $dep,
                'exit' => $this->procedure($dep, $trip['exit'] ?? '', 'exits', "$path.trip.exit"),
                'points' => $this->waypoints($trip['points'] ?? [], "$path.trip.points"),
                'entry' => $this->procedure($arr, $trip['entry'] ?? '', 'entries', "$path.trip.entry"),
                'arrival' => $arr,
            ],
            'alternate' => null,
            'legs' => [],
        ];
        $alt = is_array($n['alternate'] ?? null) ? $n['alternate'] : [];
        if (trim((string)($alt['arrival'] ?? '')) !== '') {
            $altAd = $this->aerodrome($alt['arrival'], "$path.alternate.arrival");
            $out['alternate'] = [
                'exit' => $this->procedure($arr, $alt['exit'] ?? '', 'exits', "$path.alternate.exit"),
                'points' => $this->waypoints($alt['points'] ?? [], "$path.alternate.points"),
                'entry' => $this->procedure($altAd, $alt['entry'] ?? '', 'entries', "$path.alternate.entry"),
                'arrival' => $altAd,
            ];
        }
        foreach (array_values(is_array($n['legs'] ?? null) ? $n['legs'] : []) as $i => $leg) {
            if ($i >= 250 || !is_array($leg)) break;   // garde-fou : 2 × 100 points + procédures et TOC / TOD y tiennent
            $k = $i + 1;
            $p = "$path.legs.$k";
            $out['legs'][$k] = [
                'altitude' => $this->altitude($leg['altitude'] ?? '', "$p.altitude"),
                'windDir' => $this->number($leg['windDir'] ?? null, "$p.windDir", 0, 360, true),
                'windSpeed' => $this->number($leg['windSpeed'] ?? null, "$p.windSpeed", 0, 99, true),
                'fuelMode' => $this->fuelMode($leg['fuelMode'] ?? '', "$p.fuelMode"),
            ];
        }
        return $out;
    }

    // ----- Champs -----

    private function text(mixed $v, string $path, int $max, bool $required): string
    {
        $s = trim(is_scalar($v) ? (string)$v : '');
        if ($s === '' && $required) {
            $this->errors[$path] = 'Required';
        } elseif (mb_strlen($s) > $max || preg_match('/[\x00-\x1F<>]/', $s)) {
            $this->errors[$path] = 'Invalid';
        }
        return $s;
    }

    /** Nom du pilote pour la case « Signature » des fiches M&B : lettres, espaces, - ' . seulement. */
    private function signature(mixed $v): string
    {
        $s = trim((string)preg_replace('/\s+/u', ' ', is_scalar($v) ? (string)$v : ''));
        if ($s !== '' && (mb_strlen($s) > 40 || !preg_match("/^[\\p{L} .'\\-]+$/u", $s))) {
            $this->errors['flight.signature'] = 'Letters only (max 40)';
            return '';
        }
        return $s;
    }

    /** Signature dessinée à la page : PNG en base64 (sans « data:… ») ; vide si aucune. */
    private function signatureImage(mixed $v): string
    {
        $png = self::pngDataUrl($v);
        if ($png === null) {
            $this->errors['flight.signatureImage'] = 'Signature drawing not readable: clear it and sign again';
            return '';
        }
        return $png;
    }

    /**
     * « data:image/png;base64,… » -> base64 du PNG ; '' si vide ; null si ce n'est pas un petit PNG
     * (60 Ko et 1600 × 800 px au plus : la case Signature est petite).
     */
    public static function pngDataUrl(mixed $v): ?string
    {
        if (!is_string($v) || trim($v) === '') return '';
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', trim($v), $m)) return null;
        $raw = base64_decode($m[1], true);
        if ($raw === false || strlen($raw) > 60_000) return null;
        $dim = @getimagesizefromstring($raw);
        return $dim && $dim[2] === IMAGETYPE_PNG && $dim[0] <= 1600 && $dim[1] <= 800 ? $m[1] : null;
    }

    private function number(mixed $v, string $path, float $min, float $max, bool $required): ?float
    {
        if ($v === null || (is_string($v) && trim($v) === '')) {
            if ($required) $this->errors[$path] = 'Required';
            return null;
        }
        $s = is_string($v) ? str_replace(',', '.', trim($v)) : $v;
        if (!is_numeric($s) || (float)$s < $min || (float)$s > $max) {
            $this->errors[$path] = "Between $min and $max";
            return null;
        }
        return (float)$s;
    }

    private function date(mixed $v, string $path): string
    {
        $s = is_string($v) ? trim($v) : '';
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s, new \DateTimeZone('UTC'));
        if (!$d || $d->format('Y-m-d') !== $s) {
            $this->errors[$path] = 'Required';
        }
        return $s;
    }

    private function time(mixed $v, string $path): ?string
    {
        $s = is_string($v) ? trim($v) : '';
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s)) {
            $this->errors[$path] = 'Required (HH:MM UTC)';
            return null;
        }
        return $s;
    }

    private function registration(mixed $v): string
    {
        $s = trim(is_string($v) ? $v : '');
        $a = $s === '' ? null : $this->ref->aircraft($s);
        if ($a === null) {
            $this->errors['flight.registration'] = 'Required';
            return '';
        }
        return $a['registration'];
    }

    private function aerodrome(mixed $v, string $path): string
    {
        $s = strtoupper(trim(is_string($v) ? $v : ''));
        $p = $s === '' ? null : $this->ref->point($s);
        if ($p === null || $p['type'] !== 'Aerodrome') {
            $this->errors[$path] = 'Required';
            return '';
        }
        return $p['name'];
    }

    private function procedure(string $airfield, mixed $v, string $kind, string $path): string
    {
        $s = trim(is_string($v) ? $v : '');
        if ($s === '' || $airfield === '') {
            return '';
        }
        foreach ($this->ref->ctrRoutes as $r) {
            $use = strtoupper($r['use']);
            $ok = $kind === 'exits' ? $use !== 'ENTRY' : $use !== 'EXIT';
            if ($ok && strcasecmp($r['airfield'], $airfield) === 0 && strcasecmp($r['name'], $s) === 0) {
                return $r['name'];
            }
        }
        $this->errors[$path] = 'Unknown procedure';
        return '';
    }

    /** @return list<string> */
    private function waypoints(mixed $v, string $path): array
    {
        $out = [];
        foreach (is_array($v) ? array_values($v) : [] as $i => $name) {
            $s = trim(is_string($name) ? $name : '');
            if ($s === '') continue;
            $p = $this->ref->point($s);
            // point CTR accepté : CTR d'un autre terrain traversée sans y atterrir
            if ($p === null || !in_array($p['type'], [RefData::WAYPOINT, 'CTR point'], true)) {
                $this->errors["$path.$i"] = 'Unknown point';
                continue;
            }
            $out[] = $p['name'];
        }
        if (count($out) > FormData::MAX_TURNING_POINTS) {
            $this->errors[$path] = 'Max ' . FormData::MAX_TURNING_POINTS . ' points';
            $out = array_slice($out, 0, FormData::MAX_TURNING_POINTS);
        }
        return $out;
    }

    private function altitude(mixed $v, string $path): ?string
    {
        $s = strtoupper(trim(is_scalar($v) ? (string)$v : ''));
        if ($s === '') {
            $this->errors[$path] = 'Required';
            return null;
        }
        $ft = Altitude::parse($s);
        if (!preg_match('/^(FL\s?\d{2,3}|\d{3,5})$/', $s) || $ft === null || $ft < 500 || $ft > 19500) {
            $this->errors[$path] = 'Feet (e.g. 5500) or FL (e.g. FL75)';
            return null;
        }
        return str_replace(' ', '', $s);
    }

    private function fuelMode(mixed $v, string $path): ?string
    {
        $s = trim(is_string($v) ? $v : '');
        if ($s === '' || strcasecmp($s, 'auto') === 0) {
            return null;
        }
        foreach (array_keys($this->ref->setting('fuelFlows')) as $mode) {
            if (strcasecmp($mode, $s) === 0) return $mode;
        }
        $this->errors[$path] = 'Unknown fuel mode';
        return null;
    }
}
