/**
 * Csomagpiac – a rendelés oldali panel műveletei (címke, adatküldés, mentés, pont módosítása, követés).
 * Függőség nélkül (fetch); a panel frissítéskor újratöltődik, az eseménykezelők a dokumentumon vannak.
 */
(function (window, document) {
	'use strict';

	var cfg = null;
	var point = null;

	function panel() { return document.getElementById('csp-order-panel'); }

	function readConfig() {
		var node = document.getElementById('csp-order-config');
		cfg = node ? JSON.parse(node.textContent || '{}') : null;
		point = cfg ? cfg.point : null;

		if (cfg && cfg.picker) {
			window.cspPicker = cfg.picker;
		}
	}

	function escapeHtml(value) {
		var div = document.createElement('div');
		div.textContent = value == null ? '' : String(value);
		return div.innerHTML;
	}

	function alertHtml(type, message) {
		return '<div class="alert alert-' + type + '">' + escapeHtml(message) + '</div>';
	}

	function message(type, text) {
		var box = document.getElementById('csp-panel-alert');

		if (box) { box.innerHTML = alertHtml(type, text); }
	}

	function formBody(extra) {
		var form = document.getElementById('csp-order-form');
		var body = form ? new URLSearchParams(new FormData(form)) : new URLSearchParams();

		if (!body.has('order_id')) { body.set('order_id', cfg.orderId); }

		Object.keys(extra || {}).forEach(function (key) { body.set(key, extra[key]); });

		return body;
	}

	function request(url, body) {
		var options = { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };

		if (body) {
			options.method = 'POST';
			options.body = body;
		}

		return window.fetch(url, options).then(function (response) {
			return response.text().then(function (text) {
				try {
					return JSON.parse(text);
				} catch (e) {
					throw new Error('HTTP ' + response.status);
				}
			});
		});
	}

	function reloadPanel(alert) {
		window.fetch(cfg.urls.panel, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (response) { return response.text(); })
			.then(function (html) {
				var current = panel();
				var wrapper = document.createElement('div');
				wrapper.innerHTML = html.trim();
				var fresh = wrapper.querySelector('#csp-order-panel');

				if (!current || !fresh) { return; }

				current.replaceWith(fresh);
				readConfig();
				renderCard();

				// A tárolt hibát a panel már kiírja: ne jelenjen meg kétszer.
				if (alert && !(alert.type === 'danger' && fresh.querySelector('.csp-last-error'))) {
					message(alert.type, alert.text);
				}
			});
	}

	function run(action, button) {
		button.disabled = true;

		request(cfg.urls[action], formBody()).then(function (json) {
			var type = json.success ? 'success' : 'danger';
			var text = json.message || json.error || '';

			if (json.success && json.label) {
				window.open(json.label, '_blank');
			}

			if (action === 'save' || (!json.success && action === 'save')) {
				button.disabled = false;
				message(type, text);
				return;
			}

			reloadPanel({ type: type, text: text });
		}).catch(function (error) {
			button.disabled = false;
			message('danger', error.message);
		});
	}

	function history() {
		var target = document.getElementById('csp-history');

		target.hidden = false;
		target.textContent = '…';

		request(cfg.urls.history).then(function (json) {
			if (json.error) {
				target.innerHTML = alertHtml('danger', json.error);
				return;
			}

			var rows = (json.events || []).map(function (event) {
				return '<tr><td class="csp-nowrap">' + escapeHtml(event.date) + '</td><td>' + escapeHtml(event.status) + '</td></tr>';
			}).join('');

			target.innerHTML = '<h4>' + escapeHtml(cfg.text.history) + '</h4>' + (rows
				? '<table class="table table-sm"><thead><tr><th>' + escapeHtml(cfg.text.date) + '</th><th>' + escapeHtml(cfg.text.event) + '</th></tr></thead><tbody>' + rows + '</tbody></table>'
				: '<p class="text-muted">' + escapeHtml(cfg.text.historyEmpty) + '</p>');
		}).catch(function (error) {
			target.innerHTML = alertHtml('danger', error.message);
		});
	}

	function renderCard() {
		var target = document.getElementById('csp-point-card');

		if (!target || !window.CsomagpiacPicker || !cfg) { return; }

		target.replaceChildren(window.CsomagpiacPicker.renderPointCard(point, { onChange: openPicker, disabled: !cfg.editable }));
	}

	function openPicker() {
		window.CsomagpiacPicker.open({
			url: cfg.urls.points,
			carrier: cfg.carrier,
			selectedId: point ? point.id : null,
			onSelect: function (selected) {
				var body = new URLSearchParams();
				body.set('order_id', cfg.orderId);
				body.set('point_id', selected.id);

				return request(cfg.urls.changePoint, body).then(function (json) {
					if (!json.success) {
						throw new Error(json.message || '');
					}

					point = json.point;
					renderCard();
					message('success', json.message);
				});
			}
		});
	}

	document.addEventListener('click', function (event) {
		var target = event.target.closest ? event.target.closest('#csp-order-panel [data-csp-action], #csp-add-package, #csp-add-box, [data-csp-remove-box]') : null;

		if (!target || !cfg) { return; }

		if (target.id === 'csp-add-package') {
			var box = document.getElementById('csp-packages');

			if (box.querySelectorAll('input').length < parseInt(box.getAttribute('data-max'), 10)) {
				var input = document.createElement('input');
				input.type = 'text';
				input.name = 'packages[]';
				input.className = 'form-control form-control-sm';
				input.setAttribute('inputmode', 'decimal');
				box.insertBefore(input, target);
			}

			return;
		}

		if (target.id === 'csp-add-box') {
			var body = document.querySelector('#csp-boxes tbody');
			var index = body.querySelectorAll('tr').length;
			var first = body.querySelectorAll('tr:first-child input');
			var cell = function (name, value) {
				return '<td><input type="text" name="large_items[' + index + '][' + name + ']" value="' + escapeHtml(value || '') + '" class="form-control form-control-sm"></td>';
			};
			var row = document.createElement('tr');

			row.innerHTML = cell('weight', '') + cell('length', first[1] && first[1].value) + cell('width', first[2] && first[2].value) + cell('height', first[3] && first[3].value) + '<td><button type="button" class="btn btn-outline-danger btn-sm" data-csp-remove-box>−</button></td>';
			body.append(row);

			return;
		}

		if (target.hasAttribute('data-csp-remove-box')) {
			if (document.querySelectorAll('#csp-boxes tbody tr').length > 1) {
				target.closest('tr').remove();
			}

			return;
		}

		var action = target.getAttribute('data-csp-action');

		if (action === 'history') {
			history();
			return;
		}

		if (action === 'delete' && !window.confirm(cfg.text.confirmDelete)) {
			return;
		}

		run(action, target);
	});

	function init() {
		readConfig();
		renderCard();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})(window, document);
