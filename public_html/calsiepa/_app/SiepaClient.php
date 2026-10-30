<?php
// =====================================================================
// Client de siepa.es (ASP classique, pas d'API) : connexion avec le compte
// de l'élève, puis lecture seule des pages de programmation. Une session
// expirée répond 200 après une redirection : assertLoggedIn() la détecte,
// sinon un calendrier se viderait au lieu de rester tel quel.
// =====================================================================
declare(strict_types=1);

namespace Calsiepa;

class SiepaException extends \RuntimeException {}

// Identifiants refusés par SIEPA : pas de nouvel essai rapproché (blocage du compte).
final class SiepaRejected extends SiepaException {}

// SIEPA coupe souvent les sessions au hasard : Sync se reconnecte et recommence.
final class SiepaSessionLost extends SiepaException {}

class SiepaClient
{
    private const BASE = 'https://siepa.es';
    private const FLIGHTS_PAGE = '/SIEPA/programa_16Bv4/carga_inicial.asp';
    private const CLASSES_PAGE = '/SIEPA/programa_t16Bv4/pide_datos_ini.asp';

    private \CurlHandle $ch;

    public function __construct()
    {
        $this->ch = curl_init();
        curl_setopt_array($this->ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_COOKIEFILE => '', // cookies gardés en mémoire, le temps de cette connexion
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; calsiepa; +https://berthiernicolas.fr)',
        ]);
    }

    public function login(string $oaci, string $user, string $pass): void
    {
        $this->request('/login2_esp.asp');
        [$body] = $this->send('/SIEPA/verify_new.asp', self::loginBody($oaci, $user, $pass));
        $body = trim($body);
        if ($body === 'CAMBIA') {
            throw new SiepaRejected('SIEPA asks you to change your password. Change it on siepa.es, then connect again.');
        }
        if ($body !== '') {
            throw new SiepaRejected('SIEPA refused this ICAO code, username or password.');
        }
        $this->request('/siepa.asp');
    }

    // Même encodage que login.js : Base64 sans encodage d'URL, donc texte envoyé tel quel.
    public static function loginBody(string $oaci, string $user, string $pass): string
    {
        $encode = static fn(string $v): string => base64_encode(str_replace('+', '$_$', trim($v)));
        return 'oaci=' . $encode($oaci) . '&user=' . $encode($user) . '&pass=' . $encode($pass);
    }

    /** Base, et cours + promotion de l'élève (onglets du tableau de bord « ATPL T4 EASA - 26200 »). */
    public function detect(): array
    {
        $base = ScheduleParser::firstValue($this->request(self::FLIGHTS_PAGE), 'seBase');
        if ($base === '') {
            throw new SiepaException('No SIEPA base found for this account.');
        }
        $this->request(self::CLASSES_PAGE);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $courses = ScheduleParser::options(
            $this->request('/SIEPA/programa_t16Bv4/asp/carga_cursos.asp', 'BaseId=' . $base . '&Fecha=1/' . $now->format('n/Y'), self::CLASSES_PAGE),
            'Pt_Curso_Id'
        );

        $found = [];
        foreach (ScheduleParser::courseTabs($this->request('/siepa.asp')) as [$courseName, $promoName]) {
            $courseId = array_search($courseName, $courses, true);
            if ($courseId === false) {
                continue;
            }
            $promos = ScheduleParser::options(
                $this->request('/SIEPA/programa_t16Bv4/asp/carga_promociones.asp', 'BaseId=' . $base . '&CursoId=' . $courseId, self::CLASSES_PAGE),
                'Pt_Promocion_Id'
            );
            $promoId = array_search($promoName, $promos, true);
            if ($promoId !== false) {
                $found[] = ['course' => (string) $courseId, 'promo' => (string) $promoId];
            }
        }
        return ['base' => $base, 'courses' => $found];
    }

    public function flights(string $base, int $year, int $month, string $tag): string
    {
        return $this->request(
            '/SIEPA/programa_16Bv4/asp/carga_calendario.asp',
            "month=$month&year=$year&BaseId=$base&CursoId=&vPromo=&tagPr=$tag",
            self::FLIGHTS_PAGE
        );
    }

    public function classes(string $base, string $course, string $promo, int $year, int $month): string
    {
        return $this->request(
            '/SIEPA/programa_t16Bv4/muestra_programa.asp',
            "BaseId=$base&CursoId=$course&Mes=$month&Anio=$year&PromoId=$promo&AulaId=&ProfeId=",
            self::CLASSES_PAGE
        );
    }

    public static function assertLoggedIn(string $finalUrl, string $body): void
    {
        if (stripos($finalUrl, 'error_timeout') !== false || stripos($body, "location.href='/login.htm'") !== false) {
            throw new SiepaSessionLost('SIEPA keeps ending the session.');
        }
    }

    private function request(string $path, ?string $post = null, ?string $referer = null): string
    {
        [$body, $url] = $this->send($path, $post, $referer);
        self::assertLoggedIn($url, $body);
        return $body;
    }

    /** @return array{0: string, 1: string} corps de la réponse, adresse finale */
    private function send(string $path, ?string $post, ?string $referer = null): array
    {
        curl_setopt_array($this->ch, [
            CURLOPT_URL => self::BASE . $path,
            CURLOPT_POST => $post !== null,
            CURLOPT_HTTPGET => $post === null,
            CURLOPT_REFERER => self::BASE . ($referer ?? '/siepa.asp'),
            CURLOPT_HTTPHEADER => $post === null ? [] : [
                'Content-Type: application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With: XMLHttpRequest',
            ],
        ]);
        if ($post !== null) {
            curl_setopt($this->ch, CURLOPT_POSTFIELDS, $post);
        }
        $body = curl_exec($this->ch);
        if ($body === false) {
            throw new SiepaException('SIEPA cannot be reached: ' . curl_error($this->ch));
        }
        $status = curl_getinfo($this->ch, CURLINFO_HTTP_CODE);
        if ($status >= 400) {
            throw new SiepaException("SIEPA answered HTTP $status.");
        }
        return [$body, (string) curl_getinfo($this->ch, CURLINFO_EFFECTIVE_URL)];
    }
}
