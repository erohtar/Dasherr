<?php
/*
 * secrets.sample.php - copy to secrets.php and fill in.
 *
 * Credentials for widgets that talk to an authenticated service. They live here
 * rather than in settings.json because settings.json is fetched by the browser:
 * anything in it is public to anyone who can load the dashboard. settings.json
 * only ever names a key from this file - never a URL, user or password.
 *
 * secrets.php is gitignored and excluded from release zips.
 *
 *   chmod 600 secrets.php
 *
 * Every value can instead come from the environment, which is usually easier
 * under Docker and means the file need not exist at all:
 *
 *   DASHERR_<KEY>_URL
 *   DASHERR_<KEY>_IDENTITY
 *   DASHERR_<KEY>_PASSWORD
 *
 * ...where <KEY> is the array key below, upper-cased (so 'beszel' reads
 * DASHERR_BESZEL_PASSWORD). The environment wins over the values here. Other
 * fields follow the same pattern: DASHERR_PROXMOX_TOKEN, DASHERR_PFSENSE_APIKEY.
 *
 * This file sits inside the web root, so it is only private for as long as PHP
 * is executing. Belt and braces for nginx:
 *
 *   location ~ /include/secrets\.php { deny all; }
 *
 * and, in the block that hands .php to fastcgi, make sure there is a
 * `try_files $uri =404;` so a missing interpreter cannot serve it as text.
 */

return array(

	//Referenced from settings.json as:
	//  {"type":"beszel","name":"Server","settings":{"secret":"beszel","system":"homeserver"}}
	'beszel' => array(
		'url'      => 'http://localhost:8090',

		//A dedicated read-only user in Beszel's "users" collection.
		//Do not use a superuser account here.
		'identity' => 'dashboard@example.com',
		'password' => '',

		//Only for a hub behind a self-signed certificate. Leave false otherwise.
		'insecure' => false,
	),

	//  {"type":"proxmox","name":"PVE","settings":{"secret":"proxmox","node":"pve"}}
	'proxmox' => array(
		//Required when the array key is not exactly 'proxmox' (a second server)
		'type'     => 'proxmox',
		'url'      => 'https://homeserver:8006',

		//An API token with Sys.Audit, VM.Audit, Datastore.Audit and Pool.Audit
		'token'    => '',           //user@realm!tokenname=secret

		//Proxmox ships with a self-signed certificate - set true if you kept it
		'insecure' => false,
	),

	//Needs https://github.com/jaredhendrickson13/pfsense-api (v2)
	//  {"type":"pfsense","name":"pfSense","settings":{"secret":"pfsense"}}
	'pfsense' => array(
		'type'     => 'pfsense',
		'url'      => 'https://homeserver',
		'apikey'   => '',
		'insecure' => false,
	),

);
