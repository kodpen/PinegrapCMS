<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product screen's further fields in the external API: both
 * routes declare them, the product object carries each in the form it is sent
 * in, and a value the site cannot hold is refused with a sentence. No
 * database is reached.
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

if (!defined('PATH')) {
	define('PATH', '/');
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function api_product_fields_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			$route['params'] = array_column($route['params'], null, 'name');

			return $route;
		}
	}

	return null;
}

// A shop in the United States with a second market in yen, everything on.
function api_product_fields_test_site($changes = array())
{
	return $changes + array(
		'shipping'         => true,
		'labels'           => array(1 => 'Fabric', 2 => '', 3 => 'Care', 4 => ''),
		'tax_class'        => true,
		'quantity_ready'   => true,
		'vat_ready'        => true,
		'access_ready'     => true,
		'country'          => 'US',
		'markets'          => array(3 => array('currency_code' => 'JPY'), 4 => array('currency_code' => 'EUR')),
		'bundle_backorder' => true,
		'component'        => false,
		'slug_taken'       => function ($slug) {
			return $slug === 'taken';
		}
	);
}

function api_product_fields_test_read($params, $stored = array(), $site = array())
{
	return api_product_fields_read($params, $stored + array('id' => 7) + api_product_field_defaults(), api_product_fields_test_site($site));
}

function api_product_fields_test_refused($field, $params, $stored = array(), $site = array())
{
	$read = api_product_fields_test_read($params, $stored, $site);

	pg_assert_true(isset($read['refused']), $field . ' is refused: ' . json_encode($params));
	pg_assert_same($field, isset($read['refused']) ? $read['refused']['field'] : null);
	pg_assert_true(isset($read['refused']) && ($read['refused']['message'] !== ''), 'with a sentence');

	return isset($read['refused']) ? $read['refused'] : array('status' => 0, 'code' => '');
}

function test_api_product_fields_are_declared_on_both_routes()
{
	$create = api_product_fields_test_route('products.create');
	$update = api_product_fields_test_route('products.update');

	foreach (array_keys(api_product_field_kinds()) as $field) {
		pg_assert_true(isset($create['params'][$field]), 'create takes ' . $field);
		pg_assert_true(isset($update['params'][$field]), 'update takes ' . $field);
		pg_assert_same($create['params'][$field]['type'], $update['params'][$field]['type'], $field . ' has one type');
	}

	pg_assert_same(1, $update['params']['default_quantity']['min']);
	pg_assert_same('object', $update['params']['market_prices']['type']);
}

// Every field sent is answered, and the declaration holds what is built.
function test_api_product_fields_are_all_answered()
{
	$built = api_product_fields_present(array());
	$declared = api_product_fields_schema();

	pg_assert_same(array_keys($declared), array_keys($built));

	foreach (array_keys(api_product_field_kinds()) as $field) {
		pg_assert_true(array_key_exists($field, api_product_schema()), 'GET answers ' . $field);
	}
}

// What GET answers can be sent back as it is, and writes the same values.
function test_api_product_fields_round_trip()
{
	$stored = array(
		'extra_shipping_cost' => '1250', 'primary_weight_points' => '3', 'container_required' => '1', 'preparation_time' => '2',
		'inventory' => '1', 'backorder' => '1', 'selection_type' => 'quantity', 'default_quantity' => '2', 'minimum_quantity' => '1',
		'maximum_quantity' => '5', 'maximum_quantity_scope' => '1', 'maximum_quantity_days' => '30', 'reward_points' => '10', 'custom_field_2' => 'kept', 'tax_class' => 'reduced',
		'vat_exemption_code' => 'VATEX-EU-O', 'address_name' => 'Old Name', 'market_prices' => array(3 => 150000)
	);

	$answer = api_product_fields_present($stored, $stored['market_prices']);
	// As a client reads it: PHP 7.1 keeps the keys of a cast object as strings.
	$answer['market_prices'] = json_decode(json_encode($answer['market_prices']), true);

	pg_assert_same(1250, $answer['extra_shipping_cost']);
	pg_assert_same(true, $answer['backorder']);
	pg_assert_same(array(3 => 150000), $answer['market_prices']);

	// Even where every setting the fields need is off.
	$read = api_product_fields_test_read($answer, $stored, array('shipping' => false, 'labels' => array(), 'tax_class' => false, 'quantity_ready' => false, 'vat_ready' => false, 'access_ready' => false));

	pg_assert_false(isset($read['refused']), 'accepted: ' . json_encode($read));

	foreach ($read['columns'] as $column => $value) {
		pg_assert_same((string)(isset($stored[$column]) ? $stored[$column] : api_product_field_defaults()[$column]), $value, $column);
	}
}

function test_api_product_fields_only_what_was_sent()
{
	pg_assert_same(array('columns' => array(), 'market_prices' => array(), 'sent' => false), api_product_fields_test_read(array('title' => 'x')));
	pg_assert_same(array('reward_points' => '9'), api_product_fields_test_read(array('reward_points' => 9))['columns']);
	pg_assert_same('{}', json_encode(api_product_market_prices_object(array())), 'no price is an object, never a list');
}

// Written off for a product made new, on for one there was; a value it
// already has passes on a database without the column.
function test_api_product_fields_access_when_paid()
{
	pg_assert_same(array(), api_product_fields_test_read(array('access_when_paid' => true))['columns'], 'a new product has it on');
	pg_assert_same(array('access_when_paid' => '0'), api_product_fields_test_read(array('access_when_paid' => false))['columns']);
	pg_assert_same(array('access_when_paid' => '1'), api_product_fields_test_read(array('access_when_paid' => true), array('access_when_paid' => '0'))['columns']);
	pg_assert_same(true, api_product_fields_present(array('access_when_paid' => '1') + api_product_field_defaults())['access_when_paid']);

	$before = array('access_ready' => false);

	pg_assert_same(array(), api_product_fields_test_read(array('access_when_paid' => false), array('access_when_paid' => '0'), $before)['columns']);
	api_product_fields_test_refused('access_when_paid', array('access_when_paid' => true), array('access_when_paid' => '0'), $before);
}

// What the maximum counts is written once the table has the columns.
function test_api_product_fields_maximum_quantity_scope()
{
	$sent = array('maximum_quantity_scope' => 1, 'maximum_quantity_days' => 30);

	pg_assert_same(array('maximum_quantity_scope' => '1', 'maximum_quantity_days' => '30'), api_product_fields_test_read($sent)['columns']);

	foreach ($sent as $field => $value) {
		pg_assert_same(503, api_product_fields_test_refused($field, array($field => $value), array(), array('quantity_ready' => false))['status']);
	}

	$route = api_product_fields_test_route('products.update');
	pg_assert_same(1, $route['params']['maximum_quantity_scope']['max'], 'one order or the customer');
}

// Off for a new product; one that says what the product has passes before the
// database update, a changed one is refused.
function test_api_product_fields_on_behalf()
{
	$ready = array('on_behalf_ready' => true);

	pg_assert_same(array(), api_product_fields_test_read(array('on_behalf' => false), array(), $ready)['columns'], 'a new product has it off');
	pg_assert_same(array('on_behalf' => '1'), api_product_fields_test_read(array('on_behalf' => true), array(), $ready)['columns']);
	pg_assert_same(array('on_behalf' => '0'), api_product_fields_test_read(array('on_behalf' => false), array('on_behalf' => '1'), $ready)['columns']);
	pg_assert_same(true, api_product_fields_present(array('on_behalf' => '1') + api_product_field_defaults())['on_behalf']);
	pg_assert_same(false, api_product_fields_present(api_product_field_defaults())['on_behalf']);

	$before = array('on_behalf_ready' => false);

	pg_assert_same(array(), api_product_fields_test_read(array('on_behalf' => false), array('on_behalf' => '0'), $before)['columns']);
	api_product_fields_test_refused('on_behalf', array('on_behalf' => true), array('on_behalf' => '0'), $before);
}

// Off for a product made new and for the ones there were.
function test_api_product_fields_proof_required()
{
	$ready = array('proof_ready' => true);

	pg_assert_same(array(), api_product_fields_test_read(array('proof_required' => false), array(), $ready)['columns']);
	pg_assert_same(array('proof_required' => '1'), api_product_fields_test_read(array('proof_required' => true), array(), $ready)['columns']);
	pg_assert_same(false, api_product_fields_present(api_product_field_defaults())['proof_required']);

	$before = array('proof_ready' => false);

	pg_assert_same(array(), api_product_fields_test_read(array('proof_required' => false), array(), $before)['columns']);
	api_product_fields_test_refused('proof_required', array('proof_required' => true), array(), $before);
}

// Empty for a product that has the right, which is every new one; null is the
// word GET says it with.
function test_api_product_fields_withdrawal_exempt()
{
	$ready = array('withdrawal_ready' => true);

	pg_assert_same(array(), api_product_fields_test_read(array('withdrawal_exempt' => null), array(), $ready)['columns']);
	pg_assert_same(array('withdrawal_exempt' => 'dated'), api_product_fields_test_read(array('withdrawal_exempt' => 'dated'), array(), $ready)['columns']);
	pg_assert_same(array('withdrawal_exempt' => ''), api_product_fields_test_read(array('withdrawal_exempt' => null), array('withdrawal_exempt' => 'dated'), $ready)['columns']);
	pg_assert_same(null, api_product_fields_present(api_product_field_defaults())['withdrawal_exempt']);
	pg_assert_same('dated', api_product_fields_present(array('withdrawal_exempt' => 'dated') + api_product_field_defaults())['withdrawal_exempt']);
	api_product_fields_test_refused('withdrawal_exempt', array('withdrawal_exempt' => 'custom'), array(), $ready);

	// "purchase" is for the kind whose amount the buyer types alone, whether
	// the product has it or the request gives it.
	$typed = array('selection_type' => 'donation');
	$bought = $typed + array('withdrawal_exempt' => 'purchase');

	pg_assert_same(array('withdrawal_exempt' => 'purchase'), api_product_fields_test_read(array('withdrawal_exempt' => 'purchase'), $typed, $ready)['columns']);
	pg_assert_same('purchase', api_product_fields_test_read(array('withdrawal_exempt' => 'purchase') + $typed, array(), $ready)['columns']['withdrawal_exempt']);
	pg_assert_same(array('withdrawal_exempt' => ''), api_product_fields_test_read(array('withdrawal_exempt' => null), $bought, $ready)['columns']);
	pg_assert_same(array(), api_product_fields_test_read(array('withdrawal_exempt' => 'purchase'), $bought, $ready)['columns'], 'as GET gave it');
	api_product_fields_test_refused('withdrawal_exempt', array('withdrawal_exempt' => 'purchase'), array(), $ready);
	api_product_fields_test_refused('withdrawal_exempt', array('withdrawal_exempt' => 'purchase', 'selection_type' => 'quantity'), $bought, $ready);
	pg_assert_same('purchase', api_product_fields_present($bought + api_product_field_defaults())['withdrawal_exempt']);
	pg_assert_same(null, api_product_fields_present(array('withdrawal_exempt' => 'purchase') + api_product_field_defaults())['withdrawal_exempt'], 'on another kind it reads as empty');

	$before = array('withdrawal_ready' => false);

	pg_assert_same(array(), api_product_fields_test_read(array('withdrawal_exempt' => ''), array(), $before)['columns']);
	api_product_fields_test_refused('withdrawal_exempt', array('withdrawal_exempt' => 'dated'), array(), $before);
}

// A field the screen hides says which setting it needs.
function test_api_product_fields_hidden_by_a_setting()
{
	foreach (array('extra_shipping_cost', 'primary_weight_points', 'secondary_weight_points', 'container_required', 'preparation_time') as $field) {
		api_product_fields_test_refused($field, array($field => 1), array(), array('shipping' => false));
		pg_assert_same(array($field => '1'), api_product_fields_test_read(array($field => 1))['columns']);
	}

	api_product_fields_test_refused('custom_field_2', array('custom_field_2' => 'x'));
	pg_assert_same(array('custom_field_1' => 'x'), api_product_fields_test_read(array('custom_field_1' => 'x'))['columns']);
	api_product_fields_test_refused('tax_class', array('tax_class' => 'zero'), array(), array('tax_class' => false));
}

function test_api_product_fields_quantities_stand_together()
{
	api_product_fields_test_refused('minimum_quantity', array('minimum_quantity' => 6), array('maximum_quantity' => '5'));
	api_product_fields_test_refused('default_quantity', array('default_quantity' => 9), array('maximum_quantity' => '5'));

	pg_assert_same(
		array('default_quantity' => '6', 'minimum_quantity' => '6', 'maximum_quantity' => '0'),
		api_product_fields_test_read(array('minimum_quantity' => 6, 'maximum_quantity' => 0, 'default_quantity' => 6), array('maximum_quantity' => '5'))['columns']
	);

	// Quantities stored wrong before do not stop another field.
	pg_assert_same(array('reward_points' => '1'), api_product_fields_test_read(array('reward_points' => 1), array('minimum_quantity' => '9', 'maximum_quantity' => '2'))['columns']);
}

// The Turkish list is a rule of a shop in Turkey, never of the others.
function test_api_product_fields_vat_exemption_code_by_country()
{
	pg_assert_same(array('vat_exemption_code' => 'VATEX-EU-O'), api_product_fields_test_read(array('vat_exemption_code' => 'VATEX-EU-O'))['columns']);
	api_product_fields_test_refused('vat_exemption_code', array('vat_exemption_code' => 'a b'));
	api_product_fields_test_refused('vat_exemption_code', array('vat_exemption_code' => 'VATEX-EU-O'), array(), array('country' => 'TR'));
	pg_assert_same(array('vat_exemption_code' => '301'), api_product_fields_test_read(array('vat_exemption_code' => '301'), array(), array('country' => 'TR'))['columns']);
	pg_assert_same(array('vat_exemption_code' => ''), api_product_fields_test_read(array('vat_exemption_code' => ''), array('vat_exemption_code' => '301'))['columns']);
	pg_assert_same(503, api_product_fields_test_refused('vat_exemption_code', array('vat_exemption_code' => '301'), array(), array('vat_ready' => false))['status']);
}

function test_api_product_fields_market_prices()
{
	$read = api_product_fields_test_read(array('market_prices' => array(3 => 150000, 4 => null)));
	pg_assert_same(array(3 => 150000, 4 => null), $read['market_prices']);
	pg_assert_true($read['sent'], 'prices alone are a change');

	pg_assert_same(array(4 => 1999), api_product_fields_test_read(array('market_prices' => array('4' => '1999')))['market_prices']);
	pg_assert_same(array(4 => null), api_product_fields_test_read(array('market_prices' => array(4 => 0)))['market_prices']);

	// 1,500.50 yen does not exist.
	api_product_fields_test_refused('market_prices', array('market_prices' => array(3 => 150050)));

	foreach (array(-1, 19.99, '19.99', true, array(1), 2147483648) as $wrong) {
		api_product_fields_test_refused('market_prices', array('market_prices' => array(4 => $wrong)));
	}

	api_product_fields_test_refused('market_prices', array('market_prices' => array(99 => 100)));
	api_product_fields_test_refused('market_prices', array('market_prices' => array(4 => 100)), array(), array('markets' => array()));
}

function test_api_product_fields_slug()
{
	pg_assert_same(array('address_name' => 'red-shoe'), api_product_fields_test_read(array('slug' => 'red-shoe'))['columns']);
	api_product_fields_test_refused('slug', array('slug' => ''), array('address_name' => 'red-shoe'));
	pg_assert_same(array(), api_product_fields_test_read(array('slug' => ''), array('id' => 0))['columns'], 'a new product takes the one from its title');
	api_product_fields_test_refused('slug', array('slug' => 'Red shoe'));
	pg_assert_same(409, api_product_fields_test_refused('slug', array('slug' => 'taken'))['status']);
}

function test_api_product_fields_back_order()
{
	pg_assert_same(array('backorder' => '1'), api_product_fields_test_read(array('backorder' => true))['columns']);

	// A bundle keeps its own choice; backorder is the cache.
	$bundle = array('bundle' => '1', 'backorder' => '0', 'bundle_backorder' => '1');
	pg_assert_same(true, api_product_fields_present($bundle)['backorder']);
	pg_assert_same(array('bundle_backorder' => '0'), api_product_fields_test_read(array('backorder' => false), $bundle)['columns']);

	// Switched off in the same call, the product's own setting is written.
	pg_assert_same(array('backorder' => '0'), api_product_fields_test_read(array('backorder' => false, 'bundle' => false), $bundle)['columns']);

	api_product_fields_test_refused('backorder', array('backorder' => false, 'preorder_date' => '2099-01-01'));
	api_product_fields_test_refused('backorder', array('backorder' => false), array('backorder' => '1', 'preorder' => '1', 'preorder_date' => '2099-01-01'));
	pg_assert_same(array('backorder' => '0'), api_product_fields_test_read(array('backorder' => false, 'preorder_date' => ''), array('backorder' => '1', 'preorder' => '1', 'preorder_date' => '2099-01-01'))['columns']);
}

function test_api_product_fields_of_a_bundle_and_its_products()
{
	api_product_fields_test_refused('inventory', array('inventory' => false), array('bundle' => '1', 'inventory' => '1'));
	pg_assert_same(array(), api_product_fields_test_read(array('inventory' => true), array('bundle' => '1', 'inventory' => '1'))['columns']);
	pg_assert_same(array('inventory' => '1'), api_product_fields_test_read(array('inventory' => true))['columns']);
	api_product_fields_test_refused('selection_type', array('selection_type' => 'donation'), array(), array('component' => true));
}

// The tool of a route with very many parameters is cut to the size budget;
// the document keeps the bounds and the words.
function test_api_product_fields_tool_is_brief()
{
	$route = api_product_fields_test_route('products.update');
	$tool = pg_mcp_tool_from_route($route);
	$properties = (array)$tool['inputSchema']['properties'];

	pg_assert_same(array('type' => 'string'), $properties['custom_field_1']);
	pg_assert_same(array(), array_diff(array_keys($route['mcp_brief']), array_keys($properties)), 'every brief text names a parameter');
	pg_assert_same(255, api_openapi_type($route['params']['custom_field_1'])['maxLength']);
	pg_assert_true(api_param_said($route['params']['custom_field_1']) !== '');
}
