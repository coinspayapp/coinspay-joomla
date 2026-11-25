<?php
/**
 * Installer of CoinsPay for HikaShop: after install or update the tables of the module and its
 * two order statuses; on uninstall the tables go (the guide warns about unpaid invoices).
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class plgHikashoppaymentCoinspayInstallerScript {

	public function postflight($type, $parent) {
		if (!in_array($type, array('install', 'update', 'discover_install'), true) || !self::boot()) {
			return true;
		}
		try {
			$store = new CoinsPay_HikaStore(0, array());
			$store->install();
		} catch (Throwable $e) {
			\Joomla\CMS\Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'warning');
		}
		return true;
	}

	public function uninstall($parent) {
		// Plain SQL: Joomla may have removed the files of the module (and its core) already.
		try {
			$db = \Joomla\CMS\Factory::getDbo();
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_hika_invoice')->execute();
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_hika_kv')->execute();
		} catch (Throwable $e) {
			\Joomla\CMS\Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'warning');
		}
		return true;
	}

	/** The module needs the tables of HikaShop: without HikaShop there is nothing to set up. */
	private static function boot() {
		$dir = JPATH_PLUGINS . '/hikashoppayment/coinspay';
		if (!is_file($dir . '/core/loader.php') || !is_file(JPATH_ADMINISTRATOR . '/components/com_hikashop/helpers/helper.php')) {
			return false;
		}
		require_once $dir . '/core/loader.php';
		require_once $dir . '/HikaStore.php';
		return true;
	}
}
