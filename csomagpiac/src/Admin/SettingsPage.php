<?php
/**
 * A modul beállítások oldala (Modulok > Csomagpiac > Beállítás) és az oldal AJAX műveletei.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Admin;

use Csomagpiac\PrestaShop\Api\AccountCache;
use Csomagpiac\PrestaShop\Api\ApiException;
use Csomagpiac\PrestaShop\Carriers\Carrier;
use Csomagpiac\PrestaShop\Carriers\Packeta;
use Csomagpiac\PrestaShop\Carriers\Registry as CarrierRegistry;
use Csomagpiac\PrestaShop\Csomagpiac as Csp;
use Csomagpiac\PrestaShop\I18n;
use Csomagpiac\PrestaShop\Lang;
use Csomagpiac\PrestaShop\Orders\ShipmentStatus;
use Csomagpiac\PrestaShop\Orders\StatusSync;
use Csomagpiac\PrestaShop\Points\Sync;
use Csomagpiac\PrestaShop\Settings;
use Csomagpiac\PrestaShop\Shipping\CostCalculator;

class SettingsPage {
	private Csp $csp;

	/** @var array<string, string> */
	private array $t;

	public function __construct(private \Csomagpiac $module) {
		$this->csp = $module->csp();
		$this->t = Lang::section('settings');
	}

	private function context(): \Context {
		return \Context::getContext();
	}

	private function date(int $timestamp): string {
		return $timestamp > 0 ? date($this->t['datetime_format'], $timestamp) : $this->t['text_never'];
	}

	public function render(): string {
		$csp = $this->csp;

		// Kézi másolás / frissítés után a táblák és a szállítók pótlása.
		if (!$csp->schema()->isInstalled()) {
			$csp->schema()->install();
		}

		$csp->updates()->maybeCheck();

		$settings = $csp->settings();
		$s = $settings->all();
		$s['token'] = '';

		foreach (['cod_payments', 'status_sync_excluded', 'packeta_point_countries'] as $key) {
			$s[$key] = $settings->getArray($key);
		}

		$s['status_sync_excluded'] = array_map('intval', $s['status_sync_excluded']);

		$id_lang = (int)$this->context()->language->id;
		$link = $this->context()->link;

		$smarty = $this->context()->smarty;
		$smarty->assign([
			't'                => $this->t,
			's'                => $s,
			'version'          => $this->module->version,
			'module_dir'       => $this->module->getPathUri(),
			'cron_text'        => sprintf($this->t['text_cron'], htmlspecialchars('curl -s "' . $this->module->cronUrl() . '" > /dev/null', ENT_QUOTES, 'UTF-8')),
			'has_token'        => $settings->hasToken(),
			'token_hint'       => $settings->hasToken() ? str_repeat('•', 8) . substr($settings->token(), -4) : '',
			'default_shop_id'  => Settings::defaultShopId(),
			'status_mapping'   => $settings->statusMapping(),
			'account'          => $this->accountView(),
			'carriers'         => $this->carriersView(),
			'cost_by_options'  => [
				CostCalculator::BY_NONE    => $this->t['text_cost_by_none'],
				CostCalculator::BY_WEIGHT  => $this->t['text_cost_by_weight'],
				CostCalculator::BY_TOTAL   => $this->t['text_cost_by_total'],
				CostCalculator::BY_SMALLER => $this->t['text_cost_by_smaller'],
				CostCalculator::BY_BIGGER  => $this->t['text_cost_by_bigger'],
			],
			'points'           => $this->pointsView(),
			'packeta_countries' => $csp->packeta()->countries([Packeta::MODE_POINT, Packeta::MODE_PARTNER_POINT]),
			'packeta_known'    => $csp->packeta()->options() !== null,
			'packeta_cod_blocked' => $csp->packeta()->options() ? implode(', ', Packeta::codBlockedLabels($csp->packeta()->options())) : '',
			'shipment_statuses' => array_combine(ShipmentStatus::MAPPABLE, array_map([ShipmentStatus::class, 'label'], ShipmentStatus::MAPPABLE)),
			'status_last_run'  => $this->date((int)$csp->state()->get(StatusSync::LAST_RUN, 0)),
			'tax_groups'       => \TaxRulesGroup::getTaxRulesGroups(true),
			'order_states'     => \OrderState::getOrderStates($id_lang),
			'payment_modules'  => $this->paymentModules(),
			'sender_locations' => $csp->account()->senderLocations(),
			'log'              => $this->logRows(),
			'log_count'        => $csp->logger()->count(),
			'cron_url'         => $this->module->cronUrl(),
			'update_banner'    => \Csomagpiac\PrestaShop\UpdateChecker::bannerHtml($csp->updates()->banner()),
			'update_status'    => $this->updateView(),
			'releases_url'     => \Csomagpiac\PrestaShop\UpdateChecker::RELEASES_URL,
			'urls'             => [
				'updateCheck' => $this->module->adminLink(['ajax' => 1, 'action' => 'updateCheck']),
				'save'        => $this->module->adminLink(['ajax' => 1, 'action' => 'saveSettings']),
				'account'     => $this->module->adminLink(['ajax' => 1, 'action' => 'account']),
				'pointsStart' => $this->module->adminLink(['ajax' => 1, 'action' => 'pointsStart']),
				'pointsStep'  => $this->module->adminLink(['ajax' => 1, 'action' => 'pointsStep']),
				'statusSync'  => $this->module->adminLink(['ajax' => 1, 'action' => 'statusSync']),
				'log'         => $this->module->adminLink(['ajax' => 1, 'action' => 'log']),
				'logClear'    => $this->module->adminLink(['ajax' => 1, 'action' => 'logClear']),
				'logDownload' => $this->module->adminLink(['action' => 'logDownload']),
				'shipments'   => $this->module->adminLink(),
				'carriers'    => $link->getAdminLink('AdminCarriers'),
			],
		]);

		return $this->module->fetch('module:csomagpiac/views/templates/admin/configure.tpl');
	}

	/**
	 * @return array<int, array{code: string, name: string}>
	 */
	private function paymentModules(): array {
		$modules = [];

		foreach (\PaymentModule::getInstalledPaymentModules() as $row) {
			$name = (string)$row['name'];
			$display = \Module::getModuleName($name);
			$modules[] = ['code' => $name, 'name' => $display !== '' ? strip_tags($display) : $name];
		}

		return $modules;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function accountView(): array {
		$account = $this->csp->account();
		$snapshot = $account->snapshot();

		return [
			'connected' => $snapshot !== null,
			'error'     => (string)$account->lastError(),
			'refreshed' => $snapshot && !empty($snapshot['refreshed_at']) ? $this->date((int)$snapshot['refreshed_at']) : '',
			'carriers'  => $snapshot ? implode(', ', array_map('strtoupper', AccountCache::carrierCodes($snapshot))) : '',
			'locations' => $snapshot ? count((array)$snapshot['sender_locations']) : 0,
			'api_url'   => $this->csp->client()->apiUrl(),
		];
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function carriersView(): array {
		$csp = $this->csp;
		$rows = [];

		foreach ($csp->carriers()->all() as $carrier) {
			$method = $csp->settings()->method($carrier->key);
			$allowed = $csp->account()->allowsHandler($carrier->handler);

			if ($allowed !== false && $carrier->requiresService !== null && $csp->account()->hasService($carrier->requiresService) === false) {
				$allowed = false;
			}

			$rows[] = [
				'key'        => $carrier->key,
				'id'         => str_replace('_', '-', $carrier->key),
				'label'      => $carrier->label(),
				'kind_text'  => $this->t['text_kind_' . $carrier->kind] . ($carrier->isForeign() ? ' · ' . $this->t['text_abroad'] : ''),
				'automata'   => $carrier->hasAutomata(),
				'rules'      => $carrier->parcelRules(),
				'not_allowed' => $allowed === false,
				'id_carrier' => $id_carrier = $csp->psCarriers()->carrierId($carrier->key),
				'carrier_link' => sprintf($this->t['text_carrier_link'], $id_carrier, htmlspecialchars(\Context::getContext()->link->getAdminLink('AdminCarriers'), ENT_QUOTES, 'UTF-8')),
				'method'     => $method + [
					'weight_rules_list' => CostCalculator::rules($method['weight_rules']),
					'total_rules_list'  => CostCalculator::rules($method['total_rules']),
				],
			];
		}

		return $rows;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function pointsView(): array {
		$csp = $this->csp;
		$state = $csp->pointsSync()->state();
		$counts = $csp->points()->counts();
		$rows = [];

		foreach ($csp->carriers()->pointCarriers() as $carrier) {
			$total = 0;

			foreach ($carrier->pointTypes as $type) {
				$total += $counts[$type] ?? 0;
			}

			$rows[] = ['label' => $carrier->label(), 'count' => $total];
		}

		return [
			'rows'      => $rows,
			'total'     => array_sum($counts),
			'synced_at' => $this->date((int)($state['synced_at'] ?? 0)),
			'error'     => (string)($state['error'] ?? ''),
		];
	}

	/**
	 * A Frissítések rész állapotsora: telepített verzió és a legutóbbi ellenőrzés eredménye.
	 *
	 * @return array{text: string, tone: string}
	 */
	public function updateView(): array {
		$updates = $this->csp->updates();
		$info = $updates->info();
		$available = $updates->available();
		$version = $this->module->version;

		if (!$info) {
			return ['text' => sprintf($this->t['text_update_never'], $version), 'tone' => 'info'];
		}

		$checked = sprintf($this->t['text_update_checked'], $this->date((int)$info['checked_at']));

		if (empty($info['ok'])) {
			return ['text' => sprintf($this->t['text_update_failed'], $version, (string)$info['error']) . ' ' . $checked, 'tone' => 'warning'];
		}

		if ($available) {
			return ['text' => sprintf($this->t['text_update_available'], $available['version'], $version) . ' ' . $checked, 'tone' => 'info'];
		}

		return ['text' => sprintf($this->t['text_update_current'], $version) . ' ' . $checked, 'tone' => 'success'];
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	public function logRows(int $limit = 100): array {
		$rows = [];

		foreach ($this->csp->logger()->recent($limit) as $row) {
			$rows[] = [
				'date'    => (string)$row['date_added'],
				'level'   => (string)$row['level'],
				'message' => (string)$row['message'],
				'context' => (string)$row['context'],
			];
		}

		return $rows;
	}

	/* ================================================================== mentés */

	/**
	 * @param array<string, mixed> $post
	 * @return array<string, mixed>
	 */
	public function save(array $post): array {
		$csp = $this->csp;
		$values = [];
		$errors = [];

		$bools = ['status', 'dev_mode', 'cost_with_tax', 'disable_observation', 'tracking_history', 'tracking_notify', 'status_mapping_notify', 'pxp_sms_notification', 'pxp_insurance', 'mpl_insurance', 'debug_log', 'delete_data', 'update_check'];

		foreach ($bools as $key) {
			$values[$key] = !empty($post[$key]) ? 1 : 0;
		}

		foreach (['pickup_loc', 'shop_id', 'tracking_text', 'map_tile_url', 'map_tile_attribution'] as $key) {
			$values[$key] = trim((string)($post[$key] ?? ''));
		}

		foreach (['default_weight', 'pxp_category_id', 'pxp_box_length', 'pxp_box_width', 'pxp_box_height', 'pxp_min_weight', 'packeta_size_length', 'packeta_size_width', 'packeta_size_height'] as $key) {
			$value = str_replace([' ', ','], ['', '.'], trim((string)($post[$key] ?? '')));

			if ($value !== '' && (!is_numeric($value) || (float)$value < 0)) {
				$errors[$key] = $this->t['error_number'];
			}

			$values[$key] = $value;
		}

		if ($values['default_weight'] === '' || (float)$values['default_weight'] <= 0) {
			$errors['default_weight'] = $this->t['error_default_weight'];
		}

		$packeta_size = array_filter([$values['packeta_size_length'], $values['packeta_size_width'], $values['packeta_size_height']], static fn($v) => $v !== '');

		if ($packeta_size && count($packeta_size) !== 3) {
			$errors['packeta_size_length'] = $this->t['error_packeta_size'];
		}

		$values['tax_rules_group'] = (int)($post['tax_rules_group'] ?? 0);
		$values['label_format'] = in_array($post['label_format'] ?? '', ['a4', 'a6'], true) ? $post['label_format'] : 'a6';
		$values['bulk_layout'] = in_array($post['bulk_layout'] ?? '', ['4up', 'single'], true) ? $post['bulk_layout'] : '4up';
		$values['status_sync'] = in_array($post['status_sync'] ?? '', ['disabled', 'hourly', 'twice_per_day', 'once_per_day'], true) ? $post['status_sync'] : 'disabled';
		$values['cod_payments'] = array_values(array_filter(array_map(static fn($code) => preg_replace('/[^a-z0-9_]/', '', strtolower((string)$code)), (array)($post['cod_payments'] ?? []))));
		$values['status_sync_excluded'] = array_values(array_map('intval', (array)($post['status_sync_excluded'] ?? [])));
		$values['packeta_point_countries'] = array_values(array_filter(array_map(static fn($code) => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)$code), 0, 2)), (array)($post['packeta_point_countries'] ?? []))));

		$mapping = [];

		foreach ((array)($post['status_mapping'] ?? []) as $status => $order_state_id) {
			if (in_array((int)$status, ShipmentStatus::MAPPABLE, true) && (int)$order_state_id > 0) {
				$mapping[(int)$status] = (int)$order_state_id;
			}
		}

		$values['status_mapping'] = $mapping;

		if ($values['map_tile_url'] !== '' && !preg_match('#^https://#i', $values['map_tile_url'])) {
			$errors['map_tile_url'] = $this->t['error_tile_url'];
		}

		if ($values['tracking_text'] === '') {
			$values['tracking_text'] = Settings::DEFAULT_TRACKING_TEXT;
		}

		$methods = [];

		foreach ($csp->carriers()->all() as $carrier) {
			$methods[$carrier->key] = $this->sanitizeMethod($carrier, (array)($post['methods'][$carrier->key] ?? []), $errors);
		}

		$values['methods'] = $methods;

		// Token: üresen hagyva a régi marad.
		$token = trim((string)($post['token'] ?? ''));
		$token_changed = false;

		if ($token !== '') {
			$values['token'] = $token;
			$token_changed = $token !== $csp->settings()->token();
		}

		$mode_changed = (int)$values['dev_mode'] !== (int)$csp->settings()->bool('dev_mode');

		if ($errors) {
			return ['error' => $errors + ['warning' => $this->t['error_warning']]];
		}

		$csp->settings()->update($values);
		$csp->psCarriers()->sync();

		$json = ['success' => $this->t['text_success']];

		// Új token vagy API-váltás: fiókadatok frissítése.
		if ($token_changed || $mode_changed) {
			$csp->account()->forget();

			if ($csp->settings()->hasToken()) {
				try {
					$csp->account()->refresh();
					$json['success'] .= ' ' . $this->t['text_account_ok'];
				} catch (ApiException $e) {
					$json['warning'] = sprintf($this->t['error_account'], $e->getMessage());
				}
			}

			$json['reload'] = true;
		}

		$csp->logger()->info('Settings saved' . ($token_changed ? ' (API token changed)' : '') . ($mode_changed ? ' (API mode changed)' : ''));

		return $json;
	}

	/**
	 * @param array<string, mixed>  $input
	 * @param array<string, string> $errors
	 * @return array<string, mixed>
	 */
	private function sanitizeMethod(Carrier $carrier, array $input, array &$errors): array {
		$id = $carrier->key;
		$number = static fn(mixed $value): string => str_replace([' ', ','], ['', '.'], trim((string)$value));
		$cost_by = (string)($input['cost_by'] ?? '');

		$method = [
			'status'     => !empty($input['status']) ? 1 : 0,
			'title'      => \Csomagpiac\PrestaShop\Carriers\PsCarriers::carrierName(strip_tags((string)($input['title'] ?? ''))),
			'cost'       => $number($input['cost'] ?? '0'),
			'cost_by'    => in_array($cost_by, [CostCalculator::BY_NONE, CostCalculator::BY_WEIGHT, CostCalculator::BY_TOTAL, CostCalculator::BY_SMALLER, CostCalculator::BY_BIGGER], true) ? $cost_by : CostCalculator::BY_NONE,
			'free_min'   => $number($input['free_min'] ?? ''),
			'max_weight' => $number($input['max_weight'] ?? ''),
			'cod_cost'   => $number($input['cod_cost'] ?? '0'),
			'automata'   => $carrier->hasAutomata() && !empty($input['automata']) ? 1 : 0,
		];

		if (trim((string)($input['title'] ?? '')) === '') {
			$method['title'] = $carrier->defaultTitle();
		}

		foreach (['cost', 'free_min', 'max_weight', 'cod_cost'] as $field) {
			if ($method[$field] !== '' && (!is_numeric($method[$field]) || (float)$method[$field] < 0)) {
				$errors[$id . '_' . $field] = $this->t['error_number'];
			}
		}

		$method['cost'] = $method['cost'] === '' ? '0' : $method['cost'];
		$method['cod_cost'] = $method['cod_cost'] === '' ? '0' : $method['cod_cost'];

		foreach (['weight_rules', 'total_rules'] as $field) {
			$rules = [];
			$limits = (array)($input[$field]['limit'] ?? []);
			$prices = (array)($input[$field]['price'] ?? []);

			foreach ($limits as $i => $limit) {
				$limit = $number($limit);
				$price = $number($prices[$i] ?? '');

				if ($limit === '' && $price === '') {
					continue;
				}

				if (!is_numeric($limit) || !is_numeric($price) || (float)$limit < 0 || (float)$price < 0) {
					$errors[$id . '_' . $field] = $this->t['error_rules'];

					continue;
				}

				$rules[] = ['limit' => (float)$limit, 'price' => (float)$price];
			}

			usort($rules, static fn($a, $b) => $a['limit'] <=> $b['limit']);
			$method[$field] = $rules;
		}

		return $method;
	}

	/* ================================================================== AJAX műveletek */

	/**
	 * @return array<string, mixed>
	 */
	public function account(): array {
		if (!$this->csp->settings()->hasToken()) {
			return ['error' => I18n::t('The Csomagpiac API token is not set.')];
		}

		try {
			$this->csp->account()->refresh();
		} catch (ApiException $e) {
			return ['error' => sprintf($this->t['error_account'], $e->getMessage())];
		}

		return ['success' => $this->t['text_account_ok']];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function pointsStart(): array {
		if (!$this->csp->settings()->hasToken()) {
			return ['error' => I18n::t('The Csomagpiac API token is not set.')];
		}

		try {
			$chain = $this->csp->pointsSync()->start();
		} catch (\Throwable $e) {
			return ['error' => $e->getMessage()];
		}

		return ['status' => $chain['status'], 'progress' => Sync::progress($chain)];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function pointsStep(): array {
		$deadline = microtime(true) + 8;

		do {
			$chain = $this->csp->pointsSync()->step();
		} while (($chain['status'] ?? '') === 'running' && microtime(true) < $deadline);

		$json = ['status' => $chain['status'] ?? 'idle', 'progress' => isset($chain['phase']) ? Sync::progress($chain) : 100, 'count' => (int)($chain['count'] ?? 0)];

		if (($chain['status'] ?? '') === 'failed') {
			$json['error'] = sprintf($this->t['error_points_sync'], (string)$chain['error']);
		}

		if (($chain['status'] ?? '') === 'done') {
			$json['success'] = sprintf($this->t['text_points_done'], (int)$chain['count']);
		}

		return $json;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function statusSync(): array {
		$result = $this->csp->statusSync()->runAll('manual');

		return $result['success'] ? ['success' => $result['message']] : ['error' => $result['message']];
	}

	/**
	 * „Ellenőrzés most”: a legutóbbi kiadás lekérése a GitHubról.
	 *
	 * @return array<string, mixed>
	 */
	public function updateCheck(): array {
		$info = $this->csp->updates()->check();
		$view = $this->updateView();

		return !empty($info['ok']) ? ['success' => $view['text']] : ['error' => $view['text']];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function log(): array {
		return ['rows' => $this->logRows(), 'count' => $this->csp->logger()->count()];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function logClear(): array {
		$this->csp->logger()->clear();

		return ['success' => $this->t['text_log_cleared']];
	}

	public function logExport(): string {
		$csp = $this->csp;
		$settings = $csp->settings();
		$snapshot = $csp->account()->snapshot();

		return $csp->logger()->export([
			'Module version'     => $this->module->version,
			'PrestaShop version' => _PS_VERSION_,
			'PHP version'        => PHP_VERSION,
			'API'                => $csp->client()->apiUrl() . ($settings->isDevMode() ? ' (demo)' : ''),
			'Token set'          => $settings->hasToken() ? 'yes' : 'no',
			'Carriers'           => $snapshot ? implode(', ', AccountCache::carrierCodes($snapshot)) : '-',
			'PS carriers'        => $csp->psCarriers()->map(),
			'Pickup points'      => $csp->points()->counts(),
			'Status sync'        => $settings->string('status_sync'),
			'Debug log'          => $settings->bool('debug_log') ? 'on' : 'off',
			'Update check'       => $settings->bool('update_check') ? $this->updateView()['text'] : 'off',
		]);
	}

}
