<?php
/**
 * Webhook signature: x-cpay-signature: t=<unix>,v1=<hex>[,v1=<hex>…], HMAC-SHA256 of "<t>.<raw body>" with
 * the whsec_ secret; while a secret is rotated the header carries a v1 for each secret.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class CoinsPay_Signature {

	/** Seconds a signature stays valid either way. */
	const TOLERANCE = 300;

	/**
	 * @param string   $body   Raw request body.
	 * @param string   $header Value of x-cpay-signature.
	 * @param string   $secret whsec_… secret of the shop.
	 * @param int|null $now    Unix time; now by default.
	 * @return bool
	 */
	public static function verify($body, $header, $secret, $now = null) {
		$header = trim((string)$header);
		$secret = (string)$secret;
		if ($header === '' || $secret === '') {
			return false;
		}

		// t= once; v1= may come more than once while the shop rotates its secret: any match is enough.
		$time = null;
		$signatures = array();
		foreach (explode(',', $header) as $piece) {
			$eq = strpos($piece, '=');
			if ($eq === false || $eq === 0) {
				return false;
			}
			$name = trim(substr($piece, 0, $eq));
			$value = trim(substr($piece, $eq + 1));
			if ($name === 't') {
				if ($time !== null) {
					return false;
				}
				$time = $value;
			} elseif ($name === 'v1') {
				$signatures[] = $value;
			}
		}
		if ($time === null || !$signatures || !preg_match('/^\d{1,12}$/', $time)) {
			return false;
		}

		$now = $now === null ? time() : (int)$now;
		if (abs($now - (int)$time) > self::TOLERANCE) {
			return false;
		}
		$expected = hash_hmac('sha256', $time . '.' . $body, $secret);
		$ok = false;
		foreach ($signatures as $signature) {
			// Every candidate is compared, so the time does not tell which one matched.
			if (preg_match('/^[0-9a-f]{64}$/', $signature) && CoinsPay_Util::equals($expected, $signature)) {
				$ok = true;
			}
		}
		return $ok;
	}
}
