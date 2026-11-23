<?php
/**
 * A yes/no setting of CoinsPay as a select: it looks the same in every Joomla administrator.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/base.php';

class JFormFieldCoinspayflag extends CoinsPay_VmField {

	protected $type = 'Coinspayflag';

	protected function getInput() {
		$t = self::text();
		$value = (string)(int)$this->valueOrDefault();
		$html = '<select name="' . self::e($this->name) . '" id="' . self::e($this->id) . '" class="inputbox form-select" style="max-width: 10em;">';
		foreach (array('1' => $t->t('admin_yes'), '0' => $t->t('admin_no')) as $option => $label) {
			$html .= '<option value="' . $option . '"' . ((string)$option === $value ? ' selected' : '') . '>' . self::e($label) . '</option>';
		}
		return $html . '</select>';
	}
}
