<?php
/**
 * The core on HikaShop 6 (Joomla 3 to 6): orders are read with SQL, statuses are set through the
 * payment plugin API of HikaShop (history, e-mails, stock as the shop is set up), settings come
 * from the payment method. Order statuses are namekeys in HikaShop (created, confirmed); the core
 * works with the ids of #__hikashop_orderstatus.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class CoinsPay_HikaStore extends CoinsPay_JoomlaStore {

	const ELEMENT = 'coinspay';

	/** @var array|null id → namekey, per request */
	private static $states;

	/** @var array id → plugin, per request */
	private static $plugins = array();

	/** @var bool The module is changing an order now (the shop's events of that change are its own). */
	public static $writing = false;

	public function cart() {
		return 'hika';
	}

	public function shopName() {
		return 'HikaShop';
	}

	public function languageFiles() {
		return array('plg_hikashoppayment_coinspay', __DIR__);
	}

	public function shopVersion() {
		$cache = json_decode((string)CoinsPay_JoomlaDb::value('SELECT manifest_cache FROM #__extensions WHERE type = \'component\' AND element = \'com_hikashop\''), true);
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
			$row = $methodId > 0 ? CoinsPay_JoomlaDb::query('SELECT payment_params FROM `' . CoinsPay_JoomlaDb::prefix() . 'hikashop_payment` WHERE payment_id = ' . $methodId . ' AND payment_type = \'' . self::ELEMENT . '\'') : array();
			self::$plugins[$methodId] = $row ? new CoinsPay_Plugin(new self($methodId, self::parseParams($row[0]['payment_params']))) : null;
		}
		return self::$plugins[$methodId];
	}

	/** Forgets the loaded methods: their settings were just saved. */
	public static function forget() {
		self::$plugins = array();
	}

	/** All payment methods with CoinsPay, published or not: their invoices are still polled. */
	public static function methods() {
		$ids = array();
		foreach (CoinsPay_JoomlaDb::query('SELECT payment_id FROM `' . CoinsPay_JoomlaDb::prefix() . 'hikashop_payment` WHERE payment_type = \'' . self::ELEMENT . '\' ORDER BY payment_id') as $row) {
			$ids[] = (int)$row['payment_id'];
		}
		return $ids;
	}

	/**
	 * payment_params of HikaShop: JSON (new methods) or a serialized object (old ones).
	 *
	 * @param string $raw
	 * @return array
	 */
	public static function parseParams($raw) {
		$raw = (string)$raw;
		if ($raw === '') {
			return array();
		}
		if ($raw[0] === '{') {
			$data = json_decode($raw, true);
			return is_array($data) ? $data : array();
		}
		$data = @unserialize($raw, array('allowed_classes' => array('stdClass')));
		if (!(is_array($data) || $data instanceof stdClass)) {
			return array();
		}
		$data = json_decode(json_encode($data), true);
		return is_array($data) ? $data : array();
	}

	/** Loads HikaShop where Joomla runs without it (the scheduler, the cron address). */
	public static function bootHika() {
		if (!function_exists('hikashop_get')) {
			$helper = JPATH_ADMINISTRATOR . '/components/com_hikashop/helpers/helper.php';
			if (!is_file($helper)) {
				throw new RuntimeException('HikaShop is not installed');
			}
			include_once $helper;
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
			'awaiting' => isset($own['awaiting']) ? $own['awaiting'] : $this->idOf('created'),
			'review' => isset($own['review']) ? $own['review'] : $this->idOf('pending'),
			'payment' => $this->idOf('confirmed'),
			'canceled' => $this->idOf('cancelled'),
		);
		return array($states, array_filter(array($this->idOf('cancelled'))));
	}

	public function statuses() {
		$list = array();
		foreach ($this->query('SELECT orderstatus_id, orderstatus_namekey, orderstatus_name FROM `' . $this->prefix() . 'hikashop_orderstatus` WHERE orderstatus_published = 1 ORDER BY orderstatus_ordering, orderstatus_id') as $row) {
			$name = (string)$row['orderstatus_name'];
			$key = 'ORDER_STATUS_' . strtoupper((string)$row['orderstatus_namekey']);
			$language = \Joomla\CMS\Factory::getLanguage();
			if ($language->hasKey($key)) {
				$name = \Joomla\CMS\Language\Text::_($key);
			} elseif ($name === '') {
				$name = (string)$row['orderstatus_namekey'];
			}
			$list[(int)$row['orderstatus_id']] = $name;
		}
		return $list;
	}

	public function defaultCurrency() {
		return $this->currencyCode($this->mainCurrencyId());
	}

	public function statusExists($statusId) {
		$states = $this->states();
		return isset($states[(int)$statusId]);
	}

	public function order($orderId) {
		$p = $this->prefix();
		$rows = $this->query('SELECT order_id, order_number, order_status, order_full_price, order_currency_id, order_payment_id, order_payment_method, order_token
			FROM `' . $p . 'hikashop_order` WHERE order_id = ' . (int)$orderId . ' AND order_type = \'sale\'');
		if (!$rows) {
			return null;
		}
		$o = $rows[0];
		$currencyId = (int)$o['order_currency_id'];
		$mainId = $this->mainCurrencyId();
		$total = (float)$o['order_full_price'];
		$defaultTotal = $total;
		if ($currencyId !== $mainId && $mainId > 0) {
			// Orders are kept in the currency of the buyer; the shop converts with its own rates.
			try {
				self::bootHika();
				$defaultTotal = (float)hikashop_get('class.currency')->convertUniquePrice($total, $currencyId, $mainId);
			} catch (Throwable $e) {
				$defaultTotal = 0.0;
			}
		}
		$items = array();
		foreach ($this->query('SELECT order_product_name, order_product_quantity FROM `' . $p . 'hikashop_order_product` WHERE order_id = ' . (int)$orderId . ' ORDER BY order_product_id') as $item) {
			$items[] = array('name' => strip_tags((string)$item['order_product_name']), 'quantity' => (int)$item['order_product_quantity']);
		}
		return array(
			'id' => (int)$o['order_id'],
			'reference' => (string)$o['order_number'],
			'status_id' => $this->idOf((string)$o['order_status']),
			'status_code' => (string)$o['order_status'],
			'total' => $total,
			'default_total' => $defaultTotal,
			'currency_code' => $this->currencyCode($currencyId),
			'ours' => $o['order_payment_method'] === self::ELEMENT && (int)$o['order_payment_id'] === $this->methodId,
			'items' => $items,
			'token' => (string)$o['order_token'],
		);
	}

	/**
	 * A new status goes through modifyOrder() of the payment plugin API of HikaShop (history,
	 * stock, e-mails); a comment alone is a history row with the same status. The buyer is told
	 * when the order is paid; the payment notification address of the shop gets every status the
	 * module sets for an invoice event, with its note.
	 */
	public function addHistory($orderId, $statusId, $comment) {
		self::bootHika();
		$states = $this->states();
		$order = $this->order($orderId);
		if (!$order || !isset($states[(int)$statusId])) {
			throw new RuntimeException('order ' . (int)$orderId . ' or status ' . (int)$statusId . ' not found');
		}
		$namekey = $states[(int)$statusId];
		$changes = $namekey !== $order['status_code'];
		$config = hikashop_config();
		$paid = array_map('trim', explode(',', (string)$config->get('invoice_order_statuses', 'confirmed,shipped')));
		$history = new stdClass();
		$history->notified = $changes && in_array($namekey, $paid, true) ? 1 : 0;
		$history->data = $comment;
		$history->type = 'payment';
		// The status the order gets when placed has no note: HikaShop has told the shop of the new order.
		$email = $changes && $comment !== '' ? $comment : null;
		$id = (int)$orderId;
		$payment = self::paymentPlugin();
		self::$writing = true;
		try {
			$payment->modifyOrder($id, $namekey, $history, $email);
		} finally {
			self::$writing = false;
		}
		$after = $this->order($orderId);
		return $after ? (int)$after['status_id'] : (int)$statusId;
	}

	/** The payment plugin of the module, for its modifyOrder() (there in every HikaShop version). */
	private static function paymentPlugin() {
		static $plugin = null;
		if ($plugin === null) {
			$plugin = hikashop_import('hikashoppayment', self::ELEMENT);
			if (!$plugin) {
				throw new RuntimeException('the CoinsPay payment plugin of HikaShop is not found');
			}
		}
		return $plugin;
	}

	/** HikaShop records the payment in the order history; nothing else to keep. */
	public function paid($orderId, $invoiceId) {
	}

	public function returnUrl($orderId, $token) {
		return $this->webhookUrl() . '&cpo=' . (int)$orderId . '&cpt=' . rawurlencode($token);
	}

	public function webhookUrl() {
		return $this->siteUrl() . 'index.php?option=com_hikashop&ctrl=checkout&task=notify&notif_payment=' . self::ELEMENT . '&tmpl=component&cps=' . $this->methodId;
	}

	public function cronUrl($key) {
		return $this->webhookUrl() . '&key=' . rawurlencode($key);
	}

	public function testBuyerUrl($value) {
		return $this->webhookUrl() . '&test=' . rawurlencode($value);
	}

	public function orderAdminUrl($orderId) {
		return $this->siteUrl() . 'administrator/index.php?option=com_hikashop&ctrl=order&task=edit&cid[]=' . (int)$orderId;
	}

	/** The "thank you" page of HikaShop for an order. */
	public function afterEndUrl($order) {
		return $this->siteUrl() . 'index.php?option=com_hikashop&ctrl=checkout&task=after_end&order_id=' . (int)$order['id']
			. ($order['token'] !== '' ? '&order_token=' . rawurlencode($order['token']) : '');
	}

	/**
	 * Tables of the module and, the first time, its two order statuses, with "Awaiting crypto
	 * payment" among the unpaid statuses of HikaShop (the buyer may pay the order from their
	 * account). Later the merchant's changes stay: a deleted status is not made again.
	 */
	public function install() {
		$repo = new CoinsPay_Repo($this);
		$repo->install();
		$this->ownStatuses(true);
		if ($repo->globalGet('unpaid_status') === null) {
			$own = $this->ownStatuses();
			if (isset($own['awaiting'])) {
				$this->addUnpaidStatus('coinspay_awaiting');
			}
			$repo->globalSet('unpaid_status', '1');
		}
	}

	public function uninstall() {
		$repo = new CoinsPay_Repo($this);
		$repo->uninstall();
	}

	/**
	 * The module's statuses "Awaiting crypto payment" and "Crypto payment review" (namekeys
	 * coinspay_awaiting and coinspay_review), made once with the order status class of HikaShop.
	 *
	 * @param bool $create Make the missing ones, unless they were made before (the merchant
	 *                     deleted them then).
	 * @return array kind → id
	 */
	public function ownStatuses($create = false) {
		$own = array();
		$repo = new CoinsPay_Repo($this);
		$made = false;
		if ($create) {
			try {
				$made = $repo->globalGet('statuses_made') !== null;
			} catch (Throwable $e) {
				$create = false;
			}
		}
		foreach (array('awaiting', 'review') as $kind) {
			$namekey = 'coinspay_' . $kind;
			$id = $this->idOf($namekey);
			if (!$id && $create && !$made) {
				self::bootHika();
				$t = $this->text(false);
				$status = new stdClass();
				$status->orderstatus_namekey = $namekey;
				$status->orderstatus_name = $t->t('status_' . $kind);
				$status->orderstatus_description = '';
				$status->orderstatus_published = 1;
				$status->orderstatus_ordering = (int)CoinsPay_JoomlaDb::value('SELECT MAX(orderstatus_ordering) FROM `' . $this->prefix() . 'hikashop_orderstatus`') + 1;
				$status->orderstatus_color = $kind === 'awaiting' ? '#f0ad4e' : '#d9534f';
				hikashop_get('class.orderstatus')->save($status);
				self::$states = null;
				$id = $this->idOf($namekey);
			}
			if ($id) {
				$own[$kind] = $id;
			}
		}
		if ($create && !$made) {
			$repo->globalSet('statuses_made', '1');
		}
		return $own;
	}

	/** Adds a status to "Unpaid order statuses" of the HikaShop configuration. */
	private function addUnpaidStatus($namekey) {
		self::bootHika();
		$config = hikashop_config();
		$unpaid = array_filter(array_map('trim', explode(',', (string)$config->get('order_unpaid_statuses', 'created'))), 'strlen');
		if (in_array($namekey, $unpaid, true)) {
			return;
		}
		$unpaid[] = $namekey;
		$values = array('order_unpaid_statuses' => implode(',', $unpaid));
		$config->save($values);
	}

	/** @return array id → namekey */
	private function states() {
		if (self::$states === null) {
			self::$states = array();
			foreach ($this->query('SELECT orderstatus_id, orderstatus_namekey FROM `' . $this->prefix() . 'hikashop_orderstatus`') as $row) {
				self::$states[(int)$row['orderstatus_id']] = (string)$row['orderstatus_namekey'];
			}
		}
		return self::$states;
	}

	private function idOf($namekey) {
		$id = array_search((string)$namekey, $this->states(), true);
		return $id === false ? 0 : (int)$id;
	}

	private function mainCurrencyId() {
		return (int)CoinsPay_JoomlaDb::value('SELECT config_value FROM `' . $this->prefix() . 'hikashop_config` WHERE config_namekey = \'main_currency\'');
	}

	private function currencyCode($id) {
		static $codes = array();
		if (!isset($codes[$id])) {
			$codes[$id] = strtoupper((string)CoinsPay_JoomlaDb::value('SELECT currency_code FROM `' . $this->prefix() . 'hikashop_currency` WHERE currency_id = ' . (int)$id));
		}
		return $codes[$id];
	}
}
