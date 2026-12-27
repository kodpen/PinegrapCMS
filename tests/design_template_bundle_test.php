<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bundles of a design template's catalog (_pg_tpl_catalog()
 * and _pg_tpl_bundle() in includes/fn/designer.php): a product with a
 * 'bundle' is made after every other product, with its contents by SKU and
 * its pricing; a second opening leaves it alone; contents that cannot be in
 * a bundle make none and stop nothing else.
 *
 * The functions run on a small stand-in for the database: their own source,
 * read into a namespace whose db_*(), pg_pb_*() and bundle writers keep the
 * rows in memory.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The rows of the stand-in.
class PgTestTplBundle
{
	public static $ready = true;
	public static $groups = array();
	public static $products = array();
	public static $contents = array();
	public static $refreshed = array();
	public static $placed = array();
	public static $last_id = 0;

	public static function reset()
	{
		self::$ready = true;
		self::$groups = self::$products = self::$contents = self::$refreshed = self::$placed = array();
		self::$last_id = 100;
	}

	public static function value($sql)
	{
		if (preg_match("/FROM products WHERE name = '([^']*)'/", $sql, $m)) {
			return isset(self::$products[$m[1]]) ? self::$products[$m[1]]['id'] : null;
		}
		if (preg_match("/FROM products_groups_xref WHERE product = '(\d+)' AND product_group = '(\d+)'/", $sql, $m)) {
			return in_array((int) $m[1], isset(self::$placed[(int) $m[2]]) ? self::$placed[(int) $m[2]] : array(), true) ? 1 : 0;
		}
		return 1;
	}

	public static function item($sql)
	{
		if (preg_match("/FROM product_groups\s+WHERE name = '([^']*)'/", $sql, $m) && isset(self::$groups[$m[1]])) {
			return array('id' => self::$groups[$m[1]], 'address_name' => $m[1], 'image_name' => '');
		}
		return null;
	}

	public static function items($sql)
	{
		$ids = preg_match('/id IN \(([\d,]+)\)/', $sql, $m) ? array_map('intval', explode(',', $m[1])) : array();
		return array_values(array_filter(self::$products, function ($row) use ($ids) {
			return in_array($row['id'], $ids, true);
		}));
	}

	public static function write($sql)
	{
		if (preg_match("/INSERT INTO product_groups .*?VALUES \(\s*'([^']*)'/s", $sql, $m)) {
			self::$groups[$m[1]] = ++self::$last_id;
		} elseif (preg_match("/INSERT INTO products_groups_xref .*?VALUES \('(\d+)', '(\d+)', '(\d+)'/s", $sql, $m)) {
			self::$placed[(int) $m[2]][(int) $m[3]] = (int) $m[1];
		}
	}

	public static function product($product)
	{
		self::$products[$product['name']] = array('id' => ++self::$last_id) + $product;
		return self::$last_id;
	}
}

function design_template_bundle_test_load()
{
	static $loaded = false;
	if ($loaded) {
		return;
	}
	$loaded = true;
	eval('namespace PgTestTplBundleRun;'
		. 'const BASE_CURRENCY_CODE = "USD";'
		. 'class db { public static $con; }'
		. 'function defined($name) { return $name === "BASE_CURRENCY_CODE"; }'
		. 'function function_exists($name) { return strpos($name, "pg_event") !== 0; }'
		. 'function e($text) { return (string) $text; }'
		. 'function db_value($sql) { return \PgTestTplBundle::value($sql); }'
		. 'function db_item($sql) { return \PgTestTplBundle::item($sql); }'
		. 'function db_items($sql) { return \PgTestTplBundle::items($sql); }'
		. 'function db($sql) { \PgTestTplBundle::write($sql); }'
		. 'function pg_tag_cloud_follow_products($product_ids) {}'
		. 'function mysqli_insert_id($con) { return \PgTestTplBundle::$last_id; }'
		. 'function pg_schema_has($table, $column = "") { return true; }'
		. 'function pg_pb_zones() { return array(); }'
		. 'function pg_pb_create_product($product, $relations = array()) { return \PgTestTplBundle::product($product); }'
		. 'function pg_catalog_open_parent($id) { return array("id" => $id, "reason" => ""); }'
		. 'function pg_catalog_bin_live_sql($table) { return ""; }'
		. 'function prepare_catalog_item_address_name($name) { return $name; }'
		. 'function pg_bundles_ready() { return \PgTestTplBundle::$ready; }'
		. 'function pg_bundle_is_component($id) { return false; }'
		. 'function pg_bundle_items_save($id, $items) { \PgTestTplBundle::$contents[$id] = \pg_bundle_items_normalize($items, $id); return ""; }'
		. 'function pg_bundle_refresh($id) { \PgTestTplBundle::$refreshed[] = $id; return true; }'
		. pg_test_function_source('pg_bundle_items_refusal')
		. pg_test_function_source('_pg_tpl_bundle')
		. pg_test_function_source('_pg_tpl_catalog'));
}

// Opens a template whose one group sells $products.
function design_template_bundle_test_open($products)
{
	return \PgTestTplBundleRun\_pg_tpl_catalog(array(
		'id' => 'pinegrap-test',
		'catalog' => array('groups' => array('passes' => array('title' => 'Passes', 'products' => $products))),
	), 1, 0, array(), true);
}

function design_template_bundle_test_products($bundle, $price = array())
{
	return array(
		array('sku' => 'SET', 'title' => 'The set', 'price' => $price, 'bundle' => $bundle, 'featured' => true),
		array('sku' => 'ONE', 'title' => 'One', 'price' => array('USD' => 40)),
		array('sku' => 'TWO', 'title' => 'Two', 'price' => array('USD' => 25.5)),
	);
}

function test_design_template_bundle_made_after_its_contents()
{
	design_template_bundle_test_load();
	PgTestTplBundle::reset();
	$out = design_template_bundle_test_open(design_template_bundle_test_products(array('items' => array('ONE' => 1, 'TWO' => 2)), array('USD' => 80)));
	$rows = PgTestTplBundle::$products;
	pg_assert_same(array('ONE', 'TWO', 'SET'), array_keys($rows), 'the bundle comes last, though it is listed first');
	pg_assert_same(array(1, 'fixed', 0, 8000), array($rows['SET']['bundle'], $rows['SET']['bundle_pricing'], $rows['SET']['bundle_discount_bp'], $rows['SET']['price']), 'its own price without a pricing');
	pg_assert_same(array(
		array('product_id' => $rows['ONE']['id'], 'quantity' => 1),
		array('product_id' => $rows['TWO']['id'], 'quantity' => 2),
	), PgTestTplBundle::$contents[$rows['SET']['id']], 'its contents');
	pg_assert_same(array($rows['SET']['id']), PgTestTplBundle::$refreshed, 'its stock and price are brought up to date');
	pg_assert_same($rows['SET']['id'], PgTestTplBundle::$placed[$out['groups']['passes']][1], 'it keeps its place in the group');
	pg_assert_false(isset($rows['ONE']['bundle']), 'a plain product names no bundle column');
}

function test_design_template_bundle_pricing_of_the_sum()
{
	design_template_bundle_test_load();
	$items = array('ONE' => 1, 'TWO' => 2);
	PgTestTplBundle::reset();
	design_template_bundle_test_open(design_template_bundle_test_products(array('items' => $items, 'pricing' => 'sum')));
	$set = PgTestTplBundle::$products['SET'];
	pg_assert_same(array('sum', 0, 9100), array($set['bundle_pricing'], $set['bundle_discount_bp'], $set['price']), 'the sum, from the first price on');
	PgTestTplBundle::reset();
	design_template_bundle_test_open(design_template_bundle_test_products(array('items' => $items, 'pricing' => 'sum', 'discount' => 12.5)));
	$set = PgTestTplBundle::$products['SET'];
	pg_assert_same(array('sum', 1250, 7963), array($set['bundle_pricing'], $set['bundle_discount_bp'], $set['price']), 'the sum less the discount');
}

function test_design_template_bundle_left_alone_when_found()
{
	design_template_bundle_test_load();
	PgTestTplBundle::reset();
	$products = design_template_bundle_test_products(array('items' => array('ONE' => 1)));
	PgTestTplBundle::product(array('name' => 'SET', 'price' => 5));
	$out = design_template_bundle_test_open($products);
	pg_assert_same(5, PgTestTplBundle::$products['SET']['price'], 'a product of that SKU is not written');
	pg_assert_same(array(), PgTestTplBundle::$contents, 'nor its contents');
	pg_assert_true(in_array(PgTestTplBundle::$products['SET']['id'], PgTestTplBundle::$placed[$out['groups']['passes']], true), 'it is placed in the new group');

	PgTestTplBundle::reset();
	design_template_bundle_test_open($products);
	PgTestTplBundle::$contents = PgTestTplBundle::$refreshed = array();
	design_template_bundle_test_open($products);
	pg_assert_same(3, count(PgTestTplBundle::$products), 'a second opening makes no product');
	pg_assert_same(array(array(), array()), array(PgTestTplBundle::$contents, PgTestTplBundle::$refreshed), 'and writes no contents');
}

function test_design_template_bundle_unusable_contents_make_none()
{
	design_template_bundle_test_load();
	$cases = array(
		'an unknown SKU'      => array('items' => array('ONE' => 1, 'MISSING' => 1)),
		'no contents'         => array('items' => array()),
		'no quantity'         => array('items' => array('ONE' => 0)),
		'itself'              => array('items' => array('SET' => 1)),
		'a bundle'            => array('items' => array('OTHER' => 1)),
		'a subscription'      => array('items' => array('CLUB' => 1)),
		'a gift card'         => array('items' => array('CARD' => 1)),
		'no list of contents' => true,
	);
	foreach ($cases as $what => $bundle) {
		PgTestTplBundle::reset();
		PgTestTplBundle::product(array('name' => 'OTHER', 'price' => 1, 'bundle' => 1));
		$products = design_template_bundle_test_products($bundle);
		$products[] = array('sku' => 'CLUB', 'recurring' => array('period' => 'Monthly'));
		$products[] = array('sku' => 'CARD', 'gift_card' => array());
		design_template_bundle_test_open($products);
		pg_assert_same(array('OTHER', 'ONE', 'TWO', 'CLUB', 'CARD'), array_keys(PgTestTplBundle::$products), $what . ': no bundle, and the others are made');
	}
}

function test_design_template_bundle_needs_the_bundle_tables()
{
	design_template_bundle_test_load();
	PgTestTplBundle::reset();
	PgTestTplBundle::$ready = false;
	design_template_bundle_test_open(design_template_bundle_test_products(array('items' => array('ONE' => 1))));
	pg_assert_same(array('ONE', 'TWO'), array_keys(PgTestTplBundle::$products), 'before the upgrade only the plain products are made');
}
