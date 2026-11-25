<?php
/**
 * Texts of the module by key: order notes, the settings screen, messages to the buyer. In Joomla
 * they are strings of the extension's language files (COINSPAY_<KEY>, see CoinsPay_JoomlaText),
 * so shops translate and override them like any Joomla text. The build writes the English and
 * Russian files from the dictionaries in lang/, which the unit tests read directly.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class CoinsPay_Text {

	/** @var array */
	private $strings;

	/** @var array */
	private $fallback;

	/**
	 * @param string $lang en or ru: the dictionary in lang/ (none in the built extensions).
	 */
	public function __construct($lang) {
		$this->fallback = self::load('en');
		$this->strings = $lang === 'en' ? $this->fallback : self::load($lang);
	}

	/**
	 * Text by key with sprintf arguments: t('note_paid', $number, $payments).
	 *
	 * @param string $key
	 * @return string
	 */
	public function t($key) {
		$args = func_get_args();
		array_shift($args);
		$text = $this->lookup((string)$key);
		if ($text === null) {
			$text = (string)$key;
		}
		if (!$args) {
			return $text;
		}
		// A translation with other placeholders than the English text keeps the values readable.
		try {
			$out = @vsprintf($text, $args);
		} catch (Throwable $e) {
			$out = false;
		}
		return $out === false ? $text . ' ' . implode(' ', $args) : $out;
	}

	/**
	 * The text of a key, or null when there is none.
	 *
	 * @param string $key
	 * @return string|null
	 */
	protected function lookup($key) {
		if (isset($this->strings[$key])) {
			return $this->strings[$key];
		}
		return isset($this->fallback[$key]) ? $this->fallback[$key] : null;
	}

	private static function load($lang) {
		$file = dirname(__FILE__) . '/lang/' . preg_replace('/[^a-z]/', '', (string)$lang) . '.php';
		if (!is_file($file)) {
			return array();
		}
		$strings = include $file;
		return is_array($strings) ? $strings : array();
	}
}
