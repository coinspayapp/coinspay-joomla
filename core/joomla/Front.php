<?php
/**
 * Requests that come to the module from outside the checkout, the same in the three shops:
 * the webhook (POST with x-cpay-signature), polling by cron (GET key=) and the test buyer link
 * (GET test=). Each shop routes them to its own address and gives a factory of plugins:
 * function (int $methodId): ?CoinsPay_Plugin.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

class CoinsPay_JoomlaFront {

	const TEST_COOKIE = 'coinspay_test_buyer';

	/** The cron address is answered at most this often (a burst of calls polls once). */
	const CRON_EVERY = 60;

	/**
	 * A parameter of the request as a string, null when it is absent or not a single value. Read
	 * through the input of Joomla (JED asks for it instead of superglobals).
	 *
	 * @param string $name
	 * @param string $from get, post or cookie
	 * @return string|null
	 */
	public static function param($name, $from = 'get') {
		$value = Factory::getApplication()->input->$from->get($name, null, 'raw');
		return is_scalar($value) ? (string)$value : null;
	}

	/**
	 * Dispatches a request to the address of the module and ends it.
	 *
	 * @param int      $methodId Payment method of the address.
	 * @param callable $factory
	 * @param callable $methods  function (): int[] — all methods that use CoinsPay.
	 * @param string   $home     Where the test buyer goes.
	 */
	public static function handle($methodId, $factory, $methods, $home) {
		$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : 'GET';
		if ($method === 'POST') {
			self::answer(self::webhook((int)$methodId, $factory));
		}
		$key = self::param('key');
		if ($key !== null) {
			self::answer(self::cron($key, $factory, $methods));
		}
		$test = self::param('test');
		if ($test !== null) {
			$plugin = call_user_func($factory, (int)$methodId);
			if (!$plugin) {
				self::answer(array(404, 'no such payment method'));
			}
			$ok = self::becomeTestBuyer($plugin, $test);
			$app = Factory::getApplication();
			$app->enqueueMessage($plugin->buyerText()->t($ok ? 'catalog_test_on' : 'catalog_test_bad'), $ok ? 'message' : 'error');
			$app->redirect($home);
		}
		self::answer(array(405, 'POST only'));
	}

	/**
	 * The webhook of a method. The event names an invoice; when it belongs to another method of
	 * the same CoinsPay shop (two methods, one shop), the signature is checked with the secret of
	 * this address and the invoice is read with the key of its own method.
	 *
	 * @return array {0: HTTP status, 1: text}
	 */
	public static function webhook($methodId, $factory) {
		$plugin = call_user_func($factory, $methodId);
		if (!$plugin) {
			return array(404, 'no such payment method');
		}
		$body = (string)file_get_contents('php://input');
		$signature = isset($_SERVER['HTTP_X_CPAY_SIGNATURE']) ? (string)$_SERVER['HTTP_X_CPAY_SIGNATURE'] : '';
		$event = json_decode($body, true);
		$invoiceId = is_array($event) ? CoinsPay_Webhook::invoiceId($event) : '';
		$row = $invoiceId !== '' ? $plugin->repo->findAny($invoiceId) : null;
		if (!$row || (int)$row['shop_id'] === $methodId) {
			return $plugin->webhook->handle($body, $signature);
		}
		$secret = $plugin->settings->webhookSecret();
		if ($secret === '' || !CoinsPay_Signature::verify($body, $signature, $secret)) {
			$plugin->store->log('webhook rejected: bad or stale signature', true);
			return array(401, 'bad signature');
		}
		$owner = call_user_func($factory, (int)$row['shop_id']);
		if (!$owner) {
			// The method of the invoice was deleted with money maybe on its way.
			return array(503, 'the payment method of the invoice is gone');
		}
		return $owner->webhook->process($event);
	}

	/**
	 * Polling by a cron job of the hosting (Joomla 3, or when the scheduler of Joomla is off).
	 *
	 * @return array {0: HTTP status, 1: text}
	 */
	public static function cron($key, $factory, $methods) {
		$ids = call_user_func($methods);
		$any = $ids ? call_user_func($factory, $ids[0]) : null;
		if (!$any || !$any->tokens->checkCron($key)) {
			return array(403, 'bad key');
		}
		if (!$any->repo->takeTurn('cron', self::CRON_EVERY)) {
			return array(200, 'checked recently');
		}
		ignore_user_abort(true);
		if (function_exists('set_time_limit')) {
			@set_time_limit(120);
		}
		return array(200, 'checked ' . self::poll($factory, $methods));
	}

	/**
	 * One polling run over all methods with due invoices: the cron address and the task of the
	 * Joomla scheduler both come here.
	 *
	 * @return int Invoices checked.
	 */
	public static function poll($factory, $methods) {
		$ids = call_user_func($methods);
		$any = $ids ? call_user_func($factory, $ids[0]) : null;
		if (!$any) {
			return 0;
		}
		$any->repo->globalSet('cron_last', (string)time());
		$checked = 0;
		foreach ($any->repo->methodsDue() as $id) {
			$plugin = call_user_func($factory, $id);
			if (!$plugin) {
				$any->repo->stopMethod($id);
				continue;
			}
			try {
				$checked += $plugin->poller->run();
			} catch (Throwable $e) {
				$plugin->store->log('polling failed: ' . $e->getMessage(), true);
			}
		}
		return $checked;
	}

	/** The browser opened the test buyer link of the settings, signed and not expired. */
	public static function becomeTestBuyer(CoinsPay_Plugin $plugin, $value) {
		if (!$plugin->tokens->checkTestBuyer($value)) {
			return false;
		}
		$app = Factory::getApplication();
		$path = parse_url($plugin->store->siteUrl(), PHP_URL_PATH);
		$path = $path ? $path : '/';
		$expires = time() + CoinsPay_Tokens::TEST_BUYER_TTL;
		$secure = Uri::getInstance()->isSsl();
		if (version_compare(JVERSION, '4.0', '>=')) {
			// Joomla 4+ takes the options of setcookie(), SameSite among them.
			$app->input->cookie->set(self::TEST_COOKIE, $value, array('expires' => $expires, 'path' => $path, 'domain' => '', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'));
		} else {
			$app->input->cookie->set(self::TEST_COOKIE, $value, $expires, $path, '', $secure, true);
		}
		return true;
	}

	public static function isTestBuyer(CoinsPay_Plugin $plugin) {
		$value = self::param(self::TEST_COOKIE, 'cookie');
		return $value !== null && $plugin->tokens->checkTestBuyer($value);
	}

	/**
	 * The buyer placed the order: the invoice first, then the status of "created". Without an
	 * invoice (CoinsPay not answering) the order keeps the status the shop gave it, and in
	 * JoomShopping it is not finished, so no order e-mail goes out for it.
	 *
	 * @return array The invoice.
	 * @throws CoinsPay_ApiError
	 */
	public static function placeOrder(CoinsPay_Plugin $plugin, $orderId, $testBuyer) {
		$invoice = $plugin->payment->invoiceFor($orderId, $testBuyer, true);
		$store = $plugin->store;
		if (CoinsPay_Util::value($invoice, 'status') !== 'open' || $plugin->repo->paidInvoice($orderId) !== '') {
			return $invoice;
		}
		$status = $plugin->settings->statusFor('created');
		if ($status <= 0) {
			$own = $store->ownStatuses(true);
			$status = isset($own['awaiting']) ? (int)$own['awaiting'] : 0;
			$store->log('the order status for "created" is not set; the module\'s "awaiting" status is used', true);
		}
		$current = $store->order($orderId);
		if ($status > 0 && $current && (int)$current['status_id'] !== $status) {
			try {
				$after = $store->addHistory($orderId, $status, '');
				// The module holds the order in this status until the shop moves it.
				$plugin->repo->setPluginStatus($orderId, $after, 'created');
			} catch (Throwable $e) {
				// The invoice is there: the webhook and polling go on with the order as it is.
				$store->log(sprintf('order %d: the status of "created" was not set: %s', $orderId, $e->getMessage()), true);
			}
		}
		return $invoice;
	}

	/** Paid, or money on its way. */
	public static function hasMoney($invoice) {
		return is_array($invoice) && (CoinsPay_Util::value($invoice, 'status') === 'paid'
			|| CoinsPay_Util::positive(CoinsPay_Util::value($invoice, 'amount_paid'))
			|| CoinsPay_Util::positive(CoinsPay_Util::value($invoice, 'amount_pending')));
	}

	/**
	 * What the buyer reads on coming back: paid, on its way, waiting, or closed.
	 *
	 * @return array {0: kind paid|pending|waiting|closed, 1: text}
	 */
	public static function state(CoinsPay_Plugin $plugin, $orderId, $reference) {
		$t = $plugin->buyerText();
		$row = $plugin->repo->current($orderId);
		if (!$row) {
			return array('closed', $t->t('error_order'));
		}
		$snapshot = json_decode((string)$row['snapshot'], true);
		$invoice = (is_array($snapshot) ? $snapshot : array()) + array('status' => $row['status']);
		if ($plugin->repo->paidInvoice($orderId) !== '') {
			return array('paid', $t->t('catalog_return_paid'));
		}
		if ($row['status'] === 'paid') {
			// Paid, but not as the order expects (amount, a cancelled order): the shop looks at it.
			return array('pending', $t->t('catalog_return_review'));
		}
		if (self::hasMoney($invoice)) {
			return array('pending', $t->t('catalog_return_pending'));
		}
		if ($row['status'] === 'open') {
			return array('waiting', $t->t('catalog_return_waiting'));
		}
		return array('closed', $t->t('catalog_return_closed', $reference));
	}

	/**
	 * Asks CoinsPay about the current invoice of an order now (the buyer is back, or the admin
	 * pressed "Refresh"). Errors are logged: polling tries again.
	 */
	public static function refresh(CoinsPay_Plugin $plugin, $orderId) {
		$row = $plugin->repo->current($orderId);
		if (!$row || !$plugin->settings->configured()) {
			return;
		}
		try {
			$plugin->sync->apply($plugin->settings->client()->invoice($row['invoice_id']));
		} catch (Throwable $e) {
			$plugin->store->log(sprintf('order %d: refresh failed: %s', $orderId, $e->getMessage()), true);
		}
	}

	/**
	 * The shop cancelled an order of the module: its open invoice is cancelled in CoinsPay at
	 * once, so the buyer cannot pay it any more. An invoice with money on its way stays open (the
	 * payment still arrives and the order shows it).
	 */
	public static function orderCancelled(CoinsPay_Plugin $plugin, $orderId) {
		$row = $plugin->repo->current($orderId);
		if (!$row || $row['status'] !== 'open' || (int)$row['shop_id'] !== (int)$plugin->store->shopId() || !$plugin->settings->configured()) {
			return;
		}
		$snapshot = json_decode((string)$row['snapshot'], true);
		if (self::hasMoney(is_array($snapshot) ? $snapshot : array())) {
			return;
		}
		try {
			// The note on the order comes with the webhook of the cancelled invoice, not inside the
			// save of the shop that called this.
			$plugin->settings->client()->cancelInvoice($row['invoice_id']);
			$plugin->store->log(sprintf('order %d was cancelled in the shop: invoice %s cancelled', $orderId, $row['invoice_id']), false);
		} catch (Throwable $e) {
			// Paid meanwhile, or CoinsPay not answering: polling reads the invoice as it is.
			$plugin->store->log(sprintf('order %d was cancelled in the shop, its invoice %s was not cancelled: %s', $orderId, $row['invoice_id'], $e->getMessage()), true);
		}
	}

	/** Sends a short plain-text answer and ends the request. */
	public static function answer($answer) {
		while (ob_get_level()) {
			ob_end_clean();
		}
		http_response_code((int)$answer[0]);
		header('Content-Type: text/plain; charset=utf-8');
		header('Cache-Control: no-store');
		echo $answer[1];
		Factory::getApplication()->close();
	}

	public static function e($value) {
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}
}
