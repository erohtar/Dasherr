![image](https://user-images.githubusercontent.com/5120628/205450027-ef0c4cf9-25ae-4ef4-a7f1-09e74ffb6156.png)
![image](https://user-images.githubusercontent.com/5120628/205450084-1fe26f24-093d-43c5-aacf-b38bf012ab1c.png)

# Dasherr
A minimal and lightweight dashboard for your self-hosted services (and bookmarks)

## Features:
- Loads instantly + Remains light on resources
- Responsive design (uses Bootstrap framework)
- Shows Temperature, CPU load, Memory and Disk by tapping into **Beszel** (or Glances)
- Built-in online check of services (checked only at time of page load/refresh, to minimize background activity & load)
- Optional built-in **uptime monitor** - real up/down state, uptime percentages, incident history and alerts
- Several built-in **Themes** (easy to edit & add your own)
- Wallpaper backgrounds supported
- FontAwesome icons, bundled rather than loaded from a CDN (also supports Self-hosted/Web image icons)
- All settings in a single easy to edit json file, with **built-in editor**
- Support for alternate configurations without needing multiple Dasherr installations

## Installation
Dasherr is two independent pieces:

- `www/` - the dashboard. Goes in your webserver's document root.
- `monitor/` - the optional uptime monitor. Runs from cron, and must **not** go
  in the document root. Skip it entirely if you don't want it; nothing in the
  dashboard requires it.

### With Docker
- Install any webserver under Docker (I myself use [this one](https://hub.docker.com/r/linuxserver/nginx)). Here is a Docker Compose [example](https://github.com/erohtar/Dasherr/issues/10)
- Drop the contents of `www` from the Dasherr release into the `config/www` folder of nginx (or another webserver of your choice)
- If all went well, Dasherr will be running on port 80 of your server

If you also want the uptime monitor, put the whole release somewhere outside the
webroot and bind-mount only its `www` directory as `config/www`. See
[monitor/README.md](monitor/README.md).

### Without Docker
- Simply drop the contents of `www` from the Dasherr release into your webserver's `www` folder
- If all went well, Dasherr will be running on port 80 of your server

### If the settings editor looks like it isn't saving
Older versions had a bug where saves reached the disk but the dashboard kept
showing the previous settings, which looks identical to the save failing.

Most webservers send `settings.json` with `Last-Modified` and `ETag` but no
`Cache-Control`. Browsers are then free to guess how long it stays fresh - the
usual guess is 10% of the file's age, so a settings file last changed a few days
ago can be cached for hours and served without even revalidating. Dasherr now
requests it with a cache-busting parameter, so this cannot happen.

If a save genuinely fails, the editor now says so in the page and stays put -
including whether the webserver user can actually write the file, which user it
is running as, and who owns the file. It no longer redirects on failure. Under
Docker, a real permission failure usually means `PUID`/`PGID` on the webserver
container don't match the owner of the files.

## Configuration
A sample settings.json is included in the release. It should be used as a template to edit/add your own Sections and Tiles (services). All the configuration settings are explained below.

### Page
The 'page' settings allow you to define these top-level options:
- `title` - Title of your dashboard
- `theme` - Name of current theme from the Themes section in settings.json file
- `openTab` - When you click on a service tile, this setting determines whether it's opened in a new tab or the same tab (possible values `new` or `same`)
- `uptimeStatus` - (Optional) Path to the uptime monitor's `status.json`, relative to the dashboard. Defaults to `uptime/status.json`. Only used if you actually use the monitor

Sample:
```
"page": {
	"title": "Dasherr",
	"theme": "Onedark",
	"openTab": "new"
}
```

### Widgets
This is an array of any number of widgets on your dashboard (single or multiple instances of each).

These settings apply to every widget type:
- `name` - (Optional) If set, it'll show a title for this widget
- `type` - `beszel`, `glances`, `uptime`, `proxmox` or `pfsense`
- `settings > refreshMs` - How many ms to wait before updating
- `disable` - (Optional) If set to `1`, this widget will not be loaded
- `info` - (Optional) Any description you'd like to add for this Widget - shows as a tooltip on mouse-hover

#### Beszel
Shows temperature, CPU, memory and disk from a [Beszel](https://beszel.dev) hub.

Beszel needs a login, and `settings.json` is fetched by the browser - so anything
in it is readable by anyone who can load the dashboard. Credentials therefore go
in `include/secrets.php`, and `settings.json` only names which entry to use.
Copy `include/secrets.sample.php` to `include/secrets.php`, fill it in, and
`chmod 600` it. Values can come from environment variables instead, in which case
the file isn't needed at all.

Use a dedicated read-only Beszel user, not a superuser.

Configurable settings:
- `settings > secret` - Which entry in `include/secrets.php` to use (default `beszel`)
- `settings > system` - Name of the system in Beszel to display. If omitted, the first one is used

```
"widgets": [
	{
		"name": "Server",
		"type": "beszel",
		"settings": {
			"secret": "beszel",
			"system": "homeserver",
			"refreshMs": 10000
		}
	}
]
```

#### Uptime
A running up/down count from the built-in [uptime monitor](monitor/README.md),
which warns instead of showing stale numbers if the monitor itself has stopped.
The down count only appears when something is actually down.

If the widget has a `name`, that title links to the full status page - so there's
no need for a tile pointing at `uptime.php` as well.

Configurable settings:
- `refreshMs` - minimum, and default, 60s: there's no point polling faster than the monitor's cron tick
- `url` - (Optional) Where the title links to. Defaults to `uptime.php`; the current settings file is appended automatically

#### Glances
Shows temperature, CPU load and memory from a [Glances](https://nicolargo.github.io/glances/) instance.
Superseded by the Beszel widget for most setups, but fully supported.

Configurable settings:
- `settings > url` - Service URL (including trailing slash `/`)

Works with Glances 4 and 5. The version is detected automatically.

Your webserver reads Glances and passes the numbers to the browser, so Glances needs
no CORS setup. This needs the PHP cURL extension, like the online check does.

If the webserver cannot reach Glances, the browser tries directly instead. That is
common under Docker, where a name like `homeserver` may not resolve inside the
container. An IP address in `url` usually fixes it. The direct route only works if
Glances sends CORS headers: Glances 4 does by default (since 4.0.8), Glances 5 needs
the address you open Dasherr at in `glances.conf`, including the port if there is one:

```
[outputs]
cors_origins=http://homeserver
```

Glances 5 listens only on `127.0.0.1` by default, except in its Docker image.
Set `bind_address=0.0.0.0` in the same section if it runs outside Docker. A Glances
server with a password is not supported.

```
"widgets": [
	{
		"name": "Stats",
		"type": "glances",
		"settings": {
			"url": "http://homeserver:61208/",
			"refreshMs": 5000
		}
	}
]
```

#### Proxmox
Shows CPU and memory of a [Proxmox VE](https://www.proxmox.com) node, and expands
to list its VMs, containers and storage.

The URL and API token go in the `proxmox` entry of `include/secrets.php`, the same
way as for Beszel. The token needs the privileges `Sys.Audit`, `VM.Audit`,
`Datastore.Audit` and `Pool.Audit`. Set `insecure` to `true` there if Proxmox
still uses its self-signed certificate.

Configurable settings:
- `settings > node` - Name of the Proxmox node
- `settings > secret` - Which entry in `include/secrets.php` to use (default `proxmox`)

```
"widgets": [
	{
		"name": "PVE",
		"type": "proxmox",
		"settings": {
			"secret": "proxmox",
			"node": "pve",
			"refreshMs": 30000
		}
	}
]
```

#### pfSense
Shows WAN address, WAN status, bandwidth and the response time of the first DNS
server. Needs the [pfSense REST API](https://github.com/jaredhendrickson13/pfsense-api)
package, v2. The URL and API key go in the `pfsense` entry of `include/secrets.php`.

Configurable settings:
- `settings > secret` - Which entry in `include/secrets.php` to use (default `pfsense`)

```
"widgets": [
	{
		"name": "pfSense",
		"type": "pfsense",
		"settings": {
			"secret": "pfsense",
			"refreshMs": 30000
		}
	}
]
```

If you ran these two widgets from the `main` branch before 1.06.00, move `url`,
`token` and `xapikey` (now `apikey`) out of `settings.json` and into
`include/secrets.php`. Replace the tokens too, since anyone who could open the
dashboard could read them.

### Sections
This is an array of any number of individual Sections in your dashboard.

Configurable settings:
- `name` - Self-explanatory
- `tiles` - See below
- `info` - (Optional) Any description you'd like to add for this Section - shows as a tooltip on mouse-hover
- `disable` - (Optional) If set to `1`, this Section will not be shown

### Tiles
This is an array of any number of individual Tiles (services) in a section.

Configurable settings:
- `name` - Self-explanatory
- `url` - Service URL (including trailing slash `/`)
- `faIcon` - (Optional) The id of the FontAwesome icon you'd like to show for this service
- `icon` - (Optional) The url/path of the custom icon image you'd like to show for this service
- `info` - (Optional) Any description you'd like to add for this Tile - shows as a tooltip on mouse-hover
- `disable` - (Optional) If set to `1`, this Tile will not be shown
- `disableCheck` - (Optional) If set to `1`, the online check will not be performed for this Tile. Takes precedence over everything below
- `monitor` - (Optional) The name of a target in `monitor/uptime.conf`. The tile's indicator then reflects real monitoring - including going grey rather than green if the monitor itself has stopped - instead of a one-off probe at page load
- `openTab` - (Optional - Overrides page's `openTab` setting) When you click on this tile, this setting determines whether it's opened in a new tab or the same tab (possible values `new` or `same`)

### Online indicators
Each tile gets a dot with three states:

| Dot | Meaning |
|---|---|
| filled (`colorOn`) | reachable |
| hollow ring (`colorDn`) | confirmed down |
| plain (`colorOf`) | not checked yet, or not known |

Tiles are resolved in this order, once per page load:

1. **`monitor` key** - state comes from the uptime monitor. The only source that
   knows *history*, and the only one that goes grey when the monitor itself dies
   rather than reporting stale news as fact.
2. **`include/checkOnline.php`** - a server-side request that reports the real
   status code. Works for services your browser can't reach directly.
3. **The browser** - used when the server says it couldn't resolve the hostname,
   or when there's no PHP at all.

Step 3 matters more than it sounds. If your webserver runs in a container, it
very likely cannot resolve LAN hostnames like `homeserver` or `nas`, even though
your browser resolves them perfectly well - so Dasherr asks the browser instead
of giving up. That check uses `no-cors`, which makes the response opaque: it can
tell reachable from unreachable, but not *which* status code came back.

Either way this is a weaker signal than the monitor - it says a service
*answered*, not that it's healthy. Plenty of self-hosted services return 401 or
403 while working perfectly.

The URL is never sent to `checkOnline.php` - it's looked up in your settings file
by index - so it can't be used to make your server fetch arbitrary hosts.

To get proper status codes for container-unresolvable names, give the container
the names:

```yaml
extra_hosts:
  - "homeserver:192.168.1.10"
  - "nas:192.168.1.20"
```

(or point the container's `dns:` at your router). Better still, add a `monitor`
key to those tiles - the monitor runs on the host, so it has no such problem, and
you get history and alerts as well.

Sample (Section and Tiles):
```
"sections": [
	{
		"name": "Maintenance",
		"tiles": [
			{
				"name": "Portainer",
				"url": "http://homeserver:9000/",
				"faIcon": "fab fa-docker"
			},
			{
				"name": "FileBrowser",
				"url": "http://homeserver:8020/",
				"faIcon": "fa fa-folder-tree"
			}
		]
	}
]
```

### Themes
Dasherr comes with several built-in themes, and you can easily add your own by copying any existing theme in settings file and making edits to the hex color values and/or add picture background.

Configurable settings:
- `background` - This could be a local or web wallpaper background
- `colorBg` - This is the background color of the page (only matters if `background` is not set)
- `colorPr` - This is the primary text color of the page
- `colorSc` - This is the secondary text color of the page
- `colorOn` - This is the color of the service **enabled** 'dot'
- `colorOf` - This is the color of the service **disabled** 'dot'
- `colorDn` - (Optional) This is the color of the service **down** 'dot'. Falls back to a sensible red if your theme doesn't define it, so existing settings files need no changes

Sample:
```
"Onedark": {
	"background": "",
	"colorBg": "#282c34",
	"colorPr": "#dfd9d6",
	"colorSc": "#98c379",
	"colorOn": "#98c379",
	"colorOf": "#282c34",
	"colorDn": "#e5534b"
}
```

## Uptime monitoring
Entirely optional, and off unless you set it up. `monitor/` is a small bash +
cron uptime checker: HTTP/TCP/ping targets, per-target intervals, alerts on state
changes only, CSV history and uptime percentages. It writes a `status.json` that
the dashboard reads for tile indicators, the `uptime` widget, and a full status
page at `uptime.php`.

It deliberately runs outside the webserver - a monitor hosted by the thing it's
monitoring can't tell you when that thing has died.

See [monitor/README.md](monitor/README.md).

## Alternate Configurations
Dasherr supports using alternate settings files. This allows having a different theme, a whole different set of sections/services on another Dasherr page without having multiple Dasherr installations.
This file could group a different set of services (a self-hosted cloud instance, for example) or another home server etc.

Usage:
- Put the alternate settings file in Dasherr's root folder and put its name in `s` url parameter.
- The file must be named `settings*.json` (for example `settings.sh.json`). Any other name, path or URL is ignored and `settings.json` is loaded instead.

See `settings.sample.json` for usage example, it loads `settings.sh.json` via `index.php?s=settings.sh.json`

## Credits
- **Flame** : Very well made and clean looking static dashboard. I took the theme names and color swatches from Flame because they looked gorgeous to me, and for that I'm very grateful
- **Dashy** : Extremely flexible dashboard with a ton of features. The inspiration to use online 'dots' came from here
- **r/selfhosted** : I got interested into self-hosting towards the end of 2021, and since then I've learnt a lot from this subreddit
