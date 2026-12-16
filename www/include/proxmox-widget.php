<?php
/*
 * proxmox-widget.php - node, guest and storage usage from one Proxmox VE node.
 *
 * URL and token come from secrets.php, see widget_proxy.php. The node name is
 * not a secret, so it comes from the widget's settings.
 *
 * The token needs Sys.Audit, VM.Audit, Datastore.Audit and Pool.Audit.
 */

require_once __DIR__ . '/widget_proxy.php';

$conf = wp_secret('proxmox', array('url', 'token'));

//goes into the URL path, so it must look like a hostname and nothing else
$node = isset($_POST['node']) && is_string($_POST['node']) ? $_POST['node'] : '';
if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,62}$/D', $node)) {
	wp_fail(400, 'Missing or invalid node name.');
}

$base   = '/api2/json/nodes/' . $node;
$header = 'Authorization: PVEAPIToken=' . $conf['token'];

$status = wp_get($conf, $base . '/status', $header);
$memory = isset($status['memory']) && is_array($status['memory']) ? $status['memory'] : array();

$guests = array();
foreach (array('qemu', 'lxc') as $type) {
	foreach (wp_get($conf, $base . '/' . $type, $header) as $g) {
		$guests[] = array(
			'id'     => (int) wp_num($g, 'vmid'),
			'name'   => wp_str($g, 'name'),
			'type'   => $type,
			'status' => wp_str($g, 'status'),
			'cpu'    => wp_num($g, 'cpu'),      //fraction, 0 to 1
			'mem'    => wp_num($g, 'mem'),      //bytes
			'maxmem' => wp_num($g, 'maxmem')
		);
	}
}
usort($guests, function ($a, $b) { return $a['id'] - $b['id']; });

$storage = array();
foreach (wp_get($conf, $base . '/storage', $header) as $s) {
	$storage[] = array(
		'name'  => wp_str($s, 'storage'),
		'used'  => wp_num($s, 'used'),
		'total' => wp_num($s, 'total')
	);
}
usort($storage, function ($a, $b) { return strcmp((string) $a['name'], (string) $b['name']); });

echo json_encode(array(
	'ok'      => true,
	'node'    => array(
		'cpu'    => wp_num($status, 'cpu'),
		'mem'    => wp_num($memory, 'used'),
		'maxmem' => wp_num($memory, 'total')
	),
	'guests'  => $guests,
	'storage' => $storage
));
