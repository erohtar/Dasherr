/* Full status page for monitor/uptime.sh.
   Loaded at the end of <body> in uptime.php, after preload.js and theming.js. */

(function () {
	const statusUrl = (gSettings.page && gSettings.page.uptimeStatus) || 'uptime/status.json';

	document.title = 'Uptime - ' + gSettings.page.title;
	document.getElementsByClassName('container')[0].style = 'display:block;';
	applyTheme();

	const fmtPct = v => (v === null || v === undefined) ? '—' : v.toFixed(2) + '%';

	const ago = function (s) {
		if (!s || s < 0) return '—';
		const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
		if (d) return d + 'd ' + h + 'h';
		if (h) return h + 'h ' + m + 'm';
		if (m) return m + 'm';
		return Math.floor(s) + 's';
	};

	const esc = s => String(s === null || s === undefined ? '' : s)
		.replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

	//same rule as the dashboard: a target nobody has checked lately is unknown,
	//not up, so a dead cron cannot leave the page looking healthy
	function state(t, now) {
		if ((now - (t.last_check || 0)) > 3 * (t.interval || 60)) return 'unknown';
		if (t.status === 'up') return 'up';
		if (t.status === 'down') return 'down';
		return 'unknown';
	}

	fetch(statusUrl + (statusUrl.includes('?') ? '&' : '?') + '_=' + Date.now())
		.then(function (r) {
			if (!r.ok) throw new Error('HTTP ' + r.status);
			return r.json();
		})
		.then(render)
		.catch(function (e) {
			document.getElementById('upGenerated').innerHTML =
				'<span class="up-err">could not load ' + esc(statusUrl) + ' — ' + esc(e.message) + '</span>';
			document.getElementById('upTargets').innerHTML = '';
			document.getElementById('upIncidents').innerHTML = '';
		});

	function render(d) {
		const now = Date.now() / 1000;

		document.getElementById('upGenerated').textContent =
			'updated ' + ago(now - d.generated_epoch) + ' ago · ' + (d.host || '');

		if (now - d.generated_epoch > 300) {
			const b = document.getElementById('upStale');
			b.textContent = 'Monitoring looks stalled — last update was '
				+ ago(now - d.generated_epoch) + ' ago. Is cron still running?';
			b.style.display = 'block';
		}

		document.getElementById('upTargets').innerHTML = (d.targets || []).map(function (t) {
			const st = state(t, now);

			const beads = (t.buckets_24h || []).map(function (v) {
				const cls = v < 0 ? '' : v >= 0.999 ? 'up' : v <= 0 ? 'down' : 'part';
				const lbl = v < 0 ? 'no data' : (v * 100).toFixed(1) + '% up';
				return '<div class="up-bead ' + cls + '" title="' + lbl + '"></div>';
			}).join('');

			const since = t.since ? ago(now - t.since) : '—';
			const sinceLbl = st === 'down' ? 'down ' : st === 'up' ? 'up ' : '';
			const title = '24h ' + fmtPct(t.uptime_24h) + ' · 7d ' + fmtPct(t.uptime_7d)
				+ ' · 30d ' + fmtPct(t.uptime_30d);

			return '<div class="up-card">'
				+ '<div class="up-top">'
					+ '<span class="up-dot ' + st + '"></span>'
					+ '<span class="up-name">' + esc(t.name) + '</span>'
					+ '<span class="up-pct ' + st + '" title="' + esc(title) + '">' + fmtPct(t.uptime_24h) + '</span>'
				+ '</div>'
				+ '<div class="up-spec">' + esc(t.type) + ' ' + esc(t.spec) + '</div>'
				+ '<div class="up-bar" title="last 24h · ' + esc(title) + '">' + beads + '</div>'
				+ '<div class="up-meta">'
					+ '<span><b>' + esc(t.last_latency_ms || 0) + 'ms</b> · ' + sinceLbl + since + '</span>'
					+ '<span>7d ' + fmtPct(t.uptime_7d) + ' · 30d ' + fmtPct(t.uptime_30d) + '</span>'
				+ '</div>'
			+ '</div>';
		}).join('');

		const rows = (d.incidents || []).map(i =>
			'<tr><td>' + esc(new Date(i.epoch * 1000).toLocaleString()) + '</td>'
			+ '<td>' + esc(i.target) + '</td>'
			+ '<td class="ev-' + esc(i.event) + '">' + esc(i.event) + '</td>'
			+ '<td>' + (i.duration_s ? ago(i.duration_s) : '—') + '</td>'
			+ '<td>' + esc(i.detail) + '</td></tr>').join('');

		document.getElementById('upIncidents').innerHTML = rows
			? '<thead><tr><th>When</th><th>Target</th><th>Event</th><th>Duration</th><th>Detail</th></tr></thead><tbody>' + rows + '</tbody>'
			: '<tbody><tr><td>No incidents recorded yet.</td></tr></tbody>';
	}
})();
