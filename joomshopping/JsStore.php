<?php
/**
 * The core on JoomShopping 4 (Joomla 3) and 5 (Joomla 4 to 6): orders are read with SQL, a new
 * status goes the way JoomShopping finishes a paid order (the order is "created", the coupon used,
 * the order e-mail sent, stock and history by its status model). Order statuses are ids already.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class CoinsPay_JsStore extends CoinsPay_JoomlaStore {

	const SCRIPT = 'pm_coinspay';

	/** Codes tried for the module's own statuses: the first free one is taken. */
	private static $codes = array('W', 'Q', 'K', 'H', 'J', 'M', 'N', 'V', 'Y', 'Z', 'G', 'L');

	/** @var array|null id → code, per request */
	private static $states;

	/** @var array id → plugin, per request */
	private static $plugins = array();

	public function cart() {
		return 'js';
	}

	public function shopName() {
		return 'JoomShopping';
	}

	public function languageFiles() {
		return array('files_coinspay_joomshopping', __DIR__);
	}

	public function shopVersion() {
		$cache = json_decode((string)CoinsPay_JoomlaDb::value('SELECT manifest_cache FROM #__extensions WHERE type = \'component\' AND element = \'com_jshopping\''), true);
		return isset($cache['version']) ? (string)$cache['version'] : '?';
	}

	/** JoomShopping 5 is namespaced; 4 has the classes of Joomla 3 style. */
	public static function isJs5() {
		return is_dir(JPATH_SITE . '/components/com_jshopping/Lib');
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
			$row = $methodId > 0 ? CoinsPay_JoomlaDb::query('SELECT payment_params FROM `' . CoinsPay_JoomlaDb::prefix() . 'jshopping_payment_method` WHERE payment_id = ' . $methodId . ' AND (scriptname = \'' . self::SCRIPT . '\' OR payment_class = \'' . self::SCRIPT . '\')') : array();
			self::$plugins[$methodId] = $row ? new CoinsPay_Plugin(new self($methodId, self::parseParams($row[0]['payment_params']))) : null;
		}
		return self::$plugins[$methodId];
	}

	public static function forget() {
		self::$plugins = array();
	}

	/** All payment methods with CoinsPay, published or not: their invoices are still polled. */
	public static function methods() {
		$ids = array();
		foreach (CoinsPay_JoomlaDb::query('SELECT payment_id FROM `' . CoinsPay_JoomlaDb::prefix() . 'jshopping_payment_method` WHERE scriptname = \'' . self::SCRIPT . '\' OR payment_class = \'' . self::SCRIPT . '\' ORDER BY payment_id') as $row) {
			$ids[] = (int)$row['payment_id'];
		}
		return $ids;
	}

	/**
	 * payment_params of JoomShopping: JSON (5) or key=value lines (4).
	 *
	 * @param string $raw
	 * @return array
	 */
	public static function parseParams($raw) {
		$raw = trim((string)$raw);
		if ($raw === '') {
			return array();
		}
		if ($raw[0] === '{' || $raw[0] === '[') {
			$data = json_decode($raw, true);
			return is_array($data) ? $data : array();
		}
		$params = array();
		foreach (explode("\n", $raw) as $line) {
			$eq = strpos($line, '=');
			if ($eq) {
				$params[trim(substr($line, 0, $eq))] = trim(substr($line, $eq + 1));
			}
		}
		return $params;
	}

	/** Loads JoomShopping where Joomla runs without it (the scheduler). */
	public static function bootJs() {
		if (class_exists('JSFactory')) {
			return;
		}
		if (self::isJs5()) {
			require_once JPATH_SITE . '/components/com_jshopping/bootstrap.php';
		} else {
			require_once JPATH_SITE . '/components/com_jshopping/lib/factory.php';
			require_once JPATH_SITE . '/components/com_jshopping/lib/functions.php';
		}
	}

	private static function jsTable($name) {
		return self::isJs5() ? JSFactory::getTable($name) : JSFactory::getTable($name, 'jshop');
	}

	private static function model($name) {
		return self::isJs5() ? JSFactory::getModel($name, 'Site') : JSFactory::getModel($name, 'jshop');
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
			'payment' => $this->idOf('O') ?: $this->idOf('C'),
			'canceled' => $this->idOf('X'),
		);
		return array($states, array_filter(array($this->idOf('X'))));
	}

	public function statuses() {
		$column = $this->nameColumn();
		$list = array();
		foreach ($this->query('SELECT status_id, status_code, `' . $column . '` AS name FROM `' . $this->prefix() . 'jshopping_order_status` ORDER BY status_id') as $row) {
			$list[(int)$row['status_id']] = (string)$row['name'] !== '' ? (string)$row['name'] : (string)$row['status_code'];
		}
		return $list;
	}

	public function defaultCurrency() {
		$p = $this->prefix();
		if (self::isJs5()) {
			$main = (int)CoinsPay_JoomlaDb::value('SELECT value FROM `' . $p . 'jshopping_configs` WHERE `key` = \'mainCurrency\' LIMIT 1');
		} else {
			$main = (int)CoinsPay_JoomlaDb::value('SELECT mainCurrency FROM `' . $p . 'jshopping_config` LIMIT 1');
		}
		return strtoupper((string)CoinsPay_JoomlaDb::value('SELECT currency_code_iso FROM `' . $p . 'jshopping_currencies` WHERE currency_id = ' . ($main ?: 1)));
	}

	public function statusExists($statusId) {
		$states = $this->states();
		return isset($states[(int)$statusId]);
	}

	public function order($orderId) {
		$p = $this->prefix();
		$rows = $this->query('SELECT order_id, order_number, order_status, order_total, currency_code_iso, currency_exchange, payment_method_id, order_created, order_hash
			FROM `' . $p . 'jshopping_orders` WHERE order_id = ' . (int)$orderId);
		if (!$rows) {
			return null;
		}
		$o = $rows[0];
		$total = (float)$o['order_total'];
		$exchange = (float)$o['currency_exchange'];
		$items = array();
		foreach ($this->query('SELECT product_name, product_quantity FROM `' . $p . 'jshopping_order_item` WHERE order_id = ' . (int)$orderId . ' ORDER BY order_item_id') as $item) {
			$items[] = array('name' => strip_tags((string)$item['product_name']), 'quantity' => (int)$item['product_quantity']);
		}
		return array(
			'id' => (int)$o['order_id'],
			'reference' => (string)$o['order_number'],
			'status_id' => (int)$o['order_status'],
			'total' => $total,
			// Prices in the order currency are the shop's ones times the rate kept with the order.
			'default_total' => $exchange > 0 ? $total / $exchange : $total,
			'currency_code' => strtoupper((string)$o['currency_code_iso']),
			'ours' => (int)$o['payment_method_id'] === $this->methodId,
			'items' => $items,
			'created' => (int)$o['order_created'] === 1,
			'hash' => (string)$o['order_hash'],
		);
	}

	/**
	 * The first status after the buyer placed the order also finishes the order as JoomShopping
	 * does after a payment (order_created, coupon, order e-mail); later ones go through its status
	 * model (stock, history, the e-mail of the status). A comment alone is a history row.
	 */
	public function addHistory($orderId, $statusId, $comment) {
		self::bootJs();
		$states = $this->states();
		$current = $this->order($orderId);
		if (!$current || !isset($states[(int)$statusId])) {
			throw new RuntimeException('order ' . (int)$orderId . ' or status ' . (int)$statusId . ' not found');
		}
		$statusId = (int)$statusId;
		$order = self::jsTable('order');
		$order->load((int)$orderId);
		if ($statusId === $current['status_id'] && $current['created']) {
			self::saveHistory($order, $comment);
			return $statusId;
		}
		$config = JSFactory::getConfig();
		$noCreate = isset($config->payment_status_no_create_order) ? (array)$config->payment_status_no_create_order : array();
		$checkout = self::model('checkout');
		if (!$current['created'] && !in_array($statusId, array_map('intval', $noCreate), true)) {
			$order->order_created = 1;
			$order->order_status = $statusId;
			self::model('checkoutorder')->couponFinished($order);
			$order->store();
			if (!empty($config->send_order_email)) {
				$checkout->sendOrderEmail((int)$orderId);
			}
			$this->changeStatus((int)$orderId, $statusId, false, $comment);
		} else {
			$noMail = isset($config->payment_status_no_send_mail_status) ? array_map('intval', (array)$config->payment_status_no_send_mail_status) : array();
			$this->changeStatus((int)$orderId, $statusId, $current['created'] && !in_array($statusId, $noMail, true), $comment);
		}
		$after = $this->order($orderId);
		return $after ? (int)$after['status_id'] : $statusId;
	}

	/** The status model of JoomShopping: stock, the history row with the comment, the e-mail. */
	private function changeStatus($orderId, $statusId, $notify, $comment) {
		$model = self::model('orderChangeStatus');
		$model->setData($orderId, $statusId, $notify ? 1 : 0, $statusId, $notify ? 1 : 0, $comment, 0);
		$model->store();
	}

	private static function saveHistory($order, $comment) {
		if (self::isJs5()) {
			$order->saveOrderHistory(0, $comment, 0);
		} else {
			$order->saveOrderHistory(0, $comment);
		}
	}

	/** The transaction of the order is the paid invoice (shown in the order). */
	public function paid($orderId, $invoiceId) {
		$this->query('UPDATE `' . $this->prefix() . 'jshopping_orders` SET transaction = \'' . $this->escape($invoiceId) . '\' WHERE order_id = ' . (int)$orderId);
	}

	/** The step 7 address of the method: JoomShopping finds the method by its class. */
	private function step7($act) {
		$class = (string)CoinsPay_JoomlaDb::value('SELECT payment_class FROM `' . $this->prefix() . 'jshopping_payment_method` WHERE payment_id = ' . $this->methodId);
		return $this->siteUrl() . 'index.php?option=com_jshopping&controller=checkout&task=step7&act=' . $act . '&js_paymentclass=' . rawurlencode($class !== '' ? $class : self::SCRIPT) . '&no_lang=1&cps=' . $this->methodId;
	}

	public function returnUrl($orderId, $token) {
		return $this->step7('return') . '&cpo=' . (int)$orderId . '&cpt=' . rawurlencode($token);
	}

	public function webhookUrl() {
		return $this->step7('notify');
	}

	public function cronUrl($key) {
		return $this->webhookUrl() . '&key=' . rawurlencode($key);
	}

	public function testBuyerUrl($value) {
		return $this->webhookUrl() . '&test=' . rawurlencode($value);
	}

	public function orderAdminUrl($orderId) {
		return $this->siteUrl() . 'administrator/index.php?option=com_jshopping&controller=orders&task=show&order_id=' . (int)$orderId;
	}

	/** Tables of the module and its two order statuses. */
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
	 * The module's statuses "Awaiting crypto payment" and "Crypto payment review", named in every
	 * language of the status table (Russian where it has a column for it), remembered by id.
	 *
	 * @param bool $create
	 * @return array kind → id
	 */
	public function ownStatuses($create = false) {
		$own = array();
		$p = $this->prefix();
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
			$en = $this->textIn('en-GB');
			$id = (int)CoinsPay_JoomlaDb::value('SELECT status_id FROM `' . $p . 'jshopping_order_status` WHERE `name_en-GB` = \'' . $this->escape($en->t('status_' . $kind)) . '\' ORDER BY status_id LIMIT 1');
			if ($id) {
				$this->query('REPLACE INTO `' . $this->table('kv') . '` SET k = \'status_' . $kind . '\', v = \'' . $id . '\', updated = ' . time());
				$own[$kind] = $id;
				continue;
			}
			$code = '';
			foreach (self::$codes as $candidate) {
				if (!in_array($candidate, $this->states(), true)) {
					$code = $candidate;
					break;
				}
			}
			if ($code === '') {
				continue;
			}
			$set = array('status_code = \'' . $code . '\'');
			$en = $this->textIn('en-GB');
			$ru = $this->textIn('ru-RU');
			foreach ($this->query('SHOW COLUMNS FROM `' . $p . 'jshopping_order_status`') as $column) {
				if (strpos($column['Field'], 'name_') === 0) {
					$text = stripos($column['Field'], 'name_ru') === 0 ? $ru : $en;
					$set[] = '`' . $column['Field'] . '` = \'' . $this->escape($text->t('status_' . $kind)) . '\'';
				} elseif ($column['Field'] === 'ordering') {
					// JoomShopping 5 orders the statuses; 4 has no such column.
					$set[] = 'ordering = ' . ((int)CoinsPay_JoomlaDb::value('SELECT MAX(ordering) FROM `' . $p . 'jshopping_order_status`') + 1);
				}
			}
			$this->query('INSERT INTO `' . $p . 'jshopping_order_status` SET ' . implode(', ', $set));
			self::$states = null;
			$id = $this->idOf($code);
			if ($id) {
				$this->query('REPLACE INTO `' . $this->table('kv') . '` SET k = \'status_' . $kind . '\', v = \'' . $id . '\', updated = ' . time());
				$own[$kind] = $id;
			}
		}
		return $own;
	}

	/** Column of the status names in the admin's language, en-GB when the table has none. */
	private function nameColumn() {
		$tag = \Joomla\CMS\Factory::getLanguage()->getTag();
		$columns = array();
		foreach ($this->query('SHOW COLUMNS FROM `' . $this->prefix() . 'jshopping_order_status`') as $column) {
			$columns[] = $column['Field'];
		}
		return in_array('name_' . $tag, $columns, true) ? 'name_' . $tag : 'name_en-GB';
	}

	/** @return array id → code */
	private function states() {
		if (self::$states === null) {
			self::$states = array();
			foreach ($this->query('SELECT status_id, status_code FROM `' . $this->prefix() . 'jshopping_order_status`') as $row) {
				self::$states[(int)$row['status_id']] = (string)$row['status_code'];
			}
		}
		return self::$states;
	}

	private function idOf($code) {
		$id = array_search((string)$code, $this->states(), true);
		return $id === false ? 0 : (int)$id;
	}
}
