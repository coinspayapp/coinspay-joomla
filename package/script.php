<?php
/**
 * Installer of the CoinsPay package for one shop (the build names the class and the shop): turns
 * the payment plugin on, and on Joomla 4.1+ the task plugin with its task "CoinsPay: check
 * invoices" every 5 minutes; on Joomla 3 the task plugin stays off. Uninstall removes the task.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

use Joomla\CMS\Factory;

class pkg_coinspay_SHOPKEYInstallerScript {

	/** vm, hika or js */
	const SHOP = 'SHOPCODE';

	const SHOP_NAME = 'SHOPNAME';

	public function preflight($type, $parent) {
		if (version_compare(PHP_VERSION, '7.0', '<')) {
			Factory::getApplication()->enqueueMessage('CoinsPay needs PHP 7.0 or newer.', 'error');
			return false;
		}
		return true;
	}

	public function postflight($type, $parent) {
		// An update keeps what the admin turned off; the task is made again only when it is missing.
		if (!in_array($type, array('install', 'update', 'discover_install'), true)) {
			return true;
		}
		try {
			$this->enable($type !== 'update');
		} catch (Throwable $e) {
			Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'warning');
		}
		return true;
	}

	public function uninstall($parent) {
		try {
			$db = Factory::getDbo();
			if (self::hasScheduler()) {
				$db->setQuery('DELETE FROM #__scheduler_tasks WHERE type = ' . $db->quote(self::routine()))->execute();
			}
			// The parts clean up too; the package does it once more, in case a part's script did not run.
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_' . self::SHOP . '_invoice')->execute();
			$db->setQuery('DROP TABLE IF EXISTS #__coinspay_' . self::SHOP . '_kv')->execute();
			//<js>
			$db->setQuery('UPDATE #__jshopping_payment_method SET payment_publish = 0 WHERE scriptname = ' . $db->quote('pm_coinspay') . ' OR payment_class = ' . $db->quote('pm_coinspay'))->execute();
			//</js>
		} catch (Throwable $e) {
			Factory::getApplication()->enqueueMessage('CoinsPay: ' . $e->getMessage(), 'warning');
		}
		return true;
	}

	private function enable($fresh) {
		$db = Factory::getDbo();
		//<vm>
		if ($fresh) {
			$db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE type = \'plugin\' AND folder = \'vmpayment\' AND element = \'coinspay\'')->execute();
		}
		//</vm>
		//<hika>
		if ($fresh) {
			$db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE type = \'plugin\' AND folder = \'hikashoppayment\' AND element = \'coinspay\'')->execute();
		}
		//</hika>
		$scheduler = self::hasScheduler();
		if ($fresh || !$scheduler) {
			$db->setQuery('UPDATE #__extensions SET enabled = ' . ($scheduler ? 1 : 0) . ' WHERE type = \'plugin\' AND folder = \'task\' AND element = ' . $db->quote('coinspay' . self::SHOP))->execute();
		}
		if (!$scheduler || (int)$db->setQuery('SELECT COUNT(*) FROM #__scheduler_tasks WHERE type = ' . $db->quote(self::routine()))->loadResult()) {
			return;
		}
		$now = Factory::getDate()->toSql();
		// The scheduler exists from Joomla 4.1, where the identity of the application replaces getUser().
		$user = Factory::getApplication()->getIdentity();
		$values = array(
			'title' => 'CoinsPay: check invoices (' . self::SHOP_NAME . ')',
			'type' => self::routine(),
			'execution_rules' => '{"rule-type":"interval-minutes","interval-minutes":"5","exec-day":"01","exec-time":"00:00"}',
			'cron_rules' => '{"type":"interval","exp":"PT5M"}',
			'state' => 1,
			'next_execution' => $now,
			'params' => '{"individual_log":false,"log_file":"","notifications":{"success_mail":"0","failure_mail":"0","fatal_failure_mail":"1","orphan_mail":"1"}}',
			'note' => '',
			'created' => $now,
			'created_by' => $user ? (int)$user->id : 0,
		);
		$columns = array();
		foreach ($db->setQuery('SHOW COLUMNS FROM #__scheduler_tasks')->loadAssocList() as $column) {
			$columns[$column['Field']] = $column;
		}
		foreach ($columns as $name => $column) {
			if (!array_key_exists($name, $values) && $column['Null'] === 'NO' && $column['Default'] === null && $column['Extra'] !== 'auto_increment') {
				$values[$name] = preg_match('/int/', $column['Type']) ? 0 : (preg_match('/date|time/', $column['Type']) ? $now : '');
			}
		}
		$names = array();
		$quoted = array();
		foreach (array_intersect_key($values, $columns) as $name => $value) {
			$names[] = $db->quoteName($name);
			$quoted[] = is_int($value) ? (string)$value : $db->quote($value);
		}
		$db->setQuery('INSERT INTO #__scheduler_tasks (' . implode(', ', $names) . ') VALUES (' . implode(', ', $quoted) . ')')->execute();
	}

	private static function routine() {
		return 'coinspay.' . self::SHOP . '.poll';
	}

	/** The scheduler of Joomla 4.1+. */
	private static function hasScheduler() {
		if (version_compare(JVERSION, '4.1', '<')) {
			return false;
		}
		$db = Factory::getDbo();
		return (bool)$db->setQuery('SHOW TABLES LIKE ' . $db->quote($db->getPrefix() . 'scheduler_tasks'))->loadResult();
	}
}
