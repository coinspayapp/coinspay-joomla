<?php
/**
 * The order status of an invoice event (event="paid"), or the statuses that cancel an order
 * (multiple="true"). Options are the order statuses of VirtueMart by id; optional events offer
 * "keep the status", the paid-like ones "as Paid".
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/base.php';

class JFormFieldCoinspaystatus extends CoinsPay_VmField {

	protected $type = 'Coinspaystatus';

	protected function getInput() {
		$t = self::text();
		$statuses = self::store()->statuses();
		if ((string)$this->element['multiple'] === 'true') {
			$value = $this->valueOrDefault();
			$selected = is_array($value) ? $value : explode(',', (string)$value);
			$selected = array_map('strval', $selected);
			$html = '<select name="' . self::e($this->name) . '[]" id="' . self::e($this->id) . '" multiple size="6" class="inputbox form-select" style="max-width: 24em;">';
			foreach ($statuses as $id => $name) {
				$html .= '<option value="' . (int)$id . '"' . (in_array((string)$id, $selected, true) ? ' selected' : '') . '>' . self::e($name) . '</option>';
			}
			return $html . '</select>';
		}
		$event = (string)$this->element['event'];
		$value = (string)$this->valueOrDefault();
		$options = array();
		if (in_array($event, CoinsPay_Settings::$paidLike, true)) {
			$options[CoinsPay_Settings::SAME_AS_PAID] = $t->t('admin_status_same_as_paid');
		} elseif (!in_array($event, CoinsPay_Settings::$required, true)) {
			$options['0'] = $t->t('admin_status_keep');
		} else {
			$options[''] = $t->t('admin_status_choose');
		}
		foreach ($statuses as $id => $name) {
			$options[(string)$id] = $name;
		}
		$html = '<select name="' . self::e($this->name) . '" id="' . self::e($this->id) . '" class="inputbox form-select" style="max-width: 24em;">';
		foreach ($options as $option => $label) {
			$html .= '<option value="' . self::e($option) . '"' . ((string)$option === $value ? ' selected' : '') . '>' . self::e($label) . '</option>';
		}
		return $html . '</select>';
	}
}
