<?php
/**
 * The core on VirtueMart 3.8 to 5: orders are read with SQL, statuses are set by the orders
 * model of VirtueMart (stock, e-mails, invoices as the shop is set up), settings come from the
 * payment method. Order statuses are codes in VirtueMart (P, C, X); the core works with the ids
 * of #__virtuemart_orderstates.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;

class CoinsPay_VmStore extends CoinsPay_JoomlaStore {

	const ELEMENT = 'coinspay';

	/** Codes tried for the module's own statuses: the first free one is taken. */
	private static $codes = array('W', 'Q', 'K', 'H', 'J', 'M', 'N', 'V', 'Y', 'Z', 'G', 'L');

	/** @var array|null id → code, per request */
	private static $states;

	/** @var array id → plugin, per request */
	private static $plugins = array();

	public function cart() {
		return 'vm';
	}

	public function shopName() {
		return 'VirtueMart';
	}

	public function languageFiles() {
		return array('plg_vmpayment_coinspay', __DIR__);
	}

	public function shopVersion() {
		if (class_exists('vmVersion', false) && isset(vmVersion::$RELEASE)) {
			return (string)vmVersion::$RELEASE;
		}
		$cache = json_decode((string)CoinsPay_JoomlaDb::value('SELECT manifest_cache FROM #__extensions WHERE type = \'component\' AND element = \'com_virtuemart\''), true);
		return isset($cache['version']) ? (string)$cache['version'] : '?';
	}

	/**
	 * The plugin of a payment method that uses CoinsPay, or null.
	 *
	 * @param int $methodId
	 * @return CoinsPay_Plugin|null
	 */
	public static function plugin($methodId) {
		$methodId = (int)$methodId;
		if (!array_key_exists($methodId, self::$plugins)) {
			$row = $methodId > 0 ? CoinsPay_JoomlaDb::query('SELECT payment_params FROM `' . CoinsPay_JoomlaDb::prefix() . 'virtuemart_paymentmethods` WHERE virtuemart_paymentmethod_id = ' . $methodId . ' AND payment_element = \'' . self::ELEMENT . '\'') : array();
			self::$plugins[$methodId] = $row ? new CoinsPay_Plugin(new self($methodId, self::parseParams($row[0]['payment_params']))) : null;
		}
		return self::$plugins[$methodId];
	}

	/** All payment methods with CoinsPay, published or not: their invoices are still polled. */
	public static function methods() {
		$ids = array();
		foreach (CoinsPay_JoomlaDb::query('SELECT virtuemart_paymentmethod_id FROM `' . CoinsPay_JoomlaDb::prefix() . 'virtuemart_paymentmethods` WHERE payment_element = \'' . self::ELEMENT . '\' ORDER BY virtuemart_paymentmethod_id') as $row) {
			$ids[] = (int)$row['virtuemart_paymentmethod_id'];
		}
		return $ids;
	}

	/**
	 * payment_params of VirtueMart: key="json value"|key2=…
	 *
	 * @param string $raw
	 * @return array
	 */
	public static function parseParams($raw) {
		$params = array();
		foreach (explode('|', (string)$raw) as $item) {
			$eq = strpos($item, '=');
			if ($eq === false) {
				continue;
			}
			$value = json_decode(substr($item, $eq + 1), true);
			$params[substr($item, 0, $eq)] = $value;
		}
		return $params;
	}

	/** Loads VirtueMart where Joomla runs without it (the scheduler, the cron address). */
	public static function bootVm() {
		if (!class_exists('VmConfig')) {
			$config = JPATH_ADMINISTRATOR . '/components/com_virtuemart/helpers/config.php';
			if (!is_file($config)) {
				throw new RuntimeException('VirtueMart is not installed');
			}
			require_once $config;
		}
		VmConfig::loadConfig();
		if (class_exists('vmLanguage')) {
			vmLanguage::loadJLang('com_virtuemart_orders', true);
		}
	}

	public function setting($key) {
		if ($key === 'cancel_statuses' && isset($this->params[$key]) && is_array($this->params[$key])) {
			return implode(',', $this->params[$key]);
		}
		return parent::setting($key);
	}

	protected function defaultStates() {
		$own = $this->ownStatuses();
		$states = array(
			'awaiting' => isset($own['awaiting']) ? $own['awaiting'] : $this->idOf('P'),
			'review' => isset($own['review']) ? $own['review'] : $this->idOf('P'),
			'payment' => $this->idOf('C'),
			'canceled' => $this->idOf('X'),
		);
		return array($states, array_filter(array($this->idOf('X'), $this->idOf('D'))));
	}

	public function statuses() {
		$list = array();
		foreach ($this->query('SELECT virtuemart_orderstate_id, order_status_name FROM `' . $this->prefix() . 'virtuemart_orderstates` WHERE published = 1 ORDER BY ordering, virtuemart_orderstate_id') as $row) {
			$name = (string)$row['order_status_name'];
			if (class_exists('vmText')) {
				$name = vmText::_($name);
			}
			$list[(int)$row['virtuemart_orderstate_id']] = $name;
		}
		return $list;
	}

	public function defaultCurrency() {
		return (string)CoinsPay_JoomlaDb::value('SELECT c.currency_code_3 FROM `' . $this->prefix() . 'virtuemart_vendors` v JOIN `' . $this->prefix() . 'virtuemart_currencies` c ON c.virtuemart_currency_id = v.vendor_currency ORDER BY v.virtuemart_vendor_id LIMIT 1');
	}

	public function statusExists($statusId) {
		$states = $this->states();
		return isset($states[(int)$statusId]);
	}

	public function order($orderId) {
		$p = $this->prefix();
		$rows = $this->query('SELECT o.virtuemart_order_id, o.order_number, o.order_status, o.order_total, o.order_currency, o.user_currency_id, o.user_currency_rate, o.virtuemart_paymentmethod_id, o.order_pass
			FROM `' . $p . 'virtuemart_orders` o WHERE o.virtuemart_order_id = ' . (int)$orderId);
		if (!$rows) {
			return null;
		}
		$o = $rows[0];
		$vendorCurrency = $this->currencyCode((int)$o['order_currency']);
		$rate = (float)$o['user_currency_rate'];
		// Without a rate the total is known in the vendor currency only.
		$buyerCurrency = (int)$o['user_currency_id'] && $rate > 0 ? $this->currencyCode((int)$o['user_currency_id']) : $vendorCurrency;
		// The buyer saw the prices in the shop currency they picked: the total in it is the total
		// in the vendor currency times the rate VirtueMart stored with the order.
		$total = $buyerCurrency === $vendorCurrency || $rate <= 0 ? (float)$o['order_total'] : (float)$o['order_total'] * $rate;
		$items = array();
		foreach ($this->query('SELECT order_item_name, product_quantity FROM `' . $p . 'virtuemart_order_items` WHERE virtuemart_order_id = ' . (int)$orderId . ' ORDER BY virtuemart_order_item_id') as $item) {
			$items[] = array('name' => strip_tags((string)$item['order_item_name']), 'quantity' => (int)$item['product_quantity']);
		}
		return array(
			'id' => (int)$o['virtuemart_order_id'],
			'reference' => (string)$o['order_number'],
			'status_id' => $this->idOf((string)$o['order_status']),
			'status_code' => (string)$o['order_status'],
			'total' => $total,
			'default_total' => (float)$o['order_total'],
			'currency_code' => $buyerCurrency !== '' ? $buyerCurrency : $vendorCurrency,
			'ours' => (int)$o['virtuemart_paymentmethod_id'] === $this->methodId,
			'items' => $items,
			'pass' => (string)$o['order_pass'],
		);
	}

	/**
	 * A new status goes through the orders model of VirtueMart, so stock, coupons, invoices and
	 * e-mails follow the settings of the shop; a comment alone is a row of the order history.
	 */
	public function addHistory($orderId, $statusId, $comment) {
		self::bootVm();
		$states = $this->states();
		$order = $this->order($orderId);
		if (!$order || !isset($states[(int)$statusId])) {
			throw new RuntimeException('order ' . (int)$orderId . ' or status ' . (int)$statusId . ' not found');
		}
		$code = $states[(int)$statusId];
		$model = VmModel::getModel('orders');
		if ($code === $order['status_code']) {
			$model->_updateOrderHist((int)$orderId, $code, 0, $comment);
		} else {
			self::quietRequest();
			if ($model->updateStatusForOneOrder((int)$orderId, array('order_status' => $code, 'comments' => $comment), true) === false) {
				// Another extension refused it: the event is tried again by the next webhook or poll.
				throw new RuntimeException('VirtueMart did not change the status of order ' . (int)$orderId . ' to ' . $code);
			}
		}
		$after = $this->order($orderId);
		return $after ? (int)$after['status_id'] : (int)$statusId;
	}

	/**
	 * updateStatusForOneOrder of VirtueMart takes an order edit of the administrator from the
	 * request (item_id, coupon_discount, order_shipment…) and recalculates the order with it. The
	 * module changes statuses in requests of buyers and of CoinsPay: none of that may come in.
	 */
	private static function quietRequest() {
		$keys = array('item_id', 'coupon_discount', 'order_shipment', 'order_shipment_tax', 'order_payment', 'order_payment_tax',
			'order_billTaxAmount', 'order_billDiscountAmount', 'calc_rules', 'order_status', 'customer_notified', 'comments',
			'virtuemart_order_id', 'order_total', 'order_subtotal');
		foreach ($keys as $key) {
			unset($_REQUEST[$key], $_POST[$key], $_GET[$key]);
			if (class_exists('vRequest') && method_exists('vRequest', 'setVar')) {
				vRequest::setVar($key, null);
			}
		}
	}

	/** The paid invoice goes to the payment record of the order (shown in the order). */
	public function paid($orderId, $invoiceId) {
		$this->query('UPDATE `' . $this->paymentTable() . '` SET coinspay_invoice = \'' . $this->escape($invoiceId) . '\', coinspay_paid = 1 WHERE virtuemart_order_id = ' . (int)$orderId);
	}

	public function returnUrl($orderId, $token) {
		$order = $this->order($orderId);
		return $this->siteUrl() . 'index.php?option=com_virtuemart&view=vmplg&task=pluginresponsereceived&pm=' . $this->methodId
			. '&on=' . rawurlencode($order ? $order['reference'] : '') . '&cpo=' . (int)$orderId . '&cpt=' . rawurlencode($token);
	}

	public function webhookUrl() {
		return $this->siteUrl() . 'index.php?option=com_virtuemart&view=vmplg&task=notify&tmpl=component&cps=' . $this->methodId;
	}

	public function cronUrl($key) {
		return $this->webhookUrl() . '&key=' . rawurlencode($key);
	}

	public function testBuyerUrl($value) {
		return $this->webhookUrl() . '&test=' . rawurlencode($value);
	}

	public function orderAdminUrl($orderId) {
		return $this->siteUrl() . 'administrator/index.php?option=com_virtuemart&view=orders&task=edit&virtuemart_order_id=' . (int)$orderId;
	}

	/** The payment table of the plugin in VirtueMart (one row per order). */
	public function paymentTable() {
		return $this->prefix() . 'virtuemart_payment_plg_' . self::ELEMENT;
	}

	/**
	 * Tables of the module and its two order statuses; run on install and when a method is saved.
	 */
	public function install() {
		$repo = new CoinsPay_Repo($this);
		$repo->install();
		$this->ownStatuses(true);
	}

	public function uninstall() {
		$repo = new CoinsPay_Repo($this);
		$repo->uninstall();
	}

	/**
	 * The module's statuses "Awaiting crypto payment" and "Needs review": made once, remembered
	 * by id; the shop may rename them.
	 *
	 * @param bool $create Make the missing ones.
	 * @return array kind → id
	 */
	public function ownStatuses($create = false) {
		$own = array();
		foreach (array('awaiting', 'review') as $kind) {
			try {
				$id = (int)CoinsPay_JoomlaDb::value('SELECT v FROM `' . $this->table('kv') . '` WHERE k = \'status_' . $kind . '\'');
			} catch (Throwable $e) {
				$id = 0;
			}
			if ($id && $this->statusExists($id)) {
				$own[$kind] = $id;
				continue;
			}
			if (!$create) {
				continue;
			}
			// Uninstall forgets the ids but leaves the statuses: an earlier install's one is taken again.
			$id = $this->statusNamed($kind);
			if (!$id) {
				$id = $this->createStatus($kind);
			}
			if ($id) {
				$this->query('REPLACE INTO `' . $this->table('kv') . '` SET k = \'status_' . $kind . '\', v = \'' . $id . '\', updated = ' . time());
				$own[$kind] = $id;
			}
		}
		return $own;
	}

	/** The module's status of an earlier install, by its name in English or Russian; 0 when none. */
	private function statusNamed($kind) {
		$names = array();
		foreach (array('en-GB', 'ru-RU') as $tag) {
			$text = $this->textIn($tag);
			$names[] = '\'' . $this->escape($text->t('status_' . $kind)) . '\'';
		}
		return (int)CoinsPay_JoomlaDb::value('SELECT virtuemart_orderstate_id FROM `' . $this->prefix() . 'virtuemart_orderstates` WHERE order_status_name IN (' . implode(', ', $names) . ') ORDER BY virtuemart_orderstate_id LIMIT 1');
	}

	private function createStatus($kind) {
		$states = $this->states();
		$code = '';
		foreach (self::$codes as $candidate) {
			if (!in_array($candidate, $states, true)) {
				$code = $candidate;
				break;
			}
		}
		if ($code === '') {
			return 0;
		}
		$t = $this->text(false);
		$name = $t->t($kind === 'awaiting' ? 'status_awaiting' : 'status_review');
		$color = $kind === 'awaiting' ? '#f0ad4e' : '#d9534f';
		$p = $this->prefix();
		$ordering = (int)CoinsPay_JoomlaDb::value('SELECT MAX(ordering) FROM `' . $p . 'virtuemart_orderstates`') + 1;
		$columns = array();
		foreach ($this->query('SHOW COLUMNS FROM `' . $p . 'virtuemart_orderstates`') as $column) {
			$columns[] = $column['Field'];
		}
		$values = array(
			'virtuemart_vendor_id' => 1,
			'order_status_code' => $code,
			'order_status_name' => $name,
			'order_status_description' => '',
			'order_status_color' => $color,
			// Both hold the goods, as Pending does: the stock comes back when the order is cancelled.
			'order_stock_handle' => 'R',
			'ordering' => $ordering,
			'published' => 1,
		);
		$set = array();
		foreach ($values as $column => $value) {
			if (in_array($column, $columns, true)) {
				$set[] = '`' . $column . '` = ' . (is_int($value) ? $value : '\'' . $this->escape($value) . '\'');
			}
		}
		$this->query('INSERT INTO `' . $p . 'virtuemart_orderstates` SET ' . implode(', ', $set));
		self::$states = null;
		return $this->idOf($code);
	}

	/** @return array id → code */
	private function states() {
		if (self::$states === null) {
			self::$states = array();
			foreach ($this->query('SELECT virtuemart_orderstate_id, order_status_code FROM `' . $this->prefix() . 'virtuemart_orderstates`') as $row) {
				self::$states[(int)$row['virtuemart_orderstate_id']] = (string)$row['order_status_code'];
			}
		}
		return self::$states;
	}

	private function idOf($code) {
		$id = array_search((string)$code, $this->states(), true);
		return $id === false ? 0 : (int)$id;
	}

	private function currencyCode($id) {
		static $codes = array();
		if (!isset($codes[$id])) {
			$codes[$id] = strtoupper((string)CoinsPay_JoomlaDb::value('SELECT currency_code_3 FROM `' . $this->prefix() . 'virtuemart_currencies` WHERE virtuemart_currency_id = ' . (int)$id));
		}
		return $codes[$id];
	}
}
