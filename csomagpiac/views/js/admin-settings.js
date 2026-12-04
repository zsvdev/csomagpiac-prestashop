/**
 * Csomagpiac – a beállítások oldal műveletei (mentés, kapcsolat, pontszinkron, státusz szinkron, napló).
 */
(function ($) {
	'use strict';

	var cfg = window.cspSettings || { urls: {}, text: {} };
	var urls = cfg.urls;
	var text = cfg.text;

	function escapeHtml(value) {
		return $('<div/>').text(value == null ? '' : String(value)).html();
	}

	function alertBox(type, message) {
		$('#csp-alert').prepend('<div class="alert alert-' + type + ' csp-dismissible"><button type="button" class="close" data-dismiss="alert">&times;</button>' + escapeHtml(message) + '</div>');
		$('html, body').animate({ scrollTop: $('#csp-alert').offset().top - 120 }, 200);
	}

	function clearAlerts() {
		$('#csp-alert').empty();
	}

	function busy(button, on) {
		$(button).prop('disabled', on).toggleClass('csp-busy', on);
	}

	function post(url, data) {
		return $.ajax({ url: url, type: 'post', data: data || {}, dataType: 'json' });
	}

	// Mentés
	$('#csp-form').on('submit', function (e) {
		e.preventDefault();
		var form = $(this);
		var button = $('#csp-button-save');

		busy(button, true);
		post(urls.save, form.serialize()).always(function () {
			busy(button, false);
		}).done(function (json) {
			clearAlerts();
			form.find('.has-error').removeClass('has-error');
			form.find('.csp-error').text('').hide();

			if (typeof json.error === 'string') {
				alertBox('danger', json.error);
			} else if (json.error) {
				if (json.error.warning) { alertBox('danger', json.error.warning); }

				var first = null;

				Object.keys(json.error).forEach(function (key) {
					if (key === 'warning') { return; }
					var id = key.replace(/_/g, '-');
					var group = $('#csp-input-' + id).addClass('has-error');
					$('#csp-error-' + id).text(json.error[key]).show();
					first = first || group;
				});

				if (first && first.length) {
					$('a[href="#' + first.closest('.tab-pane').attr('id') + '"]').tab('show');
					first.closest('.panel-collapse').collapse('show');
				}
			}

			if (json.success) { alertBox('success', json.success); }
			if (json.warning) { alertBox('warning', json.warning); }
			if (json.reload) { window.setTimeout(function () { location.reload(); }, 1200); }
		}).fail(function (xhr) {
			alertBox('danger', xhr.statusText || 'Error');
		});
	});

	// Mód kapcsoló → jelvény
	$('[data-csp-status]').on('change', function () {
		$(this).closest('.csp-method').find('[data-csp-badge]')
			.toggleClass('label-success', this.checked)
			.toggleClass('label-default', !this.checked)
			.text(this.checked ? text.yes : text.no);
	});

	// Díjsávok
	$(document).on('click', '[data-csp-add-rule]', function () {
		var name = $(this).data('name');
		$(this).siblings('table').find('tbody').append(
			'<tr><td><input type="text" name="' + name + '[limit][]" value="" class="form-control" inputmode="decimal"></td>' +
			'<td><input type="text" name="' + name + '[price][]" value="" class="form-control" inputmode="decimal"></td>' +
			'<td class="text-right"><button type="button" class="btn btn-default" data-csp-remove-rule><i class="icon-minus-sign"></i></button></td></tr>'
		);
	});

	$(document).on('click', '[data-csp-remove-rule]', function () {
		$(this).closest('tr').remove();
	});

	function toggleRules(select) {
		var value = $(select).val();
		var body = $(select).closest('.panel-body');
		body.find('[data-csp-rules="weight_rules"]').toggle(value === 'weight' || value === 'all_smaller_wins' || value === 'all_bigger_wins');
		body.find('[data-csp-rules="total_rules"]').toggle(value === 'order_total' || value === 'all_smaller_wins' || value === 'all_bigger_wins');
	}

	$('[data-csp-cost-by]').each(function () { toggleRules(this); }).on('change', function () { toggleRules(this); });

	// Kapcsolat ellenőrzése
	$('#csp-button-account').on('click', function () {
		var button = this;
		busy(button, true);
		post(urls.account).always(function () { busy(button, false); }).done(function (json) {
			clearAlerts();
			if (json.error) { alertBox('danger', json.error); }
			if (json.success) { alertBox('success', json.success); window.setTimeout(function () { location.reload(); }, 1000); }
		});
	});

	// Csomagpontok szinkronja
	$('#csp-button-points').on('click', function () {
		var button = this;
		var bar = $('#csp-points-progress');

		function progress(value) {
			bar.removeClass('csp-hidden').find('.progress-bar').css('width', value + '%').text(value + '%');
		}

		function done() {
			busy(button, false);
			bar.addClass('csp-hidden');
		}

		function step() {
			post(urls.pointsStep).done(function (json) {
				progress(json.progress || 0);

				if (json.status === 'running') {
					step();
					return;
				}

				done();
				if (json.error) { alertBox('danger', json.error); }
				if (json.success) { alertBox('success', json.success); window.setTimeout(function () { location.reload(); }, 1200); }
			}).fail(function (xhr) {
				done();
				alertBox('danger', xhr.statusText || 'Error');
			});
		}

		clearAlerts();
		busy(button, true);
		progress(0);

		post(urls.pointsStart).done(function (json) {
			if (json.error) {
				done();
				alertBox('danger', json.error);
				return;
			}

			step();
		}).fail(function (xhr) {
			done();
			alertBox('danger', xhr.statusText || 'Error');
		});
	});

	// Státusz szinkron
	$('#csp-button-status').on('click', function () {
		var button = this;
		busy(button, true);
		post(urls.statusSync).always(function () { busy(button, false); }).done(function (json) {
			clearAlerts();
			if (json.error) { alertBox('danger', json.error); }
			if (json.success) { alertBox('success', json.success); }
		});
	});

	// Frissítések: ellenőrzés most
	$('#csp-button-update-check').on('click', function () {
		var button = this;
		busy(button, true);
		post(urls.updateCheck).always(function () { busy(button, false); }).done(function (json) {
			if (json.error) {
				$('#csp-update-status').attr('class', 'alert alert-warning').text(json.error);
				return;
			}
			// Az oldal újratöltése, hogy a frissítési sáv is megjelenjen vagy eltűnjön.
			location.reload();
		}).fail(function (xhr) {
			alertBox('danger', xhr.statusText || 'Error');
		});
	});

	// Napló
	function renderLog(json) {
		var rows = json.rows || [];
		var tbody = $('#csp-log-rows').empty();

		if (!rows.length) {
			tbody.append('<tr><td colspan="3" class="text-center csp-muted">' + escapeHtml(text.empty) + '</td></tr>');
		}

		rows.forEach(function (row) {
			var badge = row.level === 'error' ? 'label-danger' : (row.level === 'warning' ? 'label-warning' : (row.level === 'debug' ? 'label-default' : 'label-info'));
			var context = row.context ? '<details><summary class="csp-muted">context</summary><pre>' + escapeHtml(row.context) + '</pre></details>' : '';
			tbody.append('<tr><td class="csp-nowrap">' + escapeHtml(row.date) + '</td><td><span class="label ' + badge + '">' + escapeHtml(row.level) + '</span></td><td>' + escapeHtml(row.message) + context + '</td></tr>');
		});

		$('#csp-log-count').text(String(text.count).replace('%s', json.count || 0));
	}

	$('#csp-button-log-refresh').on('click', function () {
		$.getJSON(urls.log, renderLog);
	});

	$('#csp-button-log-clear').on('click', function () {
		if (!window.confirm(text.confirmClear)) { return; }
		post(urls.logClear).done(function (json) {
			clearAlerts();
			if (json.error) { alertBox('danger', json.error); }
			if (json.success) { alertBox('success', json.success); $.getJSON(urls.log, renderLog); }
		});
	});

	// A hash-ben megadott fül megnyitása (pl. #csp-tab-log)
	if (location.hash && $('a[href="' + location.hash + '"]').length) {
		$('a[href="' + location.hash + '"]').tab('show');
	}
})(jQuery);
