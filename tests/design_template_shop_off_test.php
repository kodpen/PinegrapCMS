<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog of a design template opened while the shop is off
 * (_pg_tpl_root_product_group(), _pg_tpl_catalog() and
 * pg_design_template_prepare_from() in includes/fn/designer.php): a template
 * whose Publish switches the shop on gets its groups, products and fees when
 * it opens, a second opening finds the same ones, and nothing is made when
 * the shop stays off.
 *
 * The functions run on a small stand-in for the database: their own source,
 * read into a namespace whose db_*() and pg_pb_*() functions keep the rows
 * in memory.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

// The rows and the statements of the stand-in.
class PgTestTplShopOff
{
	public static $groups = array();
	public static $products = array();
	public static $placed = array();
	public static $statements = 0;
	public static $last_id = 0;

	public static function reset()
	{
		self::$groups = array(31 => array('name' => '', 'parent' => 0, 'address' => 'All_Product_Groups'));
		self::$products = array();
		self::$placed = array();
		self::$statements = 0;
		self::$last_id = 100;
	}

	public static function value($sql)
	{
		self::$statements++;
		if (strpos($sql, 'g.parent_id = 0') !== false) {
			return 31;
		}
		if (preg_match("/FROM products WHERE name = '([^']*)'/", $sql, $m)) {
			return isset(self::$products[$m[1]]) ? self::$products[$m[1]]['id'] : null;
		}
		if (preg_match("/address_name FROM product_groups WHERE id = '(\d+)'/", $sql, $m)) {
			return self::$groups[(int) $m[1]]['address'];
		}
		if (strpos($sql, 'products_groups_xref') !== false) {
			return 0;
		}
		return 1;
	}

	public static function item($sql)
	{
		self::$statements++;
		if (preg_match("/FROM product_groups\s+WHERE name = '([^']*)' AND parent_id = '(\d+)'/", $sql, $m)) {
			foreach (self::$groups as $id => $g) {
				if ($g['name'] === $m[1] && $g['parent'] === (int) $m[2]) {
					return array('id' => $id, 'address_name' => $g['address'], 'image_name' => '');
				}
			}
		}
		return null;
	}

	public static function write($sql)
	{
		self::$statements++;
		if (preg_match("/INSERT INTO product_groups .*?VALUES \(\s*'([^']*)', '1', '(\d+)'/s", $sql, $m)) {
			self::$groups[++self::$last_id] = array('name' => $m[1], 'parent' => (int) $m[2], 'address' => $m[1]);
		} elseif (preg_match("/INSERT INTO products_groups_xref .*?VALUES \('(\d+)', '(\d+)'/s", $sql, $m)) {
			self::$placed[(int) $m[2]][] = (int) $m[1];
		}
	}

	public static function product($product)
	{
		self::$statements++;
		self::$products[$product['name']] = array('id' => ++self::$last_id, 'price' => $product['price']);
		return self::$last_id;
	}
}

// The two functions in the stand-in's namespace, where the shop is off
// whatever the run's own ECOMMERCE says.
function design_template_shop_off_test_load()
{
	static $loaded = false;
	if ($loaded) {
		return;
	}
	$loaded = true;
	eval('namespace PgTestTplShopOffRun;'
		. 'const ECOMMERCE = false;'
		. 'class db { public static $con; }'
		. 'function function_exists($name) { return strpos($name, "pg_event") !== 0; }'
		. 'function e($text) { return (string) $text; }'
		. 'function db_value($sql) { return \PgTestTplShopOff::value($sql); }'
		. 'function db_item($sql) { return \PgTestTplShopOff::item($sql); }'
		. 'function db($sql) { \PgTestTplShopOff::write($sql); }'
		. 'function pg_tag_cloud_follow_products($product_ids) {}'
		. 'function mysqli_insert_id($con) { return \PgTestTplShopOff::$last_id; }'
		. 'function pg_pb_zones() { return array(array("id" => 1)); }'
		. 'function pg_pb_create_product($product, $relations = array()) { return \PgTestTplShopOff::product($product); }'
		. 'function pg_catalog_open_parent($id) { return array("id" => $id, "reason" => ""); }'
		. 'function pg_catalog_bin_live_sql($table) { return ""; }'
		. 'function prepare_catalog_item_address_name($name) { return $name; }'
		. pg_test_function_source('_pg_tpl_root_product_group')
		. pg_test_function_source('_pg_tpl_catalog'));
}

function design_template_shop_off_test_template()
{
	return array(
		'id' => 'pinegrap-test',
		'features' => array('commerce', 'forms'),
		'catalog' => array(
			'groups' => array(
				'phones' => array('title' => 'Phones', 'parent' => 'root'),
				'phone_one' => array('title' => 'One', 'parent' => 'phones', 'products' => array(
					array('sku' => 'ONE-128', 'title' => 'One 128', 'price' => array('USD' => 799)),
					array('sku' => 'ONE-256', 'title' => 'One 256', 'price' => array('USD' => 899)),
				)),
			),
			'fees' => array('deposit' => array('sku' => 'TEST-DEPOSIT', 'title' => 'Deposit', 'price' => array('USD' => 50))),
		),
	);
}

// The catalog as pg_design_template_prepare_from() makes it for $shop.
function design_template_shop_off_test_open($shop)
{
	$root = \PgTestTplShopOffRun\_pg_tpl_root_product_group($shop);
	return array($root, \PgTestTplShopOffRun\_pg_tpl_catalog(design_template_shop_off_test_template(), 1, $root, array(), $shop));
}

function test_design_template_shop_off_catalog_made_when_publish_switches_it_on()
{
	design_template_shop_off_test_load();
	pg_assert_false(constant('PgTestTplShopOffRun\\ECOMMERCE'), 'the shop is off');
	PgTestTplShopOff::reset();
	list($root, $catalog) = design_template_shop_off_test_open(true);
	pg_assert_same(31, $root, 'the site\'s top group is the root');
	pg_assert_same(array('phones', 'phone_one'), array_keys($catalog['groups']), 'both groups are made');
	pg_assert_same(31, PgTestTplShopOff::$groups[$catalog['groups']['phones']]['parent'], 'under the root');
	pg_assert_same($catalog['groups']['phones'], PgTestTplShopOff::$groups[$catalog['groups']['phone_one']]['parent'], 'the second under the first');
	pg_assert_same(2, count(PgTestTplShopOff::$placed[$catalog['groups']['phone_one']]), 'its products are in it');
	pg_assert_same(79900, PgTestTplShopOff::$products['ONE-128']['price'], 'at the template\'s price');
	pg_assert_same(array('deposit' => PgTestTplShopOff::$products['TEST-DEPOSIT']['id']), $catalog['products'], 'the fee product too');
}

function test_design_template_shop_off_second_opening_finds_the_same()
{
	design_template_shop_off_test_load();
	PgTestTplShopOff::reset();
	list(, $first) = design_template_shop_off_test_open(true);
	$groups = count(PgTestTplShopOff::$groups);
	list(, $second) = design_template_shop_off_test_open(true);
	pg_assert_same($first['groups'], $second['groups'], 'the same groups');
	pg_assert_same($first['products'], $second['products'], 'the same fee product');
	pg_assert_same($groups, count(PgTestTplShopOff::$groups), 'no group is made again');
	pg_assert_same(3, count(PgTestTplShopOff::$products), 'no product is made again');
}

function test_design_template_shop_off_nothing_made_when_it_stays_off()
{
	design_template_shop_off_test_load();
	PgTestTplShopOff::reset();
	list($root, $catalog) = design_template_shop_off_test_open(false);
	pg_assert_same(0, $root, 'no root group');
	pg_assert_same(array('groups' => array(), 'paths' => array(), 'images' => array(), 'products' => array(), 'notes' => array()), $catalog, 'an empty catalog');
	pg_assert_same(0, PgTestTplShopOff::$statements, 'the database is not touched');
}

// Opening asks the question the shop pages are opened by, with the user in
// it: one who may not switch the shop on gets neither pages nor products.
function test_design_template_shop_off_opening_asks_what_publish_will_do()
{
	$src = pg_test_function_source('pg_design_template_prepare_from');
	$asked = strpos($src, '$shop = pg_design_template_requirement_met($tpl, \'ecommerce\', $user);');
	$root = strpos($src, '_pg_tpl_root_product_group($shop)');
	$catalog = strpos($src, '_pg_tpl_catalog($tpl, (int)$user[\'id\'], $root_group, $folders, $shop)');
	pg_assert_true($asked !== false && $root !== false && $catalog !== false, 'the root group and the catalog are given the answer');
	pg_assert_true($asked < $root && $root < $catalog, 'asked first');
}
