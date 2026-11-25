<?php
/**
 * CoinsPay for VirtueMart: crypto payments through the CoinsPay payment page.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/core/loader.php';
require_once __DIR__ . '/VmStore.php';

use Joomla\CMS\Factory;

class plgVmPaymentCoinspay extends vmPSPlugin {

	public function __construct(&$subject, $config) {
		parent::__construct($subject, $config);
		$this->_loggable = true;
		$this->tableFields = array_keys($this->getTableSQLFields());
		$this->_tablepkey = 'id';
		$this->_tableId = 'id';
		$varsToPush = $this->getVarsToPush();
		$this->addVarsToPushCore($varsToPush, 1);
		$this->setConfigParameterable($this->_configTableFieldName, $varsToPush);
	}

	public function getVmPluginCreateTableSQL() {
		return $this->createTableSQL('Payment CoinsPay Table');
	}

	/** One row per order paid with the method: what VirtueMart shows in the order. */
	public function getTableSQLFields() {
		return array(
			'id' => 'int(1) UNSIGNED NOT NULL AUTO_INCREMENT',
			'virtuemart_order_id' => 'int(1) UNSIGNED',
			'order_number' => 'char(64)',
			'virtuemart_paymentmethod_id' => 'mediumint(1) UNSIGNED',
			'payment_name' => 'varchar(5000)',
			'payment_order_total' => 'decimal(15,5) NOT NULL DEFAULT \'0.00000\'',
			'payment_currency' => 'char(3)',
			'coinspay_invoice' => 'char(36) NOT NULL DEFAULT \'\'',
			'coinspay_paid' => 'tinyint(1) NOT NULL DEFAULT 0',
		);
	}

	/**
	 * The method is offered when its key is set, CoinsPay takes the currency, and — with a test
	 * key — only to the test buyer (unless the setting says otherwise).
	 */
	protected function checkConditions($cart, $method, $cart_prices) {
		$plugin = CoinsPay_VmStore::plugin($method->virtuemart_paymentmethod_id);
		if (!$plugin) {
			return false;
		}
		$currency = '';
		if (!empty($cart->pricesCurrency) && class_exists('shopFunctions')) {
			$currency = (string)shopFunctions::getCurrencyByID($cart->pricesCurrency, 'currency_code_3');
		}
		if (!$plugin->available($currency !== '' ? $currency : $plugin->store->defaultCurrency(), CoinsPay_JoomlaFront::isTestBuyer($plugin))) {
			return false;
		}
		return parent::checkConditions($cart, $method, $cart_prices);
	}

	/**
	 * The order is placed: it gets the status of "created", an invoice, and the buyer goes to
	 * the payment page. The cart stays until the buyer is back, as with other payment pages.
	 */
	public function plgVmConfirmedOrder($cart, $order) {
		if (!($method = $this->getVmPluginMethod($order['details']['BT']->virtuemart_paymentmethod_id))) {
			return null;
		}
		if (!$this->selectedThisElement($method->payment_element)) {
			return false;
		}
		$bt = $order['details']['BT'];
		$orderId = (int)$bt->virtuemart_order_id;
		$plugin = CoinsPay_VmStore::plugin($bt->virtuemart_paymentmethod_id);
		$app = Factory::getApplication();
		if (!$plugin) {
			return false;
		}
		$store = $plugin->store;
		$buyer = $plugin->buyerText();
		$testBuyer = CoinsPay_JoomlaFront::isTestBuyer($plugin);

		if (!$this->getDataByOrderId($orderId)) {
			$this->storePSPluginInternalData(array(
				'virtuemart_order_id' => $orderId,
				'order_number' => $bt->order_number,
				'virtuemart_paymentmethod_id' => (int)$bt->virtuemart_paymentmethod_id,
				'payment_name' => $this->renderPluginName($method),
				'payment_order_total' => $bt->order_total,
				'payment_currency' => $store->defaultCurrency(),
			));
		}
		try {
			$invoice = CoinsPay_JoomlaFront::placeOrder($plugin, $orderId, $testBuyer);
		} catch (CoinsPay_ApiError $e) {
			$store->log(sprintf('order %d: invoice not created: %s', $orderId, $e->summary()), true);
			$this->backToCart($cart, CoinsPay_Payment::errorMessage($e, $buyer));
			return false;
		} catch (Throwable $e) {
			$store->log(sprintf('order %d: invoice not created: %s', $orderId, $e->getMessage()), true);
			$this->backToCart($cart, $buyer->t('error_failed'));
			return false;
		}
		$cart->_confirmDone = false;
		$cart->_dataValidated = false;
		$cart->setCartIntoSession();
		if (CoinsPay_Util::value($invoice, 'status') === 'paid') {
			$app->redirect($store->returnUrl($orderId, $plugin->tokens->returnToken($orderId)));
		}
		$app->redirect($plugin->payUrl($invoice));
		return true;
	}

	/** The invoice could not be made: the buyer stays in the cart with the reason. */
	private function backToCart($cart, $message) {
		$cart->_confirmDone = false;
		$cart->_dataValidated = false;
		$cart->setCartIntoSession();
		$app = Factory::getApplication();
		$app->enqueueMessage($message, 'error');
		$app->redirect(\Joomla\CMS\Router\Route::_('index.php?option=com_virtuemart&view=cart', false));
	}

	/**
	 * Back from the payment page: the invoice is checked now, the buyer reads the state of the
	 * payment; the cart is emptied unless the invoice closed unpaid.
	 */
	public function plgVmOnPaymentResponseReceived(&$html, &$paymentResponse = null) {
		$methodId = (int)vRequest::getInt('pm', 0);
		if (!($method = $this->getVmPluginMethod($methodId)) || !$this->selectedThisElement($method->payment_element)) {
			return null;
		}
		$plugin = CoinsPay_VmStore::plugin($methodId);
		if (!$plugin) {
			return null;
		}
		$buyer = $plugin->buyerText();
		$orderId = (int)vRequest::getInt('cpo', 0);
		$order = $orderId && $plugin->tokens->checkReturn($orderId, (string)vRequest::getString('cpt', '')) ? $plugin->store->order($orderId) : null;
		if (!$order) {
			$html = '<div class="coinspay-return"><p>' . CoinsPay_JoomlaFront::e($buyer->t('error_order')) . '</p></div>';
			return false;
		}
		CoinsPay_JoomlaFront::refresh($plugin, $orderId);
		list($kind, $text) = CoinsPay_JoomlaFront::state($plugin, $orderId, $order['reference']);
		$html = '<div class="coinspay-return"><p>' . CoinsPay_JoomlaFront::e($text) . '</p>';
		if ($kind === 'waiting') {
			$row = $plugin->repo->current($orderId);
			$html .= '<p><a class="btn btn-primary" href="' . CoinsPay_JoomlaFront::e($plugin->payUrl(array('pay_url' => $row['pay_url']))) . '">' . CoinsPay_JoomlaFront::e($buyer->t('catalog_pay_again')) . '</a></p>';
		}
		$html .= '<p>' . CoinsPay_JoomlaFront::e($buyer->t('catalog_order_number', $order['reference'])) . '</p></div>';
		if ($kind === 'closed') {
			$paymentResponse = $buyer->t('catalog_return_closed_title');
			return true;
		}
		$cart = VirtueMartCart::getCart();
		$cart->emptyCart();
		return true;
	}

	/**
	 * The address of the module: index.php?option=com_virtuemart&view=vmplg&task=notify&cps=<method>
	 * takes the webhook (POST), the cron job (key=) and the test buyer link (test=).
	 */
	public function plgVmOnPaymentNotification(&$html) {
		$methodId = (int)vRequest::getInt('cps', 0);
		if (!$methodId || !CoinsPay_VmStore::plugin($methodId)) {
			return null;
		}
		CoinsPay_JoomlaFront::handle(
			$methodId,
			array('CoinsPay_VmStore', 'plugin'),
			array('CoinsPay_VmStore', 'methods'),
			\Joomla\CMS\Uri\Uri::root() . 'index.php?option=com_virtuemart&view=cart'
		);
		return true;
	}

	/** The invoices of the order in the order view of the administrator. */
	public function plgVmOnShowOrderBEPayment($virtuemart_order_id, $virtuemart_paymentmethod_id) {
		if (!$this->selectedThisByMethodId($virtuemart_paymentmethod_id)) {
			return null;
		}
		$plugin = CoinsPay_VmStore::plugin($virtuemart_paymentmethod_id);
		if (!$plugin) {
			return null;
		}
		$t = $plugin->text;
		$rows = $plugin->repo->forOrder($virtuemart_order_id);
		$html = '<table class="adminlist table"><thead><tr><th colspan="2">CoinsPay</th></tr></thead>';
		if (!$rows) {
			return $html . '<tr><td colspan="2">' . CoinsPay_JoomlaFront::e($t->t('admin_no_invoices')) . '</td></tr></table>';
		}
		foreach ($rows as $row) {
			$html .= '<tr><td>' . CoinsPay_JoomlaFront::e($t->t('admin_col_invoice') . ' ' . $row['number']) . ((int)$row['test'] ? ' (' . CoinsPay_JoomlaFront::e($t->t('admin_test_badge')) . ')' : '') . '</td><td>'
				. CoinsPay_JoomlaFront::e($row['amount'] . ' ' . $row['currency'] . ' — ' . $t->t('admin_invoice_' . $row['status'])) . ((int)$row['paid_applied'] ? ' ✓' : '') . '</td></tr>';
		}
		return $html . '</table>';
	}

	/** Saving the method creates the table of VirtueMart and the tables and statuses of the module. */
	public function plgVmOnStoreInstallPaymentPluginTable($jplugin_id) {
		$result = $this->onStoreInstallPluginTable($jplugin_id);
		if ($this->selectedThisByJPluginId($jplugin_id)) {
			try {
				$store = new CoinsPay_VmStore(0, array());
				$store->install();
			} catch (Throwable $e) {
				Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'error');
			}
		}
		return $result;
	}

	public function plgVmOnSelectCheckPayment(VirtueMartCart $cart, &$msg) {
		return $this->OnSelectCheck($cart);
	}

	public function plgVmDisplayListFEPayment(VirtueMartCart $cart, $selected, &$htmlIn) {
		return $this->displayListFE($cart, $selected, $htmlIn);
	}

	public function plgVmOnSelectedCalculatePricePayment(VirtueMartCart $cart, array &$cart_prices, &$cart_prices_name) {
		return $this->onSelectedCalculatePrice($cart, $cart_prices, $cart_prices_name);
	}

	public function plgVmOnCheckAutomaticSelectedPayment(VirtueMartCart $cart, array $cart_prices, &$paymentCounter) {
		return $this->onCheckAutomaticSelected($cart, $cart_prices, $paymentCounter);
	}

	public function plgVmOnShowOrderFEPayment($virtuemart_order_id, $virtuemart_paymentmethod_id, &$payment_name) {
		$this->onShowOrderFE($virtuemart_order_id, $virtuemart_paymentmethod_id, $payment_name);
	}

	public function plgVmonShowOrderPrintPayment($order_number, $method_id) {
		return $this->onShowOrderPrint($order_number, $method_id);
	}

	public function plgVmDeclarePluginParamsPaymentVM3(&$data) {
		return $this->declarePluginParams('payment', $data);
	}

	public function plgVmSetOnTablePluginParamsPayment($name, $id, &$table) {
		return $this->setOnTablePluginParams($name, $id, $table);
	}
}
