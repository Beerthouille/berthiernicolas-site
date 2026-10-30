<?php
// Lien d'abonnement : feed.php?t=<jeton>&type=flights|classes
declare(strict_types=1);

['config' => $config, 'accounts' => $accounts, 'sync' => $sync] = require __DIR__ . '/_app/bootstrap.php';

$token = (string) ($_GET['t'] ?? '');
$type = (string) ($_GET['type'] ?? '');
$account = preg_match('/^[a-f0-9]{64}$/', $token) && in_array($type, ['flights', 'classes'], true) ? $accounts->load($token) : null;
if ($account === null) {
    http_response_code(404);
    exit;
}

ignore_user_abort(true);
set_time_limit(120);
$account = $sync->refreshIfStale($token, $account, $type);

$warning = ($account['status'] ?? '') === 'rejected'
    ? 'SIEPA refused your saved login (changed password?). Connect again at ' . $config['baseUrl'] . '/ and this calendar will resume, same link.'
    : null;
$body = Calsiepa\Ics::render($type === 'flights' ? 'SIEPA flights' : 'SIEPA classes', $account['events'][$type] ?? [], $warning, new DateTimeImmutable(), (int) (Calsiepa\Sync::REFRESH_SECONDS[$type] / 60));

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="siepa-' . $type . '.ics"');
header('Cache-Control: no-store');
echo $body;
