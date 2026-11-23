<?php
/**
 * The CoinsPay panel at the top of the settings: state, connection, webhook, test buyer, polling,
 * last invoices. Nothing is saved from it.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/base.php';

class JFormFieldCoinspaypanel extends CoinsPay_VmField {

	protected $type = 'Coinspaypanel';

	protected function getLabel() {
		return '';
	}

	protected function getInput() {
		$plugin = self::current();
		if (!$plugin) {
			$plugin = new CoinsPay_Plugin(new CoinsPay_VmStore(0, array()));
			$panel = new CoinsPay_JoomlaPanel($plugin);
			return $panel->render(false);
		}
		try {
			$plugin->store->install();
		} catch (Exception $e) {
			$plugin->store->log('install on the settings page: ' . $e->getMessage(), true);
		}
		$panel = new CoinsPay_JoomlaPanel($plugin);
		return $panel->render(true);
	}
}
