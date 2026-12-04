<?php
/**
 * A pénztár állapota: a kosár Csomagpiac szállítási módja, az átvételi pont és az utánvét szabályai.
 *
 * A választott pontokat kosaranként és szállítási módonként a ps_csomagpiac_cart tábla tárolja,
 * így a vásárló módot válthat, és visszaváltáskor a korábban választott pont megmarad.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Checkout;

use Csomagpiac\PrestaShop\Carriers\Carrier;
use Csomagpiac\PrestaShop\Carriers\Packeta;
use Csomagpiac\PrestaShop\Csomagpiac;

class CheckoutState {
	public function __construct(private Csomagpiac $csp) {}

	public static function table(): string {
		return _DB_PREFIX_ . 'csomagpiac_cart';
	}

	private function cart(?\Cart $cart): ?\Cart {
		$cart ??= \Context::getContext()->cart ?? null;

		return $cart && \Validate::isLoadedObject($cart) ? $cart : null;
	}

	/**
	 * A kosárban választott Csomagpiac szállítási mód.
	 */
	public function carrier(?\Cart $cart = null): ?Carrier {
		$cart = $this->cart($cart);

		return $cart ? $this->csp->psCarriers()->methodForCarrierId((int)$cart->id_carrier) : null;
	}

	public function shippingCountry(?\Cart $cart = null): string {
		$cart = $this->cart($cart);

		if (!$cart || !(int)$cart->id_address_delivery) {
			return '';
		}

		$address = new \Address((int)$cart->id_address_delivery);

		return \Validate::isLoadedObject($address) ? strtoupper((string)\Country::getIsoById((int)$address->id_country)) : '';
	}

	public function shippingPostcode(?\Cart $cart = null): string {
		$cart = $this->cart($cart);

		if (!$cart || !(int)$cart->id_address_delivery) {
			return '';
		}

		$address = new \Address((int)$cart->id_address_delivery);

		return \Validate::isLoadedObject($address) ? trim((string)$address->postcode) : '';
	}

	/**
	 * A módhoz választott pont, ha még érvényes (létezik a ponttáblában és a cím országához illik).
	 */
	public function point(Carrier $carrier, ?\Cart $cart = null): ?array {
		$cart = $this->cart($cart);

		if (!$cart || !$carrier->isPoint()) {
			return null;
		}

		$point_id = (string)\Db::getInstance()->getValue('SELECT `point_id` FROM `' . self::table() . "` WHERE `id_cart` = " . (int)$cart->id . " AND `method` = '" . pSQL($carrier->key) . "'");

		return $point_id !== '' ? $this->validPoint($carrier, $point_id, $cart) : null;
	}

	/**
	 * A pont ellenőrzése: a mód pont-típusai közt van, és külföldi (Packeta) módnál a szállítási cím országában.
	 */
	public function validPoint(Carrier $carrier, string $point_id, ?\Cart $cart = null): ?array {
		if (!$carrier->isPoint() || $point_id === '') {
			return null;
		}

		$point = $this->csp->points()->find($point_id, $carrier->pointTypes);

		if (!$point) {
			return null;
		}

		$country = $this->shippingCountry($cart);

		if ($carrier->isForeign() && $country !== '' && $point['country'] !== $country) {
			return null;
		}

		return $point;
	}

	public function remember(Carrier $carrier, array $point, ?\Cart $cart = null): void {
		$cart = $this->cart($cart);

		if (!$cart) {
			return;
		}

		$db = $this->csp->db();
		$db->query("REPLACE INTO `" . self::table() . "` SET `id_cart` = " . (int)$cart->id . ", `method` = '" . $db->escape($carrier->key) . "', `point_id` = '" . $db->escape((string)$point['id']) . "', `point` = '" . $db->escape((string)json_encode($point, JSON_UNESCAPED_UNICODE)) . "', `date_upd` = NOW()");
	}

	/**
	 * Hiányzik-e a pont a választott módhoz (ilyenkor a rendelés nem véglegesíthető).
	 */
	public function isPointMissing(?\Cart $cart = null): bool {
		$carrier = $this->carrier($cart);

		return $carrier !== null && $carrier->isPoint() && $this->point($carrier, $cart) === null;
	}

	/**
	 * Kérhető-e utánvét a választott móddal (csak Packetánál van korlát).
	 */
	public function codAllowed(?\Cart $cart = null): bool {
		$carrier = $this->carrier($cart);

		if (!$carrier || $carrier->handler !== Packeta::HANDLER || $this->csp->packeta()->options() === null) {
			return true;
		}

		$packeta = $this->csp->packeta();
		$country = $this->shippingCountry($cart);

		if ($carrier->isPoint()) {
			$point = $this->point($carrier, $cart);

			return $point
				? $packeta->codAllowed($country, [Packeta::pointMode((string)$point['id'])])
				: $packeta->codAllowed($country, [Packeta::MODE_POINT]) || $packeta->codAllowed($country, [Packeta::MODE_PARTNER_POINT]);
		}

		return $packeta->codAllowed($country, [Packeta::MODE_HOME]);
	}

	/**
	 * A mód utánvét díja a beállítás szerint (bruttó vagy nettó, a díjakkal azonos módon; 0 = nincs).
	 */
	public function codFee(Carrier $carrier): float {
		$fee = (float)str_replace([' ', ','], ['', '.'], (string)($this->csp->settings()->method($carrier->key)['cod_cost'] ?? '0'));

		return max(0.0, $fee);
	}

	/**
	 * A pont megjelenítendő neve (e-mail, admin).
	 */
	public static function describe(array $point): string {
		$address = trim(sprintf('%s %s, %s', $point['zip'] ?? '', $point['city'] ?? '', $point['address'] ?? ''), ' ,');

		return trim((string)($point['name'] ?? '')) . ($address !== '' ? ' (' . $address . ')' : '');
	}

	/**
	 * A régi (rendelés nélküli) kosarak pontválasztásainak takarítása.
	 */
	public function purge(int $days = 60): void {
		\Db::getInstance()->execute('DELETE FROM `' . self::table() . '` WHERE `date_upd` < DATE_SUB(NOW(), INTERVAL ' . (int)$days . ' DAY)');
	}
}
