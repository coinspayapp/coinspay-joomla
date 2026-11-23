<?php
/**
 * CoinsPay for JoomShopping: the task "CoinsPay: check invoices" of the Joomla scheduler (Joomla 4.1+).
 * The code of the module comes from the JoomShopping part of the package.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

$coinspayDir = JPATH_SITE . '/components/com_jshopping/payments/pm_coinspay';
if (!is_file($coinspayDir . '/core/joomla/TaskPlugin.php') || !trait_exists('Joomla\\Component\\Scheduler\\Administrator\\Traits\\TaskPluginTrait')) {
	// The JoomShopping part is not installed, or Joomla has no scheduler: the task does nothing.
	return;
}
require_once $coinspayDir . '/core/loader.php';
require_once $coinspayDir . '/core/joomla/TaskPlugin.php';
require_once $coinspayDir . '/JsStore.php';

class PlgTaskCoinspayjs extends \Joomla\CMS\Plugin\CMSPlugin implements \Joomla\Event\SubscriberInterface {

	use \Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
	use CoinsPay_JoomlaTaskRoutine;

	const TASKS_MAP = array(
		'coinspay.js.poll' => array('langConstPrefix' => 'PLG_TASK_COINSPAYJS_POLL', 'method' => 'poll'),
	);

	protected $autoloadLanguage = true;

	protected function shop() {
		CoinsPay_JsStore::bootJs();
		return array(array('CoinsPay_JsStore', 'plugin'), array('CoinsPay_JsStore', 'methods'));
	}
}
