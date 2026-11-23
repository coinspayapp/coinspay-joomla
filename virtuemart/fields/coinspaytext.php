<?php
/**
 * A text input of the CoinsPay settings: inputtype="password" for the webhook secret,
 * "number" for minutes.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/base.php';

class JFormFieldCoinspaytext extends CoinsPay_VmField {

	protected $type = 'Coinspaytext';

	protected function getInput() {
		$type = (string)$this->element['inputtype'];
		$type = in_array($type, array('password', 'number', 'url'), true) ? $type : 'text';
		$extra = $type === 'password' ? ' autocomplete="new-password"' : ' autocomplete="off"';
		if ($type === 'number') {
			$extra .= ' min="' . self::e($this->element['min']) . '" max="' . self::e($this->element['max']) . '" step="1"';
		}
		if ((string)$this->element['placeholder'] !== '') {
			$extra .= ' placeholder="' . self::e($this->element['placeholder']) . '"';
		}
		return '<input type="' . $type . '" name="' . self::e($this->name) . '" id="' . self::e($this->id) . '" value="' . self::e($this->valueOrDefault())
			. '" class="inputbox form-control" style="max-width: 32em;"' . $extra . ' spellcheck="false" />';
	}
}
