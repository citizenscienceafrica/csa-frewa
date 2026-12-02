/* FreWA observation form with an offline outbox (IndexedDB). */
(function () {
	'use strict';
	var C = window.FreWA, U = C.util, t = C.i18n;

	/* ---------------- Local storage (IndexedDB) ---------------- */

	var DB_NAME = 'frewa', STORE = 'outbox';
	var dbPromise = null;

	function db() {
		if (!('indexedDB' in window)) return Promise.reject(new Error('no-idb'));
		if (!dbPromise) {
			dbPromise = new Promise(function (resolve, reject) {
				var req = indexedDB.open(DB_NAME, 1);
				req.onupgradeneeded = function () { req.result.createObjectStore(STORE, { keyPath: 'client_id' }); };
				req.onsuccess = function () { resolve(req.result); };
				req.onerror = function () { reject(req.error); };
			});
		}
		return dbPromise;
	}
	function tx(mode, fn) {
		return db().then(function (d) {
			return new Promise(function (resolve, reject) {
				var x = d.transaction(STORE, mode);
				var store = x.objectStore(STORE);
				var out = fn(store);
				x.oncomplete = function () { resolve(out && out.result !== undefined ? out.result : out); };
				x.onerror = function () { reject(x.error); };
			});
		});
	}
	var put = function (item) { return tx('readwrite', function (s) { s.put(item); }); };
	var del = function (id) { return tx('readwrite', function (s) { s.delete(id); }); };
	var all = function () { return tx('readonly', function (s) { return s.getAll(); }); };

	/* ---------------- Ids and tokens ---------------- */

	function randHex(n) {
		var a = new Uint8Array(n);
		crypto.getRandomValues(a);
		return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
	}
	function uuid() {
		if (crypto.randomUUID) return crypto.randomUUID();
		var h = randHex(16);
		return h.slice(0, 8) + '-' + h.slice(8, 12) + '-4' + h.slice(13, 16) + '-a' + h.slice(17, 20) + '-' + h.slice(20, 32);
	}

	/* ---------------- Photo resizing ---------------- */

	function resizePhoto(file) {
		var MAX = 1600;
		var load = window.createImageBitmap
			? createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return createImageBitmap(file); })
			: new Promise(function (resolve, reject) {
				var img = new Image();
				img.onload = function () { resolve(img); };
				img.onerror = reject;
				img.src = URL.createObjectURL(file);
			});
		return load.then(function (img) {
			var w = img.width, h = img.height, s = Math.min(1, MAX / Math.max(w, h));
			var cv = document.createElement('canvas');
			cv.width = Math.round(w * s);
			cv.height = Math.round(h * s);
			var ctx = cv.getContext('2d');
			ctx.fillStyle = '#fff';
			ctx.fillRect(0, 0, cv.width, cv.height);
			ctx.drawImage(img, 0, 0, cv.width, cv.height);
			// Re-encoding through a canvas drops all metadata, GPS included.
			return new Promise(function (resolve) { cv.toBlob(resolve, 'image/jpeg', 0.82); });
		});
	}

	/* ---------------- Form ---------------- */

	function init(wrap) {
		var form = wrap.querySelector('.frewa-form');
		var list = wrap.querySelector('.frewa-outbox-list');
		var conn = wrap.querySelector('.frewa-connection');
		var formError = form.querySelector('.frewa-form-error');
		var photoInput = form.querySelector('input[name="photo"]');
		var preview = form.querySelector('.frewa-photo-preview');
		var photoBlob = null;
		var editing = null; // Outbox item being corrected.
		var syncing = false;
		var idbOk = true;

		/* Defaults */
		function today() {
			var d = new Date();
			return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
		}
		function now() {
			var d = new Date();
			return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
		}
		function setDefaults() {
			if (form.elements.obs_date) { form.elements.obs_date.value = today(); form.elements.obs_date.max = today(); }
			if (form.elements.obs_time) form.elements.obs_time.value = now();
		}

		/* Pick map */
		var pickEl = form.querySelector('.frewa-pick-map');
		var pickMap = null, marker = null;
		if (window.L && pickEl) {
			pickMap = L.map(pickEl, { scrollWheelZoom: false }).setView(C.center, C.zoom);
			L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
				maxZoom: 19,
				attribution: '&copy; OpenStreetMap contributors'
			}).addTo(pickMap);
			pickMap.on('click', function (e) { setPoint(e.latlng.lat, e.latlng.lng, 'map', null); });
		}
		function setPoint(lat, lng, method, acc) {
			form.elements.lat.value = lat.toFixed(6);
			form.elements.lng.value = lng.toFixed(6);
			if (method && form.elements.location_method) form.elements.location_method.value = method;
			if (form.elements.gps_accuracy) form.elements.gps_accuracy.value = acc != null ? Math.round(acc) : '';
			placeMarker(lat, lng);
			clearError('lat'); clearError('lng');
		}
		function placeMarker(lat, lng) {
			if (!pickMap) return;
			if (!marker) {
				marker = L.marker([lat, lng], { draggable: true }).addTo(pickMap);
				marker.on('dragend', function () {
					var p = marker.getLatLng();
					setPoint(p.lat, p.lng, 'map', null);
				});
			} else {
				marker.setLatLng([lat, lng]);
			}
			pickMap.setView([lat, lng], Math.max(pickMap.getZoom(), 15));
		}
		['lat', 'lng'].forEach(function (k) {
			form.elements[k].addEventListener('change', function () {
				var la = parseFloat(form.elements.lat.value), ln = parseFloat(form.elements.lng.value);
				if (!isNaN(la) && !isNaN(ln)) {
					if (form.elements.location_method && !form.elements.location_method.value) form.elements.location_method.value = 'typed';
					placeMarker(la, ln);
				}
			});
		});

		/* Geolocation */
		var locBtn = form.querySelector('.frewa-locate-btn');
		var locStatus = form.querySelector('.frewa-locate-status');
		locBtn.addEventListener('click', function () {
			if (!navigator.geolocation) { locStatus.textContent = t.locateFailed; return; }
			locStatus.textContent = t.locating;
			navigator.geolocation.getCurrentPosition(function (pos) {
				setPoint(pos.coords.latitude, pos.coords.longitude, 'gps', pos.coords.accuracy);
				locStatus.textContent = U.fmt(t.accuracy, Math.round(pos.coords.accuracy));
			}, function () {
				locStatus.textContent = t.locateFailed;
			}, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
		});

		/* Photo */
		if (photoInput) {
			photoInput.addEventListener('change', function () {
				var f = photoInput.files && photoInput.files[0];
				if (!f) return;
				resizePhoto(f).then(function (blob) {
					photoBlob = blob;
					preview.querySelector('img').src = URL.createObjectURL(blob);
					preview.hidden = false;
				}).catch(function () {
					photoBlob = null;
				});
			});
			preview.querySelector('.frewa-photo-clear').addEventListener('click', function () {
				photoBlob = null;
				photoInput.value = '';
				preview.hidden = true;
			});
		}

		/* Conditional fields, such as the turbidity value shown only for "Enter result" */
		var conditional = form.querySelectorAll('[data-shown-when]');
		function updateConditional() {
			conditional.forEach(function (w) {
				var ctl = form.elements[w.getAttribute('data-shown-when')];
				var show = ctl && ctl.value === w.getAttribute('data-shown-value');
				w.hidden = !show;
				if (!show) {
					w.querySelectorAll('input,select,textarea').forEach(function (i) { i.value = ''; });
					clearError(w.getAttribute('data-key'));
				}
			});
		}
		form.addEventListener('change', updateConditional);
		// Clear a field's error as soon as the person changes it.
		form.addEventListener('input', function (e) {
			var w = e.target.closest && e.target.closest('.frewa-field');
			if (w) clearError(w.getAttribute('data-key'));
		});
		form.addEventListener('reset', function () { setTimeout(updateConditional, 0); });

		/* Validation */
		function fieldWrap(k) { return form.querySelector('.frewa-field[data-key="' + k + '"]'); }
		function setError(k, msg) {
			var w = fieldWrap(k);
			if (!w) return;
			w.classList.add('frewa-has-error');
			w.querySelector('.frewa-error').textContent = msg;
			w.querySelectorAll('input,select,textarea').forEach(function (i) { i.setAttribute('aria-invalid', 'true'); });
		}
		function clearError(k) {
			var w = fieldWrap(k);
			if (!w) return;
			w.classList.remove('frewa-has-error');
			w.querySelector('.frewa-error').textContent = '';
			w.querySelectorAll('[aria-invalid]').forEach(function (i) { i.removeAttribute('aria-invalid'); });
		}
		function clearAllErrors() {
			Object.keys(C.fields).forEach(clearError);
			formError.hidden = true;
		}

		function collect() {
			var data = {};
			Object.keys(C.fields).forEach(function (k) {
				var el = form.elements[k];
				if (!el) return;
				var v = el.value; // RadioNodeList.value works for radios.
				data[k] = v === '' ? null : v;
			});
			['lat', 'lng', 'gps_accuracy', 'turbidity_ntu'].forEach(function (k) { if (data[k] !== null) data[k] = parseFloat(data[k]); });
			if (data.participants !== null) data.participants = parseInt(data.participants, 10);
			return data;
		}

		function check(data) {
			var errs = {};
			form.querySelectorAll('[required]').forEach(function (el) {
				var k = el.name;
				if (data[k] === null || data[k] === undefined || (typeof data[k] === 'number' && isNaN(data[k]))) {
					errs[k] = C.fields[k].label;
				}
			});
			if (data.lat !== null && data.lng !== null && !errs.lat) {
				var b = C.bbox;
				if (data.lat < b[0] || data.lat > b[2] || data.lng < b[1] || data.lng > b[3]) errs.lat = t.outsideArea;
			}
			if (data.obs_date && data.obs_date > today()) errs.obs_date = C.fields.obs_date.label;
			conditional.forEach(function (w) {
				var k = w.getAttribute('data-key');
				if (w.hidden || !C.fields[k]) return;
				var v = data[k];
				var el = form.elements[k];
				if (v === null || (typeof v === 'number' && isNaN(v))) errs[k] = C.fields[k].label;
				else if (el && el.min !== '' && el.max !== '' && (v < parseFloat(el.min) || v > parseFloat(el.max))) errs[k] = C.fields[k].label + ': ' + el.min + '–' + el.max;
			});
			return errs;
		}

		function fill(data) {
			form.reset();
			Object.keys(data).forEach(function (k) {
				var el = form.elements[k];
				if (!el || data[k] === null || data[k] === undefined) return;
				el.value = data[k];
			});
			if (data.lat && data.lng) placeMarker(data.lat, data.lng);
			updateConditional();
			if (data.turbidity_ntu !== null && data.turbidity_ntu !== undefined && form.elements.turbidity_ntu) form.elements.turbidity_ntu.value = data.turbidity_ntu;
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			clearAllErrors();
			var data = collect();
			var errs = check(data);
			if (Object.keys(errs).length) {
				Object.keys(errs).forEach(function (k) { setError(k, errs[k]); });
				formError.textContent = t.fixErrors;
				formError.hidden = false;
				var first = form.querySelector('.frewa-has-error input, .frewa-has-error select, .frewa-has-error textarea');
				if (first) first.focus();
				return;
			}
			data.website = form.elements.website.value;

			var item = editing || { client_id: uuid(), token: randHex(32), photo_done: false };
			item.data = data;
			if (photoBlob) { item.photo = photoBlob; item.photo_done = false; }
			item.state = 'queued';
			item.error = null;
			item.field_errors = null;
			item.saved_at = new Date().toISOString();

			var done = function () {
				editing = null;
				photoBlob = null;
				form.reset();
				if (preview) preview.hidden = true;
				setDefaults();
				render();
				sync();
				wrap.querySelector('.frewa-outbox').scrollIntoView({ behavior: 'smooth', block: 'start' });
			};
			if (idbOk) {
				put(item).then(done).catch(function () { idbOk = false; memory[item.client_id] = item; done(); });
			} else {
				memory[item.client_id] = item;
				done();
			}
		});

		/* Outbox */
		var memory = {}; // Fallback when IndexedDB is unavailable (private browsing on some phones).
		function items() {
			if (!idbOk) return Promise.resolve(Object.keys(memory).map(function (k) { return memory[k]; }));
			return all().catch(function () { idbOk = false; return items(); });
		}
		function save(item) {
			if (!idbOk) { memory[item.client_id] = item; return Promise.resolve(); }
			return put(item);
		}
		function remove(item) {
			if (!idbOk) { delete memory[item.client_id]; return Promise.resolve(); }
			return del(item.client_id);
		}

		function stateText(it) {
			if (it.state === 'uploaded') {
				if (it.server_status === 'validated') return t.validated;
				if (it.server_status === 'rejected') return t.rejected;
				return C.moderation === 'open' ? t.uploadedOpen : t.uploaded;
			}
			if (it.state === 'invalid') return t.failed;
			if (it.state === 'uploading') return t.uploading;
			return t.queued;
		}

		function render() {
			return items().then(function (arr) {
				arr.sort(function (a, b) { return (b.saved_at || '').localeCompare(a.saved_at || ''); });
				list.innerHTML = '';
				if (!arr.length) {
					list.innerHTML = '<li class="frewa-empty">' + U.esc(idbOk ? t.noneOnDevice : t.storageMissing) + '</li>';
					return;
				}
				arr.forEach(function (it) {
					var li = document.createElement('li');
					li.className = 'frewa-outbox-item frewa-state-' + it.state + (it.server_status ? ' frewa-server-' + it.server_status : '');
					var html = '<div><strong>' + U.esc(it.data.site_name) + '</strong> <span class="frewa-outbox-date">' + U.esc(U.fmtDate(it.data.obs_date)) + '</span></div>';
					html += '<div class="frewa-outbox-state">' + U.esc(stateText(it)) + '</div>';
					if (it.error) html += '<div class="frewa-outbox-error">' + U.esc(it.error) + '</div>';
					if (it.field_errors) {
						html += '<ul class="frewa-outbox-fielderrors">' + Object.keys(it.field_errors).map(function (k) { return '<li>' + U.esc(it.field_errors[k]) + '</li>'; }).join('') + '</ul>';
					}
					html += '<div class="frewa-outbox-actions"></div>';
					li.innerHTML = html;
					var actions = li.querySelector('.frewa-outbox-actions');
					if (it.state === 'invalid') {
						var edit = document.createElement('button');
						edit.type = 'button';
						edit.className = 'frewa-link';
						edit.textContent = t.correct;
						edit.addEventListener('click', function () {
							editing = it;
							fill(it.data);
							if (it.field_errors) Object.keys(it.field_errors).forEach(function (k) { setError(k, it.field_errors[k]); });
							form.scrollIntoView({ behavior: 'smooth' });
						});
						actions.appendChild(edit);
					}
					var rm = document.createElement('button');
					rm.type = 'button';
					rm.className = 'frewa-link';
					rm.textContent = t.remove;
					rm.addEventListener('click', function () {
						if (!window.confirm(t.confirmDelete)) return;
						var p = Promise.resolve();
						if (it.server_id && (it.server_status === 'pending' || !it.server_status) && navigator.onLine) {
							p = U.api('observations/' + it.server_id, { method: 'DELETE', headers: { 'X-FreWA-Token': it.token } }).catch(function () {});
						}
						p.then(function () { return remove(it); }).then(render);
					});
					actions.appendChild(rm);
					list.appendChild(li);
				});
			});
		}

		function uploadOne(it) {
			it.state = 'uploading';
			var headers = { 'X-FreWA-Token': it.token };
			var body = Object.assign({ client_id: it.client_id }, it.data);
			var step = it.server_id ? Promise.resolve({ data: { id: it.server_id } }) : U.api('observations', { method: 'POST', json: body, headers: headers });
			return step.then(function (res) {
				it.server_id = res.data.id;
				it.server_status = res.data.status || it.server_status;
				if (it.photo && !it.photo_done) {
					var fd = new FormData();
					fd.append('photo', it.photo, 'photo.jpg');
					return U.api('observations/' + it.server_id + '/photo', { method: 'POST', body: fd, headers: headers }).then(function () {
						it.photo_done = true;
						it.photo = null; // Free device storage once uploaded.
					});
				}
			}).then(function () {
				it.state = 'uploaded';
				it.error = null;
				return save(it);
			}).catch(function (err) {
				if (err.status === 400 && err.data && err.data.code === 'frewa_invalid') {
					it.state = 'invalid';
					it.error = err.message;
					it.field_errors = (err.data.data && err.data.data.fields) || null;
				} else if (err.status === 409 && it.server_id) {
					// Reviewed before the photo arrived: keep the record, drop the photo.
					it.state = 'uploaded';
					it.photo = null;
					it.error = err.message;
				} else {
					it.state = 'queued';
					it.error = err.status ? err.message : null;
				}
				return save(it).then(function () {
					if (err.status === 429) throw err; // Stop this round.
				});
			});
		}

		function refreshStatuses(arr) {
			var up = arr.filter(function (it) { return it.state === 'uploaded' && it.server_status !== 'validated' && it.server_status !== 'rejected'; });
			if (!up.length) return Promise.resolve();
			return U.api('device-status', { method: 'POST', json: { items: up.map(function (it) { return { client_id: it.client_id, token: it.token }; }) } }).then(function (res) {
				var map = res.data || {};
				return Promise.all(up.map(function (it) {
					var s = map[it.client_id];
					if (s && s.status && s.status !== 'unknown' && s.status !== it.server_status) {
						it.server_status = s.status;
						return save(it);
					}
				}));
			}).catch(function () {});
		}

		function sync() {
			updateConn();
			if (syncing || !navigator.onLine) return Promise.resolve();
			syncing = true;
			return items().then(function (arr) {
				var todo = arr.filter(function (it) { return it.state === 'queued' || it.state === 'uploading' || (it.state === 'uploaded' && it.photo && !it.photo_done); });
				var chain = Promise.resolve();
				todo.forEach(function (it) {
					chain = chain.then(function () { return uploadOne(it).then(render); });
				});
				return chain.catch(function () {}).then(function () { return items(); }).then(refreshStatuses);
			}).then(render).catch(function () {}).then(function () { syncing = false; });
		}

		function updateConn() {
			conn.textContent = navigator.onLine ? '' : t.offline;
			conn.classList.toggle('frewa-offline', !navigator.onLine);
		}

		wrap.querySelector('.frewa-sync-now').addEventListener('click', sync);
		window.addEventListener('online', sync);
		window.addEventListener('offline', updateConn);
		document.addEventListener('visibilitychange', function () { if (!document.hidden) sync(); });
		setInterval(sync, 60000);

		setDefaults();
		db().catch(function () { idbOk = false; }).then(render).then(sync);
	}

	function boot() {
		if (window.L) L.Icon.Default.imagePath = C.leafletImg;
		document.querySelectorAll('.frewa-form-wrap').forEach(init);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
