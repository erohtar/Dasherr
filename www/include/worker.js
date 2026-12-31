//define global vars

let enableTooltips = false;

//Tiles that want an online indicator, collected as the sections are built.
//Direct element references rather than ids: 'dot' + section + tile is not
//reliably unique (section "AB" + tile "C" collides with "A" + "BC"), and now
//that the dots carry real state a collision would show one tile another's status.
let tileDots = [];

//Widget types. Adding one is a create/refresh pair plus an entry here.
const WIDGETS = {
	glances: { create: createWidgetGlances, refresh: refreshWidgetGlances, defaultMs: 5000,  minMs: 2000  },
	beszel:  { create: createWidgetBeszel,  refresh: refreshWidgetBeszel,  defaultMs: 10000, minMs: 2000  },
	uptime:  { create: createWidgetUptime,  refresh: refreshWidgetUptime,  defaultMs: 60000, minMs: 60000 },
	proxmox: { create: createWidgetProxmox, refresh: refreshWidgetProxmox, defaultMs: 30000, minMs: 5000  },
	pfsense: { create: createWidgetPfsense, refresh: refreshWidgetPfsense, defaultMs: 30000, minMs: 5000  }
};


window.onload = function() {
	//show page contents at this point
	document.getElementsByClassName('container')[0].style = 'display:block;';

	//page settings
	document.title = gSettings.page.title;
	document.getElementById('pageTitle').textContent = gSettings.page.title;

	createWidgets();

	//create sections+tiles for services
	createSections();

	//apply theme now
	applyTheme();

	//check online status of all tiles
	checkAllTiles();

	//enable tooltips only if used anywhere
	if (enableTooltips === true) {
		const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
		const tooltipList = [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl));
	}
};


function createWidgets() {
	const widgets = gSettings.widgets || [];

	for (let n1 = 0; n1 < widgets.length; n1++) {
		if (widgets[n1].disable) {
			//allows quickly disabling a widget
			continue;
		}

		const spec = WIDGETS[widgets[n1].type];
		if (!spec) {
			console.warn('Dasherr: unknown widget type "' + widgets[n1].type + '" - skipped');
			continue;
		}

		document.getElementById('areaWidgets').style = 'display:flex;';
		spec.create(n1);

		//A missing refreshMs used to give setInterval(fn, undefined) - a 0ms hot
		//loop hammering the API. Both a default and a floor are needed.
		const settings = widgets[n1].settings || {};
		const every = Math.max(spec.minMs, settings.refreshMs || spec.defaultMs);

		spec.refresh(n1);
		setInterval(spec.refresh, every, n1);
	}
}


function createSections() {
	let hostDiv = document.getElementById('areaSections');
	const sections = gSettings.sections || [];

	for (let n1 = 0; n1 < sections.length; n1++) {
		if (sections[n1].disable) {
			//allows quickly disabling a section
			continue;
		}

		let thisSec = sections[n1].name;

		let secDiv = document.createElement('div');

		secDiv.classList.add('col');
		secDiv.classList.add('col-sm-6');

		hostDiv.appendChild(secDiv);

		let secTitle = document.createElement('div');

		secTitle.classList.add('h6');

		//add tooltip to section
		if (sections[n1].info) {
			enableTooltips = true;
			secTitle.setAttribute("data-bs-toggle", "tooltip");
			secTitle.setAttribute("data-bs-placement", "bottom");
			secTitle.setAttribute("data-bs-title", sections[n1].info);
		}

		secTitle.append(thisSec, document.createElement('hr'));

		secDiv.appendChild(secTitle);

		//create tiles
		for (let n2 = 0; n2 < sections[n1].tiles.length; n2++) {
			let thisT = sections[n1].tiles[n2];

			if (thisT.disable) {
				//allows quickly disabling a tile
				continue;
			}
			let thisTile = thisT.name;

			//add indicator dot
			let tileDot = document.createElement('span');
			tileDot.id = 'dot' + thisSec + thisTile;
			tileDot.classList.add('dot');

			secDiv.appendChild(tileDot);

			if (thisT.disableCheck) {
				//allows quickly disabling a tile online check - this wins over
				//everything else, including a 'monitor' entry
				tileDot.remove();
			} else {
				tileDots.push({
					el: tileDot,
					section: n1,
					tile: n2,
					monitor: thisT.monitor || null
				});
			}

			//add link to tile
			let tileLink = document.createElement('a');
			tileLink.id = 'tile' + thisSec + thisTile;
			tileLink.href = thisT.url;
			tileLink.rel = 'noreferrer';

			//check if this tile has a different openTab setting, if not, use the page setting
			let thisOpenTab;
			if(thisT.openTab) {
				thisOpenTab = thisT.openTab;
			} else {
				thisOpenTab = gSettings.page.openTab;
			}

			if (thisOpenTab === 'new') {
				tileLink.target = '_blank';
			}

			tileLink.classList.add('tile');
			tileLink.classList.add('btn');
			tileLink.classList.add('overflow-hidden');

			//add tooltip to tile
			if (thisT.info) {
				enableTooltips = true;
				tileLink.setAttribute("data-bs-toggle", "tooltip");
				tileLink.setAttribute("data-bs-placement", "bottom");
				tileLink.setAttribute("data-bs-title", thisT.info);
			}

			secDiv.appendChild(tileLink);

			//add fontawesome icon to tile
			if (thisT.faIcon) {
				let tileIcon = document.createElement('i');
				tileIcon.id = 'icon' + thisSec + thisTile;
				tileIcon.className = thisT.faIcon;
				tileIcon.classList.add('fa-fw');
				tileIcon.style = 'margin-right: 5px;';

				tileLink.appendChild(tileIcon);
			} else if (thisT.icon) {
				let tileIcon = document.createElement('img');
				tileIcon.id = 'iconImg' + thisSec + thisTile;
				tileIcon.src = thisT.icon;
				tileIcon.width = 20;
				tileIcon.className = thisT.icon;
				tileIcon.style = 'margin-right: 5px;';

				tileLink.appendChild(tileIcon);
			}
			else if (thisT.svg) {

				let tileIcon = document.createElement('object');
				tileIcon.id = 'iconObj' + thisSec + thisTile;
				tileIcon.data = thisT.svg;
				tileIcon.width = 15;
				tileIcon.className = thisT.svg;
				tileIcon.style = 'margin-right: 5px;';

				tileLink.appendChild(tileIcon);
			}

			tileLink.append(thisTile);
		}
	}
}


// =============================================================================
//  uptime monitor (entirely optional)
// =============================================================================
//  status.json is written by monitor/uptime.sh. Nothing below runs unless a tile
//  carries a "monitor" key or an "uptime" widget is configured, so a Dasherr with
//  no uptime setup never requests the file at all.

let uptimeRequest = null;

function uptimeSource() {
	return (gSettings.page && gSettings.page.uptimeStatus) || 'uptime/status.json';
}

function loadUptimeStatus(refresh) {
	if (refresh || !uptimeRequest) {
		const url = uptimeSource();

		uptimeRequest = fetch(url + (url.includes('?') ? '&' : '?') + '_=' + Date.now())
			.then(function (response) {
				if (!response.ok) throw new Error('HTTP ' + response.status);
				return response.json();
			})
			.then(function (data) {
				const byName = new Map();
				(data.targets || []).forEach(function (t) { byName.set(t.name, t); });
				return { data: data, byName: byName };
			});
	}
	return uptimeRequest;
}

function targetState(target) {
	if (!target) return 'unknown';

	//A monitor whose cron has died must not leave every tile green forever, so a
	//target that has not been checked in a while counts as unknown, not up.
	const age = (Date.now() / 1000) - (target.last_check || 0);
	if (age > 3 * (target.interval || 60)) return 'unknown';

	if (target.status === 'up') return 'up';
	if (target.status === 'down') return 'down';
	return 'unknown';
}


// =============================================================================
//  online indicators
// =============================================================================

function setDot(el, state) {
	el.classList.remove('is-up', 'is-down');
	if (state === 'up' || state === 'down') {
		el.classList.add('is-' + state);
	}
	//'unknown' is the bare .dot rule - which is exactly how every dot looks
	//before it has been checked
}

function checkAllTiles() {
	if (tileDots.length === 0) {
		return;
	}

	const monitored = tileDots.filter(function (t) { return t.monitor; });
	const probed    = tileDots.filter(function (t) { return !t.monitor; });

	if (monitored.length > 0) {
		loadUptimeStatus().then(function (status) {
			monitored.forEach(function (t) {
				const target = status.byName.get(t.monitor);
				if (!target) {
					console.warn('Dasherr: no monitor target named "' + t.monitor
						+ '" in ' + uptimeSource());
				}
				setDot(t.el, targetState(target));
			});
		}).catch(function (e) {
			//leave the dots unknown - a missing status.json is not an error worth
			//shouting about, it just means the monitor is not set up
			console.warn('Dasherr: could not read ' + uptimeSource() + ' - ' + e.message);
		});
	}

	probed.forEach(checkOnline);
}

async function checkOnline(t) {
	//The URL is deliberately not sent. The server looks it up in the settings file
	//by section/tile index, so this endpoint cannot be used to make the server
	//fetch an arbitrary host.
	const body = new FormData();
	body.append('s', settingsFile);
	body.append('section', t.section);
	body.append('tile', t.tile);

	try {
		const response = await fetch('include/checkOnline.php', { method: 'POST', body: body });
		const result = await response.json();

		//curl errno 6 is "could not resolve host" - a statement about the webserver's
		//DNS, not about the service. It is the normal case when the webserver runs in
		//a container, which usually cannot resolve the LAN hostnames the browser
		//resolves perfectly well. So ask the browser instead of giving up.
		if (result.errno === 6) {
			return checkOnlineFromBrowser(t);
		}

		//"reachable", not "healthy": plenty of self-hosted services answer 401 or
		//403 while perfectly fine. This is a weaker signal than the uptime monitor,
		//which is why a "monitor" key on the tile takes precedence.
		setDot(t.el, (result.code > 0 && result.code < 500) ? 'up' : 'down');
	} catch (e) {
		//no endpoint at all (a webserver without PHP) - the browser can still try
		return checkOnlineFromBrowser(t);
	}
}

async function checkOnlineFromBrowser(t) {
	const tile = gSettings.sections[t.section].tiles[t.tile];
	const url = tile.url;

	//relative links (the alternate-config tile) are not something to go and fetch
	if (!/^https?:\/\//i.test(url)) {
		setDot(t.el, 'unknown');
		return;
	}

	//no-cors makes the response opaque, so the status code cannot be read and only
	//"did the request complete" is knowable. That is still the useful part: a host
	//that is down or unreachable rejects. Reachable, not healthy.
	const abort = new AbortController();
	const timer = setTimeout(() => abort.abort(), 8000);

	try {
		await fetch(url, { mode: 'no-cors', cache: 'no-store', signal: abort.signal });
		setDot(t.el, 'up');
	} catch (e) {
		setDot(t.el, 'down');
	} finally {
		clearTimeout(timer);
	}
}


// =============================================================================
//  widgets
// =============================================================================

function setText(id, value) {
	const el = document.getElementById(id);
	if (el) el.innerText = value;
}

//show or hide a whole widgetRow (icon included), by the id of its value span
function setRowVisible(id, visible) {
	const el = document.getElementById(id);
	if (el && el.parentElement) el.parentElement.style.display = visible ? '' : 'none';
}

//shared chrome: optional title + hr, optional tooltip, then the widget body
function widgetShell(nW, innerHtml, href) {
	let hostDiv = document.getElementById('areaWidgets');

	let wgtDiv = document.createElement('div');

	wgtDiv.classList.add('col');
	wgtDiv.classList.add('col-sm-6');

	//add tooltip to widget
	if (gSettings.widgets[nW].info) {
		enableTooltips = true;
		wgtDiv.setAttribute("data-bs-toggle", "tooltip");
		wgtDiv.setAttribute("data-bs-placement", "bottom");
		wgtDiv.setAttribute("data-bs-title", gSettings.widgets[nW].info);
	}

	//add widget's name and hr under it only if name is specified. A widget with a
	//page of its own passes a link, and its name becomes the way there - so the
	//dashboard does not need a tile pointing at the same place.
	const wgtName = gSettings.widgets[nW].name;
	const wgtLabel = (wgtName && href)
		? '<a class="widgetLink" href="' + escapeHtml(href) + '">' + escapeHtml(wgtName) + '</a>'
		: escapeHtml(wgtName);

	wgtDiv.innerHTML = (wgtName ? '<h7>' + wgtLabel + '</h7><hr>' : '')
		+ innerHtml;

	hostDiv.appendChild(wgtDiv);
	return wgtDiv;
}

//for text from the settings file or another service that ends up in innerHTML
function escapeHtml(value) {
	return String(value === null || value === undefined ? '' : value)
		.replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
}

//Widgets with long lines of text do not fit the narrow columns the others use
function widenWidget(wgtDiv) {
	wgtDiv.classList.add('col-12', 'col-md-6', 'col-lg-4', 'col-xl-3');
}

//POST to one of the include/*-widget.php endpoints, resolving only on success
function fetchWidget(endpoint, fields) {
	const body = new FormData();
	Object.keys(fields).forEach(function (k) { body.append(k, fields[k] || ''); });

	return fetch('include/' + endpoint, { method: 'POST', body: body })
		.then(function (response) {
			//a failure carries its reason as JSON too, so parse before judging
			return response.json().catch(function () {
				throw new Error('HTTP ' + response.status);
			});
		})
		.then(function (result) {
			if (!result.ok) throw new Error(result.error || 'no data');
			return result;
		});
}

function widgetRow(icon, id) {
	return '<div class="row">'
		+ '<span class="col-2"><i class="' + icon + '"></i></span>'
		+ '<span class="col-7" id="' + id + '"></span>'
		+ '</div>';
}

//--- glances -----------------------------------------------------------------
//Superseded by beszel for most setups, but fully supported - disable it in
//settings.json rather than removing it.

function createWidgetGlances(nW) {
	widgetShell(nW,
		  '<div class="widget widgetGlances text-end">'
		+ widgetRow('fa fa-temperature-low', 'cpuTemp' + nW)
		+ widgetRow('fa fa-microchip',       'cpuPrct' + nW)
		+ widgetRow('fa fa-memory',          'memPrct' + nW)
		+ '</div>');
}

//What worked last time, per widget: the API version, and the route to Glances
let glancesApi = {};
let glancesViaBrowser = {};
let glancesBusy = {};

//Preferred route: include/glances-widget.php asks Glances. No CORS involved, which
//matters because Glances 5 allows no cross-origin reads by default.
function glancesFromServer(nW) {
	return fetchWidget('glances-widget.php', {
		s: settingsFile,
		widget: String(nW),
		api: String(glancesApi[nW] || '')
	}).then(function (result) {
		glancesApi[nW] = result.api;
		glancesViaBrowser[nW] = false;
		return result;
	});
}

//Fallback: the browser asks Glances itself. Covers a webserver that cannot reach
//Glances (container DNS, usually) and one that has no PHP.
async function glancesFromBrowser(nW) {
	const base = (gSettings.widgets[nW].settings || {}).url || '';
	const get = (version, plugin) => Promise.resolve(
		$.ajax({ url: base + 'api/' + version + '/' + plugin, dataType: 'json', timeout: 8000 })
	).catch(() => null);

	//Glances 5 serves only api/5 and Glances 4 only api/4
	for (const version of (glancesApi[nW] === 4 ? [4, 5] : [5, 4])) {
		const [quicklook, sensors] = await Promise.all([get(version, 'quicklook'), get(version, 'sensors')]);

		//either plugin can be switched off in Glances, so one answer is enough
		if (quicklook || sensors) {
			glancesApi[nW] = version;
			glancesViaBrowser[nW] = true;
			//the sensors are a plain array in v4, wrapped in an object in v5
			return {
				quicklook: quicklook,
				sensors: Array.isArray(sensors) ? sensors : (sensors && sensors.data) || []
			};
		}
	}
	throw new Error('no answer from Glances');
}

//The list is sorted by label, so its first entry can just as well be a fan or a
//battery. Early 4.x releases name the type SensorType.CPU_TEMP.
function glancesTemp(sensors) {
	const temp = sensors.find(function (s) {
		return (s.type === 'temperature_core' || s.type === 'SensorType.CPU_TEMP')
			&& typeof s.value === 'number';
	});
	return temp ? temp.value + 'C' : '-';
}

function refreshWidgetGlances(nW) {
	//an unreachable host can take longer to fail than the refresh interval
	if (glancesBusy[nW]) return;
	glancesBusy[nW] = true;

	//Whichever route worked last goes first and the other one is the fallback, so a
	//server or settings change is picked up without reloading the page.
	const routes = glancesViaBrowser[nW]
		? [glancesFromBrowser, glancesFromServer]
		: [glancesFromServer, glancesFromBrowser];
	const percent = v => typeof v === 'number' ? v + '%' : '-';

	routes[0](nW)
		.catch(() => routes[1](nW))
		.catch(function () {
			//an unreachable host should read as "no data", not as a blank widget
			return { quicklook: null, sensors: [] };
		})
		.then(function (result) {
			const quicklook = result.quicklook || {};
			setText('cpuPrct' + nW, percent(quicklook.cpu));
			setText('memPrct' + nW, percent(quicklook.mem));
			setText('cpuTemp' + nW, glancesTemp(result.sensors));
		})
		.finally(function () { glancesBusy[nW] = false; });
}

//--- beszel ------------------------------------------------------------------
//Goes through include/beszel-widget.php: the hub needs credentials, and
//settings.json is served to the browser, so they cannot live in the config.

function createWidgetBeszel(nW) {
	widgetShell(nW,
		  '<div class="widget widgetBeszel text-end">'
		+ widgetRow('fa fa-temperature-low', 'bszTemp' + nW)
		+ widgetRow('fa fa-microchip',       'bszCpu'  + nW)
		+ widgetRow('fa fa-memory',          'bszMem'  + nW)
		+ widgetRow('fa fa-hard-drive',      'bszDisk' + nW)
		+ '</div>');
}

function refreshWidgetBeszel(nW) {
	const settings = gSettings.widgets[nW].settings || {};

	const blank = function () {
		setText('bszTemp' + nW, '-');
		setText('bszCpu'  + nW, '-');
		setText('bszMem'  + nW, '-');
		setText('bszDisk' + nW, '-');
	};

	const body = new FormData();
	body.append('secret', settings.secret || '');
	body.append('system', settings.system || '');

	fetch('include/beszel-widget.php', { method: 'POST', body: body })
		.then(function (response) {
			if (!response.ok) throw new Error('HTTP ' + response.status);
			return response.json();
		})
		.then(function (result) {
			if (!result.ok || !result.system) {
				console.warn('Dasherr: beszel widget - ' + (result.error || 'no data'));
				blank();
				return;
			}
			const s = result.system;
			setText('bszTemp' + nW, s.temp === null ? '-' : s.temp + 'C');
			setText('bszCpu'  + nW, s.cpu  === null ? '-' : s.cpu  + '%');
			setText('bszMem'  + nW, s.mem  === null ? '-' : s.mem  + '%');
			setText('bszDisk' + nW, s.disk === null ? '-' : s.disk + '%');
		})
		.catch(function (e) {
			console.warn('Dasherr: beszel widget - ' + e.message);
			blank();
		});
}

//--- uptime ------------------------------------------------------------------
//Summary of monitor/uptime.sh's status.json. Shares its fetch with the tile dots.

function createWidgetUptime(nW) {
	//The widget's name links to the full status page. The settings file has to be
	//carried across, or an alternate config would land on the default one's page.
	const page = (gSettings.widgets[nW].settings || {}).url || 'uptime.php';
	const href = page + (page.includes('?') ? '&' : '?') + 's=' + encodeURIComponent(settingsFile);

	widgetShell(nW,
		  '<div class="widget widgetUptime text-end">'
		+ widgetRow('fa fa-wave-square',        'uptUp'   + nW)
		+ widgetRow('fa fa-circle-exclamation', 'uptDown' + nW)
		+ '</div>', href);
}

function refreshWidgetUptime(nW) {
	loadUptimeStatus(true).then(function (status) {
		const targets = status.data.targets || [];

		//If the monitor itself stopped running, say so rather than showing numbers
		//that look fine but are hours old.
		const age = (Date.now() / 1000) - (status.data.generated_epoch || 0);
		if (age > 300) {
			setText('uptUp' + nW, 'stale');
			setText('uptDown' + nW, '?');
			setRowVisible('uptDown' + nW, true);
			return;
		}

		let up = 0, down = 0;
		targets.forEach(function (t) {
			const state = targetState(t);
			if (state === 'up') up++;
			else if (state === 'down') down++;
		});

		setText('uptUp' + nW, up + '/' + targets.length);
		setText('uptDown' + nW, String(down));

		//nothing down is the normal state, and a permanent row saying so is just
		//noise - the count only earns its space once there is something to report
		setRowVisible('uptDown' + nW, down > 0);
	}).catch(function () {
		setText('uptUp' + nW, '-');
		setText('uptDown' + nW, '-');
		setRowVisible('uptDown' + nW, true);
	});
}

//--- proxmox -----------------------------------------------------------------
//Goes through include/proxmox-widget.php, for the same reason beszel does.

function createWidgetProxmox(nW) {
	widenWidget(widgetShell(nW,
		  '<div class="widget widgetProxmox">'
		+ '<details><summary><span id="pveNode' + nW + '">-</span></summary>'
		+ '<ul class="pveList" id="pveGuests' + nW + '"></ul></details>'
		+ '<details><summary><span id="pveStore' + nW + '">-</span></summary>'
		+ '<ul class="pveList" id="pveStores' + nW + '"></ul></details>'
		+ '</div>'));
}

function usedPct(used, total) {
	return total > 0 ? Math.min(100, used / total * 100) : 0;
}

function usageBar(kind, pct) {
	return '<span class="usageBar"><span class="is-' + kind + '" style="width:' + pct.toFixed(1) + '%"></span></span>';
}

function cpuMemUsage(item) {
	const cpu = Math.min(100, (item.cpu || 0) * 100);
	const mem = usedPct(item.mem || 0, item.maxmem);

	return '<i class="fa fa-microchip"></i> ' + cpu.toFixed(1) + '% '
		+ '<i class="fa fa-memory"></i> ' + ((item.mem || 0) / 1073741824).toFixed(1) + ' GB'
		+ usageBar('cpu', cpu) + usageBar('mem', mem);
}

function refreshWidgetProxmox(nW) {
	const settings = gSettings.widgets[nW].settings || {};

	//only the contents of the <details> are replaced, so an open list stays open
	const setHtml = function (id, html) {
		document.getElementById(id + nW).innerHTML = html;
	};
	const storageLine = function (label, used, total) {
		const pct = usedPct(used, total);
		return '<i class="fa fa-hard-drive"></i> ' + label + (used / 1073741824).toFixed(1)
			+ ' GB (' + pct.toFixed(1) + '%)' + usageBar('disk', pct);
	};

	fetchWidget('proxmox-widget.php', { secret: settings.secret, node: settings.node })
		.then(function (result) {
			setHtml('pveNode', cpuMemUsage(result.node));
			setHtml('pveGuests', result.guests.map(function (g) {
				const off = g.status && g.status !== 'running';
				return '<li' + (off ? ' class="is-off"' : '') + '>'
					+ '<b>' + g.id + ' - ' + escapeHtml(g.name) + (g.type === 'lxc' ? ' (LXC)' : '') + '</b><br>'
					+ (off ? escapeHtml(g.status) : cpuMemUsage(g)) + '</li>';
			}).join(''));

			let used = 0, total = 0;
			result.storage.forEach(function (s) { used += s.used || 0; total += s.total || 0; });
			setHtml('pveStore', storageLine('', used, total));
			setHtml('pveStores', result.storage.map(function (s) {
				return '<li>' + storageLine(escapeHtml(s.name) + ' - ', s.used || 0, s.total || 0) + '</li>';
			}).join(''));
		})
		.catch(function (e) {
			console.warn('Dasherr: proxmox widget - ' + e.message);
			setHtml('pveNode', '-');
			setHtml('pveGuests', '');
			setHtml('pveStore', '-');
			setHtml('pveStores', '');
		});
}

//--- pfsense -----------------------------------------------------------------

//previous byte counters per widget, to turn running totals into a rate
let pfsenseLast = {};

function createWidgetPfsense(nW) {
	widenWidget(widgetShell(nW,
		  '<div class="widget widgetPfsense">'
		+ widgetRow('fa fa-globe',  'pfsIp'     + nW)
		+ widgetRow('fa fa-signal', 'pfsStatus' + nW)
		+ widgetRow('fa fa-gauge',  'pfsRate'   + nW)
		+ widgetRow('fa fa-clock',  'pfsPing'   + nW)
		+ '</div>'));
}

function refreshWidgetPfsense(nW) {
	const settings = gSettings.widgets[nW].settings || {};

	fetchWidget('pfsense-widget.php', { secret: settings.secret })
		.then(function (result) {
			const wan = result.wan;
			setText('pfsIp' + nW, wan.ip || '-');
			setText('pfsStatus' + nW, wan.status || '-');

			//The first refresh has nothing to compare with, and the counters go back
			//to zero when the firewall restarts. Neither gives a meaningful rate.
			const now = { time: Date.now(), inb: wan.inbytes, outb: wan.outbytes };
			const last = pfsenseLast[nW];
			pfsenseLast[nW] = now;

			if (last && now.time > last.time && now.inb >= last.inb && now.outb >= last.outb) {
				const mbit = bytes => (bytes * 8 / 1000 / (now.time - last.time)).toFixed(2);
				setText('pfsRate' + nW, mbit(now.inb - last.inb) + ' / ' + mbit(now.outb - last.outb) + ' Mbit/s');
			} else {
				setText('pfsRate' + nW, '-');
			}

			pingDns(nW, result.dns || '1.1.1.1');
		})
		.catch(function (e) {
			console.warn('Dasherr: pfsense widget - ' + e.message);
			['pfsIp', 'pfsStatus', 'pfsRate', 'pfsPing'].forEach(function (id) { setText(id + nW, '-'); });
			delete pfsenseLast[nW];
		});
}

//Time for this browser to reach the DNS server over https. Only works for servers
//that also answer there, as the big public resolvers do.
function pingDns(nW, server) {
	const abort = new AbortController();
	const timer = setTimeout(() => abort.abort(), 5000);
	const start = performance.now();

	fetch('https://' + (server.includes(':') ? '[' + server + ']' : server),
		{ mode: 'no-cors', cache: 'no-store', signal: abort.signal })
		.then(function () { setText('pfsPing' + nW, Math.round(performance.now() - start) + ' ms'); })
		.catch(function () { setText('pfsPing' + nW, 'timeout'); })
		.finally(function () { clearTimeout(timer); });
}
