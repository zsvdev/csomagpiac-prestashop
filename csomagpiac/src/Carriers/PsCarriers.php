<?php
/**
 * A Csomagpiac szállítási módok PrestaShop szállítói (Carrier).
 *
 * Minden módhoz egy modulos szállító tartozik (is_module, shipping_external, need_range). A PrestaShop
 * a szállító szerkesztésekor új azonosítót ad, ezért az id_reference-t tároljuk (CSOMAGPIAC_CARRIER_*).
 * A díjat a modul számolja (getPackageShippingCost); a szállítónak egyetlen, 0 Ft-os súlysávja van,
 * hogy minden zónában elérhető legyen.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Carriers;

use Csomagpiac\PrestaShop\Csomagpiac;
use Csomagpiac\PrestaShop\I18n;

class PsCarriers {
	public const CONFIG_PREFIX = 'CSOMAGPIAC_CARRIER_';

	private const MAX_WEIGHT_RANGE = 100000;

	/**
	 * @var array<int, string|null> id_carrier => mód kulcsa
	 */
	private array $by_id = [];

	public function __construct(private Csomagpiac $csp) {}

	public static function configKey(string $method): string {
		return self::CONFIG_PREFIX . strtoupper($method);
	}

	public function reference(string $method): int {
		return (int)\Configuration::getGlobalValue(self::configKey($method));
	}

	/**
	 * A mód jelenlegi (nem törölt) PrestaShop szállítója.
	 */
	public function carrier(string $method): ?\Carrier {
		$reference = $this->reference($method);

		if ($reference <= 0) {
			return null;
		}

		$carrier = \Carrier::getCarrierByReference($reference);

		return $carrier instanceof \Carrier && \Validate::isLoadedObject($carrier) && !$carrier->deleted ? $carrier : null;
	}

	public function carrierId(string $method): int {
		$carrier = $this->carrier($method);

		return $carrier ? (int)$carrier->id : 0;
	}

	/**
	 * A PrestaShop szállító Csomagpiac módja (null, ha nem a modulé).
	 */
	public function methodForCarrierId(int $id_carrier): ?Carrier {
		if ($id_carrier <= 0) {
			return null;
		}

		if (!array_key_exists($id_carrier, $this->by_id)) {
			$row = \Db::getInstance()->getRow('SELECT `id_reference`, `external_module_name` FROM `' . _DB_PREFIX_ . 'carrier` WHERE `id_carrier` = ' . $id_carrier);
			$key = null;

			if ($row && $row['external_module_name'] === Csomagpiac::CODE) {
				foreach ($this->csp->carriers()->all() as $carrier) {
					if ($this->reference($carrier->key) === (int)$row['id_reference']) {
						$key = $carrier->key;
						break;
					}
				}
			}

			$this->by_id[$id_carrier] = $key;
		}

		return $this->by_id[$id_carrier] !== null ? $this->csp->carriers()->get($this->by_id[$id_carrier]) : null;
	}

	/**
	 * Az összes mód szállítójának létrehozása (ami hiányzik), majd a beállítások alkalmazása.
	 */
	public function install(): void {
		foreach ($this->csp->carriers()->all() as $carrier) {
			if (!$this->carrier($carrier->key)) {
				$this->create($carrier);
			}
		}

		$this->sync();
	}

	private function create(Carrier $definition): \Carrier {
		$carrier = new \Carrier();
		$carrier->name = self::carrierName($definition->defaultTitle());
		$carrier->active = false;
		$carrier->deleted = false;
		$carrier->shipping_handling = false;
		$carrier->range_behavior = 0;
		$carrier->is_module = true;
		$carrier->shipping_external = true;
		$carrier->external_module_name = Csomagpiac::CODE;
		$carrier->need_range = true;
		$carrier->shipping_method = \Carrier::SHIPPING_METHOD_WEIGHT;
		$carrier->is_free = false;
		$carrier->url = $this->trackingUrlTemplate();
		$carrier->grade = 0;

		foreach (\Language::getLanguages(false) as $language) {
			$carrier->delay[(int)$language['id_lang']] = $this->delayText($definition, (string)$language['iso_code']);
		}

		if (!$carrier->add()) {
			throw new \RuntimeException('Could not create carrier ' . $definition->key);
		}

		// Az id_reference-t az add() az azonosítóra állítja.
		\Configuration::updateGlobalValue(self::configKey($definition->key), (int)$carrier->id);

		$groups = array_map(static fn(array $group) => (int)$group['id_group'], \Group::getGroups((int)\Configuration::get('PS_LANG_DEFAULT')));
		$carrier->setGroups($groups);

		foreach (\Zone::getZones(true) as $zone) {
			$carrier->addZone((int)$zone['id_zone']);
		}

		$range = new \RangeWeight();
		$range->id_carrier = (int)$carrier->id;
		$range->delimiter1 = 0;
		$range->delimiter2 = self::MAX_WEIGHT_RANGE;
		$range->add();

		$logo = dirname(__DIR__, 2) . '/views/img/carrier.jpg';

		if (is_file($logo) && defined('_PS_SHIP_IMG_DIR_')) {
			@copy($logo, _PS_SHIP_IMG_DIR_ . (int)$carrier->id . '.jpg');
		}

		$this->by_id = [];
		$this->csp->logger()->info(sprintf('Carrier created for %s (#%d)', $definition->key, (int)$carrier->id));

		return $carrier;
	}

	/**
	 * A beállítások alkalmazása a szállítókra: bekapcsolás, név, követési URL, adószabály.
	 * A szállító nem duplikálódik (közvetlen frissítés), így a rendelések hivatkozásai maradnak.
	 */
	public function sync(): void {
		$settings = $this->csp->settings();
		$db = \Db::getInstance();

		foreach ($this->csp->carriers()->all() as $definition) {
			$carrier = $this->carrier($definition->key);

			if (!$carrier) {
				$carrier = $this->create($definition);
			}

			$method = $settings->method($definition->key);
			$active = !empty($method['status']) && $settings->isEnabled() ? 1 : 0;
			$name = self::carrierName((string)$method['title']);

			$db->update('carrier', [
				'active' => $active,
				'name'   => pSQL($name),
				'url'    => pSQL($this->trackingUrlTemplate()),
			], 'id_carrier = ' . (int)$carrier->id);

			$carrier->setTaxRulesGroup($settings->taxRulesGroupId(), true);
		}

		$this->by_id = [];
	}

	/**
	 * Eltávolításkor a szállítók törlése (a PrestaShop csak töröltnek jelöli, a régi rendelések megmaradnak).
	 */
	public function uninstall(): void {
		foreach ($this->csp->carriers()->all() as $definition) {
			$carrier = $this->carrier($definition->key);

			if ($carrier) {
				$carrier->deleted = true;
				$carrier->active = false;
				$carrier->update();
			}

			\Configuration::deleteByName(self::configKey($definition->key));
		}
	}

	/**
	 * A szállító követési URL-je (a PrestaShop a @ helyére teszi a csomagszámot).
	 */
	public function trackingUrlTemplate(): string {
		return str_replace('IDENT', '@', $this->csp->client()->trackingUrl('IDENT'));
	}

	private function delayText(Carrier $definition, string $iso): string {
		$hu = strtolower($iso) === 'hu';

		return match ($definition->kind) {
			Carrier::KIND_POINT => $hu ? 'Átvétel csomagponton vagy csomagautomatában' : 'Pickup at a parcel point or locker',
			Carrier::KIND_LARGE => $hu ? 'Nagycsomag házhoz szállítása' : 'Large parcel home delivery',
			default             => $hu ? 'Házhoz szállítás' : 'Home delivery',
		};
	}

	/**
	 * A PrestaShop szállítónév szabályai: legfeljebb 64 karakter, tiltott jelek nélkül.
	 */
	public static function carrierName(string $title): string {
		$name = trim(str_replace(['<', '>', ';', '=', '#', '{', '}'], '', $title));

		return mb_substr($name !== '' ? $name : 'Csomagpiac', 0, 64);
	}

	/**
	 * @return array<string, int> mód => jelenlegi szállító azonosító
	 */
	public function map(): array {
		$map = [];

		foreach ($this->csp->carriers()->all() as $definition) {
			$map[$definition->key] = $this->carrierId($definition->key);
		}

		return $map;
	}

	public static function label(Carrier $definition): string {
		return I18n::t($definition->label);
	}
}
