/* FreWA records table. */
(function () {
	'use strict';
	var C = window.FreWA, U = C.util, t = C.i18n;

	var DETAIL_KEYS = ['obs_time', 'turbidity', 'participants', 'group_name', 'gps_accuracy', 'algae', 'plants', 'litter', 'wildlife', 'odour', 'colour', 'flow', 'water_level', 'rain_48h', 'notes'];

	function init(root) {
		var per = parseInt(root.getAttribute('data-per-page'), 10) || 25;
		var form = root.querySelector('.frewa-filters');
		var tbody = root.querySelector('tbody');
		var count = root.querySelector('.frewa-records-count');
		var pager = root.querySelector('.frewa-pager');
		var csv = root.querySelector('.frewa-csv');
		var page = 1;
		var timer = null;

		function params() {
			var p = new URLSearchParams();
			['search', 'water_body', 'from', 'to'].forEach(function (k) {
				var v = form.elements[k].value;
				if (v) p.set(k, v);
			});
			return p;
		}

		function detail(r) {
			var html = '<dl class="frewa-detail">';
			html += '<dt>' + U.esc(C.fields.lat.label) + ', ' + U.esc(C.fields.lng.label) + '</dt><dd>' + r.lat.toFixed(5) + ', ' + r.lng.toFixed(5) + '</dd>';
			DETAIL_KEYS.forEach(function (k) {
				var v = U.label(r, k) || r[k];
				if (v === null || v === undefined || v === '') return;
				html += '<dt>' + U.esc(C.fields[k].label) + '</dt><dd>' + U.esc(v) + '</dd>';
			});
			html += '</dl>';
			if (r.photo) html += '<a href="' + U.esc(r.photo.url) + '" target="_blank" rel="noopener"><img class="frewa-detail-photo" src="' + U.esc(r.photo.thumb) + '" alt="' + U.esc(t.photo) + '" loading="lazy"></a>';
			return html;
		}

		function load() {
			var p = params();
			p.set('per_page', per);
			p.set('page', page);
			tbody.innerHTML = '';
			U.api('observations?' + p.toString()).then(function (res) {
				var recs = res.data || [];
				var total = res.total || 0;
				count.textContent = U.fmt(t.records, total);
				if (!recs.length) {
					tbody.innerHTML = '<tr><td colspan="5">' + U.esc(t.noData) + '</td></tr>';
				}
				recs.forEach(function (r) {
					var tr = document.createElement('tr');
					var id = 'frewa-rec-' + r.id;
					tr.innerHTML =
						'<td>' + U.esc(U.fmtDate(r.obs_date)) + '</td>' +
						'<td><span class="frewa-site">' + U.esc(r.site_name) + '</span>' + (r.status === 'pending' ? ' <span class="frewa-badge">' + U.esc(t.pendingBadge) + '</span>' : '') + '<br><span class="frewa-sub">' + U.esc(U.label(r, 'water_body')) + '</span></td>' +
						'<td data-label="' + U.esc(C.fields.nitrate.label) + '">' + U.esc(U.label(r, 'nitrate')) + '</td>' +
						'<td data-label="' + U.esc(C.fields.phosphate.label) + '"><span class="frewa-swatch" style="background:' + U.colourFor(r) + '"></span>' + U.esc(U.label(r, 'phosphate')) + '</td>' +
						'<td><button type="button" class="frewa-link" aria-expanded="false" aria-controls="' + id + '">' + U.esc(t.viewRecord) + '</button></td>';
					var dr = document.createElement('tr');
					dr.id = id;
					dr.className = 'frewa-detail-row';
					dr.hidden = true;
					dr.innerHTML = '<td colspan="5">' + detail(r) + '</td>';
					tr.querySelector('button').addEventListener('click', function (e) {
						var open = dr.hidden;
						dr.hidden = !open;
						e.currentTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
					});
					tbody.appendChild(tr);
					tbody.appendChild(dr);
				});
				var pages = Math.max(1, Math.ceil(total / per));
				pager.innerHTML = '';
				if (pages > 1) {
					var prev = document.createElement('button');
					prev.type = 'button';
					prev.className = 'frewa-button frewa-button-secondary';
					prev.textContent = t.prev;
					prev.disabled = page <= 1;
					prev.onclick = function () { page--; load(); };
					var next = prev.cloneNode();
					next.textContent = t.next;
					next.disabled = page >= pages;
					next.onclick = function () { page++; load(); };
					var info = document.createElement('span');
					info.textContent = U.fmt(t.page, page, pages);
					pager.appendChild(prev);
					pager.appendChild(info);
					pager.appendChild(next);
				}
			}).catch(function () {
				tbody.innerHTML = '<tr><td colspan="5">' + U.esc(t.loadError) + '</td></tr>';
			});
		}

		form.addEventListener('submit', function (e) { e.preventDefault(); page = 1; load(); });
		form.addEventListener('input', function () {
			clearTimeout(timer);
			timer = setTimeout(function () { page = 1; load(); }, 350);
		});
		load();
	}

	function boot() { document.querySelectorAll('.frewa-records').forEach(init); }
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
