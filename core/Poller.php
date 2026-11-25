<?php
/**
 * Asks CoinsPay about open invoices when webhooks do not arrive: they are not set up, the
 * store was in maintenance mode, a firewall dropped them.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class CoinsPay_Poller {

	const INTERVAL_OPEN = 300;
	const INTERVAL_CLOSED = 1800;
	const BATCH = 25;


	/** @var CoinsPay_Store */
	private $store;

	/** @var CoinsPay_Settings */
	private $settings;

	/** @var CoinsPay_Repo */
	private $repo;

	/** @var CoinsPay_Sync */
	private $sync;

	public function __construct(CoinsPay_Store $store, CoinsPay_Settings $settings, CoinsPay_Repo $repo, CoinsPay_Sync $sync) {
		$this->store = $store;
		$this->settings = $settings;
		$this->repo = $repo;
		$this->sync = $sync;
	}

	/**
	 * One batch of due invoices.
	 *
	 * @return int Invoices checked.
	 */
	public function run() {
		if (!$this->settings->configured()) {
			return 0;
		}
		$this->repo->expirePolling();
		$client = $this->settings->client();
		$failures = 0;
		$checked = 0;
		foreach ($this->repo->due(self::BATCH) as $row) {
			// Moved forward first: a fatal error on one invoice must not stop the next runs.
			$this->repo->setNextPoll($row['invoice_id'], time() + self::INTERVAL_OPEN);
			// The key of the method is of the other mode now: CoinsPay would not show the invoice. A
			// live one waits for its key (the panel says so); a test one is not polled any more.
			if ((bool)(int)$row['test'] !== $this->settings->isTestMode()) {
				$this->repo->setNextPoll($row['invoice_id'], (int)$row['test'] ? null : time() + self::INTERVAL_CLOSED);
				continue;
			}
			$order = $this->store->order((int)$row['order_id']);
			if (!$order) {
				$this->repo->setNextPoll($row['invoice_id'], null);
				continue;
			}
			try {
				// The shop cancelled the order: its open invoice is cancelled too. This backs up
				// the order status hook, which a direct database change bypasses.
				if ($row['status'] === 'open' && $this->storeCancelled($order)) {
					$invoice = $this->cancel($client, $row['invoice_id']);
				} else {
					$invoice = $client->invoice($row['invoice_id']);
				}
				$this->sync->apply($invoice);
				$checked++;
			} catch (CoinsPay_ApiError $e) {
				if ($e->isNotFound()) {
					$this->repo->setNextPoll($row['invoice_id'], null);
					continue;
				}
				$this->store->log(sprintf('poll of invoice %s failed: %s', $row['invoice_id'], $e->summary()), true);
				// CoinsPay is not answering: the next run tries again.
				if (++$failures >= 3) {
					break;
				}
			} catch (Throwable $e) {
				$this->store->log(sprintf('poll of invoice %s failed: %s', $row['invoice_id'], $e->getMessage()), true);
			}
		}
		return $checked;
	}



	private function storeCancelled($order) {
		$status = (int)$order['status_id'];
		return in_array($status, $this->settings->cancelStatuses(), true) && $status !== $this->repo->pluginStatus((int)$order['id']);
	}

	private function cancel($client, $invoiceId) {
		try {
			return $client->cancelInvoice($invoiceId);
		} catch (CoinsPay_ApiError $e) {
			// Not open any more (paid or expired meanwhile): its real state is applied instead.
			return $client->invoice($invoiceId);
		}
	}
}
