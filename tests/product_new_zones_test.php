<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shipping zones a new product gets (product_builder.php,
 * includes/api/resources/products.php): every zone when its maker names none,
 * the named ones otherwise, none for an empty list, and a zone that is not
 * there refused by its id; every door that makes a product or a variant set
 * follows the one rule.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/product_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_product.php');

function test_product_new_zones_none_named_gets_every_zone()
{
	pg_assert_same(array(1, 2, 3), pg_pb_new_product_zone_ids(null, array('1', '2', '3')), 'no list: every zone');
	pg_assert_same(array(), pg_pb_new_product_zone_ids(null, array()), 'a site with no zone: none');
	pg_assert_same(array(), pg_pb_new_product_zone_ids(null, false), 'a zone list that could not be read: none');
}

function test_product_new_zones_a_list_is_kept()
{
	pg_assert_same(array(), pg_pb_new_product_zone_ids(array(), array('1', '2')), 'an empty list: no zone');
	pg_assert_same(array(2), pg_pb_new_product_zone_ids(array('2'), array('1', '2')), 'one zone');
}

function test_product_new_zones_an_unknown_zone_is_named()
{
	pg_assert_same(null, pg_pb_unknown_zone_id(array(1, 2), array('1', '2')), 'all known');
	pg_assert_same(null, pg_pb_unknown_zone_id(array(), array()), 'an empty list on a site with no zone');
	pg_assert_same(9, pg_pb_unknown_zone_id(array(1, 9, 12), array('1', '2')), 'the first one not there');
	pg_assert_same(1, pg_pb_unknown_zone_id(array(1), array()), 'a site with no zone knows none');
	pg_assert_same(0, pg_pb_unknown_zone_id(array(0), array('1')), 'zero is no zone');
}

function test_product_new_zones_the_writer_follows_the_rule()
{
	$source = pg_test_function_source('pg_pb_create_product');

	pg_assert_contains("pg_pb_new_product_zone_ids(isset(\$relations['zone_ids']) ? \$relations['zone_ids'] : null)", $source, 'the writer');
}

// The set writer reads a missing key as an empty list, so each maker of a set
// passes the zones itself.
function test_product_new_zones_every_set_maker_follows_the_rule()
{
	pg_assert_contains("'zone_ids'          => pg_pb_new_product_zone_ids()", pg_test_function_source('api_product_groups_variant_sets_create'), 'the API route');
	pg_assert_contains("\$set['zone_ids'] = pg_pb_new_product_zone_ids();", pg_test_function_source('pg_import_write_product'), 'the shop import');
	pg_assert_contains("\$set['zone_ids'] = pg_pb_new_product_zone_ids();", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_drafts.php'), 'the supplier feed');
}

function test_product_new_zones_the_api_answers_and_takes_the_field()
{
	pg_assert_same('integer[]', api_product_schema()['zone_ids'] ?? null, 'what a product answers');

	$create = pg_test_function_source('api_products_create');
	$update = pg_test_function_source('api_products_update');

	foreach (array('create' => $create, 'update' => $update) as $name => $source) {
		$check = strpos($source, 'api_products_zone_ids($params)');
		pg_assert_true(($check !== false) && ($check < strpos($source, 'api_dry_run_stop(')), $name . ' checks the zones before anything is written');
	}

	pg_assert_contains("api_dry_run_stop('created', 'product', array('name' => \$name, 'zone_ids' => \$zone_ids));", $create, 'a rehearsal says which zones');
	pg_assert_contains('($zone_ids === null)', $update, 'zones alone are a writable field');
	pg_assert_contains("if (\$zone_ids !== null) {\n\n\t\tif (!pg_pb_save_zones(\$id, \$zone_ids))", $update, 'left out, nothing changes');
	pg_assert_same(null, api_products_zone_ids(array('name' => 'A')), 'the field left out');
}

function test_product_new_zones_the_product_screen_saves_its_own_choice()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');

	pg_assert_contains("pg_pb_render_zone_options(array(), TRUE)", $source, 'Add Product ticks every zone');
	pg_assert_same(2, preg_match_all("/'zone_ids'\s*=>\s*\\\$zone_ids/", pg_test_function_source('pg_pb_save_new_product')), 'a product and a set pass the posted zones');
}
