<?php
/*
 * beszel-widget.php - server-side proxy for the Beszel widget.
 *
 * Beszel's hub is a PocketBase app, so reading it needs an authenticated token.
 * The browser must never see those credentials, and settings.json is public, so
 * both the hub URL and the login come from secrets.php here. The client sends
 * only an opaque key naming which secret to use - which is also why this cannot
 * be turned into an SSRF gadget: no part of the request reaches curl.
 *
 * The auth token is cached because PocketBase verifies the password with bcrypt.
 * At a 5s widget refresh across a couple of open tabs that is a real amount of
 * CPU on a small server, for a token that stays valid for hours.
 *
 * Responds with {"ok":true,"system":{...}} or {"ok":false,"error":"..."}.
 * Error text is deliberately vague: this endpoint is as public as the dashboard,
 * and curl's messages name internal hosts and ports. Detail goes to error_log.
 */

ini_set('display_errors', '0');
header('Content-Type: application/json');

const BZ_TIMEOUT      = 8;
const BZ_TOKEN_SKEW   = 300;      // renew this many seconds before expiry
const BZ_TOKEN_MAX    = 86400;    // never trust an exp further out than this
const BZ_TOKEN_FALLBK = 900;      // if exp cannot be read

function bz_fail($status, $public, $internal = null) {
	if ($internal !== null) {
		error_log('dasherr beszel: ' . $internal);
	}
	http_response_code($status);
	echo json_encode(array('ok' => false, 'error' => $public));
	exit;
}

/* ---- which secret ----------------------------------------------------------- */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	bz_fail(405, 'This endpoint only accepts POST.');
}

$key = isset($_POST['secret']) && $_POST['secret'] !== '' ? (string) $_POST['secret'] : 'beszel';
if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $key)) {
	bz_fail(400, 'Invalid secret name.');
}

$secretsFile = __DIR__ . '/secrets.php';
$secrets = array();
if (file_exists($secretsFile)) {
	//not folded into a ternary: require has very low precedence and would bind
	//the whole expression rather than just its operand
	$secrets = require $secretsFile;
}
if (!is_array($secrets)) {
	bz_fail(500, 'Widget is not configured.', 'secrets.php did not return an array');
}

$conf = array_key_exists($key, $secrets) && is_array($secrets[$key]) ? $secrets[$key] : array();

//environment wins, so a container need not carry the file at all
$envPrefix = 'DASHERR_' . strtoupper($key) . '_';
foreach (array('url' => 'URL', 'identity' => 'IDENTITY', 'password' => 'PASSWORD') as $k => $env) {
	$v = getenv($envPrefix . $env);
	if ($v !== false && $v !== '') {
		$conf[$k] = $v;
	}
}

if (empty($conf['url']) || empty($conf['identity']) || empty($conf['password'])) {
	bz_fail(500, 'Widget is not configured.',
		"secret '$key' is missing url, identity or password (checked secrets.php and {$envPrefix}*)");
}

$hubUrl   = rtrim($conf['url'], '/');
$insecure = !empty($conf['insecure']);

/* ---- http helper ------------------------------------------------------------ */

function bz_http($url, $headers, $postBody, $insecure, &$code, &$err) {
	$ch = curl_init($url);

	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, BZ_TIMEOUT);
	curl_setopt($ch, CURLOPT_TIMEOUT, BZ_TIMEOUT);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);   //a redirect would leak the token elsewhere
	curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

	if (defined('CURLOPT_PROTOCOLS_STR')) {
		curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
	} else {
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
	}

	if ($insecure) {
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
	}

	if ($postBody !== null) {
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $postBody);
	}

	$body = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err  = curl_error($ch);
	curl_close($ch);

	return $body;
}

/* ---- token cache ------------------------------------------------------------
   In the system temp dir, not the web root: nginx serves everything under the
   web root, and this file is a bearer credential. /tmp is also writable by the
   webserver user regardless of how the web root is owned, which keeps the widget
   working on installs where settings.json itself is read-only. */

function bz_cache_path($key, $url) {
	return sys_get_temp_dir() . DIRECTORY_SEPARATOR
		. 'dasherr-beszel-' . hash('sha256', $key . '|' . $url) . '.json';
}

function bz_cached_token($path) {
	if (!is_readable($path)) return null;

	$raw = @file_get_contents($path);
	if ($raw === false) return null;

	$data = json_decode($raw, true);
	if (!is_array($data) || empty($data['token']) || empty($data['exp'])) return null;

	return $data['exp'] > time() ? $data['token'] : null;
}

//PocketBase tokens are JWTs, so the real lifetime is in the payload - no need to
//guess a TTL, and no risk of caching one long past its expiry.
function bz_token_expiry($token) {
	$parts = explode('.', $token);
	if (count($parts) < 2) return time() + BZ_TOKEN_FALLBK;

	$payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
	if (!is_array($payload) || empty($payload['exp'])) return time() + BZ_TOKEN_FALLBK;

	return min((int) $payload['exp'] - BZ_TOKEN_SKEW, time() + BZ_TOKEN_MAX);
}

function bz_store_token($path, $token) {
	//Best effort only. A cache we cannot write is a performance problem, never a
	//reason to fail the widget.
	$payload = json_encode(array('token' => $token, 'exp' => bz_token_expiry($token)));
	if (@file_put_contents($path, $payload, LOCK_EX) !== false) {
		@chmod($path, 0600);
	}
}

function bz_authenticate($hubUrl, $conf, $insecure) {
	$body = json_encode(array(
		'identity' => $conf['identity'],
		'password' => $conf['password']
	));

	$response = bz_http(
		$hubUrl . '/api/collections/users/auth-with-password',
		array('Content-Type: application/json'),
		$body, $insecure, $code, $err
	);

	if ($code !== 200) {
		bz_fail(502, 'Could not sign in to the monitoring hub.',
			"auth failed (HTTP $code) " . ($err ?: substr((string) $response, 0, 200)));
	}

	$data = json_decode($response, true);
	if (!is_array($data) || empty($data['token'])) {
		bz_fail(502, 'Could not sign in to the monitoring hub.', 'auth response had no token');
	}

	return $data['token'];
}

/* ---- fetch ------------------------------------------------------------------ */

$cachePath = bz_cache_path($key, $hubUrl);
$token = bz_cached_token($cachePath);
$fresh = false;

if ($token === null) {
	$token = bz_authenticate($hubUrl, $conf, $insecure);
	$fresh = true;
	bz_store_token($cachePath, $token);
}

//perPage: PocketBase defaults to 30, which would silently truncate a larger fleet
$recordsUrl = $hubUrl . '/api/collections/systems/records?perPage=200&fields=name,status,info';

$response = bz_http($recordsUrl, array('Authorization: ' . $token), null, $insecure, $code, $err);

//A cached token can expire early if the hub restarts or the user's sessions are
//revoked. Re-auth exactly once - looping here against a wrong password would get
//us rate limited.
if ($code === 401 && !$fresh) {
	$token = bz_authenticate($hubUrl, $conf, $insecure);
	bz_store_token($cachePath, $token);
	$response = bz_http($recordsUrl, array('Authorization: ' . $token), null, $insecure, $code, $err);
}

if ($code !== 200) {
	bz_fail(502, 'Could not read the monitoring hub.',
		"records fetch failed (HTTP $code) " . ($err ?: substr((string) $response, 0, 200)));
}

$data = json_decode($response, true);
if (!is_array($data) || !isset($data['items'])) {
	bz_fail(502, 'Could not read the monitoring hub.', 'records response had no items');
}

/* ---- pick the system and trim ----------------------------------------------- */

$wanted = isset($_POST['system']) ? trim((string) $_POST['system']) : '';
$record = null;

foreach ($data['items'] as $item) {
	if ($wanted === '' || (isset($item['name']) && $item['name'] === $wanted)) {
		$record = $item;
		break;
	}
}

if ($record === null) {
	bz_fail(404, 'That system is not in the monitoring hub.',
		"no system named '$wanted' among " . count($data['items']) . ' records');
}

$info = isset($record['info']) && is_array($record['info']) ? $record['info'] : array();

//Round here rather than in the browser, so the widget JS stays a dumb renderer.
$num = function ($v, $decimals = 1) {
	return is_numeric($v) ? round((float) $v, $decimals) : null;
};

echo json_encode(array(
	'ok' => true,
	'system' => array(
		'name'   => isset($record['name']) ? $record['name'] : $wanted,
		'status' => isset($record['status']) ? $record['status'] : 'unknown',
		'cpu'    => $num(isset($info['cpu']) ? $info['cpu'] : null),
		'mem'    => $num(isset($info['mp'])  ? $info['mp']  : null),   // memory percent
		'disk'   => $num(isset($info['dp'])  ? $info['dp']  : null),   // disk percent
		'temp'   => $num(isset($info['dt'])  ? $info['dt']  : null, 0),// dashboard temperature
		'uptime' => isset($info['u']) && is_numeric($info['u']) ? (int) $info['u'] : null,
		'load1'  => isset($info['la'][0]) ? $num($info['la'][0], 2) : null,
		//bb is bytes; report MB so the widget never has to do unit maths
		'netMb'  => isset($info['bb']) && is_numeric($info['bb']) ? round($info['bb'] / 1048576, 1) : null
	)
));
