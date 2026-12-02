/* FreWA language switcher: remembers the visitor's choice and reopens FreWA pages in it. */
(function () {
	'use strict';
	var C = window.FreWA || {};
	var KEY = 'frewa_lang';

	function stored() {
		try { return window.localStorage.getItem(KEY); } catch (e) { return null; }
	}
	function store(v) {
		try { window.localStorage.setItem(KEY, v); } catch (e) { /* Private browsing: the URL still carries the choice. */ }
	}

	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('[data-frewa-lang]');
		if (a) store(a.getAttribute('data-frewa-lang'));
	});

	// Arriving without a choice in the URL (from the menu, say): reopen in the remembered language.
	var want = stored();
	if (!C.langPicked && want && want !== C.lang && /^(en|fr|rn)$/.test(want)) {
		var url = new URL(window.location.href);
		url.searchParams.set(KEY, want);
		window.location.replace(url.toString());
	}
})();
