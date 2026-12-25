<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the places that say early that goods ship nowhere: the count of
 * the products on sale without a shipping zone, the dashboard's greeting
 * line, the set-up step "Taxes and shipping" and the filter without_zone of
 * GET /products.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

/**
 * A shop's tables and what the count reads from them.
 *
 * @param array $zones    zone id => number of its countries
 * @param array $products id => array(enabled, shippable, recycled)
 * @param array $links    list of array(product id, zone id)
 * @return array products, has_zone, any_zone
 */
function no_zone_early_test_count($zones, $products, $links)
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INTEGER, enabled TEXT, shippable TEXT, recycled TEXT)');
	$db->exec('CREATE TABLE zones (id INTEGER)');
	$db->exec('CREATE TABLE products_zones_xref (product_id INTEGER, zone_id INTEGER)');

	$db->exec('CREATE TABLE countries (id INTEGER)');
	$db->exec('CREATE TABLE zones_countries_xref (zone_id INTEGER, country_id INTEGER)');
	$db->exec('INSERT INTO countries VALUES (1), (2), (3)');

	foreach ($zones as $zone => $countries) {
		$db->exec('INSERT INTO zones VALUES (' . (int) $zone . ')');

		for ($country = 1; $country <= $countries; $country++) {
			$db->exec('INSERT INTO zones_countries_xref VALUES (' . (int) $zone . ', ' . $country . ')');
		}
	}

	foreach ($products as $id => $product) {
		$db->exec("INSERT INTO products VALUES (" . (int) $id . ", '" . implode("', '", $product) . "')");
	}

	foreach ($links as $link) {
		$db->exec('INSERT INTO products_zones_xref VALUES (' . implode(', ', $link) . ')');
	}

	$row = $db->query(pg_product_no_zone_on_sale_sql(" AND products.recycled = '0'"))->fetch(PDO::FETCH_ASSOC);

	return array((int) $row['products'], (bool) $row['has_zone'], (bool) $row['any_zone']);
}

// The facts of a shop that is on and sells, with all four gaps closed.
function no_zone_early_test_facts($changes)
{
	return array_merge(array('shop' => true, 'shop_sells' => true, 'tax_zone_missing' => false, 'shipping_method_missing' => false, 'zone_missing' => false, 'products_no_zone' => false), $changes);
}

function test_no_zone_on_sale_counts_the_shop_s_own_rows()
{
	$goods = array('1', '1', '0');

	// A German shop with a zone for the EU: 1 ships, 2 has none, 3 lost its
	// only zone, 4 is off sale, 5 is a download, 6 is in the Recycle Bin.
	$products = array(1 => $goods, 2 => $goods, 3 => $goods, 4 => array('0', '1', '0'), 5 => array('1', '0', '0'), 6 => array('1', '1', '1'));
	pg_assert_same(array(2, true, true), no_zone_early_test_count(array(7 => 3), $products, array(array(1, 7), array(3, 99))), 'zones for the EU only');

	pg_assert_same(array(0, true, true), no_zone_early_test_count(array(1 => 1), array(1 => $goods, 2 => $goods), array(array(1, 1), array(2, 1))), 'a US shop with one zone for the states');
	pg_assert_same(array(2, false, false), no_zone_early_test_count(array(), array(1 => $goods, 2 => $goods), array(array(1, 9))), 'no zone left');
	pg_assert_same(array(1, true, true), no_zone_early_test_count(array(1 => 1, 2 => 0), array(1 => $goods, 2 => $goods), array(array(1, 1), array(2, 2))), 'an emptied zone beside a good one');
	pg_assert_same(array(2, false, true), no_zone_early_test_count(array(2 => 0), array(1 => $goods, 2 => $goods), array(array(1, 2), array(2, 2))), 'the only zone was emptied');
	pg_assert_same(array(0, false, false), no_zone_early_test_count(array(), array(1 => array('1', '0', '0')), array()), 'only downloads on sale');
}

function test_no_zone_brief_line()
{
	pg_assert_same(array(), pg_dashboard_brief_no_zone_advice(null), 'Shipping off, or not the reader\'s');
	pg_assert_same(array(), pg_dashboard_brief_no_zone_advice(array('products' => 0, 'has_zone' => true)), 'every product has a zone');
	pg_assert_same(array(), pg_dashboard_brief_no_zone_advice(array('products' => 0, 'has_zone' => false)), 'nothing shippable on sale');

	$many = pg_dashboard_brief_no_zone_advice(array('products' => 12, 'has_zone' => true));
	pg_assert_same(1, count($many), 'one line');
	pg_assert_contains('href="view_products.php?filter=no_zone_products"', $many[0]);
	pg_assert_contains('12', $many[0]);

	$one = pg_dashboard_brief_no_zone_advice(array('products' => 1, 'has_zone' => true));
	pg_assert_contains('href="view_products.php?filter=no_zone_products"', $one[0]);
	pg_assert_true(str_replace('12', '1', $many[0]) !== $one[0], 'one product has its own sentence');

	$store = pg_dashboard_brief_no_zone_advice(array('products' => 12, 'has_zone' => false));
	pg_assert_same(1, count($store));
	pg_assert_contains('href="add_zone.php"', $store[0]);
	pg_assert_false(strpos($store[0], 'view_products.php') !== false, 'the store is told once, not product by product');

	$emptied = pg_dashboard_brief_no_zone_advice(array('products' => 12, 'has_zone' => false, 'any_zone' => true));
	pg_assert_same(1, count($emptied));
	pg_assert_contains('href="view_zones.php"', $emptied[0], 'its zones are to be given a country');
}

function test_no_zone_brief_is_read_behind_the_list_s_own_gate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');
	$gate = strpos($source, "if ((ECOMMERCE == true) && ((\$user['role'] < 3) || (\$user['manage_ecommerce'] == true))) {");
	$read = strpos($source, "\$sig['no_zone'] = pg_product_no_zone_on_sale();");

	pg_assert_true(($gate !== false) && ($read > $gate) && ($read < strpos($source, "\$sig['carts_week']       =")), 'inside the shop\'s block');
}

function test_no_zone_missing_facts()
{
	$facts = function ($changes) {
		$missing = pg_launch_journey_taxes_shipping_missing(array_merge(array(
			'tax_on' => true, 'tax_set' => true, 'shipping_on' => true, 'method_set' => true, 'zone_set' => true,
			'on_sale' => 3, 'taxable' => 3, 'shippable' => 3, 'no_zone' => 0,
		), $changes));

		pg_assert_false($missing['zones_empty'] && !$missing['zone_missing'], 'emptied zones are a missing zone');

		return array($missing['zone_missing'], $missing['products_no_zone']);
	};

	pg_assert_same(array(false, false), $facts(array()), 'every product has a zone');
	pg_assert_same(array(true, false), $facts(array('zone_set' => false, 'no_zone' => 3)), 'no zone at all is one gap, not two');
	pg_assert_same(array(true, false), $facts(array('zone_set' => false, 'on_sale' => 0, 'shippable' => 0)), 'a shop with nothing on sale yet');
	pg_assert_same(array(false, true), $facts(array('no_zone' => 1)));
	pg_assert_same(array(false, false), $facts(array('zone_set' => false, 'shippable' => 0)), 'services, downloads or bookings');
	pg_assert_same(array(false, false), $facts(array('zone_set' => false, 'no_zone' => 3, 'shipping_on' => false)), 'Shipping off');
}

function test_no_zone_step_of_the_journey()
{
	$cases = array(
		'zones_empty' => array(array('zone_missing' => true, 'zones_empty' => true, 'shipping_method_missing' => true), 'view_zones.php'),
		'no_zone' => array(array('zone_missing' => true, 'shipping_method_missing' => true, 'tax_zone_missing' => true), 'add_zone.php'),
		'none' => array(array('shipping_method_missing' => true, 'tax_zone_missing' => true, 'products_no_zone' => true), '#settings/commerce/pgset-store'),
		'no_shipping_method' => array(array('shipping_method_missing' => true, 'products_no_zone' => true), '#settings/commerce/pgset-shipping'),
		'products_no_zone' => array(array('products_no_zone' => true, 'tax_zone_missing' => true), 'view_products.php?filter=no_zone_products'),
		'no_tax_zone' => array(array('tax_zone_missing' => true), '#settings/commerce/pgset-store'),
	);

	foreach ($cases as $reason => $case) {
		$facts = no_zone_early_test_facts($case[0]);

		pg_assert_true(in_array('taxes_shipping', pg_launch_journey_steps('shop', $facts), true), $reason);
		$rule = pg_launch_journey_rule('taxes_shipping', $facts, 'shop');
		pg_assert_same(array('state' => 'todo', 'level' => 'warning', 'reason' => $reason), $rule);

		$row = array('key' => 'taxes_shipping') + $rule;
		pg_assert_same($case[1], pg_launch_journey_step_url($row), $reason);
		pg_assert_true(pg_launch_journey_step_line($row, $facts) !== '', $reason . ': says what is missing');
	}

	pg_assert_true(in_array('taxes_shipping', pg_launch_journey_steps('company', no_zone_early_test_facts(array('products_no_zone' => true))), true), 'a company that sells');
	pg_assert_false(in_array('taxes_shipping', pg_launch_journey_steps('shop', no_zone_early_test_facts(array())), true), 'done');
	pg_assert_same('done', pg_launch_journey_rule('taxes_shipping', no_zone_early_test_facts(array()), 'shop')['state']);
}

function test_no_zone_filter_of_the_product_list()
{
	$parameters = array();

	foreach (api_schema() as $route) {
		if ($route['id'] === 'products.list') {
			$parameters = array_column($route['params'], null, 'name');
		}
	}

	pg_assert_true(isset($parameters['without_zone']), 'GET /products and the tool products_list');
	pg_assert_same('bool', $parameters['without_zone']['type']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
	pg_assert_contains('pg_product_no_zone_where()', $source, 'the one condition');
}
