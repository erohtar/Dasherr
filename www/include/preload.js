//support for alt settings file (default being settings.json)
const urlParams = new URLSearchParams(window.location.search);
const settingsFile = settingsName(urlParams.get('s'));

const gSettings = JSON.parse(fileReader(settingsFile));

const currTheme = gSettings.themes[gSettings.page.theme];

//?s= comes from the link, so it must never name anything but a settings file in
//Dasherr's own folder - a full URL would let any site supply the whole config.
//Same rule as include/settings_path.php.
function settingsName(requested)
{
	if (!requested) return 'settings.json';

	if (/^settings[A-Za-z0-9._-]*\.json$/.test(requested) && !requested.includes('..')) {
		return requested;
	}
	console.warn('Dasherr: ignoring ?s=' + requested
		+ ' - only files named settings*.json are allowed. Using settings.json');
	return 'settings.json';
}

function fileReader(pathOfFileToReadFrom)
{
	//cache-bust: the no-cache meta tags in index.php govern the document, not this
	//XHR, so without this a freshly saved settings file can still load stale
	let url = pathOfFileToReadFrom
		+ (pathOfFileToReadFrom.includes('?') ? '&' : '?')
		+ '_=' + Date.now();

	var request = new XMLHttpRequest();
	request.open("GET", url, false);
	request.setRequestHeader("X-Requested-With", "XMLHttpRequest");
	request.send(null);
	return request.responseText;
}
