/* FreWA stats and latest observations. Server renders first values; this refreshes them past page caches. */
(function () {
	'use strict';
	var C = window.FreWA, U = C.util, t = C.i18n;

	function stats() {
		var boxes = document.querySelectorAll('.frewa-stats');
		if (!boxes.length) return;
		U.api('stats').then(function (res) {
			var s = res.data;
			boxes.forEach(function (box) {
				box.querySelectorAll('[data-stat]').forEach(function (el) {
					var k = el.getAttribute('data-stat');
					if (k === 'last_date') el.textContent = s.last_date ? U.fmtDate(s.last_date) : t.never;
					else el.textContent = Number(s[k] || 0).toLocaleString();
				});
			});
		}).catch(function () {});
	}

	function latest() {
		document.querySelectorAll('.frewa-latest').forEach(function (box) {
			var n = parseInt(box.getAttribute('data-count'), 10) || 3;
			U.api('observations?per_page=' + n + '&orderby=obs_date&order=desc').then(function (res) {
				var recs = res.data || [];
				if (!recs.length) { box.innerHTML = '<p>' + U.esc(t.noData) + '</p>'; return; }
				box.innerHTML = recs.map(function (r) {
					return '<article class="frewa-card">' +
						(r.photo ? '<img src="' + U.esc(r.photo.thumb) + '" alt="" loading="lazy">' : '<div class="frewa-card-swatch" style="background:' + U.colourFor(r) + '"></div>') +
						'<div class="frewa-card-body"><h4>' + U.esc(r.site_name) + '</h4>' +
						'<p class="frewa-card-date">' + U.esc(U.fmtDate(r.obs_date)) + ' · ' + U.esc(U.label(r, 'water_body')) + '</p>' +
						'<p>' + U.esc(C.fields.nitrate.label) + ': ' + U.esc(U.label(r, 'nitrate') || t.notMeasured) + '<br>' +
						U.esc(C.fields.phosphate.label) + ': ' + U.esc(U.label(r, 'phosphate') || t.notMeasured) + '</p></div></article>';
				}).join('');
			}).catch(function () { box.innerHTML = '<p>' + U.esc(t.loadError) + '</p>'; });
		});
	}

	function boot() { stats(); latest(); }
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
