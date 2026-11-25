<?php
/**
 * Installer of CoinsPay for JoomShopping: the payment method "Cryptocurrency (CoinsPay)" (online
 * type, unpublished until the key is set), the tables of the module and its two order statuses;
 * on uninstall the tables go and the method is unpublished (the guide warns about unpaid invoices).
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class coinspay_joomshoppingInstallerScript {

	public function postflight($type, $parent) {
		// Up to 0.1.1 the language files were file_coinspay_joomshopping; Joomla reads files_<element>.
		foreach (array('en-GB', 'ru-RU') as $tag) {
			$old = JPATH_SITE . '/language/' . $tag . '/' . $tag . '.file_coinspay_joomshopping.sys.ini';
			if (is_file($old)) {
				@unlink($old);
			}
		}
		if (!in_array($type, array('install', 'update', 'discover_install'), true) || !self::boot()) {
			return true;
		}
		try {
			$store = new CoinsPay_JsStore(0, array());
			$store->install();
			self::addMethod();
		} catch (Throwable $e) {
			\Joomla\CMS\Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'warning');
		}
		return true;
	}

	public function uninstall($parent) {
		// Plain SQL: Joomla may have removed the files of the module (and its core) already.
		try {
			$db = \Joomla\CMS\Factory::getDbo();
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_js_invoice')->execute();
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_js_kv')->execute();
			// Orders keep their payment method: it stays, unpublished, and an install again takes it back.
			$db->setQuery('UPDATE #__jshopping_payment_method SET payment_publish = 0 WHERE scriptname = ' . $db->quote('pm_coinspay') . ' OR payment_class = ' . $db->quote('pm_coinspay'))->execute();
		} catch (Throwable $e) {
			\Joomla\CMS\Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'warning');
		}
		return true;
	}

	/** The payment method of JoomShopping, once: name and description in every language it has. */
	private static function addMethod() {
		$p = CoinsPay_JoomlaDb::prefix();
		if (CoinsPay_JsStore::methods()) {
			return;
		}
		$store = new CoinsPay_JsStore(0, array());
		$en = $store->textIn('en-GB');
		$ru = $store->textIn('ru-RU');
		$set = array(
			'payment_code' => 'coinspay',
			'payment_class' => CoinsPay_JsStore::SCRIPT,
			'scriptname' => CoinsPay_JsStore::SCRIPT,
			'payment_publish' => 0,
			// Online: JoomShopping shows the end form (step 6), where the buyer leaves for CoinsPay.
			'payment_type' => 2,
			'payment_ordering' => (int)CoinsPay_JoomlaDb::value('SELECT MAX(payment_ordering) FROM `' . $p . 'jshopping_payment_method`') + 1,
			'payment_params' => CoinsPay_JsStore::isJs5() ? '{}' : '',
		);
		$columns = array();
		foreach (CoinsPay_JoomlaDb::query('SHOW COLUMNS FROM `' . $p . 'jshopping_payment_method`') as $column) {
			$columns[$column['Field']] = $column;
		}
		foreach ($columns as $name => $column) {
			$text = stripos($name, '_ru') !== false ? $ru : $en;
			if (strpos($name, 'name_') === 0) {
				$set[$name] = $text->t('catalog_title');
			} elseif (strpos($name, 'description_') === 0) {
				$set[$name] = $text->t('catalog_description');
			} elseif (!isset($set[$name]) && $column['Null'] === 'NO' && $column['Default'] === null && $column['Extra'] !== 'auto_increment') {
				$set[$name] = preg_match('/int|decimal/', $column['Type']) ? 0 : '';
			}
		}
		$parts = array();
		foreach ($set as $name => $value) {
			if (isset($columns[$name])) {
				$parts[] = '`' . $name . '` = ' . (is_int($value) ? $value : CoinsPay_JoomlaDb::quote($value));
			}
		}
		CoinsPay_JoomlaDb::query('INSERT INTO `' . $p . 'jshopping_payment_method` SET ' . implode(', ', $parts));
	}

	/** The module needs the tables of JoomShopping: without JoomShopping there is nothing to set up. */
	private static function boot() {
		$dir = JPATH_SITE . '/components/com_jshopping/payments/pm_coinspay';
		if (!is_file($dir . '/core/loader.php') || !is_dir(JPATH_SITE . '/components/com_jshopping')) {
			return false;
		}
		require_once $dir . '/core/loader.php';
		require_once $dir . '/JsStore.php';
		return true;
	}
}

// Joomla names the script class after the element; older versions after the name.
if (!class_exists('file_coinspay_joomshoppingInstallerScript', false)) {
	class_alias('coinspay_joomshoppingInstallerScript', 'file_coinspay_joomshoppingInstallerScript');
}
