<?php
/**
 * A rendelésből a küldeményhez szükséges közös adatok (címzett, súly, méret, utánvét, áruérték).
 *
 * A PrestaShop rendelési tábláiból olvas, így az adminban, a vásárlói oldalon és a cronban is
 * ugyanúgy működik. A rendelés egy egyszerű tömbként kerül a könyvtár többi részéhez.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Orders;

use Csomagpiac\PrestaShop\Carriers\Carrier;
use Csomagpiac\PrestaShop\Csomagpiac;

class OrderData {
	private array $orders = [];

	private array $products = [];

	public function __construct(private Csomagpiac $csp) {}

	/**
	 * A rendelés adatai: azonosítók, végösszeg, fizetési modul, szállítási cím, e-mail, megjegyzés.
	 */
	public function order(int $order_id, bool $fresh = false): ?array {
		if ($fresh || !array_key_exists($order_id, $this->orders)) {
			$this->orders[$order_id] = $this->load($order_id);
		}

		return $this->orders[$order_id];
	}

	private function load(int $order_id): ?array {
		if ($order_id <= 0) {
			return null;
		}

		$order = new \Order($order_id);

		if (!\Validate::isLoadedObject($order)) {
			return null;
		}

		$customer = new \Customer((int)$order->id_customer);
		$delivery = new \Address((int)$order->id_address_delivery);
		$invoice = new \Address((int)$order->id_address_invoice);
		$currency = new \Currency((int)$order->id_currency);

		$address = \Validate::isLoadedObject($delivery) ? $delivery : $invoice;
		$phone = trim((string)($address->phone_mobile ?: $address->phone));

		if ($phone === '' && \Validate::isLoadedObject($invoice)) {
			$phone = trim((string)($invoice->phone_mobile ?: $invoice->phone));
		}

		return [
			'order_id'        => (int)$order->id,
			'reference'       => (string)$order->reference,
			'id_cart'         => (int)$order->id_cart,
			'id_carrier'      => (int)$order->id_carrier,
			'id_lang'         => (int)$order->id_lang,
			'id_customer'     => (int)$order->id_customer,
			'current_state'   => (int)$order->current_state,
			'module'          => (string)$order->module,
			'payment'         => (string)$order->payment,
			'total'           => (float)$order->total_paid_tax_incl,
			'currency_code'   => \Validate::isLoadedObject($currency) ? (string)$currency->iso_code : 'HUF',
			'conversion_rate' => (float)$order->conversion_rate > 0 ? (float)$order->conversion_rate : 1.0,
			'date_add'        => (string)$order->date_add,
			'email'           => (string)$customer->email,
			'customer'        => trim($customer->lastname . ' ' . $customer->firstname),
			'shipping_firstname' => (string)$address->firstname,
			'shipping_lastname'  => (string)$address->lastname,
			'shipping_company'   => (string)$address->company,
			'shipping_address_1' => (string)$address->address1,
			'shipping_address_2' => (string)$address->address2,
			'shipping_postcode'  => (string)$address->postcode,
			'shipping_city'      => (string)$address->city,
			'shipping_iso'       => strtoupper((string)\Country::getIsoById((int)$address->id_country)),
			'telephone'          => $phone,
			'comment'            => $this->customerMessage($order),
		];
	}

	/**
	 * A vásárló pénztárban írt megjegyzése (a rendelés első, vásárlótól származó üzenete).
	 */
	private function customerMessage(\Order $order): string {
		$message = (string)\Db::getInstance()->getValue('SELECT cm.`message` FROM `' . _DB_PREFIX_ . 'customer_message` cm INNER JOIN `' . _DB_PREFIX_ . 'customer_thread` ct ON (ct.`id_customer_thread` = cm.`id_customer_thread`) WHERE ct.`id_order` = ' . (int)$order->id . ' AND cm.`id_employee` = 0 ORDER BY cm.`id_customer_message` ASC');

		if ($message === '') {
			$message = (string)$order->getFirstMessage();
		}

		return $message;
	}

	public function forget(int $order_id): void {
		unset($this->orders[$order_id], $this->products[$order_id]);
	}

	/**
	 * A rendelés fizetési moduljának technikai neve (pl. ps_cashondelivery).
	 */
	public function paymentCode(array $order): string {
		return (string)($order['module'] ?? '');
	}

	/**
	 * A rendelés Csomagpiac szállítási módja (a tárolt sorból, különben a rendelés szállítójából).
	 */
	public function carrier(array $order, ?Shipment $shipment = null): ?Carrier {
		if ($shipment && $shipment->method() !== '') {
			$carrier = $this->csp->carriers()->get($shipment->method());

			if ($carrier) {
				return $carrier;
			}
		}

		return $this->csp->psCarriers()->methodForCarrierId((int)($order['id_carrier'] ?? 0));
	}

	/**
	 * A rendelés termékei a súly- és méretadatokkal.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function products(int $order_id): array {
		if (!isset($this->products[$order_id])) {
			$this->products[$order_id] = \Db::getInstance()->executeS('SELECT od.`product_id`, od.`product_attribute_id`, od.`product_name` AS `name`, od.`product_quantity` AS `quantity`, od.`product_weight` AS `weight`, od.`total_price_tax_incl` AS `total`, p.`width`, p.`height`, p.`depth`, p.`is_virtual` FROM `' . _DB_PREFIX_ . 'order_detail` od LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON (p.`id_product` = od.`product_id`) WHERE od.`id_order` = ' . (int)$order_id) ?: [];
		}

		return $this->products[$order_id];
	}

	/**
	 * A szállítandó termékek súlya kg-ban.
	 */
	public function weightKg(int $order_id): float {
		$weight = 0.0;

		foreach ($this->products($order_id) as $product) {
			if (!empty($product['is_virtual'])) {
				continue;
			}

			$weight += self::toKg((float)$product['weight']) * (int)$product['quantity'];
		}

		return round($weight, 3);
	}

	/**
	 * A legnagyobb térfogatú termék méretei cm-ben, ha mindhárom ki van töltve.
	 *
	 * @return array{length: int, width: int, height: int}|null
	 */
	public function largestDimensionsCm(int $order_id): ?array {
		$best = null;
		$volume = 0.0;

		foreach ($this->products($order_id) as $product) {
			if (!empty($product['is_virtual'])) {
				continue;
			}

			$dimensions = [
				'length' => self::toCm((float)$product['depth']),
				'width'  => self::toCm((float)$product['width']),
				'height' => self::toCm((float)$product['height']),
			];

			if (min($dimensions) <= 0) {
				continue;
			}

			$product_volume = $dimensions['length'] * $dimensions['width'] * $dimensions['height'];

			if ($product_volume > $volume) {
				$volume = $product_volume;
				$best = array_map(static fn($value) => (int)ceil($value), $dimensions);
			}
		}

		return $best;
	}

	/**
	 * A címzett adatai a szállítási címből.
	 *
	 * @return array{name: string, company: string, country: string, zip: string, city: string, address: string, address2: string, phone: string, email: string}
	 */
	public function recipient(array $order): array {
		$first = trim((string)$order['shipping_firstname']);
		$last = trim((string)$order['shipping_lastname']);
		$company = trim((string)$order['shipping_company']);
		$name = trim($last . ' ' . $first);

		return [
			'name'     => $name !== '' ? $name : $company,
			'company'  => $company,
			'country'  => strtoupper((string)$order['shipping_iso']) ?: 'HU',
			'zip'      => trim((string)$order['shipping_postcode']),
			'city'     => trim((string)$order['shipping_city']),
			'address'  => trim((string)$order['shipping_address_1']),
			'address2' => trim((string)$order['shipping_address_2']),
			'phone'    => self::normalizePhone((string)$order['telephone']),
			'email'    => trim((string)$order['email']),
		];
	}

	/**
	 * Utánvét összege (egész forint): a rendelésnél megadott felülírás, különben utánvétes fizetésnél
	 * a rendelés végösszege; egyébként 0.
	 */
	public function codAmount(array $order, Shipment $shipment): int {
		$override = (float)str_replace([',', ' '], ['.', ''], (string)$shipment->data['cod_override']);

		if ($override > 0) {
			return (int)round($override);
		}

		return $this->csp->settings()->isCodPayment($this->paymentCode($order)) ? (int)round($this->toHuf((float)$order['total'], $order)) : 0;
	}

	public function isCod(array $order, Shipment $shipment): bool {
		return $this->codAmount($order, $shipment) > 0;
	}

	/**
	 * A rendelt termékek értéke forintban (áfával, szállítási díj nélkül).
	 */
	public function goodsValue(array $order): int {
		$value = 0.0;

		foreach ($this->products((int)$order['order_id']) as $product) {
			$value += (float)$product['total'];
		}

		return (int)round($this->toHuf($value, $order));
	}

	/**
	 * A vásárlói megjegyzés (ha a beállítás nem tiltja).
	 */
	public function note(array $order, int $max_length): string {
		if ($this->csp->settings()->bool('disable_observation')) {
			return '';
		}

		return self::truncate(strip_tags(html_entity_decode((string)$order['comment'], ENT_QUOTES, 'UTF-8')), $max_length);
	}

	/**
	 * A felvételi (feladási) hely: rendelésenként felülírható, egyébként az alapértelmezett.
	 */
	public function senderLocation(Shipment $shipment): string {
		$location = trim((string)$shipment->data['pickup_loc']);

		return $location !== '' ? $location : $this->csp->settings()->string('pickup_loc');
	}

	/**
	 * Duplikációvédelmi kulcs: bolt azonosító + rendelésszám.
	 */
	public function sourceKey(array $order): string {
		return mb_substr(trim($this->csp->settings()->shopId() . '_' . $order['order_id']), 0, 128);
	}

	/**
	 * A rendelés pénznemében tárolt összeg forintban. Ha a boltban nincs HUF pénznem, az összeget
	 * forintnak tekintjük.
	 */
	public function toHuf(float $amount, ?array $order = null): float {
		$code = strtoupper((string)($order['currency_code'] ?? 'HUF'));

		if ($code === 'HUF') {
			return $amount;
		}

		$huf = (int)\Currency::getIdByIsoCode('HUF');

		if ($huf <= 0) {
			return $amount;
		}

		// A rendelés pénzneme → alapértelmezett pénznem → HUF.
		$rate = (float)($order['conversion_rate'] ?? 1.0);
		$default_amount = $rate > 0 ? $amount / $rate : $amount;
		$huf_rate = (float)(new \Currency($huf))->conversion_rate;

		return $huf_rate > 0 ? $default_amount * $huf_rate : $default_amount;
	}

	/**
	 * A bolt súlyegységében (PS_WEIGHT_UNIT) megadott súly kg-ban.
	 */
	public static function toKg(float $weight, ?string $unit = null): float {
		if ($weight <= 0) {
			return 0.0;
		}

		$unit = strtolower(trim($unit ?? (string)\Configuration::get('PS_WEIGHT_UNIT')));

		return match ($unit) {
			'g', 'gr'      => $weight / 1000,
			'mg'           => $weight / 1000000,
			'lb', 'lbs'    => $weight * 0.45359237,
			'oz'           => $weight * 0.028349523,
			't'            => $weight * 1000,
			default        => $weight,
		};
	}

	/**
	 * A bolt méretegységében (PS_DIMENSION_UNIT) megadott hossz cm-ben.
	 */
	public static function toCm(float $length, ?string $unit = null): float {
		if ($length <= 0) {
			return 0.0;
		}

		$unit = strtolower(trim($unit ?? (string)\Configuration::get('PS_DIMENSION_UNIT')));

		return match ($unit) {
			'mm'           => $length / 10,
			'm'            => $length * 100,
			'in', 'inch'   => $length * 2.54,
			'ft'           => $length * 30.48,
			default        => $length,
		};
	}

	public static function truncate(string $value, int $length): string {
		$value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

		return mb_strlen($value) > $length ? rtrim(mb_substr($value, 0, $length)) : $value;
	}

	/**
	 * Szóközök, kötőjelek és zárójelek nélküli telefonszám.
	 */
	public static function normalizePhone(string $phone): string {
		return (string)preg_replace('/[\s\-\(\)\/\.]/', '', trim($phone));
	}
}
