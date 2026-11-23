<?php
/**
 * CoinsPay for JoomShopping: crypto payments through the CoinsPay payment page.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/core/loader.php';
require_once __DIR__ . '/JsStore.php';

use Joomla\CMS\Factory;

class pm_coinspay extends PaymentRoot {

	/** Nothing to enter at checkout: the coin and the network are chosen on the payment page. */
	public function showPaymentForm($params, $pmconfigs) {
	}

	/**
	 * Step 3, the method is chosen: it is taken when its key is set and CoinsPay accepts the
	 * currency; with a test key, only from the test buyer. JoomShopping has no hook to hide a
	 * method, so the buyer reads why instead.
	 */
	public function checkPaymentInfo($params, $pmconfigs) {
		$class = isset($_POST['payment_method']) ? (string)$_POST['payment_method'] : CoinsPay_JsStore::SCRIPT;
		$methodId = (int)CoinsPay_JoomlaDb::value('SELECT payment_id FROM `' . CoinsPay_JoomlaDb::prefix() . 'jshopping_payment_method` WHERE payment_class = ' . CoinsPay_JoomlaDb::quote($class));
		$plugin = CoinsPay_JsStore::plugin($methodId);
		if (!$plugin) {
			return 1;
		}
		$config = class_exists('JSFactory') ? JSFactory::getConfig() : null;
		$currency = $config && !empty($config->currency_code_iso) ? (string)$config->currency_code_iso : $plugin->store->defaultCurrency();
		if ($plugin->available($currency, CoinsPay_JoomlaFront::isTestBuyer($plugin))) {
			return 1;
		}
		$buyer = $plugin->buyerText();
		$this->setErrorMessage($plugin->settings->configured() && !$plugin->settings->isTestMode() ? $buyer->t('error_currency') : $buyer->t('error_not_available'));
		return 0;
	}

	/**
	 * The settings of the method in the administrator of JoomShopping (pm_params[…]): the panel of
	 * the module, then the fields.
	 */
	public function showAdminFormParams($params) {
		$methodId = isset($_GET['payment_id']) ? (int)$_GET['payment_id'] : 0;
		$plugin = $methodId ? CoinsPay_JsStore::plugin($methodId) : null;
		$t = new CoinsPay_Text(CoinsPay_JoomlaStore::lang(Factory::getLanguage()->getTag()));
		$store = $plugin ? $plugin->store : new CoinsPay_JsStore(0, array());
		$params = is_array($params) ? $params : array();
		$commaList = !CoinsPay_JsStore::isJs5();
		$e = array('CoinsPay_JoomlaFront', 'e');
		$html = '<div class="col100"><fieldset class="adminform"><table class="admintable" width="100%">';
		foreach (CoinsPay_JoomlaFields::definitions($t) as $key => $field) {
			if ($field['kind'] === 'panel') {
				if ($plugin) {
					try {
						$plugin->store->install();
					} catch (Exception $ex) {
						$plugin->store->log('install on the settings page: ' . $ex->getMessage(), true);
					}
				}
				$panel = new CoinsPay_JoomlaPanel($plugin ? $plugin : new CoinsPay_Plugin($store));
				$html .= '<tr><td colspan="2">' . $panel->render((bool)$plugin) . '</td></tr>';
				continue;
			}
			if ($field['kind'] === 'title') {
				$html .= '<tr><td colspan="2"><h4 style="margin: 1.2em 0 .3em;">' . call_user_func($e, $field['label']) . '</h4>'
					. (!empty($field['help']) ? '<p class="muted text-muted">' . call_user_func($e, $field['help']) . '</p>' : '') . '</td></tr>';
				continue;
			}
			$html .= '<tr><td style="width: 250px;" class="key"><label for="coinspay_' . $key . '">' . call_user_func($e, $field['label']) . '</label></td><td>'
				. CoinsPay_JoomlaFields::control($field, $key, 'pm_params[' . $key . ']', 'coinspay_' . $key, isset($params[$key]) ? $params[$key] : null, $store, $t, $commaList)
				. (!empty($field['help']) ? '<div class="small text-muted" style="max-width: 40em;">' . call_user_func($e, $field['help']) . '</div>' : '')
				. '</td></tr>';
		}
		echo $html . '</table></fieldset></div>';
	}

	/**
	 * Step 6: the order is placed; it gets the status of "created" (JoomShopping finishes it then:
	 * e-mail, stock), an invoice, and the buyer goes to the payment page.
	 */
	public function showEndForm($pmconfigs, $order) {
		$app = Factory::getApplication();
		$plugin = CoinsPay_JsStore::plugin((int)$order->payment_method_id);
		if (!$plugin) {
			$app->enqueueMessage('CoinsPay: the payment method is not found', 'error');
			return;
		}
		$store = $plugin->store;
		$buyer = $plugin->buyerText();
		$orderId = (int)$order->order_id;
		try {
			$invoice = CoinsPay_JoomlaFront::placeOrder($plugin, $orderId, CoinsPay_JoomlaFront::isTestBuyer($plugin));
		} catch (CoinsPay_ApiError $ex) {
			$store->log(sprintf('order %d: invoice not created: %s', $orderId, $ex->summary()), true);
			$app->enqueueMessage(CoinsPay_Payment::errorMessage($ex, $buyer), 'error');
			return;
		} catch (Exception $ex) {
			$store->log(sprintf('order %d: invoice not created: %s', $orderId, $ex->getMessage()), true);
			$app->enqueueMessage($buyer->t('error_failed'), 'error');
			return;
		}
		if (CoinsPay_Util::value($invoice, 'status') === 'paid') {
			$app->redirect($store->returnUrl($orderId, $plugin->tokens->returnToken($orderId)));
		}
		$app->redirect($plugin->payUrl($invoice));
	}

	/**
	 * Step 7 (index.php?option=com_jshopping&controller=checkout&task=step7&act=…&cps=<method>):
	 * act=notify is the address of the module (webhook, cron, test buyer link); act=return is the
	 * buyer back from the payment page, who goes on to the finish page of JoomShopping.
	 */
	public function getUrlParams($pmconfigs) {
		$methodId = isset($_GET['cps']) ? (int)$_GET['cps'] : 0;
		$act = isset($_GET['act']) ? (string)$_GET['act'] : '';
		$plugin = CoinsPay_JsStore::plugin($methodId);
		if ($act === 'notify') {
			if (!$plugin) {
				CoinsPay_JoomlaFront::answer(array(404, 'no such payment method'));
			}
			CoinsPay_JoomlaFront::handle(
				$methodId,
				array('CoinsPay_JsStore', 'plugin'),
				array('CoinsPay_JsStore', 'methods'),
				\Joomla\CMS\Uri\Uri::root() . 'index.php?option=com_jshopping&controller=cart&task=view'
			);
		}
		$app = Factory::getApplication();
		$cart = \Joomla\CMS\Uri\Uri::root() . 'index.php?option=com_jshopping&controller=cart&task=view';
		// Step 7 of JoomShopping acts on the order these parameters name ("cancel" cancels it): the
		// module has no other step 7 than its own address and the signed return.
		if (!$plugin || $act !== 'return') {
			$app->redirect($cart);
		}
		$orderId = isset($_GET['cpo']) ? (int)$_GET['cpo'] : 0;
		$params = array('order_id' => $orderId, 'hash' => '', 'checkHash' => 0, 'checkReturnParams' => 0);
		$buyer = $plugin->buyerText();
		$order = $orderId && $plugin->tokens->checkReturn($orderId, isset($_GET['cpt']) ? (string)$_GET['cpt'] : '') ? $plugin->store->order($orderId) : null;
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
		if ($kind === 'closed') {
			// Nothing was paid: the buyer goes back to the cart, not to the finish page that empties it.
			$app->redirect($cart);
		}
		return $params;
	}

	/** Not used: the module applies invoices itself and step 7 never asks for a transaction. */
	public function checkTransaction($pmconfigs, $order, $act) {
		return array(0, '', '', array());
	}
}
