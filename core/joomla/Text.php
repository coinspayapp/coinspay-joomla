<?php
/**
 * Texts of the module from the language files of Joomla: COINSPAY_<KEY> in the file of the shop
 * part (plg_hikashoppayment_coinspay.ini and the like). A translation installed with Joomla in
 * administrator/language wins over the files the extension brings, overrides of Joomla apply,
 * and a key the language lacks comes in English.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;

class CoinsPay_JoomlaText extends CoinsPay_Text {

	/** @var array "tag|extension" → Language|null, per request */
	private static $languages = array();

	/** @var string */
	private $tag;

	/** @var string */
	private $extension;

	/** @var string */
	private $dir;

	/**
	 * @param string $tag       Language tag of Joomla: de-DE.
	 * @param string $extension Name of the language files: plg_hikashoppayment_coinspay.
	 * @param string $dir       Folder of the extension with its own language/ folder.
	 */
	public function __construct($tag, $extension, $dir) {
		parent::__construct('en');
		$this->tag = preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', (string)$tag) ? (string)$tag : 'en-GB';
		$this->extension = (string)$extension;
		$this->dir = (string)$dir;
	}

	protected function lookup($key) {
		$constant = 'COINSPAY_' . strtoupper($key);
		foreach (array_unique(array($this->tag, 'en-GB')) as $tag) {
			$language = $this->language($tag);
			if ($language && $language->hasKey($constant)) {
				return $language->_($constant);
			}
		}
		return parent::lookup($key);
	}

	/** The language of a tag with the file of the extension loaded, or null. */
	private function language($tag) {
		$id = $tag . '|' . $this->extension;
		if (array_key_exists($id, self::$languages)) {
			return self::$languages[$id];
		}
		try {
			$language = Factory::getLanguage();
			if ($language->getTag() !== $tag) {
				$factory = 'Joomla\CMS\Language\LanguageFactoryInterface';
				// Joomla 4+ makes languages with its factory; Joomla 3 keeps one instance per tag.
				$language = interface_exists($factory) ? Factory::getContainer()->get($factory)->createLanguage($tag, false) : Language::getInstance($tag);
			}
			if (!$language->load($this->extension, JPATH_ADMINISTRATOR, $tag, false, false)) {
				$language->load($this->extension, $this->dir, $tag, false, false);
			}
		} catch (Throwable $e) {
			$language = null;
		}
		return self::$languages[$id] = $language;
	}
}
