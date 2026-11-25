<?php
/**
 * CoinsPay for HikaShop: crypto payments through the CoinsPay payment page.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/core/loader.php';
require_once __DIR__ . '/HikaStore.php';

use Joomla\CMS\Factory;

class plgHikashoppaymentCoinspay extends hikashopPaymentPlugin {

	public $multiple = true;

	public $name = 'coinspay';

	public $doc_form = 'coinspay';

	public $pluginConfig = array();

	public function __construct(&$subject, $config) {
		parent::__construct($subject, $config);
		$this->pluginConfig = self::configFields();
	}

	/**
	 * The settings of a method for HikaShop: [label, type] with the types of the module drawn by
	 * pluginConfigDisplay(); titles and their help are HikaShop's own "title" rows.
	 */
	private static function configFields() {
		$config = array();
		foreach (CoinsPay_JoomlaFields::definitions(self::adminText()) as $key => $field) {
			$row = array($field['label'], $field['kind'] === 'title' ? 'title' : 'coinspay_' . $field['kind']);
			if (!empty($field['help'])) {
				$row['tooltip'] = $field['help'];
			}
			$config[$key] = $row;
		}
		return $config;
	}

	/** Texts in the language of the page: the admin's own in the administrator. */
	private static function adminText() {
		$store = new CoinsPay_HikaStore(0, array());
		return $store->text(true);
	}

	/** The fields of the module, drawn by HikaShop through this method. */
	public function pluginConfigDisplay($fieldType, $data, $type, $paramsType, $key, $element, $options = array()) {
		$methodId = is_object($element) && !empty($element->payment_id) ? (int)$element->payment_id : 0;
		$plugin = $methodId ? CoinsPay_HikaStore::plugin($methodId) : null;
		if ($fieldType === 'coinspay_panel') {
			if (!$plugin) {
				$panel = new CoinsPay_JoomlaPanel(new CoinsPay_Plugin(new CoinsPay_HikaStore(0, array())));
				return $panel->render(false);
			}
			try {
				$plugin->store->install();
			} catch (Throwable $ex) {
				$plugin->store->log('install on the settings page: ' . $ex->getMessage(), true);
			}
			$panel = new CoinsPay_JoomlaPanel($plugin);
			return $panel->render(true);
		}
		$t = self::adminText();
		$fields = CoinsPay_JoomlaFields::definitions($t);
		if (!isset($fields[$key])) {
			return '';
		}
		$params = is_object($element) && isset($element->$paramsType) ? (array)$element->$paramsType : array();
		$store = $plugin ? $plugin->store : new CoinsPay_HikaStore(0, array());
		return CoinsPay_JoomlaFields::control($fields[$key], $key, 'data[' . $type . '][' . $paramsType . '][' . $key . ']', 'data_' . $type . '_' . $paramsType . '_' . $key,
			isset($params[$key]) ? $params[$key] : null, $store, $t);
	}

	public function onPaymentConfiguration(&$element) {
		parent::onPaymentConfiguration($element);
		$this->pluginConfig = self::configFields();
	}

	/**
	 * Flags as 1/0, minutes in range; a key in another format or an API address without https
	 * is not saved (HikaShop saves whatever this returns, so the value saved before stays and the
	 * admin reads why); the tables and statuses exist.
	 */
	public function onPaymentConfigurationSave(&$element) {
		if (empty($element->payment_params) || !is_object($element->payment_params)) {
			return true;
		}
		$saved = array();
		if (!empty($element->payment_id)) {
			$row = CoinsPay_JoomlaDb::query('SELECT payment_params FROM `' . CoinsPay_JoomlaDb::prefix() . 'hikashop_payment` WHERE payment_id = ' . (int)$element->payment_id);
			$saved = $row ? CoinsPay_HikaStore::parseParams($row[0]['payment_params']) : array();
		}
		list($params, $errors) = CoinsPay_JoomlaFields::guard(CoinsPay_JoomlaFields::clean((array)$element->payment_params), $saved, self::adminText());
		foreach ($errors as $error) {
			Factory::getApplication()->enqueueMessage($error, 'error');
		}
		$element->payment_params = (object)$params;
		try {
			$store = new CoinsPay_HikaStore(0, array());
			$store->install();
		} catch (Throwable $e) {
			Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'error');
		}
		CoinsPay_HikaStore::forget();
		return true;
	}

	public function getPaymentDefaultValues(&$element) {
		$t = self::adminText();
		$element->payment_name = $t->t('catalog_title');
		$element->payment_description = $t->t('catalog_name');
		$element->payment_images = '';
		$store = new CoinsPay_HikaStore(0, array());
		try {
			$store->install();
		} catch (Throwable $e) {
			$store->log('install with the defaults: ' . $e->getMessage(), true);
		}
		foreach ($store->defaults() as $key => $value) {
			$element->payment_params->$key = $value;
		}
		$element->payment_params->api_url = '';
	}

	/** The method shows when its key is set and CoinsPay takes the currency; with a test key, only to the test buyer. */
	public function checkPaymentDisplay(&$method, &$order) {
		$plugin = CoinsPay_HikaStore::plugin($method->payment_id);
		if (!$plugin) {
			return false;
		}
		$currency = '';
		if (!empty($order->total->prices[0]->price_currency_id)) {
			$null = null;
			$currencies = hikashop_get('class.currency')->getCurrencies((int)$order->total->prices[0]->price_currency_id, $null);
			$first = is_array($currencies) ? reset($currencies) : null;
			$currency = $first && !empty($first->currency_code) ? (string)$first->currency_code : '';
		}
		return $plugin->available($currency !== '' ? $currency : $plugin->store->defaultCurrency(), CoinsPay_JoomlaFront::isTestBuyer($plugin));
	}

	public function onBeforeOrderCreate(&$order, &$do) {
		if (parent::onBeforeOrderCreate($order, $do) === true) {
			return true;
		}
		$plugin = CoinsPay_HikaStore::plugin(isset($order->order_payment_id) ? $order->order_payment_id : 0);
		if (!$plugin || !$plugin->settings->configured()) {
			$this->app->enqueueMessage(self::adminText()->t('error_failed'), 'error');
			$do = false;
		}
	}

	/**
	 * The order is placed: it gets the status of "created", an invoice, and the buyer goes to the
	 * payment page.
	 */
	public function onAfterOrderConfirm(&$order, &$methods, $method_id) {
		parent::onAfterOrderConfirm($order, $methods, $method_id);
		$plugin = CoinsPay_HikaStore::plugin($method_id);
		if (!$plugin) {
			return false;
		}
		$store = $plugin->store;
		$buyer = $plugin->buyerText();
		$orderId = (int)$order->order_id;
		try {
			$invoice = CoinsPay_JoomlaFront::placeOrder($plugin, $orderId, CoinsPay_JoomlaFront::isTestBuyer($plugin));
		} catch (CoinsPay_ApiError $e) {
			$store->log(sprintf('order %d: invoice not created: %s', $orderId, $e->summary()), true);
			$this->app->enqueueMessage(CoinsPay_Payment::errorMessage($e, $buyer), 'error');
			return false;
		} catch (Throwable $e) {
			$store->log(sprintf('order %d: invoice not created: %s', $orderId, $e->getMessage()), true);
			$this->app->enqueueMessage($buyer->t('error_failed'), 'error');
			return false;
		}
		if (CoinsPay_Util::value($invoice, 'status') === 'paid') {
			$this->app->redirect($store->returnUrl($orderId, $plugin->tokens->returnToken($orderId)));
		}
		$this->app->redirect($plugin->payUrl($invoice));
		return true;
	}

	/**
	 * The shop cancelled an order paid with the module (in the administrator, by a mass action,
	 * by another extension): its open invoice is cancelled in CoinsPay at once, so the buyer
	 * cannot pay it, even where no scheduler runs the polling.
	 */
	public function onAfterOrderUpdate(&$order, &$send_email) {
		if (CoinsPay_HikaStore::$writing || empty($order->order_status) || empty($order->order_id)) {
			return;
		}
		$old = isset($order->old) && is_object($order->old) ? $order->old : new stdClass();
		$method = !empty($order->order_payment_method) ? $order->order_payment_method : (isset($old->order_payment_method) ? $old->order_payment_method : '');
		$methodId = !empty($order->order_payment_id) ? $order->order_payment_id : (isset($old->order_payment_id) ? $old->order_payment_id : 0);
		if ($method !== $this->name || (isset($old->order_status) && $old->order_status === $order->order_status)) {
			return;
		}
		try {
			$plugin = CoinsPay_HikaStore::plugin($methodId);
			$now = $plugin ? $plugin->store->order((int)$order->order_id) : null;
			if ($now && in_array((int)$now['status_id'], $plugin->settings->cancelStatuses(), true)) {
				CoinsPay_JoomlaFront::orderCancelled($plugin, (int)$order->order_id);
			}
		} catch (Throwable $e) {
			if (isset($plugin) && $plugin) {
				$plugin->store->log(sprintf('order %d: cancel of the invoice failed: %s', (int)$order->order_id, $e->getMessage()), true);
			}
		}
	}

	/**
	 * index.php?option=com_hikashop&ctrl=checkout&task=notify&notif_payment=coinspay&cps=<method>:
	 * the webhook (POST), the cron job (key=), the test buyer link (test=) and the buyer coming
	 * back from the payment page (cpo= & cpt=).
	 */
	public function onPaymentNotification(&$statuses) {
		$methodId = (int)CoinsPay_JoomlaFront::param('cps');
		$plugin = CoinsPay_HikaStore::plugin($methodId);
		$app = Factory::getApplication();
		if (!$plugin) {
			CoinsPay_JoomlaFront::answer(array(404, 'no such payment method'));
		}
		$cpo = CoinsPay_JoomlaFront::param('cpo');
		$cpt = CoinsPay_JoomlaFront::param('cpt');
		if ($cpo !== null && $cpt !== null && (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] === 'GET')) {
			$buyer = $plugin->buyerText();
			$orderId = (int)$cpo;
			$order = $orderId && $plugin->tokens->checkReturn($orderId, $cpt) ? $plugin->store->order($orderId) : null;
			if (!$order) {
				$app->enqueueMessage($buyer->t('error_order'), 'error');
				$app->redirect(\Joomla\CMS\Uri\Uri::root());
			}
			CoinsPay_JoomlaFront::refresh($plugin, $orderId);
			list($kind, $text) = CoinsPay_JoomlaFront::state($plugin, $orderId, $order['reference']);
			if ($kind === 'waiting') {
				$row = $plugin->repo->current($orderId);
				$app->redirect($plugin->payUrl(array('pay_url' => $row['pay_url'])));
			}
			$app->enqueueMessage($text, $kind === 'closed' ? 'warning' : 'message');
			$app->redirect($plugin->store->afterEndUrl($order));
		}
		CoinsPay_JoomlaFront::handle(
			$methodId,
			array('CoinsPay_HikaStore', 'plugin'),
			array('CoinsPay_HikaStore', 'methods'),
			\Joomla\CMS\Uri\Uri::root() . 'index.php?option=com_hikashop&ctrl=product&task=listing'
		);
		return true;
	}
}
