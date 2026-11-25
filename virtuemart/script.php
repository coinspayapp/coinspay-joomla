<?php
/**
 * Installer of CoinsPay for VirtueMart: after install or update the tables of the module and its
 * two order statuses; on uninstall the tables go (the guide warns about unpaid invoices).
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class plgVmpaymentCoinspayInstallerScript {

	public function postflight($type, $parent) {
		if (!in_array($type, array('install', 'update', 'discover_install'), true) || !self::boot()) {
			return true;
		}
		try {
			$store = new CoinsPay_VmStore(0, array());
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
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_vm_invoice')->execute();
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_vm_kv')->execute();
		} catch (Throwable $e) {
			\Joomla\CMS\Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'warning');
		}
		return true;
	}

	/** The module needs VirtueMart's tables: without VirtueMart there is nothing to set up. */
	private static function boot() {
		$dir = JPATH_PLUGINS . '/vmpayment/coinspay';
		if (!is_file($dir . '/core/loader.php') || !is_file(JPATH_ADMINISTRATOR . '/components/com_virtuemart/helpers/config.php')) {
			return false;
		}
		require_once $dir . '/core/loader.php';
		require_once $dir . '/VmStore.php';
		return true;
	}
}
