<?php
/*
 * page.php - included at the very top of every Dasherr page, before any output.
 *
 * Two jobs, both about the same problem: browsers caching Dasherr's own files.
 *
 * Most webservers send .js/.css/.json with Last-Modified and ETag but no
 * Cache-Control. Browsers are then free to invent a freshness lifetime - the
 * usual heuristic is 10% of the file's age - so after an upgrade you can get the
 * new HTML with the *old* scripts for hours, without a single revalidation. That
 * mixture breaks in confusing ways rather than failing cleanly.
 *
 * dasherr_asset() appends each file's mtime to its URL, so every changed file
 * gets a new URL and is fetched exactly once per change. Unchanged files stay
 * cached, which is the behaviour we actually want.
 */

//The HTML documents themselves must always be revalidated - they are what point
//at the versioned assets. Sent as real headers, since <meta http-equiv> is
//advisory and widely ignored for caching.
if (!headers_sent()) {
	header('Cache-Control: no-cache, no-store, must-revalidate');
	header('Pragma: no-cache');
	header('Expires: 0');
}

//first run: give the user a settings file to edit
if (!file_exists(__DIR__ . '/../settings.json') && file_exists(__DIR__ . '/../settings.sample.json')) {
	@copy(__DIR__ . '/../settings.sample.json', __DIR__ . '/../settings.json');
}

function dasherr_asset($path) {
	$full = __DIR__ . '/../' . $path;
	$stamp = @filemtime($full);
	return htmlspecialchars($path . '?v=' . ($stamp ? $stamp : time()), ENT_QUOTES);
}
