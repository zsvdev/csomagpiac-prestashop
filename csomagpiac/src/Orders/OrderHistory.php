<?php
/**
 * Rendelési jegyzetek (csak az adminban látszanak), rendelésstátusz-váltás a PrestaShop saját
 * folyamatán keresztül (így a státusz e-mailje is kimegy, ha kell), követési szám és vásárlói üzenet.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Orders;

use Csomagpiac\PrestaShop\Csomagpiac;

class OrderHistory {
	public function __construct(private Csomagpiac $csp) {}

	public static function table(): string {
		return _DB_PREFIX_ . 'csomagpiac_note';
	}

	/**
	 * Belső jegyzet a rendeléshez (a vásárló nem látja).
	 */
	public function note(int $order_id, string $text): void {
		$db = $this->csp->db();
		$db->query("INSERT INTO `" . self::table() . "` SET `order_id` = '" . (int)$order_id . "', `note` = '" . $db->escape(mb_substr($text, 0, 2000)) . "', `date_added` = NOW()");
	}

	/**
	 * @return array<int, array{note: string, date_added: string}>
	 */
	public function notes(int $order_id, int $limit = 50): array {
		return $this->csp->db()->query("SELECT `note`, `date_added` FROM `" . self::table() . "` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `note_id` DESC LIMIT " . (int)$limit)->rows;
	}

	public function currentStatusId(int $order_id): int {
		return (int)\Db::getInstance()->getValue('SELECT `current_state` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . (int)$order_id);
	}

	/**
	 * Rendelésstátusz-váltás és / vagy a vásárlónak szóló üzenet.
	 *
	 * A státuszváltás a PrestaShop OrderHistory-ján keresztül történik (készlet, számla, e-mail a
	 * státusz beállítása szerint, ha $notify). Az üzenet a rendelés üzenetei közé kerül (a vásárló
	 * a fiókjában látja), $notify esetén e-mailben is megkapja.
	 */
	public function addHistory(int $order_id, int $order_state_id, string $comment, bool $notify): bool {
		if ($order_state_id <= 0) {
			return false;
		}

		$order = new \Order($order_id);

		if (!\Validate::isLoadedObject($order)) {
			return false;
		}

		if ((int)$order->current_state !== $order_state_id) {
			try {
				$history = new \OrderHistory();
				$history->id_order = (int)$order->id;
				$history->id_employee = (int)(\Context::getContext()->employee->id ?? 0);
				$history->changeIdOrderState($order_state_id, $order, true);
				$notify ? $history->addWithemail(true) : $history->add();
			} catch (\Throwable $e) {
				$this->csp->logger()->exception($e, sprintf('Order #%d: order status change', $order_id));
			}
		}

		if ($comment !== '') {
			$this->customerMessage($order, $comment, $notify);
		}

		return true;
	}

	/**
	 * Üzenet a vásárlónak a rendelés szálában (a vásárlói fiókban látható); $notify esetén e-mailben is.
	 */
	public function customerMessage(\Order $order, string $text, bool $notify): void {
		try {
			$customer = new \Customer((int)$order->id_customer);
			$id_thread = (int)\CustomerThread::getIdCustomerThreadByEmailAndIdOrder($customer->email, (int)$order->id);

			if ($id_thread <= 0) {
				$thread = new \CustomerThread();
				$thread->id_contact = 0;
				$thread->id_customer = (int)$order->id_customer;
				$thread->id_shop = (int)$order->id_shop;
				$thread->id_order = (int)$order->id;
				$thread->id_lang = (int)$order->id_lang;
				$thread->email = $customer->email;
				$thread->status = 'open';
				$thread->token = \Tools::passwdGen(12);
				$thread->add();
				$id_thread = (int)$thread->id;
			}

			$message = new \CustomerMessage();
			$message->id_customer_thread = $id_thread;
			$message->id_employee = (int)(\Context::getContext()->employee->id ?? 0);
			$message->message = $text;
			$message->private = 0;
			$message->add();

			if ($notify && \Validate::isEmail($customer->email)) {
				$vars = [
					'{lastname}'   => $customer->lastname,
					'{firstname}'  => $customer->firstname,
					'{id_order}'   => (int)$order->id,
					'{order_name}' => $order->getUniqReference(),
					'{message}'    => \Tools::nl2br(\Tools::htmlentitiesUTF8($text)),
				];

				\Mail::Send(
					(int)$order->id_lang,
					'order_merchant_comment',
					\Context::getContext()->getTranslator()->trans('New message regarding your order', [], 'Emails.Subject', (new \Language((int)$order->id_lang))->locale),
					$vars,
					$customer->email,
					trim($customer->firstname . ' ' . $customer->lastname),
					null,
					null,
					null,
					null,
					_PS_MAIL_DIR_,
					true,
					(int)$order->id_shop
				);
			}
		} catch (\Throwable $e) {
			$this->csp->logger()->exception($e, sprintf('Order #%d: customer message', (int)$order->id));
		}
	}

	/**
	 * A küldemény száma a rendelés szállítójánál (a vásárlói fiókban a szállító követési URL-jével jelenik meg);
	 * $notify esetén a PrestaShop „csomag úton” e-mailje is kimegy.
	 */
	public function setTrackingNumber(int $order_id, string $number, bool $notify): void {
		if ($number === '') {
			return;
		}

		try {
			$order = new \Order($order_id);

			if (!\Validate::isLoadedObject($order)) {
				return;
			}

			$id_order_carrier = (int)$order->getIdOrderCarrier();

			if ($id_order_carrier <= 0) {
				return;
			}

			$order_carrier = new \OrderCarrier($id_order_carrier);

			if ((string)$order_carrier->tracking_number === $number) {
				return;
			}

			$order_carrier->tracking_number = $number;
			$order_carrier->update();

			$order->shipping_number = $number;
			$order->update();

			if ($notify) {
				$order_carrier->sendInTransitEmail($order);
			}
		} catch (\Throwable $e) {
			$this->csp->logger()->exception($e, sprintf('Order #%d: tracking number', $order_id));
		}
	}

	/**
	 * A követési szám törlése (a küldemény törlésekor).
	 */
	public function clearTrackingNumber(int $order_id): void {
		try {
			$order = new \Order($order_id);
			$id_order_carrier = \Validate::isLoadedObject($order) ? (int)$order->getIdOrderCarrier() : 0;

			if ($id_order_carrier > 0) {
				$order_carrier = new \OrderCarrier($id_order_carrier);
				$order_carrier->tracking_number = '';
				$order_carrier->update();
			}
		} catch (\Throwable $e) {
			$this->csp->logger()->exception($e, sprintf('Order #%d: clear tracking number', $order_id));
		}
	}
}
