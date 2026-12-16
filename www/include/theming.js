function applyTheme() {
	//Theme colours are published as CSS custom properties on the root element, so
	//they apply to elements created later too. This is why there is no longer any
	//need to re-apply styling after the online check adds classes to the dots.

	const root = document.documentElement.style;
	root.setProperty('--dsh-bg', currTheme.colorBg);
	root.setProperty('--dsh-pr', currTheme.colorPr);
	root.setProperty('--dsh-sc', currTheme.colorSc);
	root.setProperty('--dsh-on', currTheme.colorOn);
	root.setProperty('--dsh-of', currTheme.colorOf);

	//'down' is newer than the 15 stock themes, and the themes block lives inside
	//each user's own settings.json - so existing configs will not have colorDn.
	//The fallback has to live here in code, not in settings.sample.json.
	root.setProperty('--dsh-dn', currTheme.colorDn || '#e5534b');

	//the wallpaper is a url from config, so it stays an inline style
	if (currTheme.background) {
		$('body').css("background-image", "url('" + currTheme.background + "')");
	}

	//svg icons are loaded in <object> tags, so their contents can only be recoloured
	//from script once the svg document itself has loaded
	let iconObjs = document.querySelectorAll('object[id^="iconObj"]');
	iconObjs.forEach(function(iconObj) {
		iconObj.addEventListener('load', function() {
		let svgDoc = iconObj.contentDocument;
		if (svgDoc) {
			let svgElements = svgDoc.querySelectorAll('*');
			svgElements.forEach(function(element) {
			if (element.tagName === 'path' || element.tagName === 'circle' || element.tagName === 'rect') {
				element.setAttribute('fill', currTheme.colorPr);
			}
			});
		}
		});
	});
}
