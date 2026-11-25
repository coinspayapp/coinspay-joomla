<?php
/**
 * The settings of a payment method for the shops that draw them from PHP (HikaShop,
 * JoomShopping): the list of fields with labels and help from the dictionary of the module, and
 * the HTML of each control. VirtueMart draws the same fields from its XML form.
 *
 * @copyright Copyright (C) 2026 CoinsPay
 * @license   GNU General Public License version 3 or later; see LICENSE
 */
defined('_JEXEC') or die;

class CoinsPay_JoomlaFields {

	/**
	 * key => {kind, label, help, event}. Kinds: panel, title, text, password, url, number, flag,
	 * status (one event), statuses (the cancel statuses).
	 *
	 * @return array
	 */
	public static function definitions(CoinsPay_Text $t) {
		$fields = array(
			'coinspay_panel' => array('kind' => 'panel', 'label' => ''),
			'group_connection' => array('kind' => 'title', 'label' => $t->t('admin_group_connection')),
			'api_key' => array('kind' => 'text', 'label' => $t->t('admin_api_key'), 'help' => $t->t('admin_api_key_help')),
			'webhook_secret' => array('kind' => 'password', 'label' => $t->t('admin_webhook_secret'), 'help' => $t->t('admin_webhook_secret_help')),
			'api_url' => array('kind' => 'url', 'label' => $t->t('admin_api_url'), 'help' => $t->t('admin_api_url_help')),
			'group_payment' => array('kind' => 'title', 'label' => $t->t('admin_group_payment')),
			'lifetime' => array('kind' => 'number', 'label' => $t->t('admin_lifetime'), 'help' => $t->t('admin_lifetime_help')),
			'auto_return' => array('kind' => 'flag', 'label' => $t->t('admin_auto_return'), 'help' => $t->t('admin_auto_return_help')),
			'stablecoins_only' => array('kind' => 'flag', 'label' => $t->t('admin_stablecoins')),
			'buyer_pays_fee' => array('kind' => 'flag', 'label' => $t->t('admin_buyer_fee'), 'help' => $t->t('admin_buyer_fee_help')),
			'buyer_pays_network' => array('kind' => 'flag', 'label' => $t->t('admin_buyer_network')),
			'test_buyer_only' => array('kind' => 'flag', 'label' => $t->t('admin_test_buyer_only'), 'help' => $t->t('admin_test_buyer_help')),
			'group_statuses' => array('kind' => 'title', 'label' => $t->t('admin_group_statuses'), 'help' => $t->t('admin_group_statuses_help')),
		);
		foreach (CoinsPay_Settings::$events as $event) {
			$fields['status_' . $event] = array('kind' => 'status', 'label' => $t->t('admin_event_' . $event), 'event' => $event);
		}
		$fields['cancel_statuses'] = array('kind' => 'statuses', 'label' => $t->t('admin_cancel_statuses'), 'help' => $t->t('admin_cancel_statuses_help'));
		$fields['group_other'] = array('kind' => 'title', 'label' => $t->t('admin_group_other'));
		$fields['debug'] = array('kind' => 'flag', 'label' => $t->t('admin_debug'), 'help' => $t->t('admin_debug_help'));
		return $fields;
	}

	/**
	 * HTML of one control.
	 *
	 * @param array                $field   A definition.
	 * @param string               $name    Name of the posted value.
	 * @param string               $id
	 * @param mixed                $value   Saved value, or null.
	 * @param CoinsPay_JoomlaStore $store   For defaults and order statuses.
	 * @param CoinsPay_Text        $t
	 * @param bool                 $commaList The shop keeps no arrays (JoomShopping 4): the cancel
	 *                                        statuses are posted as "1,4" by a hidden field.
	 * @return string
	 */
	public static function control($field, $key, $name, $id, $value, CoinsPay_JoomlaStore $store, CoinsPay_Text $t, $commaList = false) {
		if ($value === null || $value === '' || $value === array()) {
			$value = $store->setting($key);
		}
		$e = array('CoinsPay_JoomlaFront', 'e');
		switch ($field['kind']) {
			case 'text':
			case 'password':
			case 'url':
			case 'number':
				$extra = $field['kind'] === 'password' ? ' autocomplete="new-password"' : ' autocomplete="off"';
				if ($field['kind'] === 'number') {
					$extra .= ' min="' . CoinsPay_Settings::MIN_LIFETIME . '" max="' . CoinsPay_Settings::MAX_LIFETIME . '" step="1"';
				}
				if ($key === 'api_url') {
					$extra .= ' placeholder="' . CoinsPay_Settings::DEFAULT_API_URL . '"';
				}
				return '<input type="' . $field['kind'] . '" id="' . call_user_func($e, $id) . '" name="' . call_user_func($e, $name) . '" value="' . call_user_func($e, is_array($value) ? '' : $value)
					. '" class="inputbox form-control" style="max-width: 32em;"' . $extra . ' spellcheck="false" />';
			case 'flag':
				$value = (string)(int)$value;
				$html = '<select id="' . call_user_func($e, $id) . '" name="' . call_user_func($e, $name) . '" class="inputbox custom-select form-select" style="max-width: 10em;">';
				foreach (array('1' => $t->t('admin_yes'), '0' => $t->t('admin_no')) as $option => $label) {
					$html .= '<option value="' . $option . '"' . ((string)$option === $value ? ' selected' : '') . '>' . call_user_func($e, $label) . '</option>';
				}
				return $html . '</select>';
			case 'status':
				$event = $field['event'];
				$options = array();
				if (in_array($event, CoinsPay_Settings::$paidLike, true)) {
					$options[CoinsPay_Settings::SAME_AS_PAID] = $t->t('admin_status_same_as_paid');
				} elseif (!in_array($event, CoinsPay_Settings::$required, true)) {
					$options['0'] = $t->t('admin_status_keep');
				} else {
					$options[''] = $t->t('admin_status_choose');
				}
				foreach ($store->statuses() as $statusId => $label) {
					$options[(string)$statusId] = $label;
				}
				$html = '<select id="' . call_user_func($e, $id) . '" name="' . call_user_func($e, $name) . '" class="inputbox custom-select form-select" style="max-width: 24em;">';
				foreach ($options as $option => $label) {
					$html .= '<option value="' . call_user_func($e, $option) . '"' . ((string)$option === (string)$value ? ' selected' : '') . '>' . call_user_func($e, $label) . '</option>';
				}
				return $html . '</select>';
			case 'statuses':
				$selected = array_map('strval', is_array($value) ? $value : explode(',', (string)$value));
				$selectName = $commaList ? 'coinspay_' . $key . '_list[]' : $name . '[]';
				$html = '<select id="' . call_user_func($e, $id) . '" name="' . call_user_func($e, $selectName) . '" multiple size="6" class="inputbox custom-select form-select" style="max-width: 24em;"'
					. ($commaList ? ' onchange="var v=[];for(var i=0;i<this.options.length;i++){if(this.options[i].selected){v.push(this.options[i].value);}}document.getElementById(\'' . call_user_func($e, $id) . '_value\').value=v.join(\',\');"' : '') . '>';
				foreach ($store->statuses() as $statusId => $label) {
					$html .= '<option value="' . (int)$statusId . '"' . (in_array((string)$statusId, $selected, true) ? ' selected' : '') . '>' . call_user_func($e, $label) . '</option>';
				}
				$html .= '</select>';
				if ($commaList) {
					$html .= '<input type="hidden" id="' . call_user_func($e, $id) . '_value" name="' . call_user_func($e, $name) . '" value="' . call_user_func($e, implode(',', array_filter($selected, 'strlen'))) . '" />';
				}
				return $html;
		}
		return '';
	}

	/**
	 * Cleans posted settings before the shop saves them: flags 1/0, minutes in range, trimmed
	 * text; the panel is not a setting.
	 *
	 * @param array $params
	 * @return array
	 */
	public static function clean($params) {
		foreach (array('auto_return', 'stablecoins_only', 'buyer_pays_fee', 'buyer_pays_network', 'test_buyer_only', 'debug') as $flag) {
			if (isset($params[$flag])) {
				$params[$flag] = (int)(bool)$params[$flag];
			}
		}
		if (isset($params['lifetime']) && $params['lifetime'] !== '') {
			$params['lifetime'] = CoinsPay_Settings::clampLifetime($params['lifetime']);
		}
		foreach (array('api_key', 'webhook_secret', 'api_url') as $text) {
			if (isset($params[$text])) {
				$params[$text] = trim((string)$params[$text]);
			}
		}
		unset($params['coinspay_panel']);
		return $params;
	}

	/**
	 * The API address is empty (CoinsPay itself) or https://. Plain http:// only to the machine
	 * itself or a private network, where a test server of CoinsPay may run.
	 */
	public static function apiUrlOk($url) {
		return trim((string)$url) === '' || CoinsPay_ApiClient::addressAllowed($url);
	}

	/**
	 * Values that are not saved as typed: a key in another format and an address without https
	 * keep what was saved before, and the admin reads why.
	 *
	 * @param array         $params Posted settings, cleaned.
	 * @param array         $saved  Settings saved before.
	 * @param CoinsPay_Text $t
	 * @return array {0: array settings to save, 1: string[] messages}
	 */
	public static function guard($params, $saved, CoinsPay_Text $t) {
		$errors = array();
		if (isset($params['api_key']) && !self::keyLooksRight($params['api_key'])) {
			$old = isset($saved['api_key']) ? trim((string)$saved['api_key']) : '';
			$params['api_key'] = self::keyLooksRight($old) ? $old : '';
			$errors[] = $t->t('admin_bad_key_format');
		}
		if (isset($params['api_url']) && !self::apiUrlOk($params['api_url'])) {
			$old = isset($saved['api_url']) ? trim((string)$saved['api_url']) : '';
			$params['api_url'] = self::apiUrlOk($old) ? $old : '';
			$errors[] = $t->t('admin_bad_api_url');
		}
		return array($params, $errors);
	}

	/** The key has the format of CoinsPay keys (or is empty). */
	public static function keyLooksRight($key) {
		return (string)$key === '' || (bool)preg_match('/^cpk_[A-Za-z0-9_-]+$/D', (string)$key);
	}
}
