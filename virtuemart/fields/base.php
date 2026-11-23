<?php
/**
 * Fields of the CoinsPay settings in VirtueMart. Labels and help come from the dictionary of the
 * module (core/lang) in the admin's language, so the settings read the same as in the other
 * CoinsPay modules; inputs are plain HTML for Joomla 3 (Bootstrap 2) and 4 to 6 (Bootstrap 5).
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once dirname(__DIR__) . '/core/loader.php';
require_once dirname(__DIR__) . '/VmStore.php';

use Joomla\CMS\Form\FormField;

abstract class CoinsPay_VmField extends FormField {

	/** @var CoinsPay_Plugin|null|false The method being edited; false until looked up. */
	private static $current = false;

	/** @var CoinsPay_Text|null */
	private static $text;

	public function setup(\SimpleXMLElement $element, $value, $group = null) {
		$t = self::text();
		foreach (array('label', 'description') as $attribute) {
			if (isset($element[$attribute]) && strpos((string)$element[$attribute], 'admin_') === 0) {
				$element[$attribute] = $t->t((string)$element[$attribute]);
			}
		}
		return parent::setup($element, $value, $group);
	}

	public static function text() {
		if (self::$text === null) {
			self::$text = new CoinsPay_Text(CoinsPay_JoomlaStore::lang(\Joomla\CMS\Factory::getLanguage()->getTag()));
		}
		return self::$text;
	}

	/**
	 * The payment method on the edit page (cid[] of VirtueMart), or null for a new one.
	 *
	 * @return CoinsPay_Plugin|null
	 */
	public static function current() {
		if (self::$current === false) {
			$id = 0;
			if (isset($_REQUEST['cid'])) {
				$cid = (array)$_REQUEST['cid'];
				$id = (int)reset($cid);
			} elseif (isset($_REQUEST['virtuemart_paymentmethod_id'])) {
				$id = (int)$_REQUEST['virtuemart_paymentmethod_id'];
			}
			self::$current = $id > 0 ? CoinsPay_VmStore::plugin($id) : null;
		}
		return self::$current;
	}

	/** Store of the method, or one with the defaults for a method not saved yet. */
	protected static function store() {
		$plugin = self::current();
		return $plugin ? $plugin->store : new CoinsPay_VmStore(0, array());
	}

	/** The saved value, or the default of the module when the method never had this field. */
	protected function valueOrDefault() {
		if ($this->value !== null && $this->value !== '' && $this->value !== array()) {
			return $this->value;
		}
		$defaults = self::store()->defaults();
		$name = (string)$this->element['name'];
		return isset($defaults[$name]) ? $defaults[$name] : (string)$this->element['default'];
	}

	protected static function e($value) {
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}
}
