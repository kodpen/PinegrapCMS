<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields of the product screen the Workspace's product change
 * took last (includes/workspace/product_reach_fields.php, ws_change_types()):
 * the barcode, customs fields, pre-order date, stock and shelf by location,
 * a bundle and its items, "Gives tickets" and the shipping and ordering
 * numbers. The catalogue's fields read from source, their tiers, the values
 * a change carries (pure), how a card shows them, and that the card asks the
 * readers the Site API's update asks.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_bins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_customs.php');

function workspace_product_all_fields_names()
{
	return array('barcode', 'content', 'hs_code', 'origin_country', 'preorder_date', 'stock_by_location', 'shelf',
		'bundle', 'bundle_pricing', 'bundle_discount_bp', 'bundle_items', 'gives_tickets', 'access_when_paid', 'proof_required', 'withdrawal_exempt',
		'primary_weight_points', 'secondary_weight_points', 'container_required', 'preparation_time',
		'selection_type', 'default_quantity', 'tax_class', 'on_behalf', 'maximum_quantity_scope', 'maximum_quantity_days');
}

function test_workspace_product_all_fields_are_in_the_catalogue()
{
	$fields = pg_test_ws_change_types()['product']['fields'];

	foreach (workspace_product_all_fields_names() as $name) {
		pg_assert_true(isset($fields[$name]), $name . ' is a field of the product');
	}

	$written = array();

	foreach (workspace_product_all_fields_names() as $name) {
		if ((strpos($fields[$name][3], '__') === 0) || ($name === 'content')) {
			$written[] = $name;
		}
	}

	// A column named "__" is filled by the record reader and kept out of the
	// writer's column loop and of a bulk change.
	pg_assert_same(array_merge($written, ws_ps_names()), ws_pf_field_names(), 'the fields written beside the columns');
	pg_assert_same(array_merge(workspace_product_all_fields_names(), ws_ps_names()), ws_pf_all_names(), 'one list of the names');
}

function test_workspace_product_all_fields_tiers()
{
	$types = pg_test_ws_change_types();

	foreach (array('hs_code', 'origin_country', 'shelf', 'primary_weight_points', 'container_required', 'preparation_time', 'default_quantity', 'maximum_quantity_scope', 'maximum_quantity_days') as $name) {
		pg_assert_same(2, ws_change_tier('product', 'update', array($name), $types), $name . ' is reversible');
	}

	foreach (array('barcode', 'preorder_date', 'access_when_paid', 'proof_required', 'stock_by_location', 'bundle', 'bundle_pricing', 'bundle_discount_bp', 'bundle_items', 'on_behalf', 'gives_tickets', 'selection_type', 'tax_class') as $name) {
		pg_assert_same(3, ws_change_tier('product', 'update', array($name), $types), $name . ' waits for a person');
	}

	pg_assert_same(3, ws_change_tier('product', 'update', array('withdrawal_exempt'), $types), 'a right taken from the buyer waits for a person');
}

function test_workspace_product_all_fields_places_value()
{
	pg_assert_same(array(2 => 0, 5 => 12), ws_pf_places_value(array('5' => '12', '2' => 0), 1000000), 'units by location, by id');
	pg_assert_same(null, ws_pf_places_value(array('5' => -1), 1000000), 'below zero');
	pg_assert_same(null, ws_pf_places_value(array('5' => 1.5), 1000000), 'half a unit');
	pg_assert_same(null, ws_pf_places_value(array('5' => 1000001), 1000000), 'over the limit');
	pg_assert_same(null, ws_pf_places_value(array('0' => 4), 1000000), 'a location is its id');
	pg_assert_same(null, ws_pf_places_value(array(), 1000000), 'names a location');
	pg_assert_same(null, ws_pf_places_value(12, 1000000), 'not an object');
}

function test_workspace_product_all_fields_shelves_value()
{
	pg_assert_same(array(0 => 'A-03-2'), ws_pf_shelves_value(' A-03-2 ', 0), 'a text is the one address of a site without locations');
	pg_assert_same(array(3 => 'A-03-2'), ws_pf_shelves_value('A-03-2', 3), 'and the default location\'s of a site with them');
	pg_assert_same(array(2 => '', 3 => 'B1'), ws_pf_shelves_value(array('3' => 'B1', '2' => ''), 3), 'by location, empty takes it off');
	pg_assert_same(null, ws_pf_shelves_value(array('3' => array('B1')), 3), 'an address is a text');
	pg_assert_same(null, ws_pf_shelves_value(array('3' => str_repeat('x', PG_BIN_MAX + 1)), 3), 'longer than the column');
	pg_assert_same(null, ws_pf_shelves_value(array(), 3), 'names a location');
}

function test_workspace_product_all_fields_items_value()
{
	pg_assert_same(
		array(array('product_id' => 7, 'quantity' => 2), array('product_id' => 9, 'quantity' => 1)),
		ws_pf_items_value(array(array('product_id' => '7', 'quantity' => 2), array('product_id' => 9, 'quantity' => '1')), 50),
		'items in the order given'
	);
	pg_assert_same(array(), ws_pf_items_value(array(), 50), 'the empty list takes them out');
	pg_assert_same(null, ws_pf_items_value(array(array('product_id' => 7)), 50), 'a quantity is named');
	pg_assert_same(null, ws_pf_items_value(array(array('product_id' => 7, 'quantity' => 1.5)), 50), 'a whole quantity');
	pg_assert_same(null, ws_pf_items_value(array_fill(0, 51, array('product_id' => 7, 'quantity' => 1)), 50), 'too many');
	pg_assert_same(null, ws_pf_items_value('7', 50), 'not a list');
}

// Only the locations a change names are compared: a sale at another location
// between the card and its Apply is no reason to refuse it.
function test_workspace_product_all_fields_only_the_named_locations()
{
	$places = array('stock_places');

	pg_assert_same(
		array('from' => array(5 => 3), 'to' => array(5 => 8)),
		ws_pf_pair($places, array(2 => 10, 5 => 3), array(2 => 10, 5 => 8)),
		'a location that keeps its units is no change'
	);
	pg_assert_same(array('from' => array(9 => null), 'to' => array(9 => 1)), ws_pf_pair($places, array(2 => 10), array(9 => 1)), 'one the record does not have');
	pg_assert_same(array('from' => 'a', 'to' => 'b'), ws_pf_pair(array('text'), 'a', 'b'), 'another kind is left as it is');

	pg_assert_same(array(5 => 3), ws_pf_now($places, array(2 => 7, 5 => 3), array(5 => 3)), 'as it is now, at the named ones');
	pg_assert_same(array(2 => 7, 5 => 3), ws_pf_now(array('images'), array(2 => 7, 5 => 3), array(5 => 3)), 'another kind whole');
}

function test_workspace_product_all_fields_country_value()
{
	pg_assert_same('DE', ws_pf_value(array('country', 2), ' de '), 'the code as the column keeps it');
	pg_assert_same('', ws_pf_value(array('country', 2), ''), 'empty takes it off');
	pg_assert_same('Germany', ws_pf_value(array('country', 2), 'Germany'), 'no code: the check names what is wrong');
}

function test_workspace_product_all_fields_show()
{
	pg_assert_same('Germany', ws_pf_show('product', 'origin_country', 'DE'), 'a country by its name');
	pg_assert_same('12.5%', ws_pf_show('product', 'bundle_discount_bp', 1250), 'hundredths of a percent as a percent');
	pg_assert_same('20%', ws_pf_show('product', 'bundle_discount_bp', 2000));
	pg_assert_same('The sum of the products in it', ws_pf_show('product', 'bundle_pricing', 'sum'), 'as the screen\'s list says it');
	pg_assert_same('Auto-Select', ws_pf_show('product', 'selection_type', 'autoselect'));
	pg_assert_same('A-03-2', ws_pf_show('product', 'shelf', array(0 => 'A-03-2')), 'no location to name');
	pg_assert_same('(empty)', ws_pf_show('product', 'bundle_items', ''), 'the empty side of a deletion');
	pg_assert_same(null, ws_pf_show('product', 'name', 'x'), 'another field is not its own');
	pg_assert_same(null, ws_pf_show('contact', 'bundle', true), 'nor another kind');
}

// A refusal of a shared reader names its field as the card names it.
function test_workspace_product_all_fields_refusal_names_the_field()
{
	$fields = array('hs_code' => array('text', 16, 'HS Code', 'hs_code'), 'address' => array('address', 255, 'Catalog Name', 'address_name'));

	pg_assert_same('HS Code: Not that one.', ws_pf_refusal(array('refused' => array('field' => 'hs_code', 'message' => 'Not that one.')), $fields));
	pg_assert_same('The HS code may hold only digits.', ws_pf_refusal(array('refused' => array('field' => 'hs_code', 'message' => 'The HS code may hold only digits.')), $fields), 'named already');
	pg_assert_same('Catalog Name: Taken.', ws_pf_refusal(array('refused' => array('field' => 'slug', 'message' => 'Taken.')), $fields), 'the route\'s name of the field');
	pg_assert_same('', ws_pf_refusal(array('hs_code' => '6912'), $fields), 'no refusal');
	pg_assert_same('', ws_pf_refusal(null, $fields), 'nothing sent');
}

// One reader for both ways in: the card holds no rule of its own beside the
// Site API's.
function test_workspace_product_all_fields_ask_the_readers_of_the_api()
{
	$check = pg_test_function_source('ws_pf_check');

	foreach (array('api_product_fields_read(', 'api_products_customs_read(', 'api_products_tickets_read(', 'api_products_preorder_read(', 'api_products_barcode_read(', 'api_products_bundle_read(') as $reader) {
		pg_assert_contains($reader, $check, 'the check asks ' . $reader . ')');
		pg_assert_contains($reader, file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/' . (($reader === 'api_product_fields_read(') ? 'product_fields.php' : 'resources/products.php')), 'which the API holds');
	}

	pg_assert_false(strpos($check, '_or_fail(') !== false, 'a reader that ends the request is not for a card');
	pg_assert_contains('ws_pf_check(', pg_test_function_source('ws_change_check'), 'asked when proposed and when applied');
	pg_assert_contains('ws_pf_write(', pg_test_function_source('ws_change_write_product'), 'written with the product');
}

function test_workspace_product_all_fields_stay_out_of_the_drawer()
{
	$left_out = ws_quick_create_left_out('product');

	foreach (workspace_product_all_fields_names() as $name) {
		pg_assert_true(in_array($name, $left_out, true), $name . ' is set on the product screen or by a change');
	}
}

// A code past its column was cut, and half a barcode is another barcode.
function test_workspace_product_a_code_is_never_cut()
{
	$fields = pg_test_ws_change_types()['product']['fields'];

	foreach (array('barcode' => 100, 'hs_code' => 16, 'vat_exemption_code' => 10) as $name => $longest) {
		pg_assert_same(str_repeat('1', $longest), ws_change_value($fields[$name], str_repeat('1', $longest)), $name . ' at its limit');
		pg_assert_same(null, ws_change_value($fields[$name], str_repeat('1', $longest + 1)), $name . ' past it');
		pg_assert_true(strpos(ws_change_value_refusal($fields[$name], str_repeat('1', $longest + 1), $name), (string) $longest) !== false, 'the sentence names the limit');
	}
}

// A code cut at its column is another product's code, or half of one.
function test_workspace_product_a_sku_is_never_cut()
{
	$name = pg_test_ws_change_types()['product']['fields']['name'];

	pg_assert_same(str_repeat('A', 100), ws_change_value($name, str_repeat('A', 100)), 'at its limit');
	pg_assert_same(null, ws_change_value($name, str_repeat('A', 101)), 'past it');
	pg_assert_contains('100', ws_change_value_refusal($name, str_repeat('A', 101), 'name'), 'the sentence names the limit');
}
