<?php
// =====================================================================
// Interrupteur du mode « en construction », appelé par l'admin.
//   GET  -> renvoie l'état actuel : {"on": bool, "visitors": "construction"|"site"|null}
//   POST -> {"idToken": "...", "on": true|false}
//           Vérifie auprès de Google que le jeton Firebase appartient bien
//           au compte admin, puis crée ou supprime le fichier drapeau.
// Le .htaccess affiche en-construction.html tant que ce fichier existe.
// "visitors" : ce qu'un visiteur sans cookie d'aperçu voit vraiment
// (le script ouvre la page d'accueil comme lui) -> détecte un .htaccess qui ne suit pas.
// =====================================================================
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

const API_KEY   = 'AIzaSyBR6GBbG7f_CuM0VhHVGcoubwGQfxl75GY';   // clé publique du projet Firebase (la même que sur le site)
const ADMIN_UID = 'sqMAwEgAVLeB916rF6sy8gd8DAB3';              // seul compte autorisé
$flag = dirname(__DIR__) . '/mode-construction.on';            // public_html/mode-construction.on
$host = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'berthiernicolas.fr'));

function reply(int $code, array $data): void {
  http_response_code($code);
  echo json_encode($data);
  exit;
}

// Requête HTTP sortante : curl, puis file_get_contents si curl est absent ou mal configuré.
// Renvoie [code HTTP (0 = échec), corps].
function http_request(string $url, string $method, string $body = '', array $headers = [], int $timeout = 8): array {
  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    $opts = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
             CURLOPT_TIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => false];
    if ($body !== '') $opts[CURLOPT_POSTFIELDS] = $body;
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($resp !== false && $status !== 0) return [$status, (string)$resp];
  }
  $ctx = stream_context_create(['http' => [
    'method' => $method, 'header' => $headers ? implode("\r\n", $headers) . "\r\n" : '', 'content' => $body,
    'timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0,
  ]]);
  $resp = @file_get_contents($url, false, $ctx);
  $status = 0;
  if (isset($http_response_header[0]) && preg_match('/\s(\d{3})(\s|$)/', $http_response_header[0], $m)) $status = (int)$m[1];
  return [$status, $resp === false ? '' : $resp];
}

// Ce que voit un visiteur sans cookie : page d'attente (servie en 200 sur l'accueil, 503 ailleurs) ou vrai site
function visitors(string $host): ?string {
  [$code, $body] = http_request('https://' . $host . '/?verif=' . time(), 'GET', '', ['Cache-Control: no-cache'], 5);
  if ($code === 503 || strpos($body, '<title>Nicolas Berthier · Site en construction</title>') !== false) return 'construction';
  if ($code >= 200 && $code < 400) return 'site';
  return null;
}

function state(string $flag, string $host): array {
  return ['on' => is_file($flag), 'visitors' => visitors($host)];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') reply(200, state($flag, $host));
if ($method !== 'POST') reply(405, ['error' => 'methode']);

$in = json_decode((string)file_get_contents('php://input'), true);
$token = is_array($in) && is_string($in['idToken'] ?? null) ? $in['idToken'] : '';
if ($token === '' || strlen($token) > 4096 || !is_bool($in['on'] ?? null)) reply(400, ['error' => 'requete']);

// ----- Vérification du jeton auprès de Google (Firebase Auth) -----
[$status, $resp] = http_request(
  'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=' . API_KEY, 'POST',
  (string)json_encode(['idToken' => $token]),
  ['Content-Type: application/json', 'Referer: https://' . $host . '/']
);
if ($status === 0) reply(502, ['error' => 'google']);
$data = json_decode($resp, true);
$uid = $data['users'][0]['localId'] ?? null;
if ($status !== 200 || $uid !== ADMIN_UID) reply(403, ['error' => 'refuse']);

// ----- Bascule -----
$ok = $in['on']
  ? (is_file($flag) || @file_put_contents($flag, 'Mode en construction activé le ' . date('c') . "\n") !== false)
  : (!is_file($flag) || @unlink($flag));
if (!$ok) reply(500, ['error' => 'ecriture']);

clearstatcache();
reply(200, state($flag, $host));
