<?php
/**
 * Applying an invoice to its order survives a failed write: the next webhook decides again.
 */

use PHPUnit\Framework\TestCase;

/** The order store: one order, and a history write that fails as many times as asked. */
final class FailingStore extends FakeStore {

	public $failures = 0;
	public $history = array();
	public $status = 14;

	public function order($orderId) {
		return array('id' => $orderId, 'reference' => 'XKBKNABJK', 'status_id' => $this->status, 'total' => '49.9', 'default_total' => '49.9', 'currency_code' => 'USD', 'ours' => true, 'items' => array());
	}

	public function addHistory($orderId, $statusId, $comment) {
		if ($this->failures > 0) {
			$this->failures--;
			throw new RuntimeException('the order history is not writable');
		}
		$this->history[] = array($statusId, $comment);
		$this->status = $statusId;
		return $statusId;
	}
}

/** The invoice table in memory. */
final class MemoryRepo extends CoinsPay_Repo {

	public $rows = array();

	public function __construct() {
	}

	public function find($invoiceId) {
		return isset($this->rows[$invoiceId]) ? $this->rows[$invoiceId] : null;
	}

	public function current($orderId) {
		return reset($this->rows);
	}

	public function paidInvoice($orderId) {
		foreach ($this->rows as $row) {
			if ($row['paid_applied']) {
				return $row['invoice_id'];
			}
		}
		return '';
	}

	public function pluginStatus($orderId) {
		return 0;
	}

	public function setPluginStatus($orderId, $statusId, $event) {
	}

	public function saveState($invoice) {
	}

	public function setFingerprint($invoiceId, $fingerprint) {
		$this->rows[$invoiceId]['fingerprint'] = $fingerprint;
	}

	public function markPaid($invoiceId) {
		$this->rows[$invoiceId]['paid_applied'] = 1;
	}

	public function setNextPoll($invoiceId, $at) {
	}

	public function kvSet($key, $value) {
	}

	public function lock($orderId) {
		return true;
	}

	public function unlock($orderId) {
	}
}

final class FixedCurrencies extends CoinsPay_Currencies {

	public function __construct() {
	}

	public function scale($code) {
		return 2;
	}
}

final class SyncTest extends TestCase {

	const INVOICE_ID = '7c9e6679-7425-40de-944b-e07fc1f90ae7';

	/**
	 * An invoice in the default currency of the shop (the order is in another one) keeps the
	 * amount it was made for while the order total stays: the rate of the day does not matter.
	 */
	public function test_an_invoice_in_the_default_currency_keeps_its_amount() {
		$store = new FakeStore();
		$sync = new CoinsPay_Sync($store, new CoinsPay_Settings($store), new MemoryRepo(), new FixedCurrencies(), new CoinsPay_Text('en'));
		// Today 100 EUR are 108.37 USD; the invoice was made for 107.5 USD.
		$order = array('total' => '100.00000', 'default_total' => 108.37, 'currency_code' => 'EUR');
		$this->assertSame('100 EUR', CoinsPay_Sync::orderTotal($order));
		$row = array('currency' => 'USD', 'amount' => '107.5', 'order_total' => '100 EUR');

		$this->assertSame('107.5', $sync->expectedAmount($order, 'USD', $row));
		// Without the invoice, or for an invoice made before the module kept the order total: today's rate.
		$this->assertSame('108.37', $sync->expectedAmount($order, 'USD'));
		$this->assertSame('108.37', $sync->expectedAmount($order, 'USD', array('order_total' => '') + $row));
		// The shop changed the order since: the order now, at today's rate.
		$changed = array('total' => '120', 'default_total' => 130.04) + $order;
		$this->assertSame('130.04', $sync->expectedAmount($changed, 'USD', $row));
		// An invoice in the order currency always follows the order total.
		$this->assertSame('100', $sync->expectedAmount($order, 'EUR', array('currency' => 'EUR', 'amount' => '90', 'order_total' => '100 EUR')));
		$this->assertNull($sync->expectedAmount($order, 'GBP', $row));
	}

	public function test_a_failed_order_write_does_not_lose_the_payment() {
		$store = new FailingStore();
		$store->settings = CoinsPay_Settings::installDefaults(array('awaiting' => 14, 'review' => 15, 'payment' => 2, 'canceled' => 6), array(6));
		$repo = new MemoryRepo();
		$repo->rows[self::INVOICE_ID] = array('invoice_id' => self::INVOICE_ID, 'order_id' => 7, 'fingerprint' => null, 'paid_applied' => 0, 'test_buyer' => 0);
		$sync = new CoinsPay_Sync($store, new CoinsPay_Settings($store), $repo, new FixedCurrencies(), new CoinsPay_Text('en'));
		$invoice = array(
			'id' => self::INVOICE_ID, 'status' => 'paid', 'test' => false, 'currency' => 'USD', 'amount' => '49.9',
			'amount_paid' => '49.9', 'amount_pending' => '0', 'amount_due' => '0', 'amount_overpaid' => null,
			'paid_late' => false, 'paid_manually' => false, 'payments' => array(),
		);

		$store->failures = 1;
		try {
			$sync->apply($invoice);
			$this->fail('the write did not fail');
		} catch (RuntimeException $e) {
			$this->assertSame('the order history is not writable', $e->getMessage());
		}
		$this->assertNull($repo->rows[self::INVOICE_ID]['fingerprint'], 'no fingerprint after a failed write');
		$this->assertSame(0, $repo->rows[self::INVOICE_ID]['paid_applied'], 'not marked paid after a failed write');
		$this->assertSame(array(), $store->paid, 'the shop does not record a payment after a failed write');

		$this->assertStringStartsWith('paid: status 2', $sync->apply($invoice));
		$this->assertSame(2, $store->status);
		$this->assertSame(1, $repo->rows[self::INVOICE_ID]['paid_applied']);
		$this->assertSame(array(array(7, self::INVOICE_ID)), $store->paid, 'the shop records the payment date and the transaction once');
		$this->assertSame('no change', $sync->apply($invoice));
		$this->assertCount(1, $store->history);
	}
}
