/**
 * Csomagpiac – tömeges műveletek a küldemények listán (címkék, adatküldés, nyomtatás, státusz frissítés).
 */
(function (window, document) {
	'use strict';

	var node = document.getElementById('csp-list-config');
	var cfg = node ? JSON.parse(node.textContent || '{}') : { urls: {}, text: {} };

	function escapeHtml(value) {
		var div = document.createElement('div');
		div.textContent = value == null ? '' : String(value);
		return div.innerHTML;
	}

	function alertBox(type, html) {
		var box = document.getElementById('csp-alert');
		box.insertAdjacentHTML('afterbegin', '<div class="alert alert-' + type + '"><button type="button" class="close" data-dismiss="alert">&times;</button>' + html + '</div>');
	}

	function selected() {
		return Array.prototype.map.call(document.querySelectorAll('#csp-orders input[name="selected[]"]:checked'), function (input) { return input.value; });
	}

	function withParams(url, params) {
		return url + (url.indexOf('?') === -1 ? '?' : '&') + new URLSearchParams(params).toString();
	}

	function post(url, body) {
		return window.fetch(url, { method: 'POST', credentials: 'same-origin', body: body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (response) {
				return response.text().then(function (text) {
					try { return JSON.parse(text); } catch (e) { throw new Error('HTTP ' + response.status); }
				});
			});
	}

	var all = document.getElementById('csp-select-all');

	if (all) {
		all.addEventListener('change', function () {
			document.querySelectorAll('#csp-orders input[name="selected[]"]').forEach(function (input) { input.checked = all.checked; });
		});
	}

	document.querySelectorAll('[data-csp-bulk]').forEach(function (button) {
		button.addEventListener('click', function () {
			var action = button.getAttribute('data-csp-bulk');
			var ids = selected();

			document.getElementById('csp-alert').innerHTML = '';

			if (!ids.length) {
				alertBox('warning', escapeHtml(cfg.text.select));
				return;
			}

			if (action === 'print') {
				window.open(withParams(cfg.urls.print, { order_ids: ids.join(',') }), '_blank');
				return;
			}

			if (action === 'refresh') {
				var body = new URLSearchParams();
				ids.forEach(function (id) { body.append('order_ids[]', id); });
				button.disabled = true;

				post(cfg.urls.refresh, body).then(function (json) {
					alertBox(json.success ? 'success' : 'danger', escapeHtml(json.message));
					window.setTimeout(function () { location.reload(); }, 1200);
				}).catch(function (error) {
					button.disabled = false;
					alertBox('danger', escapeHtml(error.message));
				});

				return;
			}

			// Címkék / adatküldés rendelésenként, egymás után.
			var buttons = document.querySelectorAll('[data-csp-bulk]');
			var progress = document.getElementById('csp-bulk-progress');
			var bar = progress.querySelector('.progress-bar');
			var log = document.getElementById('csp-bulk-log');
			var ok = [];
			var failed = 0;
			var index = 0;

			buttons.forEach(function (b) { b.disabled = true; });
			progress.classList.remove('csp-hidden');
			log.innerHTML = '';

			function next() {
				if (index >= ids.length) {
					buttons.forEach(function (b) { b.disabled = false; });
					bar.style.width = '100%';
					bar.classList.remove('active');
					alertBox(failed ? 'warning' : 'success', escapeHtml(cfg.text.done.replace('%s', ok.length).replace('%s', failed)));

					if (action === 'create' && ok.length) {
						log.insertAdjacentHTML('beforeend', '<div><a href="' + escapeHtml(withParams(cfg.urls.print, { order_ids: ok.join(',') })) + '" target="_blank" class="btn btn-success btn-sm"><i class="icon-print"></i> ' + escapeHtml(cfg.text.openLabel) + '</a></div>');
					}

					return;
				}

				var id = ids[index++];
				bar.style.width = Math.round((index - 1) / ids.length * 100) + '%';
				bar.textContent = cfg.text.processing.replace('%s', index).replace('%s', ids.length);

				var body = new URLSearchParams();
				body.set('order_id', id);

				post(cfg.urls[action], body).then(function (json) {
					if (json.success) { ok.push(id); } else { failed++; }
					log.insertAdjacentHTML('beforeend', '<div class="' + (json.success ? 'text-success' : 'text-danger') + '">#' + escapeHtml(id) + ': ' + escapeHtml(json.message) + '</div>');
				}).catch(function (error) {
					failed++;
					log.insertAdjacentHTML('beforeend', '<div class="text-danger">#' + escapeHtml(id) + ': ' + escapeHtml(error.message) + '</div>');
				}).then(next);
			}

			next();
		});
	});
})(window, document);
