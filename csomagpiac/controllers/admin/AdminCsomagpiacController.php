<?php
/**
 * Rendelések > Csomagpiac küldemények, valamint a modul admin AJAX műveletei:
 * - lista (tömeges címke, adatküldés, nyomtatás, státusz frissítés),
 * - rendelés panel (mentés, címke, adatküldés, Pannon XP átadás, törlés, státusz, követés, pont módosítása),
 * - beállítások (mentés, kapcsolat, pontszinkron, státusz szinkron, napló),
 * - címke PDF-ek (egyenként és összefűzve).
 *
 * @package Csomagpiac\PrestaShop
 */
if (!defined('_PS_VERSION_')) {
	exit;
}

use Csomagpiac\PrestaShop\Admin\OrderPanel;
use Csomagpiac\PrestaShop\Admin\SettingsPage;
use Csomagpiac\PrestaShop\Admin\ShipmentList;
use Csomagpiac\PrestaShop\Carriers\Registry as CarrierRegistry;
use Csomagpiac\PrestaShop\Checkout\Picker;
use Csomagpiac\PrestaShop\Labels\LabelMerger;
use Csomagpiac\PrestaShop\Lang;
use Csomagpiac\PrestaShop\Orders\ShipmentService;

class AdminCsomagpiacController extends ModuleAdminController {
	/** @var Csomagpiac */
	public $module;

	public function __construct() {
		$this->bootstrap = true;

		parent::__construct();

		$this->meta_title = Lang::get('orders', 'heading_title');
	}

	public function initContent(): void {
		$this->page_header_toolbar_title = Lang::get('orders', 'heading_title');

		parent::initContent();

		if (!$this->ajax) {
			$this->content .= (new ShipmentList($this->module))->render();
			$this->context->smarty->assign('content', $this->content);
		}
	}

	public function setMedia($isNewTheme = false): void {
		parent::setMedia($isNewTheme);
		$this->addCSS($this->module->getPathUri() . 'views/css/admin.css?v=' . $this->module->version);
	}

	/**
	 * Nem AJAX letöltések: címke, összefűzött címkék, napló.
	 */
	public function postProcess() {
		if (!$this->ajax) {
			switch ((string)Tools::getValue('action')) {
				case 'label':
					$this->downloadLabel();
					break;
				case 'print':
					$this->printLabels();
					break;
				case 'logDownload':
					$this->downloadLog();
					break;
			}
		}

		return parent::postProcess();
	}

	/* ================================================================== segédek */

	private function json(array $data): void {
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode($data, JSON_UNESCAPED_UNICODE);
		exit;
	}

	private function orderId(): int {
		return (int)Tools::getValue('order_id');
	}

	private function canEdit(): bool {
		return (bool)$this->access('edit');
	}

	private function guard(): void {
		if (!$this->canEdit()) {
			$this->json(ShipmentService::fail(Lang::get('orders', 'error_permission')));
		}

		if ($this->orderId() <= 0) {
			$this->json(ShipmentService::fail(Lang::get('orders', 'error_order')));
		}
	}

	private function settingsGuard(): SettingsPage {
		if (!$this->canEdit() || !Module::getPermissionStatic($this->module->id, 'configure')) {
			$this->json(['error' => Lang::get('settings', 'error_permission')]);
		}

		return new SettingsPage($this->module);
	}

	/**
	 * A panel űrlapjának mezői (mentés és címkekészítés előtt).
	 *
	 * @return array<string, mixed>
	 */
	private function postedFields(): array {
		$fields = [];

		foreach (['pickup_loc', 'cod_override', 'insured_value', 'automata'] as $key) {
			if (Tools::getIsset($key)) {
				$fields[$key] = (string)Tools::getValue($key);
			}
		}

		foreach (['packages', 'package_size', 'large_items'] as $key) {
			$value = Tools::getValue($key);

			if (is_array($value)) {
				$fields[$key] = $value;
			}
		}

		return $fields;
	}

	private function saveFieldsIfPosted(int $order_id): ?string {
		$fields = $this->postedFields();

		if (!$fields) {
			return null;
		}

		try {
			$this->module->csp()->shipmentService()->saveFields($order_id, $fields);
		} catch (\InvalidArgumentException $e) {
			return $e->getMessage();
		}

		return null;
	}

	/* ================================================================== rendelés panel */

	public function ajaxProcessPanel(): void {
		header('Content-Type: text/html; charset=utf-8');
		echo (new OrderPanel($this->module))->render($this->orderId(), false);
		exit;
	}

	public function ajaxProcessSave(): void {
		$this->guard();
		$message = $this->saveFieldsIfPosted($this->orderId());

		$this->json($message === null ? ShipmentService::ok(Lang::get('orders', 'text_saved')) : ShipmentService::fail($message));
	}

	public function ajaxProcessCreate(): void {
		$this->runCreate(false);
	}

	public function ajaxProcessDataOnly(): void {
		$this->runCreate(true);
	}

	private function runCreate(bool $data_only): void {
		$this->guard();

		$order_id = $this->orderId();
		$message = $this->saveFieldsIfPosted($order_id);

		if ($message !== null) {
			$this->json(ShipmentService::fail($message));
		}

		$result = $this->module->csp()->shipmentService()->create($order_id, $data_only);
		$result['order_id'] = $order_id;
		$result['label'] = $result['success'] && !$data_only ? $this->module->adminLink(['action' => 'label', 'order_id' => $order_id]) : '';

		$this->json($result);
	}

	public function ajaxProcessFinalize(): void {
		$this->guard();
		$this->json($this->module->csp()->shipmentService()->finalize($this->orderId()));
	}

	public function ajaxProcessDelete(): void {
		$this->guard();
		$this->json($this->module->csp()->shipmentService()->delete($this->orderId()));
	}

	/**
	 * Státusz frissítése (order_id vagy order_ids[]).
	 */
	public function ajaxProcessRefresh(): void {
		if (!$this->canEdit()) {
			$this->json(ShipmentService::fail(Lang::get('orders', 'error_permission')));
		}

		$ids = Tools::getValue('order_ids');
		$ids = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : [$this->orderId()])));

		if (!$ids) {
			$this->json(ShipmentService::fail(Lang::get('orders', 'error_order')));
		}

		$this->json($this->module->csp()->statusSync()->sync($ids));
	}

	public function ajaxProcessHistory(): void {
		try {
			$events = $this->module->csp()->shipmentService()->history($this->orderId());
		} catch (\Throwable $e) {
			$this->json(['error' => $e->getMessage()]);
		}

		$this->json(['events' => $events]);
	}

	public function ajaxProcessChangePoint(): void {
		$this->guard();

		$result = $this->module->csp()->shipmentService()->changePoint($this->orderId(), trim((string)Tools::getValue('point_id')));

		if (!empty($result['point'])) {
			$result['point'] = Picker::publicPoint($result['point']);
		}

		$this->json($result);
	}

	/**
	 * A mód pontjai a pontválasztóhoz (Packetánál a rendelés szállítási országáé).
	 */
	public function ajaxProcessPoints(): void {
		$csp = $this->module->csp();
		$carrier = $csp->carriers()->get((string)Tools::getValue('method'));

		if (!$carrier || !$carrier->isPoint()) {
			$this->json(['error' => 'Invalid method']);
		}

		$country = null;
		$postcode = '';
		$order = $csp->orderData()->order($this->orderId());

		if ($order) {
			$postcode = (string)$order['shipping_postcode'];

			if ($carrier->isForeign()) {
				$country = strtoupper((string)($order['shipping_iso'] ?? ''));
			}
		}

		$labels = CarrierRegistry::pointTypeLabels();
		$types = [];

		foreach ($carrier->pointTypes as $type_id) {
			$types[$type_id] = $labels[$type_id] ?? '';
		}

		$this->json([
			'types'    => (object)array_replace($types, $csp->points()->typeNames($carrier->pointTypes)),
			'points'   => $csp->points()->compactForTypes($carrier->pointTypes, $country),
			'postcode' => $postcode,
		]);
	}

	/* ================================================================== beállítások */

	public function ajaxProcessSaveSettings(): void {
		$page = $this->settingsGuard();
		$post = Tools::getValue('csomagpiac');

		$this->json($page->save(is_array($post) ? $post : []));
	}

	public function ajaxProcessAccount(): void {
		$this->json($this->settingsGuard()->account());
	}

	public function ajaxProcessPointsStart(): void {
		$this->json($this->settingsGuard()->pointsStart());
	}

	public function ajaxProcessPointsStep(): void {
		$this->json($this->settingsGuard()->pointsStep());
	}

	public function ajaxProcessStatusSync(): void {
		$this->json($this->settingsGuard()->statusSync());
	}

	public function ajaxProcessUpdateCheck(): void {
		$this->json($this->settingsGuard()->updateCheck());
	}

	public function ajaxProcessLog(): void {
		$this->json((new SettingsPage($this->module))->log());
	}

	public function ajaxProcessLogClear(): void {
		$this->json($this->settingsGuard()->logClear());
	}

	/* ================================================================== letöltések */

	private function downloadLog(): void {
		$text = (new SettingsPage($this->module))->logExport();

		header('Content-Type: text/plain; charset=utf-8');
		header('Content-Disposition: attachment; filename="csomagpiac-log-' . date('Ymd-His') . '.txt"');
		echo $text;
		exit;
	}

	private function downloadLabel(): void {
		$order_id = $this->orderId();

		try {
			$pdf = $this->module->csp()->shipmentService()->labelPdf($order_id);
		} catch (\Throwable $e) {
			header('Content-Type: text/plain; charset=utf-8');
			echo $e->getMessage();
			exit;
		}

		$this->pdf($pdf, 'csomagpiac-' . $order_id . '.pdf');
	}

	/**
	 * Több rendelés címkéi egy PDF-ben (order_ids=1,2,3).
	 */
	private function printLabels(): void {
		$csp = $this->module->csp();
		$ids = array_values(array_filter(array_map('intval', explode(',', (string)Tools::getValue('order_ids')))));
		$paths = [];
		$missing = [];

		foreach ($ids as $order_id) {
			try {
				$csp->shipmentService()->labelPdf($order_id);
				$shipment = $csp->shipments()->find($order_id);
				$path = $shipment ? $csp->labels()->path((string)$shipment->data['label_file']) : null;

				if ($path) {
					$paths[] = $path;
				} else {
					$missing[] = $order_id;
				}
			} catch (\Throwable $e) {
				$missing[] = $order_id;
			}
		}

		if (!$paths) {
			header('Content-Type: text/plain; charset=utf-8');
			echo Lang::get('orders', 'error_no_labels');
			exit;
		}

		try {
			$pdf = (new LabelMerger())->merge($paths, $csp->settings()->bulkLayout());
		} catch (\Throwable $e) {
			$csp->logger()->exception($e, 'Bulk label print');
			header('Content-Type: text/plain; charset=utf-8');
			echo $e->getMessage();
			exit;
		}

		if ($missing) {
			$csp->logger()->warning(sprintf('Bulk label print: no label for orders %s', implode(', ', $missing)));
		}

		$this->pdf($pdf, 'csomagpiac-labels-' . date('Ymd-His') . '.pdf');
	}

	private function pdf(string $pdf, string $filename): void {
		header('Content-Type: application/pdf');
		header('Content-Disposition: inline; filename="' . $filename . '"');
		header('Cache-Control: private, no-store');
		header('Content-Length: ' . strlen($pdf));
		echo $pdf;
		exit;
	}
}
