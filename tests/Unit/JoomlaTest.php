<?php
/**
 * The Joomla layer without Joomla: settings as each shop stores them, the cleaning of posted
 * settings, the key format, the language of a tag, the tables of a shop.
 */
use PHPUnit\Framework\TestCase;

require_once dirname(dirname(__DIR__)) . '/core/joomla/Db.php';
require_once dirname(dirname(__DIR__)) . '/core/joomla/Base.php';
require_once dirname(dirname(__DIR__)) . '/core/joomla/Front.php';
require_once dirname(dirname(__DIR__)) . '/core/joomla/Fields.php';
require_once dirname(dirname(__DIR__)) . '/virtuemart/VmStore.php';
require_once dirname(dirname(__DIR__)) . '/hikashop/HikaStore.php';
require_once dirname(dirname(__DIR__)) . '/joomshopping/JsStore.php';

class JoomlaTest extends TestCase {

	public function test_virtuemart_params() {
		$params = CoinsPay_VmStore::parseParams('api_key="cpk_test_x"|lifetime="60"|cancel_statuses=["4","8"]|min_amount=0|debug=""|');
		$this->assertSame('cpk_test_x', $params['api_key']);
		$this->assertSame('60', $params['lifetime']);
		$this->assertSame(array('4', '8'), $params['cancel_statuses']);
		$this->assertSame(0, $params['min_amount']);
		$this->assertSame('', $params['debug']);
	}

	public function test_hikashop_params_json_and_serialized() {
		$this->assertSame(array('api_key' => 'cpk_x', 'lifetime' => 30), CoinsPay_HikaStore::parseParams('{"api_key":"cpk_x","lifetime":30}'));
		$object = new stdClass();
		$object->api_key = 'cpk_y';
		$object->cancel_statuses = array('3');
		$this->assertSame(array('api_key' => 'cpk_y', 'cancel_statuses' => array('3')), CoinsPay_HikaStore::parseParams(serialize($object)));
		$this->assertSame(array(), CoinsPay_HikaStore::parseParams(''));
		// Another class in the data is not built.
		$this->assertSame(array(), CoinsPay_HikaStore::parseParams('O:8:"Evil1234":0:{}'));
	}

	public function test_joomshopping_params_json_and_lines() {
		$this->assertSame(array('api_key' => 'cpk_x'), CoinsPay_JsStore::parseParams('{"api_key":"cpk_x"}'));
		$this->assertSame(array('api_key' => 'cpk_z', 'api_url' => 'https://a.test/api/v1?x=1', 'cancel_statuses' => '3,9'), CoinsPay_JsStore::parseParams("api_key=cpk_z\napi_url=https://a.test/api/v1?x=1\ncancel_statuses=3,9\n"));
		$this->assertSame(array(), CoinsPay_JsStore::parseParams(''));
	}

	public function test_posted_settings_are_cleaned() {
		$clean = CoinsPay_JoomlaFields::clean(array('auto_return' => '1', 'debug' => '0', 'stablecoins_only' => 'yes', 'lifetime' => '5000', 'api_key' => ' cpk_k ', 'coinspay_panel' => ''));
		$this->assertSame(1, $clean['auto_return']);
		$this->assertSame(0, $clean['debug']);
		$this->assertSame(1, $clean['stablecoins_only']);
		$this->assertSame(CoinsPay_Settings::MAX_LIFETIME, $clean['lifetime']);
		$this->assertSame('cpk_k', $clean['api_key']);
		$this->assertArrayNotHasKey('coinspay_panel', $clean);
	}

	public function test_key_format() {
		$this->assertTrue(CoinsPay_JoomlaFields::keyLooksRight(''));
		$this->assertTrue(CoinsPay_JoomlaFields::keyLooksRight('cpk_test_AbC-1_2'));
		$this->assertTrue(CoinsPay_JoomlaFields::keyLooksRight('cpk_live1'));
		$this->assertFalse(CoinsPay_JoomlaFields::keyLooksRight('sk_live_1'));
		$this->assertFalse(CoinsPay_JoomlaFields::keyLooksRight("cpk_x\n"));
		$this->assertFalse(CoinsPay_JoomlaFields::keyLooksRight('cpk_x"><script>'));
	}

	public function test_language_of_a_tag() {
		$this->assertSame('ru', CoinsPay_JoomlaStore::lang('ru-RU'));
		$this->assertSame('en', CoinsPay_JoomlaStore::lang('en-GB'));
		$this->assertSame('en', CoinsPay_JoomlaStore::lang('de-DE'));
	}

	public function test_every_field_has_a_label_and_a_known_kind() {
		$fields = CoinsPay_JoomlaFields::definitions(new CoinsPay_Text('ru'));
		foreach (CoinsPay_Settings::$events as $event) {
			$this->assertArrayHasKey('status_' . $event, $fields);
		}
		foreach ($fields as $key => $field) {
			$this->assertContains($field['kind'], array('panel', 'title', 'text', 'password', 'url', 'number', 'flag', 'status', 'statuses'), $key);
			if ($field['kind'] !== 'panel') {
				$this->assertNotSame('', $field['label'], $key);
				$this->assertStringStartsNotWith('admin_', $field['label'], $key);
			}
		}
	}

	public function test_the_repo_uses_the_tables_of_the_shop() {
		$store = new FakeStore();
		$repo = new CoinsPay_Repo($store);
		$repo->findAny('ABC');
		$repo->methodsDue();
		$repo->stopMethod(7);
		$repo->globalSet('cron_last', '1');
		$sql = implode("\n", $store->queries);
		$this->assertStringContainsString('FROM `jos_coinspay_vm_invoice` WHERE invoice_id = \'abc\'', $sql);
		$this->assertStringNotContainsString('shop_id = 1 LIMIT', $store->queries[0]);
		$this->assertStringContainsString('SELECT DISTINCT shop_id FROM `jos_coinspay_vm_invoice`', $sql);
		$this->assertStringContainsString('SET next_poll = NULL WHERE shop_id = 7', $sql);
		$this->assertStringContainsString('REPLACE INTO `jos_coinspay_vm_kv` SET k = \'cron_last\'', $sql);
	}
}
