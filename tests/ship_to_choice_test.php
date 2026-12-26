<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one write of a cart recipient's address and shipping method
 * (includes/fn/ship_to_choice.php), as the express order page and the
 * storefront API make it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The statement each choice sends, read in a process of its own.
function _ship_to_choice_statements()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function e($value) { return str_replace("\'", "\'\'", (string) $value); }'
		. 'function db($sql) { global $sent; $sent[] = preg_replace("/\s+/", " ", $sql); }'
		. 'function pg_ship_to_district_address_sql($value, $country, $method_id, $city) { return ", district = \'" . e($value . "/" . $country . "/" . $method_id . "/" . $city) . "\'"; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/ship_to_choice.php";'
		. '$address = array("first_name" => "Ann O\'Neil", "city" => "Austin", "country" => "US", "district" => "D");'
		. 'pg_ship_to_choice_write("7", $address, array("id" => 3, "code" => "XMAS", "arrival_date" => "2026-12-24"), array("id" => 6, "code" => "GR"), array("id" => 2));'
		. 'pg_ship_to_choice_write("7 OR 1=1", $address, array(), array(), array());'
		. 'echo json_encode($sent);';

	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)), true);
}

function test_ship_to_choice_is_written_whole()
{
	$sent = _ship_to_choice_statements();
	pg_assert_same(2, is_array($sent) ? count($sent) : 0);

	foreach (array("first_name = 'Ann O''Neil'", "last_name = ''", "arrival_date_id = '3'", "arrival_date = '2026-12-24'", "shipping_method_id = '6'", "shipping_method_code = 'GR'", "zone_id = '2'", "complete = '1'", "district = 'D/US/6/Austin'") as $part) {
		pg_assert_contains($part, $sent[0]);
	}

	pg_assert_false(strpos($sent[0], 'shipping_cost') !== false, 'the cost is worked out next');
	pg_assert_contains("WHERE id = '7'", $sent[0]);
}

function test_ship_to_without_a_method_is_charged_no_shipping()
{
	$sent = _ship_to_choice_statements();

	pg_assert_contains("complete = '0'", $sent[1]);
	pg_assert_contains('shipping_cost = 0, original_shipping_cost = 0, offer_id = 0', $sent[1]);
	pg_assert_same("WHERE id = '7'", substr(trim($sent[1]), -14), 'one recipient, whatever the id holds');
}

function test_ship_to_choice_has_one_writer()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart_shipping.php');

	pg_assert_contains('pg_ship_to_choice_write($recipient[\'id\'], $recipient_address, $arrival_date, $shipping_method, $zone);', $page);
	pg_assert_contains('pg_ship_to_choice_write($recipient[\'id\'],', $api);
	pg_assert_false(strpos($page . $api, 'UPDATE ship_tos') !== false);
}
