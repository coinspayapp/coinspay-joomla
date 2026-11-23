<?php
/**
 * A heading between groups of the CoinsPay settings.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

require_once __DIR__ . '/base.php';

class JFormFieldCoinspayheading extends CoinsPay_VmField {

	protected $type = 'Coinspayheading';

	protected function getLabel() {
		return '';
	}

	protected function getInput() {
		$html = '<h4 style="margin: 1.2em 0 .3em;">' . self::e($this->element['label']) . '</h4>';
		if ((string)$this->element['description'] !== '') {
			$html .= '<p class="muted text-muted">' . self::e($this->element['description']) . '</p>';
		}
		return $html;
	}
}
