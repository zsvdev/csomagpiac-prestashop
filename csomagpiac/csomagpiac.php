<?php
/**
 * Csomagpiac for PrestaShop
 *
 * Csomagpiac szállítási módok (házhoz szállítás, csomagpontok és automaták térképes választóval, Packeta,
 * Pannon XP nagycsomag), címkekészítés és tömeges nyomtatás, követés és státusz szinkron.
 *
 * @author    Csomagpiac
 * @copyright 2026 ZSVDEV
 * @license   MIT (lásd a LICENSE fájlt)
 */
if (!defined('_PS_VERSION_')) {
	exit;
}

spl_autoload_register(static function (string $class): void {
	$prefix = 'Csomagpiac\\PrestaShop\\';

	if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
		return;
	}

	$file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

	if (is_file($file)) {
		require_once $file;
	}
});

use Csomagpiac\PrestaShop\Checkout\CheckoutState;
use Csomagpiac\PrestaShop\Checkout\Picker;
use Csomagpiac\PrestaShop\Csomagpiac as Csp;
use Csomagpiac\PrestaShop\Lang;
use Csomagpiac\PrestaShop\Settings;

class Csomagpiac extends CarrierModule {
	public const ADMIN_CONTROLLER = 'AdminCsomagpiac';

	private const HOOKS = [
		'displayCarrierExtraContent',
		'actionFrontControllerSetMedia',
		'actionValidateStepComplete',
		'actionValidateOrderBefore',
		'actionValidateOrder',
		'actionPresentPaymentOptions',
		'sendMailAlterTemplateVars',
		'displayAdminOrderMain',
		'actionAdminControllerSetMedia',
		'displayOrderDetail',
		'actionCarrierUpdate',
		'actionCronJob',
		'displayDashboardTop',
	];

	/**
	 * A PrestaShop állítja be a díjszámítás előtt (a szállító azonosítója).
	 *
	 * @var int
	 */
	public $id_carrier;

	public function __construct() {
		$this->name = 'csomagpiac';
		$this->tab = 'shipping_logistics';
		$this->version = '1.1.0';
		$this->author = 'Csomagpiac';
		$this->need_instance = 0;
		$this->bootstrap = true;
		$this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];

		parent::__construct();

		$this->displayName = 'Csomagpiac';
		$this->description = Lang::get('settings', 'text_module_description');
		$this->confirmUninstall = Lang::get('settings', 'text_confirm_uninstall');
	}

	public function csp(): Csp {
		return Csp::get();
	}

	/* ================================================================== telepítés */

	public function install() {
		if (!parent::install()) {
			return false;
		}

		try {
			$csp = $this->csp();
			$csp->schema()->install();

			// Alapértelmezett beállítások (a már meglévő értékek maradnak).
			$values = [];

			foreach (Settings::defaults() as $key => $default) {
				if (\Configuration::getGlobalValue(Settings::key($key)) === false) {
					$values[$key] = $default;
				}
			}

			if (isset($values['shop_id'])) {
				$values['shop_id'] = Settings::defaultShopId();
			}

			if (isset($values['tax_rules_group'])) {
				$values['tax_rules_group'] = $this->defaultTaxRulesGroup();
			}

			$csp->settings()->update($values);
			$csp->settings()->cronToken();
			$csp->psCarriers()->install();

			$this->installTab();
			$this->registerHook(self::HOOKS);

			$csp->logger()->info('Module installed (version ' . $this->version . ')');
		} catch (\Throwable $e) {
			$this->_errors[] = $e->getMessage();
			PrestaShopLogger::addLog('Csomagpiac install: ' . $e->getMessage(), 3);

			return false;
		}

		return true;
	}

	public function uninstall() {
		$csp = $this->csp();
		$delete = $csp->settings()->bool('delete_data');

		$csp->psCarriers()->uninstall();
		$this->uninstallTab();

		if (!parent::uninstall()) {
			return false;
		}

		if ($delete) {
			$csp->schema()->drop();
			Settings::deleteAll();
		} else {
			$csp->logger()->info('Module uninstalled; data kept');
		}

		return true;
	}

	public function enable($force_all = false) {
		$result = parent::enable($force_all);
		$this->safeSyncCarriers();

		return $result;
	}

	public function disable($force_all = false) {
		$result = parent::disable($force_all);
		$this->safeSyncCarriers();

		return $result;
	}

	private function safeSyncCarriers(): void {
		try {
			$this->csp()->psCarriers()->sync();
		} catch (\Throwable $e) {
			PrestaShopLogger::addLog('Csomagpiac carrier sync: ' . $e->getMessage(), 2);
		}
	}

	/**
	 * A „HU Standard Rate” jellegű (27%-os) adószabály, ha van; különben az első aktív.
	 */
	private function defaultTaxRulesGroup(): int {
		$groups = TaxRulesGroup::getTaxRulesGroups(true);

		foreach ([['standard', '27'], ['27'], ['standard']] as $needles) {
			foreach ($groups as $group) {
				$name = strtolower((string)$group['name']);

				if (count(array_filter($needles, static fn(string $needle) => str_contains($name, $needle))) === count($needles)) {
					return (int)$group['id_tax_rules_group'];
				}
			}
		}

		return $groups ? (int)$groups[0]['id_tax_rules_group'] : 0;
	}

	private function installTab(): void {
		$id_tab = (int)Tab::getIdFromClassName(self::ADMIN_CONTROLLER);
		$tab = new Tab($id_tab ?: null);
		$tab->class_name = self::ADMIN_CONTROLLER;
		$tab->module = $this->name;
		$tab->active = true;
		$tab->id_parent = (int)Tab::getIdFromClassName('AdminParentOrders');
		$tab->icon = 'local_shipping';

		foreach (Language::getLanguages(false) as $language) {
			$tab->name[(int)$language['id_lang']] = Lang::get('orders', 'heading_title', (string)$language['iso_code']);
		}

		$tab->save();
	}

	private function uninstallTab(): void {
		$id_tab = (int)Tab::getIdFromClassName(self::ADMIN_CONTROLLER);

		if ($id_tab > 0) {
			(new Tab($id_tab))->delete();
		}
	}

	/* ================================================================== beállítások */

	public function getContent() {
		return (new \Csomagpiac\PrestaShop\Admin\SettingsPage($this))->render();
	}

	public function adminLink(array $params = []): string {
		return $this->context->link->getAdminLink(self::ADMIN_CONTROLLER, true, [], $params);
	}

	/* ================================================================== díjszámítás */

	public function getOrderShippingCost($params, $shipping_cost) {
		return $this->getPackageShippingCost($params, $shipping_cost, null);
	}

	public function getOrderShippingCostExternal($params) {
		return $this->getPackageShippingCost($params, 0, null);
	}

	/**
	 * @param Cart       $cart
	 * @param float      $shipping_cost
	 * @param array|null $products
	 * @return float|false
	 */
	public function getPackageShippingCost($cart, $shipping_cost, $products) {
		if (!$cart instanceof Cart || !$this->active) {
			return false;
		}

		try {
			$csp = $this->csp();
			$carrier = $csp->psCarriers()->methodForCarrierId((int)$this->id_carrier);

			if (!$carrier) {
				return false;
			}

			return $csp->quote()->cost($carrier, $cart, is_array($products) ? $products : null, (int)$this->id_carrier);
		} catch (\Throwable $e) {
			$this->csp()->logger()->exception($e, 'Shipping cost');

			return false;
		}
	}

	/* ================================================================== pénztár */

	public function hookActionFrontControllerSetMedia(): void {
		$controller = $this->context->controller ?? null;

		if (!$controller || !in_array($controller->php_self ?? '', ['order', 'cart', 'order-detail'], true) || !$this->csp()->settings()->isEnabled()) {
			return;
		}

		$controller->registerStylesheet('csomagpiac-front', 'modules/' . $this->name . '/views/css/front.css', ['media' => 'all', 'priority' => 200, 'version' => $this->version]);

		if (($controller->php_self ?? '') !== 'order') {
			return;
		}

		Media::addJsDef([
			'cspPicker'   => Picker::config($this->csp(), $this->_path . 'views/js/'),
			'cspCheckout' => [
				'stateUrl'  => $this->context->link->getModuleLink($this->name, 'ajax', ['action' => 'state'], true),
				'selectUrl' => $this->context->link->getModuleLink($this->name, 'ajax', ['action' => 'select'], true),
				'pointsUrl' => $this->context->link->getModuleLink($this->name, 'ajax', ['action' => 'points'], true),
				'token'     => Tools::getToken(false),
			],
		]);

		$controller->registerJavascript('csomagpiac-picker', 'modules/' . $this->name . '/views/js/picker.js', ['position' => 'bottom', 'priority' => 200, 'version' => $this->version]);
		$controller->registerJavascript('csomagpiac-checkout', 'modules/' . $this->name . '/views/js/checkout.js', ['position' => 'bottom', 'priority' => 201, 'version' => $this->version]);
	}

	/**
	 * A pontos módok alatt a pontválasztó helye (a checkout.js tölti ki).
	 */
	public function hookDisplayCarrierExtraContent(array $params): string {
		$carrier = $params['carrier'] ?? [];
		$id_carrier = (int)($carrier['id'] ?? $carrier['id_carrier'] ?? 0);
		$method = $this->csp()->psCarriers()->methodForCarrierId($id_carrier);

		if (!$method || !$method->isPoint()) {
			return '';
		}

		return '<div class="csp-checkout csp-checkout--carrier" data-csp-method="' . htmlspecialchars($method->key, ENT_QUOTES, 'UTF-8') . '" data-csp-carrier="' . $id_carrier . '"></div>';
	}

	/**
	 * „Tovább” a szállítási lépésben: pontos módnál pont nélkül nem lehet továbblépni.
	 */
	public function hookActionValidateStepComplete(array $params): void {
		if (($params['step_name'] ?? '') !== 'delivery') {
			return;
		}

		$csp = $this->csp();
		$cart = $this->context->cart;

		if (!$csp->settings()->isEnabled() || !$csp->checkout()->isPointMissing($cart)) {
			return;
		}

		$params['completed'] = false;
		$this->context->controller->errors[] = Lang::get('front', 'error_point_required');
	}

	/**
	 * Végső védelem a rendelés létrehozása előtt: pont nélkül, vagy nem engedélyezett utánvéttel nincs rendelés.
	 */
	public function hookActionValidateOrderBefore(array $params): void {
		$csp = $this->csp();
		$cart = $params['cart'] ?? null;

		if (!$cart instanceof Cart || !$csp->settings()->isEnabled() || !$csp->checkout()->carrier($cart)) {
			return;
		}

		$module = $this->context->controller instanceof ModuleFrontController && isset($this->context->controller->module) ? (string)$this->context->controller->module->name : '';

		if ($csp->checkout()->isPointMissing($cart)) {
			$csp->logger()->warning(sprintf('Checkout blocked (cart #%d): pickup point missing', (int)$cart->id));

			$this->blockOrder(Lang::get('front', 'error_point_required'));
		}

		if ($module !== '' && $csp->settings()->isCodPayment($module) && !$csp->checkout()->codAllowed($cart)) {
			$csp->logger()->warning(sprintf('Checkout blocked (cart #%d): cash on delivery not allowed', (int)$cart->id));

			$this->blockOrder(Lang::get('front', 'error_cod_packeta'));
		}
	}

	/**
	 * A rendelés létrehozásának megszakítása. A PrestaShop éles módban elnyeli a hookokból dobott kivételeket, kivéve a
	 * ModuleErrorInterface-t megvalósítókat; a vásárlói oldalon visszairányítunk a pénztárba a hibaüzenettel.
	 */
	private function blockOrder(string $message): void {
		$controller = $this->context->controller ?? null;

		if ($controller instanceof FrontController && !headers_sent()) {
			$controller->errors[] = $message;
			$controller->redirectWithNotifications($this->context->link->getPageLink('order', true));
		}

		if (class_exists(\PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorException::class)) {
			throw new \PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorException($message);
		}

		throw new PrestaShopException($message);
	}

	/**
	 * Az új rendelés Csomagpiac adatai (mód, pont) a küldeménytáblába.
	 */
	public function hookActionValidateOrder(array $params): void {
		$order = $params['order'] ?? null;
		$cart = $params['cart'] ?? null;

		if (!$order instanceof Order || !$cart instanceof Cart) {
			return;
		}

		$csp = $this->csp();
		$carrier = $csp->psCarriers()->methodForCarrierId((int)$order->id_carrier);

		if (!$carrier) {
			return;
		}

		try {
			$csp->shipmentService()->recordCheckoutChoice((int)$order->id, $carrier, $carrier->isPoint() ? $csp->checkout()->point($carrier, $cart) : null);
		} catch (\Throwable $e) {
			$csp->logger()->exception($e, sprintf('Order #%d: checkout choice', (int)$order->id));
		}
	}

	/**
	 * Fizetési módok: Packetánál, ahol nem kérhető utánvét, az utánvétes módok elrejtése; egyébként az utánvét
	 * díjának kiírása.
	 */
	public function hookActionPresentPaymentOptions(array $params): void {
		if (!isset($params['paymentOptions']) || !is_array($params['paymentOptions'])) {
			return;
		}

		$csp = $this->csp();
		$cart = $this->context->cart;

		if (!$cart instanceof Cart || !$csp->settings()->isEnabled()) {
			return;
		}

		$carrier = $csp->checkout()->carrier($cart);

		if (!$carrier) {
			return;
		}

		$options = &$params['paymentOptions'];
		$allowed = $csp->checkout()->codAllowed($cart);
		$fee = $allowed ? $csp->quote()->codFeeDisplay($carrier, $cart, (int)$cart->id_carrier) : 0.0;

		foreach (array_keys($options) as $module) {
			if (!$csp->settings()->isCodPayment((string)$module)) {
				continue;
			}

			if (!$allowed) {
				unset($options[$module]);

				continue;
			}

			if ($fee > 0 && is_array($options[$module])) {
				$text = sprintf(Lang::get('front', 'text_cod_fee'), $this->context->getCurrentLocale()->formatPrice($fee, $this->context->currency->iso_code));

				foreach ($options[$module] as &$option) {
					$option['call_to_action_text'] = (string)($option['call_to_action_text'] ?? '') . ' (+' . $this->context->getCurrentLocale()->formatPrice($fee, $this->context->currency->iso_code) . ')';
					$option['additionalInformation'] = '<p class="csp-cod-fee">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>' . (string)($option['additionalInformation'] ?? '');
				}

				unset($option);
			}
		}
	}

	/**
	 * Rendelés-visszaigazoló e-mail: a szállító neve mellé a választott átvételi pont.
	 */
	public function hookSendMailAlterTemplateVars(array $params): void {
		if (($params['template'] ?? '') !== 'order_conf' || !isset($params['template_vars']['{id_order}'])) {
			return;
		}

		try {
			$shipment = $this->csp()->shipments()->find((int)$params['template_vars']['{id_order}']);
			$point = $shipment ? $shipment->point() : null;

			if ($point) {
				$params['template_vars']['{carrier}'] = (string)($params['template_vars']['{carrier}'] ?? '') . ' – ' . CheckoutState::describe($point);
			}
		} catch (\Throwable $e) {
			$this->csp()->logger()->exception($e, 'Order confirmation email');
		}
	}

	/**
	 * Vásárlói fiók, rendelés részletei: a választott átvételi pont.
	 */
	public function hookDisplayOrderDetail(array $params): string {
		$order = $params['order'] ?? null;

		if (!$order instanceof Order) {
			return '';
		}

		$shipment = $this->csp()->shipments()->find((int)$order->id);
		$point = $shipment ? $shipment->point() : null;

		if (!$point) {
			return '';
		}

		$this->context->smarty->assign([
			'csp_title' => Lang::get('front', 'text_your_point'),
			'csp_point' => Picker::publicPoint($point),
		]);

		return $this->fetch('module:' . $this->name . '/views/templates/hook/order_detail.tpl');
	}

	/* ================================================================== admin */

	public function hookActionAdminControllerSetMedia(): void {
		$controller = $this->context->controller ?? null;

		if (!$controller) {
			return;
		}

		$name = (string)Tools::getValue('controller');

		if ($name === self::ADMIN_CONTROLLER || ($name === 'AdminModules' && Tools::getValue('configure') === $this->name)) {
			$controller->addCSS($this->_path . 'views/css/admin.css?v=' . $this->version);
		}

		// Új verzió keresése (legfeljebb 12 óránként; bármelyik admin oldal elindíthatja).
		$this->csp()->updates()->maybeCheck();
	}

	/**
	 * Vezérlőpult: sáv, ha a GitHubon újabb modulverzió érhető el.
	 */
	public function hookDisplayDashboardTop(): string {
		try {
			return \Csomagpiac\PrestaShop\UpdateChecker::bannerHtml($this->csp()->updates()->banner());
		} catch (\Throwable $e) {
			return '';
		}
	}

	/**
	 * A Csomagpiac panel a rendelés oldalán.
	 */
	public function hookDisplayAdminOrderMain(array $params): string {
		$order_id = (int)($params['id_order'] ?? 0);

		if ($order_id <= 0) {
			return '';
		}

		try {
			return (new \Csomagpiac\PrestaShop\Admin\OrderPanel($this))->render($order_id, true);
		} catch (\Throwable $e) {
			$this->csp()->logger()->exception($e, sprintf('Order #%d: order panel', $order_id));

			return '';
		}
	}

	/**
	 * A szállító szerkesztésekor a PrestaShop új azonosítót ad; az id_reference nem változik, de a
	 * gyorsítótárat üríteni kell.
	 */
	public function hookActionCarrierUpdate(array $params): void {
		Csp::reset();
	}

	/**
	 * A „cronjobs” modul óránkénti hívása.
	 */
	public function hookActionCronJob(): void {
		$this->runCron();
	}

	public function getCronFrequency(): array {
		return ['hour' => -1, 'day' => -1, 'month' => -1, 'day_of_week' => -1];
	}

	/**
	 * Ütemezett feladatok: státusz szinkron (a beállított időközzel), napi csomagpont-frissítés és
	 * új modulverzió keresése (12 óránként).
	 *
	 * @return array<string, string>
	 */
	public function runCron(): array {
		$csp = $this->csp();
		$result = [];

		$csp->updates()->maybeCheck();

		if (!$csp->settings()->isEnabled() || !$csp->settings()->hasToken() || !$csp->schema()->isInstalled()) {
			return ['status' => 'disabled'];
		}

		@set_time_limit(300);

		$sync = $csp->statusSync();

		if ($sync->isDue() && $csp->state()->lock('status_sync', 600)) {
			try {
				$run = $sync->runAll('scheduled');
				$result['status_sync'] = (string)($run['message'] ?? '');
			} catch (\Throwable $e) {
				$csp->logger()->exception($e, 'Scheduled status sync');
				$result['status_sync'] = 'error';
			} finally {
				$csp->state()->unlock('status_sync');
			}
		}

		$points = $csp->pointsSync();

		if ($points->isDue() && $csp->state()->lock('points_sync', 600)) {
			try {
				$chain = $points->runAll(240);
				$result['points_sync'] = (string)($chain['status'] ?? '');
			} catch (\Throwable $e) {
				$csp->logger()->exception($e, 'Scheduled pickup point sync');
				$result['points_sync'] = 'error';
			} finally {
				$csp->state()->unlock('points_sync');
			}
		}

		$csp->checkout()->purge();

		return $result + ['status' => 'ok'];
	}

	public function cronUrl(): string {
		return $this->context->link->getModuleLink($this->name, 'cron', ['token' => $this->csp()->settings()->cronToken()], true);
	}
}
