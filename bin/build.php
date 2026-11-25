<?php
/**
 * Builds CoinsPay for the Joomla shops. dist/build/ gets each extension unpacked (the shop part
 * with its own copy of the core, the task plugin of the scheduler) and each package; where PHP
 * has the zip extension (the composer:2 image) dist/ also gets the release archives, one Joomla
 * package per shop, installed with Extensions → Install:
 *
 *   coinspay-virtuemart-<version>.zip    plg_vmpayment_coinspay + plg_task_coinspayvm
 *   coinspay-hikashop-<version>.zip      plg_hikashoppayment_coinspay + plg_task_coinspayhika
 *   coinspay-joomshopping-<version>.zip  file_coinspay_joomshopping (pm_coinspay) + plg_task_coinspayjs
 *
 * and updates/coinspay-<shop>.xml, the update server of each package for that version.
 *
 *   php bin/build.php
 */
$root = dirname(__DIR__);
$dist = $root . '/dist';
$build = $dist . '/build';

function remove_tree($dir) {
	if (!is_dir($dir)) {
		return;
	}
	$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($items as $item) {
		$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
	}
	rmdir($dir);
}

function copy_tree($from, $to) {
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS));
	foreach ($files as $file) {
		$target = $to . substr($file->getPathname(), strlen($from));
		if (!is_dir(dirname($target))) {
			mkdir(dirname($target), 0755, true);
		}
		copy($file->getPathname(), $target);
	}
}

/** A zip of a folder, its files at the root of the archive, in a stable order. */
function zip_dir($dir, $zipFile) {
	if (is_file($zipFile)) {
		unlink($zipFile);
	}
	$zip = new ZipArchive();
	if ($zip->open($zipFile, ZipArchive::CREATE) !== true) {
		fail('cannot write ' . $zipFile);
	}
	$files = array();
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
		$files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
	}
	sort($files);
	foreach ($files as $name) {
		$zip->addFile($dir . '/' . $name, $name);
	}
	$zip->close();
}

function fail($message) {
	fwrite(STDERR, $message . "\n");
	exit(1);
}

/** The update server of a package for Joomla: the version, its release archive and the checksum. */
function update_xml($key, $name, $version, $zip) {
	$release = 'https://github.com/coinspayapp/coinspay-joomla/releases';
	$lines = array(
		'<?xml version="1.0" encoding="utf-8"?>',
		'<updates>',
		"\t<update>",
		"\t\t<name>CoinsPay for $name</name>",
		"\t\t<description>Crypto payments for $name through CoinsPay</description>",
		"\t\t<element>pkg_coinspay_$key</element>",
		"\t\t<type>package</type>",
		"\t\t<client>site</client>",
		"\t\t<version>$version</version>",
		"\t\t<infourl title=\"CoinsPay for $name $version\">$release/tag/v$version</infourl>",
		"\t\t<downloads>",
		"\t\t\t<downloadurl type=\"full\" format=\"zip\">$release/download/v$version/coinspay-$key-$version.zip</downloadurl>",
		"\t\t</downloads>",
		"\t\t<sha512>" . hash_file('sha512', $zip) . '</sha512>',
		"\t\t" . '<targetplatform name="joomla" version="(3\.10|[456]\.)"/>',
		"\t\t<php_minimum>7.0</php_minimum>",
		"\t\t<maintainer>CoinsPay</maintainer>",
		"\t\t<maintainerurl>https://coinspay.app</maintainerurl>",
		"\t</update>",
		'</updates>',
	);
	return implode("\n", $lines) . "\n";
}

function check_version($file, $version) {
	if (!preg_match('#<version>' . preg_quote($version, '#') . '</version>#', file_get_contents($file))) {
		fail(basename($file) . ': the version is not ' . $version);
	}
}

/**
 * The texts of the core as strings of a Joomla language file: COINSPAY_<KEY>="…", added to the
 * file the shop part brings ($file may not exist yet). The dictionaries in core/lang stay out of
 * the extensions.
 */
function add_core_strings($file, $lang, $root) {
	// The dictionaries start with the guard of Joomla.
	if (!defined('_JEXEC')) {
		define('_JEXEC', 1);
	}
	$strings = include $root . '/core/lang/' . $lang . '.php';
	$lines = is_file($file) ? rtrim(file_get_contents($file)) . "\n" : '';
	$lines .= "\n; Texts of CoinsPay: order notes, messages to the buyer, the settings.\n";
	foreach ($strings as $key => $value) {
		// A double quote, a backslash or a line break would need escapes that differ between
		// Joomla 3 and Joomla 4+: the dictionaries use typographic quotes instead.
		if (!preg_match('/^[a-z0-9_]+$/', $key) || strpbrk($value, "\"\\\r\n") !== false) {
			fail('core/lang/' . $lang . '.php: ' . $key . ' cannot go to a Joomla language file');
		}
		$lines .= 'COINSPAY_' . strtoupper($key) . '="' . $value . '"' . "\n";
	}
	if (!is_dir(dirname($file))) {
		mkdir(dirname($file), 0755, true);
	}
	file_put_contents($file, $lines);
}

preg_match("/const VERSION = '([^']+)'/", file_get_contents($root . '/core/Plugin.php'), $match);
$version = $match[1];
$zips = class_exists('ZipArchive');

remove_tree($build);
mkdir($build, 0755, true);

// The shop parts.
$vm = $build . '/plg_vmpayment_coinspay';
copy_tree($root . '/virtuemart', $vm);
copy_tree($root . '/core', $vm . '/core');
remove_tree($vm . '/core/lang');
add_core_strings($vm . '/language/en-GB/en-GB.plg_vmpayment_coinspay.ini', 'en', $root);
add_core_strings($vm . '/language/ru-RU/ru-RU.plg_vmpayment_coinspay.ini', 'ru', $root);
check_version($vm . '/coinspay.xml', $version);

$hika = $build . '/plg_hikashoppayment_coinspay';
copy_tree($root . '/hikashop', $hika);
copy_tree($root . '/core', $hika . '/core');
remove_tree($hika . '/core/lang');
add_core_strings($hika . '/language/en-GB/en-GB.plg_hikashoppayment_coinspay.ini', 'en', $root);
add_core_strings($hika . '/language/ru-RU/ru-RU.plg_hikashoppayment_coinspay.ini', 'ru', $root);
check_version($hika . '/coinspay.xml', $version);

// JoomShopping: a "file" extension of Joomla that puts pm_coinspay into the payments of JoomShopping.
$js = $build . '/coinspay_joomshopping';
mkdir($js . '/pm_coinspay', 0755, true);
foreach (array('coinspay_joomshopping.xml', 'script.php') as $file) {
	copy($root . '/joomshopping/' . $file, $js . '/' . $file);
}
copy_tree($root . '/joomshopping/language', $js . '/language');
foreach (array('pm_coinspay.php', 'JsStore.php') as $file) {
	copy($root . '/joomshopping/' . $file, $js . '/pm_coinspay/' . $file);
}
copy_tree($root . '/core', $js . '/pm_coinspay/core');
remove_tree($js . '/pm_coinspay/core/lang');
add_core_strings($js . '/pm_coinspay/language/en-GB/en-GB.files_coinspay_joomshopping.ini', 'en', $root);
add_core_strings($js . '/pm_coinspay/language/ru-RU/ru-RU.files_coinspay_joomshopping.ini', 'ru', $root);
check_version($js . '/coinspay_joomshopping.xml', $version);

// The task plugins of the scheduler: they load the core of their shop part.
foreach (array('vm', 'hika', 'js') as $code) {
	copy_tree($root . '/task/coinspay' . $code, $build . '/plg_task_coinspay' . $code);
	check_version($build . '/plg_task_coinspay' . $code . '/coinspay' . $code . '.xml', $version);
}

// Each extension carries the GPL text (JED: the licence goes with the code).
foreach (array('plg_vmpayment_coinspay', 'plg_hikashoppayment_coinspay', 'coinspay_joomshopping', 'plg_task_coinspayvm', 'plg_task_coinspayhika', 'plg_task_coinspayjs') as $part) {
	copy($root . '/LICENSE', $build . '/' . $part . '/LICENSE');
}

// Every PHP file starts with the GPL notice and the guard of Joomla (JED rules PH1 and PH2) and
// keeps to Joomla 3 to 6 and PHP 7.0.
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($build, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
	if (substr($file->getFilename(), -4) !== '.php') {
		continue;
	}
	$code = file_get_contents($file->getPathname());
	if (strpos($code, "defined('_JEXEC') or die;") === false) {
		fail('no _JEXEC guard: ' . substr($file->getPathname(), strlen($build) + 1));
	}
	if (strpos(substr($code, 0, 1500), 'GNU General Public License') === false) {
		fail('no GPL notice at the top: ' . substr($file->getPathname(), strlen($build) + 1));
	}
	foreach (array('/\bJ(Factory|Text|Uri|Route|Log|Version|Http|Table|Form|Language)::/', '/::class\b/', '/\bfn\s*\(/', '/\?->/', '/\bmatch\s*\(/', '/\?\?=/') as $pattern) {
		if (preg_match($pattern, $code, $m)) {
			fail('not for Joomla 3 to 6 or PHP 7.0 (' . $m[0] . '): ' . substr($file->getPathname(), strlen($build) + 1));
		}
	}
}

// The packages.
$packages = array(
	'virtuemart' => array('vm', 'VirtueMart', array(
		array('plg_vmpayment_coinspay', '<file type="plugin" id="coinspay" group="vmpayment">plg_vmpayment_coinspay.zip</file>'),
		array('plg_task_coinspayvm', '<file type="plugin" id="coinspayvm" group="task">plg_task_coinspayvm.zip</file>'),
	)),
	'hikashop' => array('hika', 'HikaShop', array(
		array('plg_hikashoppayment_coinspay', '<file type="plugin" id="coinspay" group="hikashoppayment">plg_hikashoppayment_coinspay.zip</file>'),
		array('plg_task_coinspayhika', '<file type="plugin" id="coinspayhika" group="task">plg_task_coinspayhika.zip</file>'),
	)),
	'joomshopping' => array('js', 'JoomShopping', array(
		array('coinspay_joomshopping', '<file type="file" id="coinspay_joomshopping">coinspay_joomshopping.zip</file>'),
		array('plg_task_coinspayjs', '<file type="plugin" id="coinspayjs" group="task">plg_task_coinspayjs.zip</file>'),
	)),
);
// Joomla looks for new versions on the update server of the package (JED requires one): a file per
// shop in updates/ of the public repository, written with the checksum of the archive just built.
$updates = 'https://raw.githubusercontent.com/coinspayapp/coinspay-joomla/main/updates/coinspay-%s.xml';
$template = file_get_contents($root . '/package/pkg.xml');
$script = file_get_contents($root . '/package/script.php');
foreach ($packages as $key => $package) {
	list($code, $name, $parts) = $package;
	$dir = $build . '/pkg_coinspay_' . $key;
	mkdir($dir . '/packages', 0755, true);
	$files = array();
	foreach ($parts as $part) {
		$files[] = "\t\t" . $part[1];
		if ($zips) {
			zip_dir($build . '/' . $part[0], $dir . '/packages/' . $part[0] . '.zip');
		}
	}
	$upper = 'PKG_COINSPAY_' . strtoupper($key);
	file_put_contents($dir . '/pkg_coinspay_' . $key . '.xml', strtr($template, array(
		'{KEY}' => $key, '{UPPER}' => $upper, '{NAME}' => $name, '{VERSION}' => $version, '{FILES}' => implode("\n", $files),
			'{UPDATES}' => sprintf($updates, $key),
	)));
	// Lines between "//<shop>" and "//</shop>" are for that shop only; the others are left out.
	$own = preg_replace_callback('#^[ \t]*//<(vm|hika|js)>\n(.*?)^[ \t]*//</\1>\n#ms', function ($m) use ($code) {
		return $m[1] === $code ? $m[2] : '';
	}, $script);
	file_put_contents($dir . '/script.php', strtr($own, array('pkg_coinspay_SHOPKEY' => 'pkg_coinspay_' . $key, "'SHOPCODE'" => "'" . $code . "'", "'SHOPNAME'" => "'" . $name . "'")));
	foreach (array('en-GB' => 'Crypto payments for ' . $name . ' through CoinsPay: USDT, BTC, ETH and 30+ coins, the money goes straight to your wallets.',
		'ru-RU' => 'Приём криптовалюты в ' . $name . ' через CoinsPay: USDT, BTC, ETH и ещё 30+ монет, деньги приходят сразу на ваши кошельки.') as $tag => $description) {
		mkdir($dir . '/language/' . $tag, 0755, true);
		file_put_contents($dir . '/language/' . $tag . '/' . $tag . '.pkg_coinspay_' . $key . '.sys.ini',
			$upper . '="CoinsPay for ' . $name . '"' . "\n" . $upper . '_XML_DESCRIPTION="' . $description . '"' . "\n");
	}
	// The guide goes with the archive; Joomla installs only what the manifest lists.
	copy($root . '/LICENSE', $dir . '/LICENSE');
	copy($root . '/README.md', $dir . '/README.md');
	copy_tree($root . '/docs', $dir . '/docs');
	if ($zips) {
		$zip = $dist . '/coinspay-' . $key . '-' . $version . '.zip';
		zip_dir($dir, $zip);
		if (!is_dir($root . '/updates')) {
			mkdir($root . '/updates', 0755, true);
		}
		file_put_contents($root . '/updates/coinspay-' . $key . '.xml', update_xml($key, $name, $version, $zip));
	}
}

echo 'built ' . $version . ' in dist/build' . ($zips ? ' and the archives in dist/' : ' (no zip extension: no archives)') . "\n";
