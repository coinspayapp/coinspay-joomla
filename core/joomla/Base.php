<?php
/**
 * What the three shop layers share: the database, the settings of a payment method, the module
 * secret, languages and the log. A shop layer adds orders, statuses and its addresses.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Version;

abstract class CoinsPay_JoomlaStore implements CoinsPay_Store {

	/** @var int The payment method of the shop that uses CoinsPay. */
	protected $methodId;

	/** @var array Saved settings of the method. */
	protected $params;

	/** @var array|null */
	private $defaults;

	/** @var array cart → secret, per request */
	private static $secrets = array();

	/** @var bool */
	private static $logger = false;

	/**
	 * @param int   $methodId
	 * @param array $params Settings the shop saved for the method; missing ones take the defaults.
	 */
	public function __construct($methodId, array $params) {
		$this->methodId = (int)$methodId;
		$this->params = $params;
	}

	/** Short name of the shop component in table names: vm, hika, js. */
	abstract public function cart();

	/** Name of the shop for people: VirtueMart. */
	abstract public function shopName();

	/** Version of the shop component. */
	abstract public function shopVersion();

	/**
	 * Order statuses of the defaults: kind (awaiting, review, payment, canceled) → status id,
	 * and the ids of the statuses that cancel an order.
	 *
	 * @return array {0: array kind → id, 1: int[]}
	 */
	abstract protected function defaultStates();

	/**
	 * Order statuses of the shop for the settings: id → name, in the order of the shop.
	 *
	 * @return array
	 */
	abstract public function statuses();

	/** Address of an order in the administrator. */
	abstract public function orderAdminUrl($orderId);

	/** The test buyer link of the settings panel. */
	abstract public function testBuyerUrl($value);

	public function query($sql) {
		return CoinsPay_JoomlaDb::query($sql);
	}

	public function escape($value) {
		return CoinsPay_JoomlaDb::escape($value);
	}

	public function prefix() {
		return CoinsPay_JoomlaDb::prefix();
	}

	public function table($name) {
		return $this->prefix() . 'coinspay_' . $this->cart() . '_' . $name;
	}

	public function shopId() {
		return $this->methodId;
	}

	public function setting($key) {
		if ($key === 'secret') {
			return $this->secret();
		}
		$defaults = $this->defaults();
		// An empty value is "not chosen": the default of the module (statuses, minutes) holds.
		if (isset($this->params[$key]) && !is_array($this->params[$key]) && ((string)$this->params[$key] !== '' || !isset($defaults[$key]))) {
			return $this->params[$key];
		}
		return isset($defaults[$key]) ? $defaults[$key] : null;
	}

	/**
	 * Settings of a method that was never saved, and of fields added by an update.
	 *
	 * @return array
	 */
	public function defaults() {
		if ($this->defaults === null) {
			list($states, $cancel) = $this->defaultStates();
			$this->defaults = CoinsPay_Settings::installDefaults($states, $cancel);
			unset($this->defaults['secret']);
		}
		return $this->defaults;
	}

	/**
	 * The secret of the module on this site, one for all payment methods of the shop: return
	 * links, the test buyer link and the cron address are signed with it. Made on first use.
	 */
	public function secret() {
		$cart = $this->cart();
		if (isset(self::$secrets[$cart])) {
			return self::$secrets[$cart];
		}
		$table = $this->table('kv');
		$read = 'SELECT v FROM `' . $table . '` WHERE k = \'secret\'';
		try {
			$value = CoinsPay_JoomlaDb::value($read);
			if ($value === null || $value === '') {
				$this->query('INSERT IGNORE INTO `' . $table . '` SET k = \'secret\', v = \'' . CoinsPay_Util::randomHex(32) . '\', updated = ' . time());
				$value = CoinsPay_JoomlaDb::value($read);
			}
		} catch (Throwable $e) {
			// The tables are not there yet (installing): nothing is signed before they are.
			return '';
		}
		return self::$secrets[$cart] = (string)$value;
	}

	/** Root of the site, for people: the stable address of the site is not needed by the core. */
	public function siteUrl() {
		return rtrim(Uri::root(), '/') . '/';
	}

	/**
	 * Name and folder of the language files of the shop part: plg_hikashoppayment_coinspay and
	 * the folder of the plugin.
	 *
	 * @return array {0: string, 1: string}
	 */
	abstract public function languageFiles();

	/**
	 * Tag of the language of order notes and of the settings: the admin's own on admin pages; the
	 * default administrator language for webhooks and polling.
	 */
	public function adminTag() {
		$app = Factory::getApplication();
		if ($app->isClient('administrator')) {
			return Factory::getLanguage()->getTag();
		}
		return (string)ComponentHelper::getParams('com_languages')->get('administrator', 'en-GB');
	}

	public function adminLanguage() {
		return self::lang($this->adminTag());
	}

	public function buyerLanguage() {
		return self::lang(Factory::getLanguage()->getTag());
	}

	/** Texts for the buyer in the language of the page, or for the admin in theirs. */
	public function text($buyer) {
		return $this->textIn($buyer ? Factory::getLanguage()->getTag() : $this->adminTag());
	}

	/** Texts in a language of Joomla: de-DE. */
	public function textIn($tag) {
		list($extension, $dir) = $this->languageFiles();
		return new CoinsPay_JoomlaText($tag, $extension, $dir);
	}

	/** The payment page of CoinsPay speaks English and Russian. */
	public static function lang($tag) {
		return stripos((string)$tag, 'ru') === 0 ? 'ru' : 'en';
	}

	public function userAgent() {
		return 'CoinsPay-' . $this->shopName() . '/' . CoinsPay_Plugin::VERSION . ' (' . $this->shopName() . ' ' . $this->shopVersion() . '; Joomla ' . self::joomlaVersion() . '; PHP ' . PHP_VERSION . ')';
	}

	public static function joomlaVersion() {
		$version = new Version();
		return $version->getShortVersion();
	}

	/**
	 * administrator/logs/coinspay.php: errors always, the rest with the debug setting.
	 */
	public function log($message, $error) {
		if (!$error && !$this->setting('debug')) {
			return;
		}
		if (!self::$logger) {
			Log::addLogger(array('text_file' => 'coinspay.php', 'text_entry_format' => '{DATETIME} {PRIORITY} {MESSAGE}'), Log::ALL, array('coinspay'));
			self::$logger = true;
		}
		Log::add('[' . $this->shopName() . ' #' . $this->methodId . '] ' . $message, $error ? Log::ERROR : Log::INFO, 'coinspay');
	}

}
