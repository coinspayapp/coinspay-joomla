<?php
/**
 * The task "CoinsPay: check invoices" of the Joomla scheduler (Joomla 4.1+): one polling run over
 * the payment methods of the shop. A trait, used with TaskPluginTrait by the task plugin of each
 * shop (TaskPluginTrait reads self::TASKS_MAP of the class that uses it). Loaded only by the task
 * plugins, which Joomla 3 never runs.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;

trait CoinsPay_JoomlaTaskRoutine {

	public static function getSubscribedEvents(): array {
		return array(
			'onTaskOptionsList' => 'advertiseRoutines',
			'onExecuteTask' => 'standardRoutineHandler',
			'onContentPrepareForm' => 'enhanceTaskItemForm',
		);
	}

	/**
	 * Loads the shop layer of the module and gives the factory and the method list.
	 *
	 * @return array {0: callable factory, 1: callable methods}
	 */
	abstract protected function shop();

	protected function poll(ExecuteTaskEvent $event): int {
		list($factory, $methods) = $this->shop();
		$checked = CoinsPay_JoomlaFront::poll($factory, $methods);
		$this->logTask('CoinsPay: checked ' . $checked . ' invoice(s)');
		return Status::OK;
	}
}
