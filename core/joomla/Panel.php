<?php
/**
 * The panel above the settings of a payment method: the state of the module, the connection,
 * the webhook address, the test buyer link, polling and the last invoices. Plain HTML that reads
 * well in the administrator of Joomla 3 (Bootstrap 2) and of Joomla 4 to 6 (Bootstrap 5).
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

class CoinsPay_JoomlaPanel {

	/** The connection check is cached for 10 minutes. */
	const CHECK_EVERY = 600;

	/** Polling that has not run for this long is reported. */
	const POLL_LATE = 4500;

	/** @var CoinsPay_Plugin */
	private $plugin;

	/** @var CoinsPay_JoomlaStore */
	private $store;

	/** @var CoinsPay_Text */
	private $t;

	public function __construct(CoinsPay_Plugin $plugin) {
		$this->plugin = $plugin;
		$this->store = $plugin->store;
		$this->t = $plugin->text;
	}

	/**
	 * @param bool $saved The method is saved (it has an id): before that there is nothing to show.
	 * @return string HTML
	 */
	public function render($saved) {
		$t = $this->t;
		$html = '<p>' . self::e($t->t('admin_intro')) . '</p>';
		if (!$saved) {
			return self::wrap($html . '<p>' . self::e($t->t('admin_save_first')) . '</p>');
		}
		$settings = $this->plugin->settings;
		$notice = $this->action();
		if ($notice !== '') {
			$html .= self::alert('success', $notice);
		}

		$alerts = array();
		if (!$settings->configured() || $settings->webhookSecret() === '') {
			$alerts[] = array('warning', $t->t('admin_hint_setup'));
		}
		if ($settings->isTestMode()) {
			$alerts[] = array('warning', $t->t('admin_test_mode_notice'));
			$waiting = $this->plugin->repo->liveWaiting();
			if ($waiting > 0) {
				$alerts[] = array('danger', $t->t('admin_warning_live_waiting', $waiting));
			}
		}
		$broken = $settings->brokenEvents();
		if ($broken) {
			$names = array();
			foreach ($broken as $event) {
				$names[] = $t->t('admin_event_' . $event);
			}
			$alerts[] = array('warning', $t->t('admin_warning_broken', implode(', ', $names)));
		}
		$lastPoll = (int)$this->plugin->repo->globalGet('cron_last');
		$hasInvoices = (bool)$this->plugin->repo->recent(1);
		if ($hasInvoices && $lastPoll < time() - self::POLL_LATE) {
			$alerts[] = array('warning', $lastPoll ? $t->t('admin_hint_poll_late', date('Y-m-d H:i', $lastPoll)) : $t->t('admin_hint_poll_never'));
		}
		if (!$alerts) {
			$alerts[] = array('success', $t->t('admin_ready'));
		}
		foreach ($alerts as $alert) {
			$html .= self::alert($alert[0], $alert[1]);
		}

		if ($settings->configured()) {
			$check = $this->check(false);
			$html .= self::alert($check['ok'] ? 'success' : 'danger', '<strong>' . self::e($t->t('admin_connection')) . ':</strong> '
				. self::e(implode(' ', $check['lines'])) . ' <a href="' . self::e($this->actionUrl('check')) . '">' . self::e($t->t('admin_check_again')) . '</a>', true);
		}

		$html .= '<p><strong>' . self::e($t->t('admin_webhook_url')) . ':</strong><br><code style="word-break: break-all; white-space: normal;">' . self::e($this->store->webhookUrl()) . '</code><br>' . self::e($t->t('admin_webhook_help'));
		$last = $this->plugin->repo->kvGet('last_webhook_test');
		if ($last !== null) {
			$html .= ' ' . self::e($t->t('admin_webhook_last', date('Y-m-d H:i:s', (int)$last)));
		}
		$html .= '</p>';
		if ($settings->isTestMode()) {
			$link = $this->store->testBuyerUrl($this->plugin->tokens->testBuyer());
			$html .= '<p><a href="' . self::e($link) . '" target="_blank" rel="noopener">' . self::e($t->t('admin_test_link')) . '</a><br>' . self::e($t->t('admin_test_buyer_help')) . '</p>';
		}
		$html .= '<p><strong>' . self::e($t->t('admin_polling')) . ':</strong> ';
		if (version_compare(CoinsPay_JoomlaStore::joomlaVersion(), '4.1', '>=')) {
			$html .= self::e($t->t('admin_polling_scheduler')) . ' ';
		}
		$html .= self::e($t->t('admin_polling_cron')) . '<br><code style="word-break: break-all; white-space: normal;">' . self::e($this->store->cronUrl($this->plugin->tokens->cronKey())) . '</code>';
		if ($lastPoll) {
			$html .= '<br>' . self::e($t->t('admin_polling_last', date('Y-m-d H:i', $lastPoll)));
		}
		$html .= '</p>';

		$html .= $this->invoices();
		$html .= '<p class="muted text-muted">' . self::e($t->t('admin_version', CoinsPay_Plugin::VERSION, $this->store->shopName() . ' ' . $this->store->shopVersion(), CoinsPay_JoomlaStore::joomlaVersion())) . '</p>';
		return self::wrap($html);
	}

	/**
	 * The connection check with the saved key, cached for CHECK_EVERY seconds.
	 *
	 * @return array {ok, lines}
	 */
	private function check($force) {
		$settings = $this->plugin->settings;
		$key = 'check_' . md5($settings->apiUrl() . '|' . $settings->apiKey() . '|' . $this->store->adminLanguage());
		if (!$force) {
			$cached = json_decode((string)$this->plugin->repo->kvGet($key, self::CHECK_EVERY), true);
			if (is_array($cached) && isset($cached['lines'])) {
				return $cached;
			}
		}
		$result = $this->plugin->checkConnection($settings->apiUrl(), $settings->apiKey());
		$this->plugin->repo->kvSet($key, CoinsPay_Util::json($result));
		return $result;
	}

	private function invoices() {
		$t = $this->t;
		$rows = $this->plugin->repo->recent(15);
		$html = '<h4>' . self::e($t->t('admin_invoices')) . '</h4>';
		if (!$rows) {
			return $html . '<p>' . self::e($t->t('admin_no_invoices')) . '</p>';
		}
		$html .= '<table class="table table-striped table-condensed table-sm"><thead><tr><th>' . self::e($t->t('admin_col_order')) . '</th><th>' . self::e($t->t('admin_col_invoice'))
			. '</th><th>' . self::e($t->t('admin_col_amount')) . '</th><th>' . self::e($t->t('admin_col_status')) . '</th><th>' . self::e($t->t('admin_col_created')) . '</th><th></th></tr></thead><tbody>';
		foreach ($rows as $row) {
			$order = $this->store->order((int)$row['order_id']);
			$reference = $order ? $order['reference'] : '#' . (int)$row['order_id'];
			$html .= '<tr><td><a href="' . self::e($this->store->orderAdminUrl((int)$row['order_id'])) . '">' . self::e($reference) . '</a></td><td>' . self::e($row['number'])
				. ((int)$row['test'] ? ' <span class="badge bg-secondary">' . self::e($t->t('admin_test_badge')) . '</span>' : '')
				. '</td><td>' . self::e($row['amount'] . ' ' . $row['currency']) . '</td><td>' . self::e($t->t('admin_invoice_' . $row['status'])) . ((int)$row['paid_applied'] ? ' ✓' : '')
				. '</td><td>' . self::e(date('Y-m-d H:i', (int)$row['created'])) . '</td><td><a href="' . self::e($this->actionUrl('refresh', $row['invoice_id'])) . '">' . self::e($t->t('admin_refresh')) . '</a></td></tr>';
		}
		return $html . '</tbody></table><p class="muted text-muted">' . self::e($t->t('admin_invoices_help')) . '</p>';
	}

	/**
	 * Runs a panel action of the request (check again, refresh an invoice) when its token
	 * matches the admin's session.
	 *
	 * @return string What happened, or ''.
	 */
	private function action() {
		$t = $this->t;
		$action = (string)CoinsPay_JoomlaFront::param('coinspay_action');
		$token = (string)CoinsPay_JoomlaFront::param('coinspay_token');
		if ($action === '' || $token === '' || !CoinsPay_Util::equals($this->actionToken(), $token)) {
			return '';
		}
		if ($action === 'check') {
			$this->check(true);
			return '';
		}
		$invoiceId = (string)CoinsPay_JoomlaFront::param('invoice');
		if ($action === 'refresh' && $invoiceId !== '' && $this->plugin->repo->find($invoiceId)) {
			try {
				$invoice = $this->plugin->settings->client()->invoice($invoiceId);
				$this->plugin->sync->apply($invoice);
				return $t->t('admin_refreshed', $t->t('admin_invoice_' . CoinsPay_Util::value($invoice, 'status')));
			} catch (Exception $e) {
				$this->store->log('refresh from the admin: ' . $e->getMessage(), true);
				return $t->t('admin_refresh_failed');
			}
		}
		return '';
	}

	private function actionUrl($action, $invoiceId = '') {
		$uri = Uri::getInstance();
		$url = clone $uri;
		$url->delVar('coinspay_action');
		$url->delVar('coinspay_token');
		$url->delVar('invoice');
		$url->setVar('coinspay_action', $action);
		$url->setVar('coinspay_token', $this->actionToken());
		if ($invoiceId !== '') {
			$url->setVar('invoice', $invoiceId);
		}
		return $url->toString();
	}

	/** Token of the panel's links, bound to the admin's session. */
	private function actionToken() {
		return substr(hash_hmac('sha256', 'admin|' . Factory::getSession()->getId(), $this->plugin->settings->secret()), 0, 32);
	}

	/**
	 * @param string $kind success, warning or danger
	 */
	private static function alert($kind, $text, $html = false) {
		// Bootstrap 2 of Joomla 3 calls "danger" "error".
		$class = $kind === 'danger' ? 'alert-error alert-danger' : 'alert-' . $kind;
		return '<div class="alert ' . $class . '">' . ($html ? $text : self::e($text)) . '</div>';
	}

	private static function wrap($html) {
		return '<div class="coinspay-panel" style="max-width: 960px; margin-bottom: 1.5em;">' . $html . '</div>';
	}

	public static function e($value) {
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}
}
