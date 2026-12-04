/**
 * Csomagpiac – átvételi pont választása a PrestaShop pénztár szállítási lépésében.
 *
 * Minden Csomagpiac pontos szállító alatt (displayCarrierExtraContent) megjelenik a választott pont kártyája,
 * vagy a „pont kiválasztása” gomb. A pontot a modul a kosárhoz menti; pont nélkül a szállítási lépés nem zárható le.
 *
 * Konfiguráció: window.cspCheckout = { stateUrl, selectUrl, pointsUrl, token }.
 */
(function (window, document) {
	'use strict';

	var config = function () { return window.cspCheckout || {}; };
	var t = function (key, fallback) { var i18n = (window.cspPicker || {}).i18n || {}; return i18n[key] || fallback || ''; };
	var state = null;
	var loading = null;

	function withParams(url, params) {
		var query = Object.keys(params).map(function (key) {
			return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]);
		}).join('&');

		return url + (url.indexOf('?') === -1 ? '?' : '&') + query;
	}

	function request(url, body) {
		var options = { credentials: 'same-origin', headers: { Accept: 'application/json' } };

		if (body) {
			options.method = 'POST';
			options.headers['Content-Type'] = 'application/x-www-form-urlencoded';
			options.body = new URLSearchParams(body).toString();
		}

		return window.fetch(url, options).then(function (response) {
			return response.json().catch(function () { throw new Error('HTTP ' + response.status); });
		});
	}

	function containers() {
		return Array.prototype.slice.call(document.querySelectorAll('[data-csp-method]'));
	}

	function selectedCarrierId() {
		var input = document.querySelector('input[name^="delivery_option"]:checked');

		return input ? parseInt(String(input.value).replace(/,$/, ''), 10) : 0;
	}

	function render() {
		if (!state || !window.CsomagpiacPicker) { return; }

		containers().forEach(function (container) {
			var method = state.methods[container.getAttribute('data-csp-method')];

			container.replaceChildren();

			if (!method) { return; }

			var label = document.createElement('label');
			label.className = 'form-label csp-checkout__label';
			label.textContent = t('fieldLabel', 'Pickup point');
			container.append(label);

			container.append(window.CsomagpiacPicker.renderPointCard(method.point, { onChange: function () { open(method); } }));

			if (!method.point) {
				var hint = document.createElement('div');
				hint.className = 'csp-checkout__required';
				hint.textContent = t('required', 'Please choose a pickup point for the selected shipping method.');
				container.append(hint);
			}
		});

		toggleContinue();
		toggleVisibility();
	}

	/**
	 * Csak a kiválasztott szállító pontválasztója látszik (a témák egy része minden extra tartalmat mutat).
	 */
	function toggleVisibility() {
		var id = selectedCarrierId();

		containers().forEach(function (container) {
			container.hidden = parseInt(container.getAttribute('data-csp-carrier'), 10) !== id;
		});
	}

	/**
	 * A „Tovább” gomb a választott pontos módnál pont nélkül figyelmeztet (a szerver is ellenőrzi).
	 */
	function toggleContinue() {
		var id = selectedCarrierId();
		var missing = false;

		Object.keys(state.methods).forEach(function (key) {
			if (state.methods[key].idCarrier === id && !state.methods[key].point) {
				missing = true;
			}
		});

		document.querySelectorAll('#js-delivery button[name="confirmDeliveryOption"]').forEach(function (button) {
			var blocked = button.classList.contains('csp-needs-point');

			button.classList.toggle('csp-needs-point', missing);

			if (blocked && !missing) {
				unlock(button);
			}
		});
	}

	/**
	 * A PrestaShop pénztár szkriptje beküldéskor letiltja az űrlapot (dupla küldés ellen). Ha egy téma a pont
	 * nélküli, általunk megállított beküldést is letiltotta, a pont kiválasztása után feloldjuk.
	 */
	function unlock(button) {
		button.classList.remove('disabled');
		button.disabled = false;

		if (button.form && window.jQuery) {
			window.jQuery(button.form).data('disabled', false);
		}
	}

	function open(method) {
		window.CsomagpiacPicker.open({
			url: withParams(config().pointsUrl, { method: method.key }),
			carrier: method.label,
			selectedId: method.point ? method.point.id : null,
			postcode: state.postcode || '',
			onSelect: function (point) {
				return request(config().selectUrl, { method: method.key, point_id: point.id, token: config().token || '' }).then(function (json) {
					if (!json || json.error) {
						throw new Error((json && json.error) || t('saveError', 'The pickup point could not be saved. Please try again.'));
					}

					// A folyamatban lévő (régebbi) állapotlekérések eredménye ne írja felül a választást.
					loading = null;
					method.point = json.point;
					if (state && state.methods[method.key]) { state.methods[method.key].point = json.point; }
					render();
				});
			}
		});
	}

	var timer = null;

	function refresh() {
		window.clearTimeout(timer);
		timer = window.setTimeout(load, 50);
	}

	function load() {
		if (!containers().length || !config().stateUrl) { return; }

		var current = loading = request(config().stateUrl).then(function (json) {
			if (current === loading && json && json.methods) {
				state = json;
				render();
			}
		}, function () {});
	}

	function onSubmit(event) {
		var button = event.submitter || document.activeElement;

		if (button && button.classList && button.classList.contains('csp-needs-point')) {
			// A téma beküldés-kezelője se fusson le (különben letiltaná az űrlapot, és pont választása után sem
			// lehetne továbblépni).
			event.preventDefault();
			event.stopImmediatePropagation();
			var container = document.querySelector('[data-csp-carrier="' + selectedCarrierId() + '"]');

			if (container) {
				container.classList.add('csp-checkout--error');
				container.scrollIntoView({ behavior: 'smooth', block: 'center' });
			}
		}
	}

	function init() {
		refresh();

		document.addEventListener('change', function (event) {
			if (event.target && event.target.name && event.target.name.indexOf('delivery_option') === 0 && state) {
				toggleContinue();
				toggleVisibility();
			}
		});

		document.addEventListener('submit', function (event) {
			if (event.target && event.target.id === 'js-delivery') {
				onSubmit(event);
			}
		}, true);

		if (window.prestashop && typeof window.prestashop.on === 'function') {
			window.prestashop.on('updatedDeliveryForm', refresh);
			window.prestashop.on('changedCheckoutStep', refresh);
			window.prestashop.on('updatedAddressForm', function () {
				window.CsomagpiacPicker && window.CsomagpiacPicker.clearCache();
				refresh();
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})(window, document);
