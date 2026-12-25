<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for product pictures given as an address on another site
 * (includes/fn/product_picture_fetch.php): the waiting list, what an answer
 * makes of it, the pictures the product gets, and a site that gives no
 * answer. The shop is one in the United Kingdom with a supplier's sheet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_fetch.php');
require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

function product_picture_fetch_test_url($name)
{
	return 'https://cdn.supplier.co.uk/' . $name;
}

function test_product_picture_fetch_address()
{
	pg_assert_same('https://cdn.supplier.co.uk/red%20mug.jpg', pg_product_picture_fetch_address(' http://cdn.supplier.co.uk/red mug.jpg '), 'https, a space encoded');
	pg_assert_same('https://cdn.supplier.co.uk/a.jpg', pg_product_picture_fetch_address('//cdn.supplier.co.uk/a.jpg'), 'without a scheme');
	pg_assert_same('', pg_product_picture_fetch_address('mug.jpg'), 'a file name is none');
	pg_assert_same('', pg_product_picture_fetch_address('ftp://cdn.supplier.co.uk/a.jpg'), 'nor another scheme');
	pg_assert_same('', pg_product_picture_fetch_address(product_picture_fetch_test_url(str_repeat('a', 900))), 'nor one too long to keep');
}

// Fifty of the longest addresses with their reasons are one row's text.
function test_product_picture_fetch_row_fits()
{
	$slots = array();

	for ($i = 10; $i < 60; $i++) {
		$slots[] = array('url' => str_pad(product_picture_fetch_test_url($i), PG_PRODUCT_PICTURE_ADDRESS_MAX, 'a'));
	}

	$row = pg_product_picture_fetch_plan($slots, array(str_repeat('ş', 100)), null, 1, 1800000000);

	foreach ($slots as $slot) {
		$row = pg_product_picture_fetch_settle($row, $slot['url'], array('ok' => false, 'reason' => str_repeat('ş', 300), 'again' => false), 1800000000);
	}

	$text = pg_product_picture_fetch_text($row);
	pg_assert_true(strlen($text) <= 65535, 'fits: ' . strlen($text));
	pg_assert_same($row, pg_product_picture_fetch_read($text), 'and reads back');
	pg_assert_same(null, pg_product_picture_fetch_read(substr($text, 0, 100)), 'a cut text is no list');
}

function test_product_picture_fetch_plan()
{
	$a = product_picture_fetch_test_url('a.jpg');
	$b = product_picture_fetch_test_url('b.jpg');

	pg_assert_same(null, pg_product_picture_fetch_plan(array('own.jpg'), array(), null, 1, 100), 'nothing to fetch');

	$row = pg_product_picture_fetch_plan(array(array('url' => $a), 'own.jpg', array('url' => $a)), array('old.jpg', '', 'old.jpg'), null, 7, 100);
	pg_assert_same(2, count($row['list']), 'an address once');
	pg_assert_same(array('old.jpg'), $row['was'], 'the pictures now');

	$row = pg_product_picture_fetch_settle($row, $a, array('ok' => false, 'reason' => 'x', 'again' => true), 100);
	$again = pg_product_picture_fetch_plan(array(array('url' => $a), array('url' => $b)), array('old.jpg'), $row, 7, 900);
	pg_assert_same(1, $again['list'][0]['tries'], 'sent again, an address keeps its tries');
	pg_assert_same(0, $again['list'][1]['tries'], 'a new one starts');
	pg_assert_same(100, $again['since'], 'and waits since the first time');

	$failed = pg_product_picture_fetch_settle($row, $a, array('ok' => false, 'reason' => 'x', 'again' => false), 100);
	$again = pg_product_picture_fetch_plan(array(array('url' => $a)), array('old.jpg'), $failed, 7, 900);
	pg_assert_same('waiting', $again['list'][0]['state'], 'a failed one sent again is asked again');
	pg_assert_same(900, $again['since'], 'from now on');
}

function test_product_picture_fetch_settle()
{
	$a = product_picture_fetch_test_url('a.jpg');
	$row = pg_product_picture_fetch_plan(array(array('url' => $a)), array('old.jpg'), null, 1, 100);
	$busy = array('ok' => false, 'reason' => 'The other site answered 503.', 'again' => true);

	$row = pg_product_picture_fetch_settle($row, $a, $busy, 1000);
	pg_assert_same(1600, $row['list'][0]['next'], 'ten minutes');
	$row = pg_product_picture_fetch_settle($row, $a, $busy, 2000);
	pg_assert_same(5600, $row['list'][0]['next'], 'an hour');
	pg_assert_true(pg_product_picture_waits($row, $a), 'still waits');
	$row = pg_product_picture_fetch_settle($row, $a, $busy, 6000);
	pg_assert_same('failed', $row['list'][0]['state'], 'the third time is the last');
	pg_assert_same('The other site answered 503.', $row['list'][0]['reason'], 'with its reason');
	pg_assert_same($row, pg_product_picture_fetch_settle($row, $a, $busy, 7000), 'a failed one is left alone');
}

function test_product_picture_fetch_pictures()
{
	$a = product_picture_fetch_test_url('a.jpg');
	$b = product_picture_fetch_test_url('b.jpg');
	$got = function ($name) {
		return array('ok' => true, 'name' => $name);
	};

	// Import: the address takes the main picture's place, the gallery stays.
	$row = pg_product_picture_fetch_plan(array(array('url' => $a), 'side.jpg'), array('old.jpg', 'side.jpg'), null, 1, 100);
	$row = pg_product_picture_fetch_settle($row, $a, $got('a.jpg'), 100);
	pg_assert_same(array('a.jpg', 'side.jpg'), pg_product_picture_fetch_pictures($row, array('old.jpg', 'side.jpg'), 'a.jpg'), 'in place of the main one');
	pg_assert_same(array('mine.jpg', 'a.jpg'), pg_product_picture_fetch_pictures($row, array('mine.jpg'), 'a.jpg'), 'pictures changed by hand stay');
	pg_assert_same(array('a.jpg'), pg_product_picture_fetch_pictures($row, array(), 'a.jpg'), 'all taken off: the new one is the main one');
	pg_assert_true(!pg_product_picture_fetch_has($row), 'nothing left to keep a list for');

	// Two addresses, the second here first: the first goes before it later.
	$row = pg_product_picture_fetch_plan(array(array('url' => $a), array('url' => $b)), array(), null, 1, 100);
	$row = pg_product_picture_fetch_settle($row, $b, $got('b.jpg'), 100);
	pg_assert_same(array('b.jpg'), pg_product_picture_fetch_pictures($row, array(), 'b.jpg'), 'the one that is here');
	$row['was'] = array('b.jpg');
	$row = pg_product_picture_fetch_settle($row, $a, $got('a.jpg'), 100);
	pg_assert_same(array('a.jpg', 'b.jpg'), pg_product_picture_fetch_pictures($row, array('b.jpg'), 'a.jpg'), 'in the order asked for');
}

function test_product_picture_quiet_site()
{
	$quiet = array();

	foreach (array(1, 2, 3) as $time) {
		pg_assert_true(!pg_product_picture_quiet($quiet, 'dead.example', 100), 'asked, time ' . $time);
		$quiet = pg_product_picture_quiet_note($quiet, 'dead.example', true, 100);
	}

	pg_assert_true(pg_product_picture_quiet($quiet, 'dead.example', 100), 'then left alone');
	pg_assert_true(!pg_product_picture_quiet($quiet, 'cdn.supplier.co.uk', 100), 'the others are not');
	pg_assert_same($quiet, pg_product_picture_quiet_read(json_encode($quiet), 200), 'the next run knows it');
	pg_assert_true(!pg_product_picture_quiet($quiet, 'dead.example', 701), 'asked again ten minutes later');
	pg_assert_same(array(), pg_product_picture_quiet_note($quiet, 'dead.example', false, 701), 'an answer clears it');
	pg_assert_same(array(), pg_product_picture_quiet_read(json_encode($quiet), 100000), 'forgotten after a day');
	pg_assert_same(array(), pg_product_picture_quiet_read('', 100), 'none');
}

function test_product_picture_own_name()
{
	$base = 'https://shop.example.co.uk/store/';

	pg_assert_same('red mug.jpg', pg_product_picture_own_name('https://shop.example.co.uk/store/red%20mug.jpg', $base), 'its own address');
	pg_assert_same('a.jpg', pg_product_picture_own_name('http://SHOP.example.co.uk/store/a.jpg', $base), 'with http');
	pg_assert_same('a.jpg', pg_product_picture_own_name('//shop.example.co.uk/store/a.jpg', $base), 'or neither');
	pg_assert_same('https://shop.example.co.uk/a.jpg', pg_product_picture_own_name('https://shop.example.co.uk/a.jpg', $base), 'beside the folder of the site');
	pg_assert_same('a.jpg', pg_product_picture_own_name('a.jpg', $base), 'a name');
}

function test_product_picture_import_row()
{
	$exists = function ($name) {
		return $name === 'own.jpg';
	};
	$fetched = function ($urls) {
		return array_intersect_key(array('https://cdn.supplier.co.uk/known.jpg' => 'known.jpg'), array_flip($urls));
	};
	$read = function ($cell, $stored, $ready = true) use ($exists, $fetched) {
		return pg_products_import_picture_row($cell, $stored, 'https://shop.example.co.uk/', $exists, $ready, $fetched);
	};

	pg_assert_same(array('cell' => '', 'problem' => '', 'url' => 'https://cdn.supplier.co.uk/new%20one.jpg'), $read('http://cdn.supplier.co.uk/new one.jpg', 'own.jpg'), 'fetched after the row');
	pg_assert_same(array('cell' => 'known.jpg', 'problem' => '', 'url' => ''), $read('https://cdn.supplier.co.uk/known.jpg', 'own.jpg'), 'one fetched before is its file');
	pg_assert_same(array('cell' => '', 'problem' => '', 'url' => ''), $read('//cdn.supplier.co.uk/old.jpg', 'http://cdn.supplier.co.uk/old.jpg'), 'an address the product holds stays');
	pg_assert_same(array('cell' => '', 'problem' => 'address', 'url' => ''), $read('https://cdn.supplier.co.uk/a.jpg', 'own.jpg', false), 'a server that cannot fetch names the row');
	pg_assert_same(array('cell' => '', 'problem' => 'address', 'url' => ''), $read('ftp://cdn.supplier.co.uk/a.jpg', 'own.jpg'), 'as is an address nobody can fetch');
	pg_assert_same(array('cell' => 'own.jpg', 'problem' => '', 'url' => ''), $read('own.jpg', ''), 'a file name as before');
}
