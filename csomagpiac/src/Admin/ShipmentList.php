<?php
/**
 * Rendelések > Csomagpiac küldemények: a Csomagpiac szállítású rendelések listája tömeges műveletekkel.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Admin;

use Csomagpiac\PrestaShop\Csomagpiac as Csp;
use Csomagpiac\PrestaShop\I18n;
use Csomagpiac\PrestaShop\Lang;
use Csomagpiac\PrestaShop\Orders\Shipment;
use Csomagpiac\PrestaShop\Orders\ShipmentStatus;

class ShipmentList {
	public const LIMIT = 25;

	private Csp $csp;

	public function __construct(private \Csomagpiac $module) {
		$this->csp = $module->csp();
	}

	public function render(): string {
		$csp = $this->csp;
		$t = Lang::section('orders');

		if (!$csp->schema()->isInstalled()) {
			$csp->schema()->install();
		}

		$csp->updates()->maybeCheck();

		$filter = [
			'status'   => (string)\Tools::getValue('filter_status', ''),
			'method'   => (string)\Tools::getValue('filter_method', ''),
			'order_id' => (string)\Tools::getValue('filter_order_id', ''),
			'customer' => (string)\Tools::getValue('filter_customer', ''),
		];
		$page = max(1, (int)\Tools::getValue('page', 1));

		[$rows, $total] = $this->query($filter, $page);

		$orders = array_map([$this, 'row'], $rows);
		$pages = max(1, (int)ceil($total / self::LIMIT));
		$methods = [];

		foreach ($csp->carriers()->all() as $carrier) {
			$methods[$carrier->key] = $carrier->label();
		}

		$query = array_filter(['filter_status' => $filter['status'], 'filter_method' => $filter['method'], 'filter_order_id' => $filter['order_id'], 'filter_customer' => $filter['customer']], static fn($v) => $v !== '');
		$page_links = [];

		for ($i = 1; $i <= $pages; $i++) {
			if ($i === 1 || $i === $pages || abs($i - $page) <= 2) {
				$page_links[] = ['page' => $i, 'href' => $this->module->adminLink($query + ['page' => $i]), 'active' => $i === $page];
			} elseif (end($page_links) && end($page_links)['page'] !== 0) {
				$page_links[] = ['page' => 0, 'href' => '', 'active' => false];
			}
		}

		$first = $total ? (($page - 1) * self::LIMIT) + 1 : 0;
		$last = min($total, $page * self::LIMIT);
		$settings_url = \Context::getContext()->link->getAdminLink('AdminModules', true, [], ['configure' => $this->module->name]);

		\Context::getContext()->smarty->assign(['csp' => [
			't'            => $t,
			'orders'       => $orders,
			'filter'       => $filter,
			'methods'      => $methods,
			'statuses'     => ['pending' => $t['text_status_pending'], 'sent' => $t['text_status_sent'], 'nolabel' => $t['text_status_nolabel'], 'error' => $t['text_status_error']],
			'pages'        => $page_links,
			'results'      => sprintf($t['text_pagination'], $first, $last, $total, $pages),
			'has_token'    => $csp->settings()->hasToken(),
			'dev_mode'     => $csp->settings()->isDevMode(),
			'update_banner' => \Csomagpiac\PrestaShop\UpdateChecker::bannerHtml($csp->updates()->banner()),
			'no_token_html' => sprintf($t['text_no_token'], htmlspecialchars($settings_url, ENT_QUOTES, 'UTF-8')),
			'settings_url' => $settings_url,
			'action'       => $this->module->adminLink(),
			'token'        => \Tools::getAdminTokenLite(\Csomagpiac::ADMIN_CONTROLLER),
			'module_dir'   => $this->module->getPathUri(),
			'version'      => $this->module->version,
			'js'           => [
				'urls' => [
					'create'   => $this->module->adminLink(['ajax' => 1, 'action' => 'create']),
					'dataOnly' => $this->module->adminLink(['ajax' => 1, 'action' => 'dataOnly']),
					'refresh'  => $this->module->adminLink(['ajax' => 1, 'action' => 'refresh']),
					'print'    => $this->module->adminLink(['action' => 'print']),
				],
				'text' => [
					'processing' => $t['text_processing'],
					'done'       => $t['text_bulk_done'],
					'select'     => $t['text_select'],
					'openLabel'  => $t['text_open_label'],
				],
			],
		]]);

		return $this->module->fetch('module:csomagpiac/views/templates/admin/list.tpl');
	}

	/**
	 * @param array<string, string> $filter
	 * @return array{0: array<int, array<string, mixed>>, 1: int}
	 */
	private function query(array $filter, int $page): array {
		$db = \Db::getInstance();
		$p = _DB_PREFIX_;
		$id_lang = (int)\Context::getContext()->language->id;
		$where = ["c.`external_module_name` = '" . pSQL(\Csomagpiac\PrestaShop\Csomagpiac::CODE) . "'"];

		if ($filter['method'] !== '') {
			$reference = $this->csp->psCarriers()->reference($filter['method']);
			$where[] = "(s.`method` = '" . pSQL($filter['method']) . "' OR (s.`method` IS NULL AND c.`id_reference` = " . (int)$reference . "))";
		}

		if ($filter['order_id'] !== '') {
			$where[] = "(o.`id_order` = " . (int)$filter['order_id'] . " OR o.`reference` = '" . pSQL($filter['order_id']) . "')";
		}

		if ($filter['customer'] !== '') {
			$where[] = "CONCAT(a.`firstname`, ' ', a.`lastname`) LIKE '%" . pSQL($filter['customer']) . "%'";
		}

		$where[] = match ($filter['status']) {
			'pending' => "(s.`identifier` IS NULL OR s.`identifier` = '')",
			'sent'    => "s.`identifier` <> ''",
			'nolabel' => "s.`identifier` <> '' AND s.`label_file` = ''",
			'error'   => "(s.`identifier` IS NULL OR s.`identifier` = '') AND s.`last_error` IS NOT NULL AND s.`last_error` <> ''",
			default   => '1',
		};

		$from = " FROM `{$p}orders` o
			INNER JOIN `{$p}carrier` c ON (c.`id_carrier` = o.`id_carrier`)
			LEFT JOIN `{$p}csomagpiac_shipment` s ON (s.`order_id` = o.`id_order`)
			LEFT JOIN `{$p}address` a ON (a.`id_address` = o.`id_address_delivery`)
			LEFT JOIN `{$p}country` co ON (co.`id_country` = a.`id_country`)
			WHERE " . implode(' AND ', $where);

		$total = (int)$db->getValue('SELECT COUNT(*)' . $from);

		$rows = $db->executeS('SELECT s.*, o.`id_order`, o.`reference`, o.`id_carrier`, o.`module`, o.`total_paid_tax_incl`, o.`id_currency`, o.`date_add`, o.`current_state`,
			a.`firstname`, a.`lastname`, a.`postcode`, a.`city`, co.`iso_code` AS `country_iso`,
			(SELECT osl.`name` FROM `' . $p . 'order_state_lang` osl WHERE osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . $id_lang . ') AS `order_state`,
			(SELECT os.`color` FROM `' . $p . 'order_state` os WHERE os.`id_order_state` = o.`current_state`) AS `order_state_color`'
			. $from . ' ORDER BY o.`id_order` DESC LIMIT ' . (($page - 1) * self::LIMIT) . ',' . self::LIMIT) ?: [];

		return [$rows, $total];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function row(array $row): array {
		$csp = $this->csp;
		$order_id = (int)$row['id_order'];
		$carrier = $csp->carriers()->get((string)($row['method'] ?? '')) ?? $csp->psCarriers()->methodForCarrierId((int)$row['id_carrier']);
		$shipment = $row['order_id'] === null ? null : new Shipment(['order_id' => $order_id] + $row);
		$status = $shipment ? $shipment->status() : 0;
		$point = $shipment ? $shipment->point() : null;
		$exists = $shipment && $shipment->exists();
		$currency = \Currency::getCurrencyInstance((int)$row['id_currency']);
		$context = \Context::getContext();

		return [
			'order_id'     => $order_id,
			'reference'    => (string)$row['reference'],
			'customer'     => trim($row['firstname'] . ' ' . $row['lastname']),
			'address'      => trim($row['postcode'] . ' ' . $row['city'] . ($row['country_iso'] && $row['country_iso'] !== 'HU' ? ' (' . $row['country_iso'] . ')' : '')),
			'date'         => \Tools::displayDate((string)$row['date_add']),
			'total'        => $context->getCurrentLocale()->formatPrice((float)$row['total_paid_tax_incl'], $currency->iso_code),
			'order_state'  => (string)$row['order_state'],
			'state_color'  => (string)$row['order_state_color'],
			'method'       => $carrier ? $carrier->label() : '',
			'point'        => $point ? (string)($point['name'] ?? '') : '',
			'cod'          => $csp->settings()->isCodPayment((string)$row['module']),
			'identifier'   => $shipment ? $shipment->displayIdentifier() : '',
			'tracking'     => $shipment ? (string)$shipment->data['tracking_url'] : '',
			'status'       => $exists ? ShipmentStatus::label($status) : I18n::t('Not shipped yet'),
			'tone'         => $exists ? ShipmentStatus::tone($status) : 'secondary',
			'error'        => $shipment && !$exists ? mb_strimwidth((string)($row['last_error'] ?? ''), 0, 100, '…') : '',
			'error_full'   => $shipment && !$exists ? (string)($row['last_error'] ?? '') : '',
			'href'         => $context->link->getAdminLink('AdminOrders', true, [], ['id_order' => $order_id, 'vieworder' => 1]),
			'label'        => $shipment && $shipment->hasLabel() ? $this->module->adminLink(['action' => 'label', 'order_id' => $order_id]) : '',
		];
	}
}
