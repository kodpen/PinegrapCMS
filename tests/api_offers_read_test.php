<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for GET /offers, GET /offers/{id} and the update of an existing offer
 * (includes/api/resources/offers.php): how an offer's conditions and results
 * are presented, and what the route rows tell a client.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/offers.php');

// A product or group in the catalogue's Recycle Bin is off the shop, so an
// offer that names one can no longer do what it says; the editor flags it and
// so does the API.
function test_api_offer_refs_flag_the_recycle_bin()
{
	$lookups = array(
		'products' => array(
			4 => array('id' => '4', 'name' => 'SKU-4', 'short_description' => 'Mug', 'recycled' => '1'),
			5 => array('id' => '5', 'name' => 'SKU-5', 'short_description' => 'Cup', 'recycled' => '0')),
		'groups' => array(
			7 => array('id' => '7', 'name' => 'Kitchen', 'recycled' => '1')),
		'methods' => array());

	$ref = api_offer_product_ref(4, $lookups);
	pg_assert_same(true, $ref['recycled'], 'a binned product is flagged');
	pg_assert_same('Mug', $ref['title']);
	$ref = api_offer_product_ref(5, $lookups);
	pg_assert_same(false, $ref['recycled']);
	$ref = api_offer_product_ref(9, $lookups);
	pg_assert_same(null, $ref['name'], 'a deleted product keeps its id only');
	pg_assert_same(false, $ref['recycled']);

	$ref = api_offer_group_ref(7, $lookups);
	pg_assert_same(true, $ref['recycled'], 'a binned group is flagged');

	pg_assert_true(strpos(api_offer_lookup_select('products', true), 'recycled') !== false, 'the product lookup reads the bin column');
	pg_assert_true(strpos(api_offer_lookup_select('groups', true), 'recycled') !== false, 'the group lookup reads the bin column');
	pg_assert_true(strpos(api_offer_lookup_select('products', false), "'0' AS recycled") !== false, 'a site without the bin reads none');
}

function api_offers_read_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

// The conditions and the results are declared as bare objects, because their
// fields differ by type; the single-offer route's text is where a client (or
// an assistant reading the tool) learns each type and its fields.
function test_api_offers_get_names_every_type_it_answers()
{
	$route = api_offers_read_test_route('offers.get');
	pg_assert_true(is_array($route), 'get declared');
	$text = $route['description'] . ' ' . (isset($route['details']) ? $route['details'] : '');

	$lookups = array('products' => array(), 'groups' => array(), 'methods' => array());
	$conditions = api_offer_conditions_out(array(
		array('type' => 'subtotal', 'amount' => 100),
		array('type' => 'products', 'product_ids' => array(1), 'quantity' => 1),
		array('type' => 'product group', 'group_ids' => array(2), 'quantity' => 1),
		array('type' => 'cart quantity', 'quantity' => 3),
		array('type' => 'usage limit', 'total_limit' => 5, 'customer_limit' => 0),
		array('type' => 'new customer', 'mode' => 'registered', 'days' => 30),
		array('type' => 'contact group', 'group_id' => 8)), $lookups);
	$base = array('value' => 10, 'unit' => 'percent', 'target' => 'product', 'product_id' => 1, 'group_id' => 0, 'quantity' => 1, 'tiers' => array(), 'shipping_method_ids' => array(3));
	$actions = api_offer_actions_out(array(
		array_merge($base, array('type' => 'discount order')),
		array_merge($base, array('type' => 'discount product')),
		array_merge($base, array('type' => 'add product')),
		array_merge($base, array('type' => 'discount shipping'))), $lookups);

	pg_assert_same(7, count($conditions));
	pg_assert_same(4, count($actions));
	foreach (array_merge($conditions, $actions) as $entry) {
		pg_assert_true(strpos($text, $entry['type']) !== false, 'the route names ' . $entry['type']);
		foreach (array_keys($entry) as $field) {
			pg_assert_true(strpos($text, $field) !== false, 'the route names ' . $entry['type'] . '.' . $field);
		}
	}
}
