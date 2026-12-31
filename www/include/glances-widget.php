<?php
/*
 * glances-widget.php - reads a Glances server on behalf of the browser.
 *
 * Glances 5 sends no CORS headers unless told to, so a browser cannot read it
 * directly from Dasherr's page. A request from the server has no such limit. It
 * also works when Dasherr is on https and Glances is not.
 *
 * The client sends the settings file and the widget's index, never a URL - the
 * same rule as checkOnline.php. Only a few numbers from the answer are passed on,
 * so this cannot be used to read other pages on the network either.
 *
 * Any failure here makes the widget fall back to asking Glances from the browser.
 * That matters in containers, which often cannot resolve LAN hostnames.
 */

require_once __DIR__ . '/widget_proxy.php';
require_once __DIR__ . '/settings_path.php';

const GL_CONNECT_TIMEOUT = 3;
const GL_TIMEOUT         = 5;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	wp_fail(405, 'This endpoint only accepts POST.');
}
if (!isset($_POST['widget']) || !is_string($_POST['widget']) || !ctype_digit($_POST['widget'])) {
	wp_fail(400, 'Missing widget index.');
}

$resolved = dasherr_settings_path(isset($_POST['s']) && is_string($_POST['s']) ? $_POST['s'] : 'settings.json');
if (isset($resolved['error'])) {
	wp_fail(400, $resolved['error']);
}

$settings = json_decode((string) @file_get_contents($resolved['path']), true);
$index = (int) $_POST['widget'];
$widget = isset($settings['widgets'][$index]) ? $settings['widgets'][$index] : null;

if (!is_array($widget) || !isset($widget['type']) || $widget['type'] !== 'glances') {
	wp_fail(404, 'No such Glances widget.');
}

$base = isset($widget['settings']['url']) ? $widget['settings']['url'] : '';
if (!is_string($base) || !preg_match('#^https?://#i', $base)) {
	wp_fail(400, 'The widget has no http(s) url.');
}

/* Returns the decoded answer, or null if Glances answered with anything else.
   Ends the request if there was no answer at all: another API version on the same
   host would only wait for the same timeout again. */
function gl_get($url) {
	$ch = curl_init($url);

	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, GL_CONNECT_TIMEOUT);
	curl_setopt($ch, CURLOPT_TIMEOUT, GL_TIMEOUT);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
	curl_setopt($ch, CURLOPT_MAXREDIRS, 3);

	if (defined('CURLOPT_PROTOCOLS_STR')) {
		curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
		curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'http,https');
	} else {
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
		curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
	}

	$body  = curl_exec($ch);
	$code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$errno = curl_errno($ch);
	curl_close($ch);

	if ($errno !== 0) {
		wp_fail(502, 'Could not reach Glances.');
	}

	$data = $code === 200 ? json_decode($body, true) : null;
	return is_array($data) ? $data : null;
}

//The client passes back the version that answered last time, to save a round of
//404s on every refresh. Either way the other version is still tried.
$versions = isset($_POST['api']) && $_POST['api'] === '4' ? array(4, 5) : array(5, 4);

foreach ($versions as $version) {
	$quicklook = gl_get($base . 'api/' . $version . '/quicklook');
	$sensors   = gl_get($base . 'api/' . $version . '/sensors');

	//either plugin can be switched off in Glances, so one answer is enough
	if ($quicklook === null && $sensors === null) {
		continue;
	}

	//a plain list in v4, wrapped in an object in v5
	if (isset($sensors['data']) && is_array($sensors['data'])) {
		$sensors = $sensors['data'];
	}

	$list = array();
	foreach ((array) $sensors as $s) {
		if (is_array($s)) {
			$list[] = array('type' => wp_str($s, 'type'), 'value' => wp_num($s, 'value'));
		}
	}

	echo json_encode(array(
		'ok'        => true,
		'api'       => $version,
		'quicklook' => $quicklook === null ? null : array(
			'cpu' => wp_num($quicklook, 'cpu'),
			'mem' => wp_num($quicklook, 'mem')
		),
		'sensors'   => $list
	));
	exit;
}

wp_fail(502, 'Glances did not answer on api/5 or api/4.');
