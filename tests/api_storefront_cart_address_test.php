<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a cart's recipient keeps when the storefront API gives it an address:
 * the salutation is of a person, the district and the address type are of a
 * place, and the call names none of the three.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// What POST /storefront/cart/shipping writes for each address, over the
// recipient a page of the site filled in. The shop's functions are stand-ins.
function _storefront_cart_address_written($addresses)
{
	$setup = 'define("PG_API_ENTRY", true); define("PG_FUNCTIONS_DIR", $pg_dir); define("ECOMMERCE_SHIPPING", true);'
		. 'class liveform { private $v = array(); function __construct($name) {} function assign_field_value($name, $value) { $this->v[$name] = $value; } function get_field_value($name) { return $this->v[$name] ?? ""; } function field_error_texts() { return array(); } function remove() {} }'
		. 'function lang($text) { return is_array($text) ? $text["string"] : $text; } function escape($value) { return addslashes((string) $value); }'
		. 'function api_storefront_cart_change($work) { $work(5); }'
		. 'function api_rows($sql) { return (strpos($sql, "FROM ship_tos") !== false) ? array(array("id" => "9", "salutation" => "Mr.", "first_name" => "Ann", "last_name" => "Lee", "company" => "", "address_1" => "1 Main St", "address_2" => "", "city" => "Mobile", "state" => "AL", "zip_code" => "36602", "country" => "US", "phone_number" => "", "address_type" => "business", "district" => "Old Quarter")) : array(array("code" => "AL", "name" => "Alabama")); }'
		. 'function api_value($sql) { return (strpos($sql, "countries") !== false) ? "US" : "1"; }'
		. 'function pg_ship_to_active_sql() { return ""; } function pg_place_city_fix($country, $state, $city) { return $city; }'
		. 'function pg_ship_to_address_needs($country) { return array("state" => true, "zip_code" => true); }'
		. 'function pg_address_required_error($field, $country) { return $field; } function pg_address_liveform_lengths($form) {}'
		. 'function get_shipping_methods($asked) { return array("status" => "success", "shipping_methods" => array(array("id" => 1))); }'
		. 'function check_shipping_method($asked) { return array("status" => "success", "shipping_method" => array("id" => 1), "zone" => array()); }'
		. 'function api_dry_run_stop($would, $resource, $detail = array()) {} function update_shipping_cost_for_ship_to($id) {}'
		. 'function pg_ship_to_choice_write($id, $address, $arrival, $method, $zone) { global $written; $written[] = array($address["salutation"], $address["district"], $address["address_type"]); }'
		. 'require $pg_dir . "/includes/fn/country_states.php"; require ' . var_export(__DIR__ . '/helpers/file_alone.php', true) . ';'
		. 'pg_test_file_alone($pg_dir . "/includes/api/resources/storefront_cart_shipping.php", array("shipping.php", "liveform.class.php"));';

	return pg_test_php_run($setup . 'foreach (' . var_export($addresses, true) . ' as $address) { api_storefront_cart_shipping($address); } echo json_encode($written);');
}

function test_storefront_cart_address_keeps_only_what_is_still_true()
{
	$same = array('shipping_method_id' => 1, 'first_name' => 'Ann', 'last_name' => 'Lee', 'address_1' => '1 Main St', 'city' => 'Mobile', 'state' => 'AL', 'zip' => '36602', 'country' => 'US');
	$got = _storefront_cart_address_written(array(
		array('phone' => '251 555 0100') + $same,
		array('address_1' => ' 1 MAIN ST ') + $same,
		array('address_1' => '9 Other Rd') + $same,
		array('zip' => '36603') + $same,
		array('first_name' => 'Bob') + $same,
		array('first_name' => 'Bob', 'address_1' => '9 Other Rd') + $same,
	));

	pg_assert_same(array(
		array('Mr.', 'Old Quarter', 'business'),
		array('Mr.', 'Old Quarter', 'business'),
		array('Mr.', '', ''),
		array('Mr.', '', ''),
		array('', 'Old Quarter', 'business'),
		array('', '', ''),
	), $got);
}
