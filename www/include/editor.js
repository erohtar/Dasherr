/* Settings editor.
   Loaded at the end of <body> in editor.php: it runs at parse time and needs
   #json-display, #saveStatus and jQuery to already exist. */

(function () {
	const statusBox = document.getElementById('saveStatus');

	function say(message, isError) {
		statusBox.textContent = message;
		statusBox.classList.toggle('is-error', !!isError);
		statusBox.style.display = 'block';
	}

	function clearSay() {
		statusBox.style.display = 'none';
	}

	//theme first, so that even a failure message below is rendered in-theme
	applyTheme();

	let editor;
	try {
		editor = new JsonEditor('#json-display', JSON.parse(fileReader(settingsFile)));
	} catch (e) {
		say(settingsFile + ' could not be parsed, so it cannot be edited here.\n\n'
			+ e.message + '\n\nFix the file on disk, then reload this page.', true);
		return;
	}

	function saveSettings(fileData) {
		clearSay();

		const data = new FormData();
		data.append('file', settingsFile);
		data.append('data', fileData);

		const xhr = new XMLHttpRequest();
		xhr.open('POST', 'include/save_settings.php', true);
		//save_settings.php refuses saves without this - see the comment there
		xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

		xhr.onload = function () {
			let body = {};
			try {
				body = JSON.parse(xhr.responseText);
			} catch (e) {
				//leave body empty - handled below
			}

			if (xhr.status === 200 && body.ok) {
				//relative on purpose, so installs under a sub-path keep working
				window.location.href = 'index.php?s=' + encodeURIComponent(settingsFile);
			} else {
				say('Not saved.\n\n' + (body.error || 'The server returned ' + xhr.status + '.'), true);
			}
		};

		xhr.onerror = function () {
			say('Not saved - could not reach the server.', true);
		};

		xhr.send(data);
	}

	$('#saveFile').on('click', function () {
		let fileData;
		try {
			//get() re-parses the editor's own DOM text and throws on a typo. Without
			//this catch the handler dies right here and the click does nothing at all,
			//with no message anywhere - which is exactly how this used to fail.
			fileData = JSON.stringify(editor.get(), null, '\t');
		} catch (e) {
			say('That is not valid JSON, so nothing was saved.\n\n' + e.message, true);
			return;
		}
		saveSettings(fileData);
	});

	$('#resetFile').on('click', function () {
		if (confirm('This will overwrite ' + settingsFile + ' with the defaults from '
				+ 'settings.sample.json. Continue?')) {
			saveSettings(fileReader('settings.sample.json'));
		}
	});
})();
