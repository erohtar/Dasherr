<?php require __DIR__ . '/include/page.php'; ?>
<!doctype html>
<html lang="en">

  <head>
	<title>Uptime</title>

	<meta http-equiv="refresh" content="60">

	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">

	<link href="<?php echo dasherr_asset('include/bootstrap.min.css'); ?>" rel="stylesheet">
	<link href="<?php echo dasherr_asset('include/fontawesome/css/all.min.css'); ?>" rel="stylesheet">
	<link href="<?php echo dasherr_asset('include/custom.css'); ?>" rel="stylesheet">
	<link rel="icon" href="res/favicon.svg" sizes="32x32" type="image/png">

	<script src="<?php echo dasherr_asset('include/bootstrap.bundle.min.js'); ?>"></script>
	<script src="<?php echo dasherr_asset('include/jquery.min.js'); ?>"></script>

	<!-- theming.js and preload.js need to be loaded before uptime.js -->
	<script src="<?php echo dasherr_asset('include/preload.js'); ?>"></script>
	<script src="<?php echo dasherr_asset('include/theming.js'); ?>"></script>

	<style>
	/* Derived from the theme rather than added to it: none of the 15 stock themes
	   has a card or border colour, and asking every user to add five keys to their
	   settings.json for one page would be rude. The plain values are fallbacks for
	   browsers without color-mix(). */
	.up-page {
		--up-card: #171a21;
		--up-line: #252a34;
		--up-none: #2b313c;
		--up-dim:  #8b93a3;
		--up-part: #d29922;
		--up-card: color-mix(in srgb, var(--dsh-pr) 8%,  var(--dsh-bg));
		--up-line: color-mix(in srgb, var(--dsh-pr) 18%, var(--dsh-bg));
		--up-none: color-mix(in srgb, var(--dsh-pr) 12%, var(--dsh-bg));

		/* Muted text is derived from the primary colour, not from colorSc. colorSc
		   is an accent in most themes but a pale grey in the light ones (White is
		   #dddddd), where using it for text or a banner is unreadable. */
		--up-dim:  color-mix(in srgb, var(--dsh-pr) 75%, var(--dsh-bg));

		/* "partly up" has to be distinct from up, down AND the no-data colour, in
		   every palette - so blend the two states it sits between. Blended with
		   the offline colour, not colorDn, for the same reason the down beads use
		   it: in a red-ish theme anything red disappears into the up colour. */
		--up-part: color-mix(in srgb, var(--dsh-on) 50%, var(--dsh-of, #808080));
	}

	/* Styled as a card with a warning edge rather than a solid fill: primary text
	   on a background-derived fill is the one combination guaranteed to be legible
	   in all 15 themes. */
	.up-banner { background: var(--up-card); color: var(--dsh-pr);
	             border: 1px solid var(--dsh-dn); border-left: 5px solid var(--dsh-dn);
	             padding: 10px 14px; border-radius: 8px; margin-bottom: 18px;
	             font-weight: 600; display: none; }

	#upTargets { display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 12px; }

	.up-card { background: var(--up-card); border: 1px solid var(--up-line);
	           border-radius: 12px; padding: 14px 16px; color: var(--dsh-pr); }

	.up-top { display: flex; align-items: center; gap: 9px; }
	.up-name { font-weight: 650; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.up-pct { margin-left: auto; font-weight: 700; font-variant-numeric: tabular-nums; }
	.up-pct.up { color: var(--dsh-on); } .up-pct.down { color: var(--dsh-dn); } .up-pct.unknown { color: var(--up-dim); }
	.up-spec { color: var(--up-dim); font-size: 12px; margin-top: 2px;
	           font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
	           white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

	/* the dot here reuses the dashboard's three states, at card scale */
	.up-dot { width: 9px; height: 9px; border-radius: 50%; flex: none; box-sizing: border-box;
	          background: var(--up-dim); }
	.up-dot.up { background: var(--dsh-on); }
	.up-dot.down { background: transparent; border: 3px solid var(--dsh-dn); }

	.up-bar { display: flex; gap: 2px; margin: 11px 0 8px; height: 26px; }
	.up-bead { flex: 1; border-radius: 2px; background: var(--up-none); min-width: 2px; }
	.up-bead.up { background: var(--dsh-on); }
	/* Down beads use the theme's offline colour rather than colorDn: at 6px wide
	   a red blip is invisible in themes whose colorPr/colorOn is itself red-ish,
	   which is precisely when you most need to see it. */
	.up-bead.down { background: var(--dsh-of, #808080); }
	.up-bead.part { background: var(--up-part); }

	.up-meta { display: flex; justify-content: space-between; gap: 10px; color: var(--up-dim); font-size: 12px; }
	.up-meta b { color: var(--dsh-pr); font-weight: 600; }

	.up-table { width: 100%; border-collapse: collapse; font-size: 13px; color: var(--dsh-pr); }
	.up-table th, .up-table td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--up-line); }
	.up-table th { color: var(--up-dim); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
	.up-table td.ev-DOWN { color: var(--dsh-dn); font-weight: 650; }
	.up-table td.ev-UP { color: var(--dsh-on); font-weight: 650; }

	.up-scroll { overflow-x: auto; }
	.up-err { color: var(--dsh-dn); }
	</style>
  </head>
  <body>
	<!-- Window Contents -->
	<div class="container col-lg-12 col-xl-10 up-page" style="display:none">

		<!-- Top right icons -->
		<a href="#" onclick="window.location = 'index.php?s=' + encodeURIComponent(settingsFile); return false;" class="iconButton float-end"><i class="fa-solid fa-server"></i></a>

		<div class="row">
			<h2 id="pageTitle">Uptime</h2>
			<hr>
		</div>

		<div class="up-banner" id="upStale"></div>

		<div id="upGenerated" class="up-spec" style="margin-bottom:14px">loading&hellip;</div>

		<div id="upTargets"></div>

		<h6 style="margin:26px 0 10px">Recent incidents</h6>
		<div class="up-card up-scroll"><table class="up-table" id="upIncidents"><tbody><tr><td>loading&hellip;</td></tr></tbody></table></div>

		<div style="height:40px"></div>
	</div>
	<!-- End Window Contents -->

	<!-- uptime.js needs the containers above to exist, so it loads last -->
	<script src="<?php echo dasherr_asset('include/uptime.js'); ?>"></script>
  </body>
</html>
