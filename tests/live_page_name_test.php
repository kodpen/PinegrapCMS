<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages a visitor is sent on to by a stored page id: the start
 * page of an account and the page after "add to cart". A page that was
 * deleted or lies in the Recycle Bin has no name to link to
 * (pg_live_page_name()), and the shopper goes to the cart instead
 * (pg_cart_next_page_path()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body in a PHP process of its own on a fake database: page 5 is live,
// page 8 lies in the Recycle Bin under its parked name, 77 is gone. $urls are
// the site's pages by type. Answers the JSON $body prints.
function live_page_name_run($urls, $body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglivepg');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. 'define("PATH", "/");' . "\n"
		. '$GLOBALS["urls"] = ' . var_export($urls, true) . ';' . "\n"
		. <<<'PHP'
function get_page_name($page_id)
{
	$pages = array(5 => 'thank you', 8 => 'pgbin_8_offers');
	return $pages[(int) $page_id] ?? null;
}
function pg_recycle_page_binned($page_id) { return (int) $page_id === 8; }
function encode_url_path($path) { return str_replace(' ', '%20', $path); }
function get_page_type_url($type) { return $GLOBALS['urls'][$type] ?? false; }
require PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php';

PHP
		. $body);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_live_page_name_is_empty_for_a_page_nobody_can_open()
{
	$names = live_page_name_run(array(), 'echo json_encode(array_map("pg_live_page_name", array(5, 8, 77, 0, null, "5")));');

	if ($names === null) {
		return;
	}

	pg_assert_same(array('thank you', '', '', '', '', 'thank you'), $names, 'live, binned, deleted, none, null, a string');
}

function test_cart_next_page_path()
{
	$body = 'echo json_encode(array_map("pg_cart_next_page_path", array(5, 8, 77, 0)));';
	$paths = live_page_name_run(array('shopping cart' => '/cart', 'express order' => '/express'), $body);

	if ($paths === null) {
		return;
	}

	pg_assert_same(array('/thank%20you', '/cart', '/cart', '/'), $paths, 'a missing page: the cart; none set: the home page as before');
	pg_assert_same(array('/thank%20you', '/express', '/express', '/'), live_page_name_run(array('express order' => '/express'), $body), 'no cart page: the express order page');
	pg_assert_same(array('/thank%20you', '/', '/', '/'), live_page_name_run(array(), $body), 'neither: the home page');
}

function test_start_page_readers_skip_a_page_nobody_can_open()
{
	foreach (array(
		'includes/fn/content.php'              => "pg_live_page_name(\$user['home'])",
		'set_password.php'                     => "pg_live_page_name(\$user['home'])",
		'reset_password.php'                   => 'pg_live_page_name($user_home)',
		'includes/fn/user_write.php'           => "pg_live_page_name(\$fields['home_page'])",
		'get_my_account.php'                   => 'pg_live_page_name(USER_START_PAGE_ID)',
		'get_folder_view_screen_content.php'   => 'pg_live_page_name(USER_START_PAGE_ID)',
		'includes/fn/widgets_folder_view.php'  => 'pg_live_page_name(USER_START_PAGE_ID)',
	) as $file => $call) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($src, $call) !== false, $file . ' asks for a page that can be opened');
	}
}

function test_next_page_readers_skip_a_page_nobody_can_open()
{
	foreach (array(
		'catalog_detail.php'               => 'pg_cart_next_page_path($next_page_id)',
		'order_form.php'                   => 'pg_cart_next_page_path($add_button_next_page_id)',
		'reserve_calendar_event.php'       => "pg_cart_next_page_path(\$calendar_event['next_page_id'])",
		'get_order_form.php'               => 'pg_live_page_name($skip_button_next_page_id)',
		'email_a_friend.php'               => 'pg_live_page_name($next_page_id)',
		'affiliate_sign_up_form.php'       => 'pg_live_page_name($next_page_id)',
		'order_history_retrieve_order.php' => 'pg_live_page_name(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID)',
		'order_history_reorder.php'        => 'pg_live_page_name(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID)',
	) as $file => $call) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($src, $call) !== false, $file . ' asks for a page that can be opened');
		pg_assert_same(0, preg_match('/get_page_name\((?:\$next_page_id|\$add_button_next_page_id|\$skip_button_next_page_id|ECOMMERCE_RETRIEVE|\$calendar_event)/', $src), $file . ' has no unchecked next page');
	}
}
