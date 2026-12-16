<?php
/*
 * widget_proxy.php - shared by the server-side widgets that only need a fixed
 * API token (proxmox-widget.php, pfsense-widget.php).
 *
 * Same rules as beszel-widget.php: settings.json is public, so the browser sends
 * only the name of an entry in secrets.php - never a URL or a token. No part of
 * the request picks the host that gets fetched, so these endpoints cannot be used
 * to make the server probe the network.
 *
 * Error text is deliberately vague for the same reason. Detail goes to error_log.
 */

ini_set('display_errors', '0');
header('Content-Type: application/json');

const WP_TIMEOUT = 8;

function wp_fail($status, $public, $internal = null) {
	if ($internal !== null) {
		error_log('dasherr widget: ' . $internal);
	}
	http_response_code($status);
	echo json_encode(array('ok' => false, 'error' => $public));
	exit;
}

/*
 * Returns the secret named by the request, with every field in $required filled.
 * The environment (DASHERR_<KEY>_<FIELD>) wins over secrets.php.
 *
 * $type has to match the entry's own 'type' when the request asks for a
 * non-default name. Otherwise a request could point one widget at another's
 * entry, and send that service's URL a token it was never meant to see.
 */
function wp_secret($type, $required) {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		wp_fail(405, 'This endpoint only accepts POST.');
	}

	$key = isset($_POST['secret']) && is_string($_POST['secret']) && $_POST['secret'] !== ''
		? $_POST['secret'] : $type;
	if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $key)) {
		wp_fail(400, 'Invalid secret name.');
	}

	$file = __DIR__ . '/secrets.php';
	$secrets = array();
	if (file_exists($file)) {
		$secrets = require $file;
	}
	if (!is_array($secrets)) {
		wp_fail(500, 'Widget is not configured.', 'secrets.php did not return an array');
	}

	$conf = isset($secrets[$key]) && is_array($secrets[$key]) ? $secrets[$key] : array();

	$envPrefix = 'DASHERR_' . strtoupper($key) . '_';
	foreach (array_merge($required, array('type', 'insecure')) as $field) {
		$v = getenv($envPrefix . strtoupper($field));
		if ($v !== false && $v !== '') {
			$conf[$field] = $v;
		}
	}

	$actual = isset($conf['type']) ? $conf['type'] : $key;
	if ($actual !== $type) {
		wp_fail(500, 'Widget is not configured.', "secret '$key' is not a $type entry");
	}

	foreach ($required as $field) {
		if (empty($conf[$field])) {
			wp_fail(500, 'Widget is not configured.',
				"secret '$key' is missing $field (checked secrets.php and {$envPrefix}*)");
		}
	}

	$conf['url'] = rtrim($conf['url'], '/');
	//filter_var, so that the string "false" from the environment means false
	$conf['insecure'] = isset($conf['insecure'])
		&& filter_var($conf['insecure'], FILTER_VALIDATE_BOOLEAN);

	return $conf;
}

/* GETs one API path and returns the contents of its "data" key. Never returns on
   failure: half a widget with no explanation is worse than none. */
function wp_get($conf, $path, $header) {
	$ch = curl_init($conf['url'] . $path);

	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, WP_TIMEOUT);
	curl_setopt($ch, CURLOPT_TIMEOUT, WP_TIMEOUT);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);   //a redirect would leak the token elsewhere
	curl_setopt($ch, CURLOPT_HTTPHEADER, array($header, 'Accept: application/json'));

	if (defined('CURLOPT_PROTOCOLS_STR')) {
		curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
	} else {
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
	}

	if ($conf['insecure']) {
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
	}

	$body = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err  = curl_error($ch);
	curl_close($ch);

	if ($code !== 200) {
		wp_fail(502, 'Could not read the service.', "GET $path failed (HTTP $code) $err");
	}

	$data = json_decode($body, true);
	if (!is_array($data) || !isset($data['data']) || !is_array($data['data'])) {
		wp_fail(502, 'Could not read the service.', "GET $path did not return a data object");
	}

	return $data['data'];
}

function wp_num($row, $field) {
	return isset($row[$field]) && is_numeric($row[$field]) ? $row[$field] + 0 : null;
}

function wp_str($row, $field) {
	return isset($row[$field]) && is_scalar($row[$field]) ? (string) $row[$field] : null;
}
