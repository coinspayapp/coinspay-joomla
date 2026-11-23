<?php
/**
 * The database of Joomla 3 to 6 for the core: plain SQL with full table names. Factory::getDbo()
 * is in every version up to 6 (deprecated, gone in 7); the container is the way after it.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class CoinsPay_JoomlaDb {

	/**
	 * @return \Joomla\Database\DatabaseDriver|\JDatabaseDriver
	 */
	public static function driver() {
		if (method_exists('Joomla\CMS\Factory', 'getDbo')) {
			return \Joomla\CMS\Factory::getDbo();
		}
		return \Joomla\CMS\Factory::getContainer()->get('Joomla\Database\DatabaseInterface');
	}

	/**
	 * Runs SQL; rows for SELECT (and SHOW), an empty array otherwise.
	 *
	 * @param string $sql
	 * @return array
	 */
	public static function query($sql) {
		$db = self::driver();
		$db->setQuery($sql);
		if (preg_match('/^\s*(SELECT|SHOW)\b/i', $sql)) {
			$rows = $db->loadAssocList();
			return is_array($rows) ? $rows : array();
		}
		$db->execute();
		return array();
	}

	public static function escape($value) {
		return self::driver()->escape((string)$value);
	}

	public static function quote($value) {
		return '\'' . self::escape($value) . '\'';
	}

	public static function prefix() {
		return self::driver()->getPrefix();
	}

	/**
	 * First column of the first row, or null.
	 *
	 * @param string $sql
	 * @return string|null
	 */
	public static function value($sql) {
		$rows = self::query($sql);
		if (!$rows) {
			return null;
		}
		$row = array_values($rows[0]);
		return $row[0] === null ? null : (string)$row[0];
	}
}
