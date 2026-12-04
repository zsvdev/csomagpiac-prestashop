<?php
/**
 * A Csomagpiac szállítók díja és elérhetősége a PrestaShop kosárban (CarrierModule::getPackageShippingCost).
 *
 * - A díjak a bolt alapértelmezett pénznemében vannak megadva; a visszaadott érték a kosár pénznemében, adó nélkül
 *   értendő (a szállító adószabályát a PrestaShop teszi rá).
 * - A PrestaShop „ingyenes szállítás X összeg / súly felett” beállítását a modulos szállítóknál a modulnak kell
 *   alkalmaznia, ezért itt is figyelembe vesszük.
 * - Utánvétes fizetés véglegesítésekor (az utánvétes fizetési modul kérésében) a mód utánvét díja hozzáadódik.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Shipping;

use Csomagpiac\PrestaShop\Carriers\Carrier;
use Csomagpiac\PrestaShop\Carriers\Packeta;
use Csomagpiac\PrestaShop\Csomagpiac;
use Csomagpiac\PrestaShop\Orders\LargePayload;
use Csomagpiac\PrestaShop\Orders\OrderData;

class Quote {
	public function __construct(private Csomagpiac $csp) {}

	/**
	 * @param array<int, array<string, mixed>>|null $products a csomag termékei (null = a teljes kosár)
	 * @return float|false adó nélküli díj a kosár pénznemében, false = a mód nem érhető el
	 */
	public function cost(Carrier $carrier, \Cart $cart, ?array $products, int $id_carrier): float|false {
		$settings = $this->csp->settings();

		if (!$settings->isEnabled()) {
			return false;
		}

		$method = $settings->method($carrier->key);

		if (empty($method['status'])) {
			return false;
		}

		$products ??= $cart->getProducts();
		$country = $this->countryIso($cart);
		$weight = OrderData::toKg((float)$cart->getTotalWeight($products));

		if (!$this->isAvailable($carrier, $country, $weight, $products)) {
			return false;
		}

		$total = $this->toDefaultCurrency((float)$cart->getOrderTotal(true, \Cart::ONLY_PRODUCTS), $cart);
		$cost = CostCalculator::calculate($method, $weight, $total);

		if ($cost === null) {
			return false;
		}

		if ($this->globalFreeShipping($cart)) {
			$cost = 0.0;
		}

		if ($this->isCodValidationRequest($cart)) {
			$cost += $this->csp->checkout()->codFee($carrier);
		}

		if ($cost <= 0) {
			return 0.0;
		}

		if ($settings->costsIncludeTax()) {
			$cost = $this->net($cost, $cart, $id_carrier);
		}

		return (float)\Tools::convertPrice($cost, \Currency::getCurrencyInstance((int)$cart->id_currency));
	}

	/**
	 * A mód utánvét díja bruttóban, a kosár pénznemében (a fizetési módnál kiírt összeg).
	 */
	public function codFeeDisplay(Carrier $carrier, \Cart $cart, int $id_carrier): float {
		$fee = $this->csp->checkout()->codFee($carrier);

		if ($fee <= 0) {
			return 0.0;
		}

		if (!$this->csp->settings()->costsIncludeTax()) {
			$fee *= 1 + $this->taxRate($cart, $id_carrier) / 100;
		}

		return (float)\Tools::convertPrice($fee, \Currency::getCurrencyInstance((int)$cart->id_currency));
	}

	/**
	 * Elérhetőség: fiók (engedélyezett szállítók), ország, súly és Pannon XP dobozsúly.
	 *
	 * @param array<int, array<string, mixed>> $products
	 */
	public function isAvailable(Carrier $carrier, string $country, float $weight, array $products): bool {
		$account = $this->csp->account();

		// Ismeretlen fiókállapotnál nem rejtjük el a módot.
		if ($account->allowsHandler($carrier->handler) === false) {
			return false;
		}

		if ($carrier->requiresService !== null && $account->hasService($carrier->requiresService) === false) {
			return false;
		}

		if ($carrier->isForeign()) {
			$packeta = $this->csp->packeta();
			$countries = $carrier->isPoint() ? $packeta->pointCountries() : $packeta->countries([Packeta::MODE_HOME]);

			return $country !== 'HU' && in_array($country, $countries, true) && $weight <= Packeta::MAX_WEIGHT_KG;
		}

		if ($carrier->isLarge()) {
			$handler = $account->largeHandler(LargePayload::HANDLER);
			$countries = array_map('strtoupper', (array)($handler['countries'] ?? ['HU']));

			if ($country !== '' && !in_array($country, $countries, true)) {
				return false;
			}

			$max_kg = LargePayload::maxBoxWeightKg($handler);

			foreach ($products as $product) {
				if (!empty($product['is_virtual'])) {
					continue;
				}

				if (OrderData::toKg((float)($product['weight'] ?? 0)) > $max_kg) {
					return false;
				}
			}

			return true;
		}

		// A hazai szállítók csak magyarországi címre visznek.
		return $country === 'HU';
	}

	/**
	 * A szállítási cím országa; cím nélkül (kosár becslés) a látogató / bolt országa.
	 */
	public function countryIso(\Cart $cart): string {
		$id_address = (int)$cart->id_address_delivery;

		if ($id_address > 0) {
			$id_country = (int)\Address::getCountryAndState($id_address)['id_country'];

			if ($id_country > 0) {
				return strtoupper((string)\Country::getIsoById($id_country));
			}
		}

		$country = \Context::getContext()->country ?? null;

		if ($country && !empty($country->iso_code)) {
			return strtoupper((string)$country->iso_code);
		}

		return strtoupper((string)\Country::getIsoById((int)\Configuration::get('PS_COUNTRY_DEFAULT')));
	}

	/**
	 * A PrestaShop globális ingyenes szállítás küszöbei (Szállítás > Beállítások).
	 */
	private function globalFreeShipping(\Cart $cart): bool {
		$free_price = (float)\Configuration::get('PS_SHIPPING_FREE_PRICE');

		if ($free_price > 0) {
			$free_price = (float)\Tools::convertPrice($free_price, \Currency::getCurrencyInstance((int)$cart->id_currency));

			if ((float)$cart->getOrderTotal(true, \Cart::BOTH_WITHOUT_SHIPPING, null, null, false) >= $free_price) {
				return true;
			}
		}

		$free_weight = (float)\Configuration::get('PS_SHIPPING_FREE_WEIGHT');

		return $free_weight > 0 && (float)$cart->getTotalWeight() >= $free_weight;
	}

	/**
	 * Utánvétes fizetési modul véglegesítő kérése-e (pl. ps_cashondelivery/validation).
	 */
	public function isCodValidationRequest(\Cart $cart): bool {
		$controller = \Context::getContext()->controller ?? null;

		if (!$controller instanceof \ModuleFrontController || !isset($controller->module) || !is_object($controller->module)) {
			return false;
		}

		return $this->csp->settings()->isCodPayment((string)$controller->module->name) && $this->csp->checkout()->codAllowed($cart);
	}

	private function toDefaultCurrency(float $amount, \Cart $cart): float {
		$default = (int)\Configuration::get('PS_CURRENCY_DEFAULT');

		if ((int)$cart->id_currency === $default || (int)$cart->id_currency <= 0) {
			return $amount;
		}

		return (float)\Tools::convertPrice($amount, \Currency::getCurrencyInstance((int)$cart->id_currency), false);
	}

	private function taxRate(\Cart $cart, int $id_carrier): float {
		$carrier = new \Carrier($id_carrier);

		if (!\Validate::isLoadedObject($carrier)) {
			return 0.0;
		}

		$id_address = (int)$cart->{\Configuration::get('PS_TAX_ADDRESS_TYPE') ?: 'id_address_delivery'};

		return (float)$carrier->getTaxesRate(\Address::initialize($id_address > 0 ? $id_address : null));
	}

	/**
	 * Bruttó díjból nettó (a szállító adókulcsával, a szállítási cím szerint).
	 */
	private function net(float $cost, \Cart $cart, int $id_carrier): float {
		$rate = $this->taxRate($cart, $id_carrier);

		return $rate > 0 ? round($cost / (1 + $rate / 100), 6) : $cost;
	}
}
