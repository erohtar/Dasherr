<?php
/*
 * checkOnline.php - server-side reachability check for a single tile.
 *
 * The client sends the settings file and the section/tile index, never a URL:
 * the URL is read out of the settings file here, so this endpoint cannot be used
 * to make the server fetch an arbitrary host. That is the whole SSRF story - no
 * allowlist matching, no trailing-slash or encoding edge cases to get wrong.
 *
 * Replaces the old browser-side fetch(), which used mode:'no-cors' (making the
 * response opaque, so status was always 0) and then tested `response.status = 200`
 * - an assignment, always truthy. Every tile went green regardless of reality.
 *
 * Responds with {"ok":true,"code":200} - the raw upstream status code, or 0 if
 * the host could not be reached at all. The caller decides what counts as up.
 */

ini_set('display_errors', '0');
header('Content-Type: application/json');

require_once __DIR__ . '/settings_path.php';

const CHECK_TIMEOUT = 8;

function fail($status, $message) {
	http_response_code($status);
	echo json_encode(array('ok' => false, 'error' => $message));
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	fail(405, 'This endpoint only accepts POST.');
}
if (!isset($_POST['section'], $_POST['tile'])) {
	fail(400, 'Missing section/tile index.');
}

$resolved = dasherr_settings_path(isset($_POST['s']) ? $_POST['s'] : 'settings.json');
if (isset($resolved['error'])) {
	fail(400, $resolved['error']);
}

$raw = @file_get_contents($resolved['path']);
if ($raw === false) {
	fail(500, 'Could not read ' . $resolved['name'] . '.');
}

$settings = json_decode($raw, true);
if (!is_array($settings) || !isset($settings['sections'])) {
	fail(500, $resolved['name'] . ' could not be parsed.');
}

$sec = (int) $_POST['section'];
$til = (int) $_POST['tile'];

if (!isset($settings['sections'][$sec]['tiles'][$til]['url'])) {
	fail(404, 'No such tile.');
}

$url = $settings['sections'][$sec]['tiles'][$til]['url'];

//Tiles may legitimately point at a relative target (the alternate-config link is
//"?s=settings.sh.json"), which is not something to go and fetch.
if (!preg_match('#^https?://#i', $url)) {
	echo json_encode(array('ok' => true, 'code' => 0, 'skipped' => true));
	exit;
}

$ch = curl_init($url);

curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);   //without this the entire upstream page is echoed to the browser
curl_setopt($ch, CURLOPT_NOBODY, true);           //HEAD - a reachability check does not need the body
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, CHECK_TIMEOUT);
curl_setopt($ch, CURLOPT_TIMEOUT, CHECK_TIMEOUT); //a host that accepts then hangs would otherwise tie up a php-fpm worker
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_MAXREDIRS, 5);

//CURLOPT_PROTOCOLS is deprecated in PHP 8.4
if (defined('CURLOPT_PROTOCOLS_STR')) {
	curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
} else {
	curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
}

curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$errno = curl_errno($ch);
curl_close($ch);

//Some servers reject HEAD with 405 - retry those as a GET before calling it down
if ($errno === 0 && $code === 405) {
	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, CHECK_TIMEOUT);
	curl_setopt($ch, CURLOPT_TIMEOUT, CHECK_TIMEOUT);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
	curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
	if (defined('CURLOPT_PROTOCOLS_STR')) {
		curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
	} else {
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
	}
	curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$errno = curl_errno($ch);
	curl_close($ch);
}

/*
 * Test curl_errno rather than the return of curl_exec: with RETURNTRANSFER on, a
 * legitimate empty body (204) is falsy and would be misreported as unreachable.
 *
 * errno is reported too, because "I could not look this host up" is a different
 * statement from "this host refused the connection". That distinction matters a
 * lot when the webserver is in a container: container DNS often cannot resolve
 * LAN hostnames that the browser resolves fine, and calling every such tile DOWN
 * would be confidently wrong. The caller renders those as unknown instead.
 */
echo json_encode(array(
	'ok'    => true,
	'code'  => ($errno === 0 ? $code : 0),
	'errno' => $errno
));
