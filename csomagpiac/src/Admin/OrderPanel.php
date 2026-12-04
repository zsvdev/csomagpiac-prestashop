<?php
/**
 * A Csomagpiac panel a rendelés oldalán (displayAdminOrderMain): címke, adatküldés, pont módosítása,
 * csomagadatok, státusz és követés.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Admin;

use Csomagpiac\PrestaShop\Carriers\Packeta;
use Csomagpiac\PrestaShop\Checkout\CheckoutState;
use Csomagpiac\PrestaShop\Checkout\Picker;
use Csomagpiac\PrestaShop\Csomagpiac as Csp;
use Csomagpiac\PrestaShop\I18n;
use Csomagpiac\PrestaShop\Lang;
use Csomagpiac\PrestaShop\Orders\Insurance;
use Csomagpiac\PrestaShop\Orders\LargePayload;
use Csomagpiac\PrestaShop\Orders\Shipment;
use Csomagpiac\PrestaShop\Orders\ShipmentStatus;

class OrderPanel {
	private Csp $csp;

	public function __construct(private \Csomagpiac $module) {
		$this->csp = $module->csp();
	}

	/**
	 * @param bool $with_assets a szkriptek és stílusok is (első megjelenítéskor; frissítéskor csak a panel)
	 */
	public function render(int $order_id, bool $with_assets): string {
		$csp = $this->csp;

		if (!$csp->schema()->isInstalled()) {
			return '';
		}

		$context = $csp->shipmentService()->context($order_id);

		if (!$context) {
			return '';
		}

		[$order, $shipment, $carrier] = $context;

		$t = Lang::section('orders');
		$service = $csp->shipmentService();
		$automata = $service->parcelPayload()->usesAutomata($carrier, $shipment);
		$status = $shipment->status();
		$point = $shipment->point();
		$settings = $csp->settings();

		$data = [
			't'              => $t,
			'order_id'       => $order_id,
			'carrier'        => [
				'key'      => $carrier->key,
				'label'    => $carrier->label(),
				'point'    => $carrier->isPoint(),
				'large'    => $carrier->isLarge(),
				'automata' => $carrier->hasAutomata(),
				'packeta'  => $carrier->handler === Packeta::HANDLER,
				'rules'    => $carrier->parcelRules(),
			],
			'editable'       => $shipment->isEditable(),
			'exists'         => $shipment->exists(),
			'has_label'      => $shipment->hasLabel(),
			'identifier'     => $shipment->displayIdentifier(),
			'csp_identifier' => $shipment->identifier(),
			'tracking_url'   => (string)$shipment->data['tracking_url'],
			'cost'           => is_numeric($shipment->data['cost']) ? I18n::number((float)$shipment->data['cost']) : (string)$shipment->data['cost'],
			'status'         => $shipment->exists() ? ShipmentStatus::label($status) : I18n::t('Not shipped yet'),
			'tone'           => $shipment->exists() ? ShipmentStatus::tone($status) : 'secondary',
			'status_date'    => (string)($shipment->data['status_date'] ?? ''),
			'last_error'     => (string)($shipment->data['last_error'] ?? ''),
			'can_finalize'   => $shipment->exists() && $shipment->isLarge() && !$shipment->hasLabel(),
			'can_label'      => !$shipment->hasLabel(),
			'can_data_only'  => !$shipment->exists(),
			'can_delete'     => $shipment->exists() && !ShipmentStatus::isFinal($status),
			'modify'         => $this->canModify(),
			'has_token'      => $settings->hasToken(),
			'point'          => Picker::publicPoint($point),
			'point_text'     => $point ? CheckoutState::describe($point) : '',
			'sender_locations' => $csp->account()->senderLocations(),
			'pickup_loc'     => (string)$shipment->data['pickup_loc'],
			'cod_override'   => (string)$shipment->data['cod_override'],
			'insurance'      => Insurance::supports($carrier),
			'notes'          => $csp->orderHistory()->notes($order_id, 20),
			'with_assets'    => $with_assets,
			'version'        => $this->module->version,
			'module_dir'     => $this->module->getPathUri(),
		];

		$default_loc = $settings->string('pickup_loc');
		$data['pickup_default_text'] = $default_loc !== '' && isset($data['sender_locations'][$default_loc])
			? sprintf($t['text_default_location'], $data['sender_locations'][$default_loc])
			: $t['text_account_default'];

		$cod_amount = $csp->orderData()->codAmount($order, $shipment);
		$data['cod_default'] = $csp->settings()->isCodPayment($csp->orderData()->paymentCode($order)) ? (int)round($csp->orderData()->toHuf((float)$order['total'], $order)) : 0;
		$data['cod_text'] = $cod_amount > 0 ? I18n::number($cod_amount) . ' Ft' : $t['text_no_cod'];
		$data['cod_help'] = sprintf($t['text_cod_help'], $data['cod_default'] ? $data['cod_default'] . ' Ft' : $t['text_no_cod']);

		if ($data['insurance']) {
			$data['insured_value'] = (string)$shipment->data['insured_value'];
			$data['insured_default'] = $service->insurance()->defaultValue($order, $carrier, $shipment, $automata);
			$data['insured_help'] = sprintf($t['text_insured_limit'], $data['insured_default'], I18n::number($service->insurance()->limit($carrier, $shipment, $automata)));
		}

		$override = $shipment->automata();
		$data['automata_value'] = $override === null ? '' : ($override ? '1' : '0');
		$data['automata_default_text'] = sprintf($t['text_method_default'], (int)$settings->method($carrier->key)['automata'] ? $t['text_yes'] : $t['text_no']);

		if (!$carrier->isLarge()) {
			$weights = $service->parcelPayload()->weights($order, $shipment, $carrier->singlePackage);
			$stored = $shipment->packageWeights();
			$data['packages'] = [];

			foreach ($weights as $index => $weight) {
				$data['packages'][] = ['value' => $stored[$index + 1] ?? '', 'placeholder' => $weight];
			}

			$data['max_packages'] = $carrier->singlePackage ? 1 : Shipment::MAX_PACKAGES;
		}

		if ($data['carrier']['packeta']) {
			$size = $shipment->packageSize();
			$auto = $service->parcelPayload()->packetaAutomaticSize($order) ?? $service->parcelPayload()->defaultPacketaSize();
			$data['package_size'] = $size ?? ['length' => '', 'width' => '', 'height' => ''];
			$data['size_help'] = sprintf($t['text_size_help'], $auto ? $auto['length'] . ' × ' . $auto['width'] . ' × ' . $auto['height'] . ' cm' : $t['text_none_auto']);
			$data['package_size_required'] = $point && Packeta::requiresSize((string)$point['id']);
		}

		if ($carrier->isLarge()) {
			$data['boxes'] = array_values($service->largePayload()->boxes($order, $shipment));
			$data['box_help'] = sprintf($t['text_box_limit'], I18n::number(LargePayload::maxBoxWeightKg($service->largePayload()->handler())));
		}

		$data['urls'] = [
			'panel'       => $this->module->adminLink(['ajax' => 1, 'action' => 'panel', 'order_id' => $order_id]),
			'save'        => $this->module->adminLink(['ajax' => 1, 'action' => 'save']),
			'create'      => $this->module->adminLink(['ajax' => 1, 'action' => 'create']),
			'dataOnly'    => $this->module->adminLink(['ajax' => 1, 'action' => 'dataOnly']),
			'finalize'    => $this->module->adminLink(['ajax' => 1, 'action' => 'finalize']),
			'delete'      => $this->module->adminLink(['ajax' => 1, 'action' => 'delete']),
			'refresh'     => $this->module->adminLink(['ajax' => 1, 'action' => 'refresh']),
			'history'     => $this->module->adminLink(['ajax' => 1, 'action' => 'history', 'order_id' => $order_id]),
			'changePoint' => $this->module->adminLink(['ajax' => 1, 'action' => 'changePoint']),
			'points'      => $this->module->adminLink(['ajax' => 1, 'action' => 'points', 'method' => $carrier->key, 'order_id' => $order_id]),
			'label'       => $this->module->adminLink(['action' => 'label', 'order_id' => $order_id]),
			'settings'    => \Context::getContext()->link->getAdminLink('AdminModules', true, [], ['configure' => $this->module->name]),
		];

		$data['no_token_html'] = sprintf($t['text_no_token'], htmlspecialchars($data['urls']['settings'], ENT_QUOTES, 'UTF-8'));
		$data['picker'] = $carrier->isPoint() ? Picker::config($csp, $this->module->getPathUri() . 'views/js/') : null;
		$data['js'] = [
			'orderId'  => $order_id,
			'urls'     => $data['urls'],
			'point'    => $data['point'],
			'editable' => $data['editable'],
			'carrier'  => $carrier->label(),
			'picker'   => $data['picker'],
			'text'     => [
				'confirmDelete' => $t['text_confirm_delete'],
				'historyEmpty'  => $t['text_history_empty'],
				'history'       => $t['text_history'],
				'date'          => $t['column_date'],
				'event'         => $t['column_event'],
			],
		];

		\Context::getContext()->smarty->assign(['csp' => $data]);

		return $this->module->fetch('module:csomagpiac/views/templates/admin/order_panel.tpl');
	}

	private function canModify(): bool {
		$employee = \Context::getContext()->employee ?? null;

		if (!$employee || !$employee->id) {
			return false;
		}

		$id_tab = (int)\Tab::getIdFromClassName(\Csomagpiac::ADMIN_CONTROLLER);
		$access = \Profile::getProfileAccess((int)$employee->id_profile, $id_tab);

		return !empty($access['edit']);
	}
}
