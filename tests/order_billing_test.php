<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one write of a cart's billing data (includes/fn/order_billing.php), and
 * what the checkout asks before an order is placed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php');

// The statement and the values each write sends, in a process of its own.
function _order_billing_writes()
{
	$code = 'define("PG_FUNCTIONS_DIR", 1);'
		. 'function db_q($sql, $params) { global $sent; $sent[] = array($sql, $params); return true; }'
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php', true) . ';'
		. 'pg_order_billing_write("7", array("tax_exempt" => 1, "billing_city" => "O\'Fallon", "status" => "complete", "user_id" => 3));'
		. 'pg_order_billing_write("7 OR 1=1", array());'
		. 'echo json_encode($sent);';

	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)), true);
}

function test_order_billing_writes_the_given_columns_alone()
{
	pg_assert_same(array(
		array("UPDATE orders SET billing_city = ?, tax_exempt = ?, billing_complete = '0' WHERE id = ?", array('O\'Fallon', '1', '7')),
		array("UPDATE orders SET billing_complete = '0' WHERE id = ?", array('7'))
	), _order_billing_writes(), 'no other column of the order, and one order');
}

function test_order_billing_has_one_writer_before_the_order_is_placed()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout.php');

	pg_assert_contains('pg_order_billing_write($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0, $billing);', $page);
	pg_assert_contains('pg_order_billing_write($order_id, $values);', $api);
	pg_assert_false(preg_match('/billing_first_name\s*=/', $page . $api) === 1);
}

function test_order_billing_asks_what_the_purchase_asks()
{
	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	preg_match_all("/validate_required_field\('(billing_\w+)', (lang\('[^']+'\)|pg_address_required_error\(.+\))\)/", $submit, $asked, PREG_SET_ORDER);
	$page = array();

	foreach ($asked as $match) {
		$page[$match[1]] = $match[2];
	}

	$missing = array_keys(pg_order_billing_missing(array(), array('state' => true, 'zip_code' => true)));
	pg_assert_same(array(), array_merge(array_diff($missing, array_keys($page)), array_diff(array_keys($page), $missing)));

	$short = pg_order_billing_missing(array('billing_city' => ' ', 'billing_country' => 'DE'), array('state' => false, 'zip_code' => false));
	pg_assert_true(isset($short['billing_city']), 'blanks are no answer');
	pg_assert_false(isset($short['billing_country']) || isset($short['billing_state']) || isset($short['billing_zip_code']));
}

function test_order_billing_names_the_city_and_state_box_as_the_country_does()
{
	$needs = array('state' => true, 'zip_code' => true);

	foreach (array('TR', 'US', '') as $country) {
		$missing = pg_order_billing_missing(array('billing_country' => $country), $needs);

		pg_assert_same(pg_address_required_error('city', $country), $missing['billing_city'], $country);
		pg_assert_same(pg_address_required_error('state', $country), $missing['billing_state'], $country);
	}

	$turkey = pg_order_billing_missing(array('billing_country' => 'TR'), $needs);
	$other = pg_order_billing_missing(array('billing_country' => 'US'), $needs);
	pg_assert_true(($turkey['billing_city'] !== $other['billing_city']) && ($turkey['billing_state'] !== $other['billing_state']));
}
