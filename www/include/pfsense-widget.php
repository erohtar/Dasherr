<?php
/*
 * pfsense-widget.php - WAN status, traffic counters and DNS server from pfSense.
 *
 * Needs the pfSense REST API package, v2:
 *   https://github.com/jaredhendrickson13/pfsense-api
 *
 * URL and API key come from secrets.php, see widget_proxy.php.
 */

require_once __DIR__ . '/widget_proxy.php';

$conf   = wp_secret('pfsense', array('url', 'apikey'));
$header = 'X-API-Key: ' . $conf['apikey'];

$interfaces = wp_get($conf, '/api/v2/status/interfaces?limit=0&offset=0', $header);
$dns        = wp_get($conf, '/api/v2/system/dns', $header);

$wan = null;
foreach ($interfaces as $i) {
	if (isset($i['descr']) && $i['descr'] === 'WAN') {
		$wan = $i;
		break;
	}
}
if ($wan === null) {
	wp_fail(404, 'No interface named WAN.', 'pfsense: no interface with descr WAN');
}

$servers = isset($dns['dnsserver']) && is_array($dns['dnsserver']) ? array_values($dns['dnsserver']) : array();

echo json_encode(array(
	'ok'  => true,
	'wan' => array(
		'ip'       => wp_str($wan, 'ipaddr'),
		'status'   => wp_str($wan, 'status'),
		//running totals - the widget works out the rate between two refreshes
		'inbytes'  => wp_num($wan, 'inbytes'),
		'outbytes' => wp_num($wan, 'outbytes')
	),
	'dns' => wp_str($servers, 0)
));
