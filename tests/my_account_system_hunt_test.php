<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the built-in My Account screen (includes/templates/
 * my_account_system.php and the rows get_my_account.php gives it): a
 * cancelled order is listed in the order history, also when it is the
 * account's only order; a start page that no longer exists leaves no
 * empty "My Start Page" link.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Renders the template in a fresh PHP (it reads USER_* constants a test run
// cannot define) with $vars over a signed-in account that has nothing yet.
// Null when PHP cannot be started again.
function _test_mas_render($vars)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgmas');

	if ($file === false) {
		return null;
	}

	$base = array(
		'messages' => '', 'logout_url' => '', 'change_password_url' => '',
		'google_account_notice' => '', 'start_page_url' => '', 'start_page_name' => '',
		'reward_points' => 0, 'email_preferences_url' => '', 'my_account_profile_url' => '',
		'first_name' => '', 'last_name' => '', 'title' => '', 'company' => '',
		'business_address_1' => '', 'business_address_2' => '', 'business_city' => '',
		'business_state' => '', 'business_zip_code' => '', 'business_country' => '',
		'business_phone' => '', 'mobile_phone' => '', 'home_phone' => '', 'business_fax' => '',
		'timezone' => '', 'affiliate' => false, 'store_credit' => array(),
		'complete_orders' => array(), 'canceled_orders' => array(), 'incomplete_orders' => array(),
		'address_book' => false, 'recipients' => array(), 'privacy_request' => array());

	$script = <<<'PHP'
define('PG_INIT_LOADED', true);
define('USER_USERNAME', 'ada');
define('USER_EMAIL_ADDRESS', 'ada@example.com');
define('BASE_CURRENCY_SYMBOL', '$');
define('SOFTWARE_LANGUAGE', 'en');
define('DATE_FORMAT', 'day_month');
define('TIME_FORMAT', 'twenty_four_hours');
require $pg_dir . '/functions.php';
extract($pg_vars);
include $pg_dir . '/includes/templates/my_account_system.php';
PHP;

	file_put_contents($file, "<?php\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$pg_vars = ' . var_export(array_merge($base, $vars), true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	return array('code' => $code, 'html' => implode("\n", $lines));
}

function _test_mas_cancelled_order()
{
	return array(
		'id' => 7, 'order_number' => '1007', 'order_date' => time() - 3600,
		'total' => 5, 'total_info' => '$5.00', 'view_url' => '/order-summary?id=7');
}

// An account whose only order was cancelled saw no order history at all:
// get_my_account() reads the cancelled orders, the template never printed them.
function test_my_account_system_lists_an_only_cancelled_order()
{
	$r = _test_mas_render(array('canceled_orders' => array(_test_mas_cancelled_order())));

	if ($r === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same(0, $r['code'], 'renders: ' . $r['html']);
	pg_assert_contains('class="order_history"', $r['html'], 'the order history is shown');
	pg_assert_contains(lang('Cancelled Orders'), $r['html'], 'under its own heading');
	pg_assert_contains('1007', $r['html'], 'the order number');
	pg_assert_contains('$5.00', $r['html'], 'its total');
	pg_assert_contains('href="/order-summary?id=7"', $r['html'], 'its view link');
	pg_assert_false(strpos($r['html'], 'order_history_reorder.php') !== false, 'no reorder button for it');
}

function test_my_account_system_nothing_yet_has_no_order_history()
{
	$r = _test_mas_render(array());

	if ($r === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same(0, $r['code'], 'renders: ' . $r['html']);
	pg_assert_false(strpos($r['html'], 'class="order_history"') !== false, 'no order history for an account with no orders');
	pg_assert_false(strpos($r['html'], lang('My Start Page')) !== false, 'no start page row without one');
}

// A start page that was deleted gave get_page_name() '' and the screen a
// "My Start Page" row whose link had no text and went to the home page.
function test_my_account_start_page_needs_a_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_my_account.php');
	pg_assert_contains("if (\$start_page_name != '') {", $source, 'the link is built only for a page that still exists');
}
