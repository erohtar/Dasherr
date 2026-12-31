<?php
/*
 * save_settings.php - writes a settings file back to disk for editor.php
 *
 * Replaces the old filesave.php, which took its destination path straight from
 * the client and never checked whether the write actually succeeded. The most
 * common cause of "the editor does not save" is that the webserver user cannot
 * write the file (e.g. a container running as uid 911 against files owned by
 * uid 1000), which used to fail completely silently. Every failure path here
 * returns a real HTTP status and a message saying what to fix.
 *
 * Always responds with JSON: {"ok":true,"file":"..."} or {"ok":false,"error":"..."}
 */

// A stray PHP warning printed into the body would make the response unparseable.
ini_set('display_errors', '0');
header('Content-Type: application/json');

function fail($status, $message) {
	http_response_code($status);
	echo json_encode(array('ok' => false, 'error' => $message));
	exit;
}

/* Who are we, and who owns the thing we cannot write? This is the single most
   useful piece of information when a save fails, and the old code never showed it. */
function describe_perms($path) {
	$bits = array();

	if (function_exists('posix_geteuid')) {
		$uid = posix_geteuid();
		$name = function_exists('posix_getpwuid') ? posix_getpwuid($uid) : false;
		$bits[] = 'php runs as ' . ($name ? $name['name'] . " (uid $uid)" : "uid $uid");
	}

	if (file_exists($path)) {
		$bits[] = basename($path) . ' is owned by uid ' . fileowner($path)
			. ', mode ' . substr(sprintf('%o', fileperms($path)), -4);
	} else {
		$dir = dirname($path);
		$bits[] = 'directory is owned by uid ' . fileowner($dir)
			. ', mode ' . substr(sprintf('%o', fileperms($dir)), -4);
	}

	return $bits ? ' (' . implode('; ', $bits) . ')' : '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	fail(405, 'This endpoint only accepts POST.');
}

/* Any website can make a visitor's browser POST a form here. It cannot add a custom
   header without the browser asking this server first (a CORS preflight), and that
   is refused by the POST check above. So the header proves the save came from
   Dasherr's own editor. Unlike comparing Origin with Host, this keeps working behind
   a reverse proxy that rewrites Host. */
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] !== 'XMLHttpRequest') {
	fail(403, 'This save did not come from the Dasherr editor. If it did, reload the page and try again.');
}

if (!isset($_POST['data']) || $_POST['data'] === '') {
	fail(400, 'No settings data was submitted.');
}
$data = $_POST['data'];

/* ---- resolve the destination ------------------------------------------------
   The filename is the only thing taken from the client, and it never reaches the
   filesystem as-is. See settings_path.php. */

require_once __DIR__ . '/settings_path.php';

$resolved = dasherr_settings_path(isset($_POST['file']) ? $_POST['file'] : 'settings.json');
if (isset($resolved['error'])) {
	fail(400, $resolved['error']);
}

$target  = $resolved['path'];
$name    = $resolved['name'];
$baseDir = $resolved['dir'];

/* ---- validate the payload ---------------------------------------------------
   Must decode to an object or an array. Deliberately stricter than checking
   json_last_error(), which would happily accept a bare scalar like "5" and
   leave the dashboard unable to start. */

$decoded = json_decode($data);
if (!is_object($decoded) && !is_array($decoded)) {
	//json_last_error() is only meaningful when decoding actually failed - a bare
	//scalar like "5" parses fine and would otherwise report "No error"
	$why = (json_last_error() !== JSON_ERROR_NONE)
		? json_last_error_msg()
		: 'it decoded to a single value rather than an object';
	fail(400, 'Settings must be a JSON object - not saved (' . $why . ').');
}

/* ---- check we can write before we try --------------------------------------- */

$exists = file_exists($target);

if ($exists && !is_writable($target)) {
	fail(500, 'Cannot write ' . $name . ' - the webserver user does not have permission'
		. describe_perms($target)
		. '. Under Docker this usually means PUID/PGID on the webserver container do not '
		. 'match the owner of the files.');
}
if (!$exists && !is_writable($baseDir)) {
	fail(500, 'Cannot create ' . $name . ' - the webserver user cannot write to the Dasherr directory'
		. describe_perms($target) . '.');
}

/* ---- write atomically -------------------------------------------------------
   Temp file goes in the destination directory, not the system temp dir: rename()
   is only atomic within a filesystem, and in a container /tmp is very often a
   different one. Same pattern as monitor/lib/report.sh. */

$tmp = $baseDir . DIRECTORY_SEPARATOR . '.' . $name . '.tmp.' . getmypid();

$fh = @fopen($tmp, 'w');
if ($fh === false) {
	fail(500, 'Could not open a temporary file next to ' . $name . describe_perms($target) . '.');
}

$written = fwrite($fh, $data);
fflush($fh);
fclose($fh);

if ($written === false || $written !== strlen($data)) {
	@unlink($tmp);
	fail(500, 'Only wrote ' . (int) $written . ' of ' . strlen($data)
		. ' bytes - the disk may be full. ' . $name . ' was left unchanged.');
}

@chmod($tmp, 0644);

if (!@rename($tmp, $target)) {
	@unlink($tmp);
	fail(500, 'Wrote a temporary file but could not replace ' . $name
		. describe_perms($target) . '. ' . $name . ' was left unchanged.');
}

echo json_encode(array('ok' => true, 'file' => $name, 'bytes' => $written));
