<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where the classic cart and a placed order send the shopper when
 * the next page they have set was deleted or lies in the Recycle Bin: the
 * next live step of the checkout, and the site's receipt page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body in a PHP process of its own on a site of these pages (id =>
// name, type, folder). Folder 9 is the Recycle Bin, folder 3 is private.
// $designed: widget kind => page name. Answers the JSON $body prints.
function checkout_next_run($pages, $designed, $body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgnextpg');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. 'define("PATH", "/shop/"); define("URL_SCHEME", "https://"); define("HOSTNAME", "example.test");' . "\n"
		. '$GLOBALS["pages"] = ' . var_export($pages, true) . ';' . "\n"
		. '$GLOBALS["designed"] = ' . var_export($designed, true) . ';' . "\n"
		. <<<'PHP'
function e($value) { return addslashes((string) $value); }
function lang($text) { return $text; }
function encode_url_path($path) { return str_replace(' ', '%20', $path); }
function get_page_name($page_id) { return $GLOBALS['pages'][(int) $page_id][0] ?? null; }
function pg_recycle_page_binned($page_id) { return ($GLOBALS['pages'][(int) $page_id][2] ?? 0) === 9; }
function pg_recycle_bin_folder_ids() { return array(9); }
function pg_designer_not_binned_sql_for($ids, $column) { return ' AND ' . $column . ' NOT IN (' . implode(',', $ids) . ')'; }
function pg_preview_as_page_view_access($page_id, $folder_id) { return (int) $folder_id !== 3; }
function pg_multi_page_design_ready() { return true; }
function _pg_sw_open_widget_page_name($type, $style_ids = 0) { return $GLOBALS['designed'][$type] ?? ''; }
function db_value($sql)
{
	if (preg_match("/SELECT page_id FROM page WHERE page_name = '([^']*)'/", $sql, $m)) {
		foreach ($GLOBALS['pages'] as $id => $page) {
			if ($page[0] === $m[1]) return (string) $id;
		}
		return null;
	}
	if (!preg_match("/WHERE page_id = '(\d+)'/", $sql, $m)) throw new Exception($sql);
	$id = (int) $m[1];
	$page = $GLOBALS['pages'][$id] ?? null;
	// Page 77 was deleted for good and left its express order settings row.
	if (strpos($sql, 'FROM express_order_pages') !== false) return ($id === 77) ? '77' : null;
	if ($page === null) return null;
	if (strpos($sql, 'SELECT page_type') === 0) return $page[1];
	if (strpos($sql, 'SELECT page_style') === 0) return '0';
	return (string) $id;
}
function db_items($sql)
{
	if (strpos($sql, 'FROM order_items') !== false) return array(array('ship_to_id' => '0', 'price' => '5000', 'taxable' => '0', 'recurring' => '0'));
	preg_match("/page_type = '([^']*)'/", $sql, $m);
	$rows = array();
	foreach ($GLOBALS['pages'] as $id => $page) {
		if (($page[1] === $m[1]) && ($page[2] !== 9)) $rows[] = array('page_id' => (string) $id, 'page_folder' => (string) $page[2]);
	}
	return $rows;
}
require PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php';

PHP
		. $body);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// 5 the cart, 10-11 shipping address, 20 billing, 30-31 express order, 40-42
// receipts: 40 in the bin, 41 in a private folder, 42 public.
function checkout_next_site()
{
	return array(
		5  => array('cart', 'shopping cart', 1),
		10 => array('pgbin_10_shipping', 'shipping address and arrival', 9),
		11 => array('shipping', 'shipping address and arrival', 1),
		20 => array('billing', 'billing information', 1),
		30 => array('pgbin_30_express', 'express order', 9),
		31 => array('express', 'express order', 1),
		40 => array('pgbin_40_receipt', 'order receipt', 9),
		41 => array('receipt mail', 'order receipt', 3),
		42 => array('my receipt', 'order receipt', 1),
		50 => array('thank you', 'standard', 1),
		51 => array('designed receipt', 'standard', 1),
	);
}

function test_cart_next_page_finds_the_next_live_step()
{
	$found = checkout_next_run(checkout_next_site(), array(), <<<'PHP'
$found = array();
foreach (array(11, 10, 99, 0, 30, 77) as $set) $found[] = pg_checkout_next_page_id('shopping_cart_shipping', 5, $set);
foreach (array(20, 0, 30) as $set) $found[] = pg_checkout_next_page_id('shopping_cart', 5, $set);
echo json_encode($found);
PHP
	);

	if ($found === null) {
		return;
	}

	pg_assert_same(array(11, 11, 11, 11, 31, 31, 20, 20, 31), $found, 'live; binned, deleted, none: the step; a gone express order page: the other one');

	$site = checkout_next_site();
	unset($site[11], $site[20]);
	$body = 'echo json_encode(array(pg_checkout_next_page_id("shopping_cart_shipping", 5, 10), pg_checkout_next_page_id("shopping_cart", 5, 0), pg_checkout_next_page_id("shipping_method", 5, 0)));';
	pg_assert_same(array(31, 31, 0), checkout_next_run($site, array(), $body), 'no page of the step: the express order page, for the cart only');
	unset($site[31]);
	pg_assert_same(array(0, 0, 0), checkout_next_run($site, array(), $body), 'a site with neither');
}

function test_placed_order_reaches_a_receipt()
{
	$body = <<<'PHP'
$urls = array();
foreach (array(50, 40, 99, 0, '', null) as $set) $urls[] = pg_order_next_page_url(5, $set, 7);
echo json_encode($urls);
PHP;
	$receipt = 'https://example.test/shop/my%20receipt?order_id=7';
	$urls = checkout_next_run(checkout_next_site(), array(), $body);

	if ($urls === null) {
		return;
	}

	pg_assert_same(array('https://example.test/shop/thank%20you?order_id=7', $receipt, $receipt, $receipt, $receipt, $receipt), $urls, 'a live next page, else the receipt the visitor may open');

	$urls = checkout_next_run(checkout_next_site(), array('order_view' => 'designed receipt'), $body);
	pg_assert_same('https://example.test/shop/designed%20receipt?order_id=7', $urls[1], 'a designed receipt page comes first');

	$urls = checkout_next_run(array(5 => array('cart', 'shopping cart', 1)), array(), $body);
	pg_assert_same('https://example.test/shop/?order_id=7', $urls[1], 'a site without a receipt page: the home page');
}

function test_checkout_handlers_check_the_next_page()
{
	foreach (array(
		'shopping_cart.php'              => array("pg_checkout_next_page_id('shopping_cart'", "pg_checkout_next_page_id('shopping_cart_shipping'", "pg_checkout_next_page_id('billing_information'", 'pg_live_page_name($page[$pg_next_page_field])'),
		'submit_order.php'               => array('pg_order_next_page_url($page_id, $next_page_id, $completed_order_id)'),
		'includes/fn/payments.php'       => array('pg_order_next_page_url($page_id,'),
		'includes/payments/paytr.php'    => array("pg_checkout_next_page_id('order'"),
	) as $file => $calls) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($calls as $call) {
			pg_assert_true(strpos($src, $call) !== false, $file . ' calls ' . $call);
		}

		pg_assert_same(0, preg_match('/get_page_name\([^;]*(?:next_page_id|order_preview_page_id)\b[\'\]]/', $src), $file . ' has no unchecked next page');
		pg_assert_false(strpos($src, 'get_page_name($next_page_id))') !== false, $file . ' redirects to no unchecked id');
	}

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_same(3, substr_count($src, 'pg_order_next_page_url('), 'every ending of a placed order');
	pg_assert_false(strpos($src, 'get_page_name($next_page_id)') !== false, 'no placed order follows an unchecked id');
}
