<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's pictures, options, compare-at price, prices by market
 * and catalog name as fields of the Workspace's product change
 * (includes/workspace/product_reach.php, ws_change_types()): the catalogue's
 * fields read from source, their tiers, the values a change carries (pure),
 * the prices by market laid over the stored ones, and the statements the
 * shared writer runs (includes/fn/product_parts.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_parts.php');

function test_workspace_product_reach_fields_are_in_the_catalogue()
{
	$fields = pg_test_ws_change_types()['product']['fields'];

	pg_assert_same(array('images', array(30, 100), '__images'), array($fields['images'][0], $fields['images'][1], $fields['images'][3]), 'pictures');
	pg_assert_same(array('options', 20, '__options'), array($fields['options'][0], $fields['options'][1], $fields['options'][3]), 'options');
	pg_assert_same(array('money', 'compare_at_price'), array($fields['compare_at_price'][0], $fields['compare_at_price'][3]), 'compare-at price');
	pg_assert_same(array('market_prices', 50, '__market_prices'), array($fields['market_prices'][0], $fields['market_prices'][1], $fields['market_prices'][3]), 'prices by market');
	pg_assert_same(array('address', 255, 'address_name'), array($fields['address'][0], $fields['address'][1], $fields['address'][3]), 'catalog name');
	pg_assert_same(array('zones', 500, '__zone_ids'), array($fields['zone_ids'][0] ?? null, $fields['zone_ids'][1] ?? null, $fields['zone_ids'][3] ?? null), 'allowed zones');
}

function test_workspace_product_reach_tiers()
{
	$types = pg_test_ws_change_types();

	foreach (array('images', 'options', 'address') as $name) {
		pg_assert_same(2, ws_change_tier('product', 'update', array($name), $types), $name . ' is reversible');
		pg_assert_same(2, ws_assist_change_tier('product', 'update', array($name), $types), $name . ' is reversible for a job');
	}

	foreach (array('compare_at_price', 'market_prices') as $name) {
		pg_assert_same(3, ws_change_tier('product', 'update', array($name), $types), $name . ' is money');
		pg_assert_same(3, ws_assist_change_tier('product', 'update', array($name), $types), $name . ' is money for a job');
	}
}

function test_workspace_product_reach_images_value()
{
	$limit = array(30, 100);
	$base = 'https://shop.example/';

	pg_assert_same(array('a.jpg', 'b.png'), ws_pr_images_value(array(' a.jpg', 'a.jpg', 'b.png'), $limit, $base), 'trimmed, each once, in order');
	pg_assert_same(array('main pic.jpg', 'b.png'), ws_pr_images_value("https://shop.example/main%20pic.jpg\nb.png", $limit, $base), 'an address of the site is its file name');
	pg_assert_same(array(), ws_pr_images_value(array(), $limit, $base), 'the empty list takes them off');
	pg_assert_same(null, ws_pr_images_value(array(str_repeat('x', 101)), $limit, $base), 'a name longer than the column');
	pg_assert_same(null, ws_pr_images_value(array_map(function ($n) { return $n . '.jpg'; }, range(1, 31)), $limit, $base), 'too many');
	pg_assert_same(null, ws_pr_images_value(array(array('a.jpg')), $limit, $base), 'not a name');
}

function test_workspace_product_reach_options_value()
{
	pg_assert_same(
		array(array('attribute_id' => 2, 'option_id' => 9), array('attribute_id' => 1, 'option_id' => 4)),
		ws_pr_options_value(array(array('attribute_id' => '2', 'option_id' => 9), array('attribute_id' => 1, 'option_id' => '4')), 20),
		'pairs in the order given'
	);
	pg_assert_same(array(array('attribute_id' => 3, 'option_id' => 5)), ws_pr_options_value(array('3' => 5), 20), 'an object of attribute => option');
	pg_assert_same(array(), ws_pr_options_value(array(), 20), 'the empty list takes them off');
	pg_assert_same(null, ws_pr_options_value(array(array('attribute_id' => 2, 'option_id' => 9), array('attribute_id' => 2, 'option_id' => 8)), 20), 'one option per attribute');
	pg_assert_same(null, ws_pr_options_value(array(array('attribute_id' => 0, 'option_id' => 9)), 20), 'an id is positive');
	pg_assert_same(null, ws_pr_options_value('red', 20), 'not a list');
	pg_assert_same(null, ws_pr_options_value(array_fill_keys(range(1, 21), 1), 20), 'too many');
}

function test_workspace_product_reach_prices_value()
{
	pg_assert_same(array(3 => 1250, 4 => null, 5 => null, 6 => null), ws_pr_prices_value(array('6' => '', '3' => 1250, '4' => null, '5' => 0), 50), 'minor units, none taking the price off');
	pg_assert_same(null, ws_pr_prices_value(array('3' => -1), 50), 'negative');
	// Any zero takes the price off, as the writer does (pg_market_prices_changes()),
	// so the card never shows a price of 0.00 that the write would remove.
	pg_assert_same(array(3 => null, 4 => null, 5 => null), ws_pr_prices_value(array('3' => 0.0, '4' => '0.00', '5' => '00'), 50), 'every zero is none');
	pg_assert_same(null, ws_pr_prices_value(array('3' => 12.5), 50), 'not whole minor units');
	pg_assert_same(null, ws_pr_prices_value(array('x' => 100), 50), 'a market is its id');
	pg_assert_same(null, ws_pr_prices_value(array('3' => 2147483648), 50), 'wider than the column');
	pg_assert_same(null, ws_pr_prices_value(array(), 50), 'names a market');
	pg_assert_same(null, ws_pr_prices_value('100', 50), 'not an object');
}

function test_workspace_product_reach_prices_merge()
{
	pg_assert_same(array(3 => 100, 7 => 50), ws_pr_prices_merge(array(4 => 200, 3 => 100), array(4 => null, 7 => 50)), 'laid over the stored prices; none takes one off');
	pg_assert_same(array(3 => 100), ws_pr_prices_merge(array(3 => 100), array(9 => null)), 'taking off a price there is none of');
}

function test_workspace_product_reach_address_value()
{
	if (!function_exists('pg_catalog_address_slug')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	}

	pg_assert_same('Cay_Bardagi', ws_pr_address_value('Çay Bardağı', 255), 'cleaned as the screen cleans it');
	pg_assert_same(null, ws_pr_address_value('  ', 255), 'empty keeps the address');
	pg_assert_same(null, ws_pr_address_value(array('x'), 255), 'not a text');
}

// A catalog name another product or a product group holds is refused when
// it is proposed: written, it would become "name[1]", which the card did not
// show and which an Undo then reads as a later change.
function test_workspace_product_reach_address_taken_is_refused()
{
	$sql = ws_pr_address_taken_sql("Mug's", 7);

	pg_assert_contains("FROM products WHERE address_name = 'Mug\\'s' AND id != '7'", $sql, 'another product');
	pg_assert_contains("FROM product_groups WHERE address_name = 'Mug\\'s'", $sql, 'a product group');
	pg_assert_contains('ws_pr_address_taken_sql(', pg_test_function_source('ws_pr_check'), 'the check asks it');
}

function test_workspace_product_reach_writer_statements()
{
	$images = pg_product_images_statements(7, array('a.jpg', "b'.png"));

	pg_assert_same(3, count($images), 'main picture, gallery cleared, one gallery row');
	pg_assert_contains("image_name = 'a.jpg'", $images[0]);
	pg_assert_contains("DELETE FROM products_images_xref WHERE product = '7'", $images[1]);
	pg_assert_contains("'7', 'b\\'.png'", $images[2]);

	$images = pg_product_images_statements(7, array('a.jpg', "b'.png"), array(), 31);
	pg_assert_contains("'7', 'b\\'.png', '1', ''", $images[0], 'with row ids the new gallery goes in first');
	pg_assert_contains("image_name = 'a.jpg'", $images[1]);
	pg_assert_contains("DELETE FROM products_images_xref WHERE product = '7' AND id <= '31'", $images[2]);
	pg_assert_contains("image_name = ''", pg_product_images_statements(7, array())[0], 'no picture left');

	$options = pg_product_options_statements(7, array(array('attribute_id' => 2, 'option_id' => 9), array('attribute_id' => 1, 'option_id' => 4)), array(array('attribute_id' => 1, 'option_id' => 4), array('attribute_id' => 2, 'option_id' => 8)));

	pg_assert_same(3, count($options), 'the missing one, the one that stays, the one no longer named');
	pg_assert_contains("('7', '2', '9', '1')", $options[0]);
	pg_assert_contains("SET sort_order = '2' WHERE product_id = '7' AND (attribute_id, option_id) = (1, 4)", $options[1]);
	pg_assert_contains("DELETE FROM products_attributes_xref WHERE product_id = '7' AND (attribute_id, option_id) = (2, 8)", $options[2]);
}

// The API's update writes them through the same functions.
function test_workspace_product_reach_api_shares_the_writer()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');

	pg_assert_contains("pg_product_images_write(\$id, \$images, 'api_exec')", $source);
	pg_assert_contains('pg_product_options_locked($attributes, function ($held) use ($id)', $source);
	pg_assert_contains("pg_product_options_write(\$id, \$held, 'api_exec')", $source);
}

function test_workspace_product_reach_zones_value()
{
	pg_assert_same(array(1, 3), ws_pr_zones_value(array('3', 1, 3), 500), 'each once, by id');
	pg_assert_same(array(), ws_pr_zones_value(array(), 500), 'an empty list is no zone');
	pg_assert_same(array(2), ws_pr_zones_value('2', 500), 'one id alone');

	foreach (array('a name' => array('US'), 'zero' => array(0), 'a fraction' => array(1.5), 'an object' => array(array(1)), 'too many' => array(1, 2, 3), 'nothing' => null) as $what => $value) {
		pg_assert_same(null, ws_pr_zones_value($value, 2), $what);
	}

	$field = pg_test_ws_change_types()['product']['fields']['zone_ids'];

	pg_assert_same(array(1, 3), ws_change_value($field, array(3, 1)), 'as a change gives them');
	pg_assert_same(array(), ws_change_value($field, array()), 'none, as a change gives it');
	pg_assert_same(array(1, 3), ws_change_current_value($field, array('__zone_ids' => array(1, 3))), 'as the product has them');
}

// A new product with no zone_ids gets every zone, an empty list none; an
// update writes the list only when the change carries it.
function test_workspace_product_reach_zones_are_written()
{
	pg_assert_contains('zone_ids', ws_pr_field_names(), 'a field written here');
	pg_assert_contains("'zone_ids' => \$values['zone_ids'] ?? null", pg_test_function_source('ws_change_write_product'), 'a new product');
	pg_assert_contains("\$data['zone_ids'] = pg_pb_new_product_zone_ids();", pg_test_function_source('ws_change_write_variant_set'), 'a new set');
	pg_assert_contains("if (array_key_exists('zone_ids', \$values)) {\n        pg_pb_save_zones(", pg_test_function_source('ws_pr_write'), 'an update');

	$check = pg_test_function_source('ws_pr_check');
	pg_assert_contains('pg_pb_unknown_zone_id(', $check, 'an unknown zone is refused');
	pg_assert_contains('There is no shipping zone with the id {var:1}.', $check, 'by its id');
	pg_assert_same('', ws_pr_check(array('id' => 1), 'create', null, array('zone_ids' => array())), 'an empty list on a new product');
}
