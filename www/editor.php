<?php require __DIR__ . '/include/page.php'; ?>
<!doctype html>
<html lang="en">
  <head>
	<title>Dasherr Settings</title>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

	<link href="<?php echo dasherr_asset('include/bootstrap.min.css'); ?>" rel="stylesheet">
	<link href="<?php echo dasherr_asset('include/fontawesome/css/all.min.css'); ?>" rel="stylesheet">
	<link href="<?php echo dasherr_asset('include/custom.css'); ?>" rel="stylesheet">
	<link rel="icon" href="res/favicon.svg" sizes="32x32" type="image/png">

	<script src="<?php echo dasherr_asset('include/preload.js'); ?>"></script>
	<script src="<?php echo dasherr_asset('include/theming.js'); ?>"></script>

	<script src="<?php echo dasherr_asset('include/bootstrap.bundle.min.js'); ?>"></script>
	<script src="<?php echo dasherr_asset('include/jquery.min.js'); ?>"></script>

	<script type="text/javascript" src="<?php echo dasherr_asset('include/jquery.json-editor.min.js'); ?>"></script>
  </head>
  <body>
	<!-- Window Contents -->

	<div class="container col-lg-12 col-xl-10">

		<!-- Container Contents -->
		<a href="#" onclick="window.location = 'index.php?s=' + encodeURIComponent(settingsFile); return false;" class="iconButton float-end"><i class="fa-solid fa-server"></i></a>

		<div class="row">
			<h2 id="pageTitle">Dasherr Settings</h2>
			<hr>
		</div>

		<a href="#" class="iconButton" title="Save"><i id="saveFile" class="fa-solid fa-floppy-disk"></i></a>
		<a href="#" class="iconButton" title="Reset to settings.sample.json"><i id="resetFile" class="fa-solid fa-rotate-left"></i></a>

		<!-- Save result is reported here, in the page - never silently -->
		<div id="saveStatus"></div>

		<pre id="json-display"></pre>

		<!-- End Container Contents -->
	</div>

	<!-- editor.js needs #json-display and jQuery to exist, so it loads last -->
	<script src="<?php echo dasherr_asset('include/editor.js'); ?>"></script>

	<!-- End Window Contents -->
	</body>
</html>
