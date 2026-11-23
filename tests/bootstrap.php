<?php
/**
 * Unit tests of the CoinsPay core: no Joomla, a fake shop where one is needed.
 */
require dirname(__DIR__) . '/vendor/autoload.php';
define('COINSPAY_TESTS', true);
define('_JEXEC', 1);
require dirname(__DIR__) . '/core/loader.php';
require __DIR__ . '/FakeStore.php';
