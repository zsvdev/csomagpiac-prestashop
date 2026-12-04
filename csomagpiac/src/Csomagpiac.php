<?php
/**
 * Csomagpiac for PrestaShop – a modul szolgáltatásainak közös belépési pontja.
 *
 * Az admin, a vásárlói oldal és a cron is ezen keresztül éri el a beállításokat, az API-t,
 * a csomagpontokat és a küldeménykezelést. Kérésenként egy példány készül.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop;

class Csomagpiac {
	public const VERSION = '1.1.0';

	public const CODE = 'csomagpiac';

	/**
	 * A Csomagpiac forrásazonosítója a PrestaShop modulhoz (parcel_sources): a portálon „PrestaShop · <bolt>”.
	 * A sourceKey („<bolt>_<rendelés>”) alapján a Csomagpiac felülete a boltot is kiírja.
	 */
	public const SOURCE_ID = 10;

	/**
	 * A webshop-bővítmények közös forrása (WooCommerce), ha a Csomagpiac még nem ismeri a PrestaShop forrást.
	 */
	public const LEGACY_SOURCE_ID = 3;

	private static ?self $instance = null;

	private array $services = [];

	private ?Database $db = null;

	public function __construct() {
		I18n::setLanguage($this->languageCode());
	}

	public static function get(): self {
		return self::$instance ??= new self();
	}

	/**
	 * Teszteléshez / nyelvváltás után új példány.
	 */
	public static function reset(): void {
		self::$instance = null;
	}

	public function db(): Database {
		return $this->db ??= new Database();
	}

	public function context(): \Context {
		return \Context::getContext();
	}

	public function languageCode(): string {
		$language = \Context::getContext()->language ?? null;
		$code = $language && !empty($language->iso_code) ? (string)$language->iso_code : '';

		return $code !== '' ? strtolower($code) : 'en';
	}

	public function languageId(): int {
		$language = \Context::getContext()->language ?? null;

		return $language && $language->id ? (int)$language->id : (int)\Configuration::get('PS_LANG_DEFAULT');
	}

	public function settings(): Settings {
		return $this->services['settings'] ??= new Settings($this);
	}

	public function state(): State {
		return $this->services['state'] ??= new State($this);
	}

	public function logger(): Logger {
		return $this->services['logger'] ??= new Logger($this);
	}

	public function client(): Api\Client {
		return $this->services['client'] ??= new Api\Client($this);
	}

	public function parcelApi(): Api\ParcelApi {
		return $this->services['parcel_api'] ??= new Api\ParcelApi($this->client());
	}

	public function largeApi(): Api\LargeShipmentApi {
		return $this->services['large_api'] ??= new Api\LargeShipmentApi($this->client());
	}

	public function account(): Api\AccountCache {
		return $this->services['account'] ??= new Api\AccountCache($this);
	}

	public function carriers(): Carriers\Registry {
		return $this->services['carriers'] ??= new Carriers\Registry();
	}

	public function psCarriers(): Carriers\PsCarriers {
		return $this->services['ps_carriers'] ??= new Carriers\PsCarriers($this);
	}

	public function packeta(): Carriers\Packeta {
		return $this->services['packeta'] ??= new Carriers\Packeta($this);
	}

	public function points(): Points\Repository {
		return $this->services['points'] ??= new Points\Repository($this);
	}

	public function pointsSync(): Points\Sync {
		return $this->services['points_sync'] ??= new Points\Sync($this);
	}

	public function shipments(): Orders\ShipmentRepository {
		return $this->services['shipments'] ??= new Orders\ShipmentRepository($this);
	}

	public function orderData(): Orders\OrderData {
		return $this->services['order_data'] ??= new Orders\OrderData($this);
	}

	public function shipmentService(): Orders\ShipmentService {
		return $this->services['shipment_service'] ??= new Orders\ShipmentService($this);
	}

	public function statusSync(): Orders\StatusSync {
		return $this->services['status_sync'] ??= new Orders\StatusSync($this);
	}

	public function orderHistory(): Orders\OrderHistory {
		return $this->services['order_history'] ??= new Orders\OrderHistory($this);
	}

	public function labels(): Labels\LabelStorage {
		return $this->services['labels'] ??= new Labels\LabelStorage($this);
	}

	public function schema(): Schema {
		return $this->services['schema'] ??= new Schema($this);
	}

	public function quote(): Shipping\Quote {
		return $this->services['quote'] ??= new Shipping\Quote($this);
	}

	public function checkout(): Checkout\CheckoutState {
		return $this->services['checkout'] ??= new Checkout\CheckoutState($this);
	}

	public function updates(): UpdateChecker {
		return $this->services['updates'] ??= new UpdateChecker($this);
	}

	/**
	 * A tárolási mappa (címkék): a PrestaShop download/ mappája alatt, amely a webről nem érhető el.
	 */
	public static function storageDir(string $sub = ''): string {
		$base = defined('_PS_DOWNLOAD_DIR_') ? _PS_DOWNLOAD_DIR_ : dirname(__DIR__, 3) . '/download/';

		return rtrim($base, '/\\') . '/csomagpiac/' . ($sub !== '' ? trim($sub, '/') . '/' : '');
	}

	public static function loadPdfLibrary(): void {
		if (!class_exists('FPDF', false)) {
			require_once dirname(__DIR__) . '/lib/fpdf/fpdf.php';
		}

		require_once dirname(__DIR__) . '/lib/fpdi/autoload.php';
	}
}
