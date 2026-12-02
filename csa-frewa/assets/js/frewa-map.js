/* FreWA public map. */
(function () {
	'use strict';
	var C = window.FreWA, U = C.util, t = C.i18n;

	function legend(map, recs) {
		// Only the classes present, so the key stays small on short maps.
		var present = {};
		recs.forEach(function (r) { present[r.phosphate || 'none'] = true; });
		var ctl = L.control({ position: 'topright' });
		ctl.onAdd = function () {
			var div = L.DomUtil.create('div', 'frewa-legend');
			var html = '<strong>' + U.esc(t.phosphate) + '</strong><ul>';
			Object.keys(C.ramp).forEach(function (code) {
				if (!present[code]) return;
				html += '<li><span class="frewa-swatch" style="background:' + C.ramp[code] + '"></span>' + U.esc(C.fields.phosphate.options[code]) + '</li>';
			});
			if (present.none) html += '<li><span class="frewa-swatch" style="background:#9aa5b1"></span>' + U.esc(t.notMeasured) + '</li>';
			html += '</ul>';
			div.innerHTML = html;
			L.DomEvent.disableClickPropagation(div);
			return div;
		};
		ctl.addTo(map);
	}

	function init(el) {
		var note = el.parentNode.querySelector('.frewa-map-note');
		var map = L.map(el, { scrollWheelZoom: false }).setView(C.center, C.zoom);
		map.on('focus', function () { map.scrollWheelZoom.enable(); });
		map.on('blur', function () { map.scrollWheelZoom.disable(); });

		var tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
			maxZoom: 19,
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
		}).addTo(map);

		// If no tile arrives within five seconds, drop the base map and say so.
		var loaded = false;
		tiles.on('tileload', function () { loaded = true; });
		setTimeout(function () {
			if (!loaded) {
				map.removeLayer(tiles);
				el.classList.add('frewa-map-plain');
				note.textContent = t.tilesOffline;
				note.hidden = false;
			}
		}, 5000);


		var layer = L.featureGroup().addTo(map);
		U.api('observations?per_page=2000&orderby=obs_date&order=asc').then(function (res) {
			var recs = res.data || [];
			if (!recs.length) {
				note.textContent = t.noData;
				note.hidden = false;
				return;
			}
			if (el.getAttribute('data-legend') !== 'no') legend(map, recs);
			recs.forEach(function (r) {
				var m = L.circleMarker([r.lat, r.lng], {
					radius: 9,
					color: '#ffffff',
					weight: 2,
					fillColor: U.colourFor(r),
					fillOpacity: r.status === 'pending' ? 0.55 : 0.95,
					dashArray: r.status === 'pending' ? '3 3' : null
				});
				m.bindPopup(U.popupHtml(r), { maxWidth: 280 });
				m.bindTooltip(U.esc(r.site_name));
				m.addTo(layer);
			});
			if (recs.length > 1) {
				map.fitBounds(layer.getBounds().pad(0.3), { maxZoom: 14 });
			} else {
				map.setView([recs[0].lat, recs[0].lng], 13);
			}
		}).catch(function () {
			note.textContent = t.loadError;
			note.hidden = false;
		});
	}

	function boot() {
		if (!window.L) return;
		L.Icon.Default.imagePath = C.leafletImg;
		document.querySelectorAll('.frewa-map').forEach(init);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
