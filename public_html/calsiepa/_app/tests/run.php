<?php
// Tests sans réseau : C:\Users\polik\php84\php.exe public_html\calsiepa\_app\tests\run.php
declare(strict_types=1);

use Calsiepa\Accounts;
use Calsiepa\Ics;
use Calsiepa\ScheduleParser;
use Calsiepa\SiepaClient;
use Calsiepa\SiepaException;
use Calsiepa\SiepaRejected;
use Calsiepa\SiepaSessionLost;
use Calsiepa\Sync;

require dirname(__DIR__) . '/SiepaClient.php';
require dirname(__DIR__) . '/ScheduleParser.php';
require dirname(__DIR__) . '/Ics.php';
require dirname(__DIR__) . '/Accounts.php';
require dirname(__DIR__) . '/Sync.php';

date_default_timezone_set('Europe/Madrid');
$failed = 0;
$check = static function (string $name, mixed $got, mixed $want) use (&$failed): void {
    if ($got === $want) {
        echo "ok   $name\n";
        return;
    }
    $failed++;
    echo "FAIL $name\n  got:  " . var_export($got, true) . "\n  want: " . var_export($want, true) . "\n";
};

// Même structure que les réponses observées sur siepa.es (identifiants inventés).
$flightsHtml = <<<'HTML'
<script>var x = '<li id="li_0">';</script>
<table><tbody><tr id="numWeek_3"><td>
<div>13</div><div class="div_progs pdatos" id="DP_13"><ul class="ul_pl">
<li id="li_1001" class="rosa " title="Exam" onclick="Javascript:detail_programming(1001,'P');">
  <div name="li_Hora" style="float: left;">
    07:30 - 09:00
  </div>
  <div name="li_Mat">
    EC-AAA
  </div>
  <div name="li_Alums">
    11111 (31BDVTL04-CKPPL)
  </div>
  <div name="li_Inst" style="color: #BDBDBD; ">
    89 (FI)
  </div>
</li></ul></div></td></tr>
<tr><td><div class="div_progs pdatos" id="DP_14"><ul class="ul_pl">
<li id="li_1002" title="SOLO"><div name="li_Hora">11:25 - 12:55</div><div name="li_Mat">EC-BBB</div><div name="li_Alums">11111 (32BSVTVI01)</div><div name="li_Inst">SOLO (FI)</div></li>
<li id="li_1003" title=""><div name="li_Hora">23:30 - 00:30</div><div name="li_Mat">EC-BBB</div><div name="li_Alums">11111 (NIGHT)</div><div name="li_Inst">89 (FI)</div></li>
</ul></div></td></tr></tbody></table>
HTML;

$flights = ScheduleParser::flights($flightsHtml, 2026, 10, 'A');
$check('three flights', count($flights), 3);
$check('flight id', $flights[0]['id'], 'flight-1001');
$check('flight stays in UTC', [$flights[0]['start'], $flights[0]['end']], ['20261013T073000Z', '20261013T090000Z']);
$check('flight title', $flights[0]['summary'], '✈️ EC-AAA · 31BDVTL04-CKPPL');
$check('flight notes', $flights[0]['description'], "Lesson: 31BDVTL04-CKPPL\nInstructor: 89 (FI)\nExam");
$check('solo title', $flights[1]['summary'], '✈️ EC-BBB · 32BSVTVI01 · SOLO');
$check('solo notes not repeated', $flights[1]['description'], "Lesson: 32BSVTVI01\nSolo");
$check('over midnight ends next day', $flights[2]['end'], '20261015T003000Z');
$check('simulator id', ScheduleParser::flights($flightsHtml, 2026, 10, 'S')[0]['id'], 'sim-1001');

$classesHtml = <<<'HTML'
<table><tr id="numWeek_1"><td><div class="div_progs pdatos" id="DP_13"><ul class="ul_theo">
<li class="impares " title="11320" onclick="Javascript:modificaPrograma(14296, 'S','mes','N','N');">
  <div class="hora_li">
    15:30 - 20:30
  </div>
  <div id="promo_li_14296" class="promo_li"><div name="div_asigName">GNAV (1)</div><div name="div_Profe">TKI-15 - 26200A</div><div name="div_Aula">MILANERA                 </div></div>
</li></ul></div>
<div class="div_progs pdatos" id="DP_30"><ul class="ul_theo">
<li class="impares " title=""><div class="hora_li">15:30 - 20:30</div><div id="promo_li_14355" class="promo_li"><div name="div_asigName">PERF (1)</div><div name="div_Profe">TKI-23</div><div name="div_Aula">MILANERA</div></div></li>
</ul></div></td></tr></table>
HTML;

$classes = ScheduleParser::classes($classesHtml, 2026, 10);
$check('two classes', count($classes), 2);
$check('summer class is UTC+2', [$classes[0]['start'], $classes[0]['end']], ['20261013T133000Z', '20261013T183000Z']);
$check('winter class is UTC+1', $classes[1]['start'], '20261030T143000Z');
$check('class title', $classes[0]['summary'], '📚 GNAV (1)');
$check('class room trimmed', $classes[0]['location'], 'MILANERA');
$check('class notes', $classes[0]['description'], "Teacher: TKI-15\nGroup: 26200A");
$check('class without group', $classes[1]['description'], 'Teacher: TKI-23');

$thrown = false;
try {
    ScheduleParser::flights('<script>parent.location.href</script>', 2026, 10, 'A');
} catch (SiepaException) {
    $thrown = true;
}
$check('reply without a calendar is an error', $thrown, true);

$thrown = false;
try {
    SiepaClient::assertLoggedIn('https://siepa.es/error_timeoutAjax.asp', "<script>parent.location.href='/login.htm'</script>");
} catch (SiepaException) {
    $thrown = true;
}
$check('expired session is an error', $thrown, true);

$check('options skip the empty one', ScheduleParser::options('<select name="Pt_Promocion_Id"><option value="">*** Select ***</option><option value="4" >26200</option><option value="39" >T1-23400</option></select>', 'Pt_Promocion_Id'), [4 => '26200', 39 => 'T1-23400']);
$check('course tabs', ScheduleParser::courseTabs('<button name="btn6_1"> ATPL T4 EASA - 26200 </button><button name="btn6_1b">ATPL T4 EASA - 26200</button><button name="btn6_2">BRIEFING SOP - BG2604</button>'), [['ATPL T4 EASA', '26200'], ['BRIEFING SOP', 'BG2604']]);
$check('base value', ScheduleParser::firstValue('<input type="hidden" name="seBase" value="4">', 'seBase'), '4');
$check('login body matches login.js', SiepaClient::loginBody(' AB ', 'me+you', 'pa ss'), 'oaci=' . base64_encode('AB') . '&user=' . base64_encode('me$_$you') . '&pass=' . base64_encode('pa ss'));

$ics = Ics::render('SIEPA; flights', [['id' => 'flight-1', 'start' => '20261013T073000Z', 'end' => '20261013T090000Z', 'summary' => 'A, B', 'location' => '', 'description' => str_repeat('é', 60) . "\nnext"]], null, new DateTimeImmutable('2026-10-30 12:00:00'), 20);
$check('ics uses CRLF only', preg_match('/(?<!\r)\n/', $ics), 0);
$check('ics escapes text', [str_contains($ics, 'X-WR-CALNAME:SIEPA\; flights'), str_contains($ics, 'SUMMARY:A\, B')], [true, true]);
$check('ics stable uid', str_contains($ics, 'UID:flight-1@calsiepa.berthiernicolas.fr'), true);
$check('ics lines within 75 bytes', max(array_map('strlen', explode("\r\n", $ics))) <= 75, true);
$check('ics folding keeps utf-8', mb_check_encoding($ics, 'UTF-8'), true);
$check('ics unfolds intact', str_contains(str_replace("\r\n ", '', $ics), 'DESCRIPTION:' . str_repeat('é', 60) . '\nnext'), true);
$check('ics warning', str_contains(Ics::render('x', [], 'Connect again', new DateTimeImmutable('2026-10-30'), 120), 'DTSTART;VALUE=DATE:20261030'), true);

// Comptes et mise à jour, avec un faux SIEPA
$var = sys_get_temp_dir() . '/calsiepa-test-' . bin2hex(random_bytes(4));
$accounts = new Accounts($var, str_repeat('ab', 32));
$check('same login gives the same link', $accounts->token(' ab ', 'Me '), $accounts->token('AB', 'me'));
$check('other login gives another link', $accounts->token('AB', 'me') === $accounts->token('AB', 'you'), false);
$tokenA = $accounts->token('AB', 'me');
$secret = $accounts->encrypt($tokenA, ['pass' => 's3cret']);
$check('password is not readable', str_contains((string) base64_decode($secret), 's3cret'), false);
$check('decrypts', $accounts->decrypt($tokenA, $secret), ['pass' => 's3cret']);
$thrown = false;
try {
    $accounts->decrypt($accounts->token('AB', 'you'), $secret);
} catch (RuntimeException) {
    $thrown = true;
}
$check('secret bound to its account', $thrown, true);

$fake = new class extends SiepaClient {
    public int $logins = 0;
    public bool $reject = false;
    public bool $down = false;
    public int $flightReads = 0;
    public int $sessionLosses = 0;
    public int $classReads = 0;
    public array $monthsRead = [];
    public function login(string $oaci, string $user, string $pass): void
    {
        $this->logins++;
        if ($this->reject) {
            throw new SiepaRejected('refused');
        }
    }
    public function detect(): array
    {
        return ['base' => '4', 'courses' => [['course' => '113', 'promo' => '4']]];
    }
    public function flights(string $base, int $year, int $month, string $tag): string
    {
        if ($this->down) {
            throw new SiepaException('down');
        }
        if ($this->sessionLosses > 0) {
            $this->sessionLosses--;
            throw new SiepaSessionLost('SIEPA keeps ending the session.');
        }
        $this->flightReads++;
        $this->monthsRead[sprintf('%04d-%02d', $year, $month)] = true;
        return $tag === 'A' && $this->flightReads === 1 ? $GLOBALS['flightsHtml'] : '<table id="numWeek_1"></table>';
    }
    public function classes(string $base, string $course, string $promo, int $year, int $month): string
    {
        $this->classReads++;
        return '<table id="numWeek_1"></table>';
    }
};
$GLOBALS['flightsHtml'] = $flightsHtml;
// Toujours en journée ici, quelle que soit l'heure du test : la pause de nuit est testée à part.
$sync = new Sync($accounts, static fn(): SiepaClient => $fake, static fn(): DateTimeImmutable => new DateTimeImmutable('2026-10-30 12:00', new DateTimeZone('Europe/Madrid')));

$token = $sync->connect('AB', 'me', 'pw');
$account = $accounts->load($token);
$check('connect stores flights', count($account['events']['flights']), 3);
$check('connect stores course', $account['courses'][0]['promo'], '4');
$check('no clear password on disk', str_contains((string) json_encode($account), '"pw"'), false);

$before = $fake->logins;
$sync->refreshIfStale($token, $account, 'flights');
$check('fresh account makes no request', $fake->logins, $before);

// Délais séparés : vols 20 min, cours 2 h
$timers = $accounts->load($token);
$timers['lastTried'] = ['flights' => time() - 1100, 'classes' => time() - 1100];
$accounts->save($token, $timers);
$logins = $fake->logins;
$sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('flights wait 20 minutes', $fake->logins, $logins);
$timers['lastTried'] = ['flights' => time() - 1300, 'classes' => time() - 1300];
$accounts->save($token, $timers);
$reads = $fake->flightReads;
$classReads = $fake->classReads;
$sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('flights re-read after 20 minutes', $fake->flightReads, $reads + 4);
$check('flight update leaves classes alone', $fake->classReads, $classReads);
$logins = $fake->logins;
$sync->refreshIfStale($token, $accounts->load($token), 'classes');
$check('classes wait 2 hours', $fake->logins, $logins);
$timers = $accounts->load($token);
$timers['lastTried']['classes'] = time() - 7300;
$accounts->save($token, $timers);
$reads = $fake->flightReads;
$sync->refreshIfStale($token, $accounts->load($token), 'classes');
$check('classes re-read after 2 hours', $fake->classReads, $classReads + 2);
$check('class update leaves flights alone', $fake->flightReads, $reads);

$old = $accounts->load($token);
$old['events']['flights'][] = ['id' => 'flight-old', 'ym' => '2020-01', 'start' => '20200101T000000Z', 'end' => '20200101T010000Z', 'summary' => '', 'location' => '', 'description' => ''];
$keep = gmdate('Y-m', strtotime('-2 months'));
$old['events']['flights'][] = ['id' => 'flight-past', 'ym' => $keep, 'start' => gmdate('Ymd\THis\Z', strtotime('-60 days')), 'end' => gmdate('Ymd\THis\Z', strtotime('-60 days')), 'summary' => '', 'location' => '', 'description' => ''];
$old['lastTried'] = [];
$accounts->save($token, $old);
$fake->down = true;
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('SIEPA down keeps the calendar', array_column($account['events']['flights'], 'id'), array_column($old['events']['flights'], 'id'));
$check('SIEPA down records the error', $account['error'], 'down');

$fake->down = false;
$account['lastTried'] = [];
$accounts->save($token, $account);
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$ids = array_column($account['events']['flights'], 'id');
$check('cancelled flight disappears', in_array('flight-1001', $ids, true), false);
$check('past month is kept', in_array('flight-past', $ids, true), true);

// Pause de nuit, en heure d'Espagne et en toute saison
$madrid = new DateTimeZone('Europe/Madrid');
$night = static fn(string $time): bool => Sync::isNight(new DateTimeImmutable($time, $madrid));
$check('22:59 is day', $night('2026-10-30 22:59'), false);
$check('23:00 is night', $night('2026-10-30 23:00'), true);
$check('05:59 is night', $night('2026-10-31 05:59'), true);
$check('06:00 is day', $night('2026-10-31 06:00'), false);
$check('night uses Spanish time in winter', Sync::isNight(new DateTimeImmutable('2026-12-15 22:30', new DateTimeZone('UTC'))), true);
$check('night uses Spanish time in summer', Sync::isNight(new DateTimeImmutable('2026-07-15 20:30', new DateTimeZone('UTC'))), false);
$nightSync = new Sync($accounts, static fn(): SiepaClient => $fake, static fn(): DateTimeImmutable => new DateTimeImmutable('2026-10-31 03:00', $madrid));
$stale = $accounts->load($token);
$stale['lastTried'] = [];
$accounts->save($token, $stale);
$logins = $fake->logins;
$nightSync->refreshIfStale($token, $accounts->load($token), 'flights');
$nightSync->refreshIfStale($token, $accounts->load($token), 'classes');
$check('no login at night', $fake->logins, $logins);
$check('night still serves the calendar', count($nightSync->refreshIfStale($token, $accounts->load($token), 'flights')['events']['flights']), count($stale['events']['flights']));
$sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('morning resumes updates', $fake->logins, $logins + 1);

// La fenêtre avance seule, passage d'année et fins de mois compris
$window = static fn(string $day): array => array_map(static fn(DateTimeImmutable $d): string => $d->format('Y-m'), Sync::monthsToRead(new DateTimeImmutable($day)));
$check('end of October reads October and November', $window('2026-10-31'), ['2026-10', '2026-11']);
$check('November reads November and December', $window('2026-11-01'), ['2026-11', '2026-12']);
$check('December reads into next year', $window('2026-12-31'), ['2026-12', '2027-01']);
$check('end of January does not skip February', $window('2027-01-31'), ['2027-01', '2027-02']);
$check('sync asks SIEPA for those months', array_keys($fake->monthsRead), $window('now'));
$check('very old flight is dropped', in_array('flight-old', $ids, true), false);
$check('success clears the error', $account['error'], null);

$account['lastTried'] = [];
$accounts->save($token, $account);
$fake->reject = true;
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('refused login is remembered', $account['status'], 'rejected');
$logins = $fake->logins;
$account['lastTried'] = ['flights' => time() - 7200];
$accounts->save($token, $account);
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('refused login is not retried within the day', $fake->logins, $logins);
$sync->refreshIfStale($token, $account, 'classes');
$check('refused login also holds the classes calendar', $fake->logins, $logins);
$account['lastTried'] = ['flights' => time() - 90000];
$accounts->save($token, $account);
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('refused login is retried once a day', $fake->logins, $logins + 1);

$fake->reject = false;
$account['lastTried'] = ['flights' => time() - 90000];
$accounts->save($token, $account);
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('passing refusal recovers by itself', $account['status'], 'ok');

$account['lastTried'] = [];
$accounts->save($token, $account);
$logins = $fake->logins;
$fake->flightReads = 0;
$fake->sessionLosses = 1;
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('lost session logs in again', $fake->logins, $logins + 2);
$check('lost session still updates', [$account['error'], count($account['events']['flights']) >= 3], [null, true]);

$account['lastTried'] = [];
$accounts->save($token, $account);
$logins = $fake->logins;
$fake->sessionLosses = 99;
$account = $sync->refreshIfStale($token, $accounts->load($token), 'flights');
$check('lost session gives up after three logins', $fake->logins, $logins + 3);
$check('giving up keeps the calendar', [$account['status'], $account['error'], count($account['events']['flights']) >= 3], ['ok', 'SIEPA keeps ending the session.', true]);
$fake->sessionLosses = 0;

$fake->sessionLosses = 1;
$logins = $fake->logins;
$check('connect survives a lost session', $sync->connect('AB', 'other', 'pw'), $accounts->token('AB', 'other'));
$check('connect logged in again', $fake->logins, $logins + 2);
$accounts->delete($accounts->token('AB', 'other'));

$sameToken = $sync->connect('AB', 'me', 'newpw');
$check('reconnect keeps the link', $sameToken, $token);
$check('reconnect clears the refusal', $accounts->load($token)['status'], 'ok');

for ($i = 0; $i < 10; $i++) {
    $accounts->tooManyFailures('1.2.3.4', true);
}
$check('tenth failure blocks', $accounts->tooManyFailures('1.2.3.4'), true);
$check('other address not blocked', $accounts->tooManyFailures('5.6.7.8'), false);

$accounts->delete($token);
$check('disconnect deletes the account', $accounts->load($token), null);

array_map('unlink', glob("$var/*/*") ?: []);
@rmdir("$var/users");
@rmdir("$var/limits");
@rmdir($var);

echo $failed === 0 ? "\nAll tests passed\n" : "\n$failed test(s) failed\n";
exit($failed === 0 ? 0 : 1);
