//support for alt settings file (default being settings.json)
const urlParams = new URLSearchParams(window.location.search);
const settingsFile = urlParams.get('s') || 'settings.json';

const gSettings = JSON.parse(fileReader(settingsFile));

const currTheme = gSettings.themes[gSettings.page.theme];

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
