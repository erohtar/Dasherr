<?php
/*
 * settings_path.php - resolve a client-supplied settings filename to a real path.
 *
 * Shared by save_settings.php and checkOnline.php, which both accept a filename
 * from the browser (Dasherr supports alternate configs via ?s=settings.other.json)
 * and must never let one escape the Dasherr directory.
 *
 * Returns array('path' => ..., 'name' => ...) on success, or array('error' => ...).
 */

function dasherr_settings_path($requested) {
	$name = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $requested);

	if ($name === '' || strpos($name, '..') !== false || $name[0] === '.') {
		return array('error' => 'Invalid settings filename.');
	}
	if (!preg_match('/^settings[A-Za-z0-9._-]*\.json$/', $name)) {
		return array('error' => 'Only files named settings*.json are allowed.');
	}

	//__DIR__ rather than a relative '../' so this does not depend on the working
	//directory, which not every SAPI sets to the script's own folder
	$baseDir = realpath(__DIR__ . '/..');
	if ($baseDir === false) {
		return array('error' => 'Could not resolve the Dasherr directory.');
	}

	$target = $baseDir . DIRECTORY_SEPARATOR . $name;

	//The name checks above already make traversal impossible; this is the guard
	//that actually holds if any of them is ever loosened. A file that does not
	//exist yet gives realpath() === false, which is fine - the name is known good.
	$resolved = realpath($target);
	if ($resolved !== false && dirname($resolved) !== $baseDir) {
		return array('error' => 'Refusing to use a path outside the Dasherr directory.');
	}

	return array('path' => $target, 'name' => $name, 'dir' => $baseDir);
}
