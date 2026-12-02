/* FreWA shared helpers. No build step; plain ES2017. */
(function () {
	'use strict';
	var C = window.FreWA || {};
	var t = C.i18n || {};

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(str).replace(/%(\d+\$)?s/g, function (m, pos) {
			return pos ? args[parseInt(pos, 10) - 1] : args[i++];
		});
	}

	function fmtDate(iso) {
		if (!iso) return '';
		var p = iso.split('-');
		var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]));
		try {
			// Browsers have no Kirundi month names, so Kirundi uses day/month/year in figures.
			if (C.lang === 'rn') return p[2] + '/' + p[1] + '/' + p[0];
			var loc = { en: 'en-GB', fr: 'fr-FR' }[C.lang] || undefined;
			return d.toLocaleDateString(loc, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
		} catch (e) {
			return iso;
		}
	}

	function api(path, opts) {
		opts = opts || {};
		var headers = Object.assign({ Accept: 'application/json' }, opts.headers || {});
		var init = { method: opts.method || 'GET', headers: headers, credentials: 'same-origin' };
		if (opts.json !== undefined) {
			headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(opts.json);
		} else if (opts.body) {
			init.body = opts.body;
		}
		// Ask the API for labels and messages in the page's FreWA language.
		var url = C.rest + path + (path.indexOf('?') === -1 ? '?' : '&') + 'frewa_lang=' + encodeURIComponent(C.lang || 'en');
		return fetch(url, init).then(function (res) {
			var total = res.headers.get('X-WP-Total');
			return res.text().then(function (txt) {
				var data = null;
				try { data = txt ? JSON.parse(txt) : null; } catch (e) { data = { message: txt }; }
				if (!res.ok) {
					var err = new Error((data && data.message) || res.statusText);
					err.status = res.status;
					err.data = data;
					throw err;
				}
				return { data: data, total: total !== null ? parseInt(total, 10) : null };
			});
		});
	}

	function label(rec, key) {
		return (rec.labels && rec.labels[key]) || '';
	}

	function colourFor(rec) {
		return (rec.phosphate && C.ramp[rec.phosphate]) || '#9aa5b1';
	}

	function popupHtml(rec) {
		var rows = [
			['water_body', label(rec, 'water_body')],
			['nitrate', label(rec, 'nitrate') || t.notMeasured],
			['phosphate', label(rec, 'phosphate') || t.notMeasured],
			['turbidity', label(rec, 'turbidity')],
			['participants', rec.participants]
		];
		var html = '<div class="frewa-popup">';
		html += '<strong>' + esc(rec.site_name) + '</strong>';
		if (rec.status === 'pending') html += ' <span class="frewa-badge">' + esc(t.pendingBadge) + '</span>';
		html += '<div class="frewa-popup-date">' + esc(fmtDate(rec.obs_date)) + (rec.obs_time ? ', ' + esc(rec.obs_time) : '') + '</div>';
		if (rec.photo) html += '<img class="frewa-popup-photo" src="' + esc(rec.photo.thumb) + '" alt="' + esc(t.photo) + '" loading="lazy">';
		html += '<dl>';
		rows.forEach(function (r) {
			if (r[1] === null || r[1] === undefined || r[1] === '') return;
			html += '<dt>' + esc(C.fields[r[0]].label) + '</dt><dd>' + esc(r[1]) + '</dd>';
		});
		html += '</dl>';
		if (rec.notes) html += '<p class="frewa-popup-notes">' + esc(rec.notes) + '</p>';
		html += '</div>';
		return html;
	}

	C.util = { esc: esc, fmt: fmt, fmtDate: fmtDate, api: api, label: label, colourFor: colourFor, popupHtml: popupHtml };
	window.FreWA = C;
})();
