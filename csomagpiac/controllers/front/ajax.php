<?php
/**
 * Pénztári végpontok: a szállítási mód pontjai, a pénztár állapota (választott pontok) és a pont mentése.
 *
 * @package Csomagpiac\PrestaShop
 */
if (!defined('_PS_VERSION_')) {
	exit;
}

use Csomagpiac\PrestaShop\Checkout\Picker;
use Csomagpiac\PrestaShop\Carriers\Registry as CarrierRegistry;
use Csomagpiac\PrestaShop\Lang;

class CsomagpiacAjaxModuleFrontController extends ModuleFrontController {
	/** @var Csomagpiac */
	public $module;

	public $ssl = true;

	public $ajax = true;

	public function initContent(): void {
		parent::initContent();

		$action = (string)Tools::getValue('action');

		try {
			$response = match ($action) {
				'points' => $this->points(),
				'state'  => $this->state(),
				'select' => $this->select(),
				default  => ['error' => 'Unknown action'],
			};
		} catch (\Throwable $e) {
			$this->module->csp()->logger()->exception($e, 'Checkout endpoint ' . $action);
			$response = ['error' => Lang::get('front', 'text_load_error')];
		}

		$this->json($response, $action === 'points' && !isset($response['error']));
	}

	private function json(array $data, bool $cache = false): void {
		header('Content-Type: application/json; charset=utf-8');
		header($cache ? 'Cache-Control: private, max-age=600' : 'Cache-Control: no-store');
		echo json_encode($data, JSON_UNESCAPED_UNICODE);
		exit;
	}

	private function cart(): ?Cart {
		$cart = $this->context->cart;

		return $cart instanceof Cart && Validate::isLoadedObject($cart) ? $cart : null;
	}

	/**
	 * GET: a mód pontjai ({types, points, postcode}); külföldi (Packeta) módnál a szállítási ország pontjai.
	 */
	private function points(): array {
		$csp = $this->module->csp();
		$carrier = $csp->carriers()->get((string)Tools::getValue('method'));

		if (!$carrier || !$carrier->isPoint()) {
			return ['error' => Lang::get('front', 'error_method')];
		}

		$cart = $this->cart();
		$country = null;

		if ($carrier->isForeign()) {
			$country = ($cart ? $csp->checkout()->shippingCountry($cart) : '') ?: strtoupper((string)Tools::getValue('country'));
		}

		$labels = CarrierRegistry::pointTypeLabels();
		$types = [];

		foreach ($carrier->pointTypes as $type_id) {
			$types[$type_id] = $labels[$type_id] ?? '';
		}

		return [
			'types'    => (object)array_replace($types, $csp->points()->typeNames($carrier->pointTypes)),
			'points'   => $csp->points()->compactForTypes($carrier->pointTypes, $country),
			'postcode' => $cart ? $csp->checkout()->shippingPostcode($cart) : '',
		];
	}

	/**
	 * GET: a pontos módok és a hozzájuk választott pontok (a pénztár minden pontos szállítójához).
	 */
	private function state(): array {
		$csp = $this->module->csp();
		$cart = $this->cart();
		$methods = [];

		foreach ($csp->carriers()->pointCarriers() as $carrier) {
			$id_carrier = $csp->psCarriers()->carrierId($carrier->key);

			if ($id_carrier <= 0) {
				continue;
			}

			$methods[$carrier->key] = [
				'key'       => $carrier->key,
				'idCarrier' => $id_carrier,
				'label'     => (string)$csp->settings()->method($carrier->key)['title'],
				'point'     => $cart ? Picker::publicPoint($csp->checkout()->point($carrier, $cart)) : null,
			];
		}

		$selected = $cart ? $csp->checkout()->carrier($cart) : null;

		return [
			'methods'  => (object)$methods,
			'selected' => $selected ? $selected->key : null,
			'postcode' => $cart ? $csp->checkout()->shippingPostcode($cart) : '',
		];
	}

	/**
	 * POST: pont választása (method, point_id).
	 */
	private function select(): array {
		$csp = $this->module->csp();
		$cart = $this->cart();
		$carrier = $csp->carriers()->get((string)Tools::getValue('method'));

		if (!$cart || !$carrier || !$carrier->isPoint()) {
			return ['error' => Lang::get('front', 'error_method')];
		}

		if (!hash_equals(Tools::getToken(false), (string)Tools::getValue('token'))) {
			return ['error' => Lang::get('front', 'text_save_error')];
		}

		$point = $csp->checkout()->validPoint($carrier, trim((string)Tools::getValue('point_id')), $cart);

		if (!$point) {
			return ['error' => Lang::get('front', 'error_point_invalid')];
		}

		$csp->checkout()->remember($carrier, $point, $cart);

		return ['success' => true, 'point' => Picker::publicPoint($point)];
	}
}
