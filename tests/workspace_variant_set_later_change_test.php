<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the later changes of a variant set proposed in the Workspace
 * (action update of the kind variant_set, includes/workspace/change_variant_set.php):
 * the fields an update takes, what waits for what, the change as
 * pg_variant_change_write() reads it, the card, and that the Site API's
 * route takes the same parts. And the pictures of a product group, which a
 * change and the Site API give in one shape.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_variant_set_later_test_rows()
{
	return ws_change_variant_rows(array(
		array('name' => 'T-3XL-RED', 'attributes' => array(array('attribute' => 'Größe', 'option' => '3XL'), array('attribute' => 'Farbe', 'option' => 'Weiß')), 'price' => 1990),
		array('name' => 'T-3XL-BLUE', 'attributes' => array(array('attribute' => 'Größe', 'option' => '3XL'), array('attribute' => 'Farbe', 'option' => 'Blau')), 'quantity' => 0),
	), array(100, 100));
}

function test_workspace_variant_set_update_has_fields_of_its_own()
{
	$type = pg_test_ws_change_types()['variant_set'];

	pg_assert_same(array('create', 'update'), $type['actions']);
	pg_assert_same(array('variants', 'axes', 'remove', 'weight', 'length', 'width', 'height'), array_keys(ws_change_fields_for($type, 'update')), 'not the name or the text: those are the group\'s');
	pg_assert_true(isset(ws_change_fields_for($type, 'create')['parent_name']), 'a new one takes what it took');
	pg_assert_false(isset(ws_change_fields_for($type, 'create')['remove']), 'nothing to take out of a new one');
	pg_assert_same(array('ids', 'product'), array_slice(ws_change_field($type, 'remove'), 0, 2), 'found by its name too');
	pg_assert_same('name', ws_change_field($type, 'name')[3]);
}

// The unit a person writes is read for an update as for a new set.
function test_workspace_variant_set_update_measures_are_marked()
{
	$types = ws_change_measures_marked(array('variant_set' => pg_test_ws_change_types()['variant_set']));

	pg_assert_same('weight', ws_change_measure($types['variant_set']['update']['weight']));
	pg_assert_same('height', ws_change_measure($types['variant_set']['update']['height']));
}

function test_workspace_variant_set_update_parts_change_it_on_their_own()
{
	$fields = pg_test_ws_change_types()['variant_set']['update'];

	foreach (array('variants', 'axes', 'remove') as $name) {
		pg_assert_true(ws_change_does_something('variant_set', $fields, array(array('name' => $name, 'from' => null, 'to' => array(1)))), $name);
		pg_assert_same(array(), ws_change_waits_for('variant_set', array($name)), $name . ' needs nothing beside it');
	}

	pg_assert_same(array('variants'), ws_change_waits_for('variant_set', array('weight', 'axes')), 'a weight is that of the new variants');
	pg_assert_same(array(), ws_change_waits_for('variant_set', array('weight', 'variants')));
}

function test_workspace_variant_set_update_is_read_for_the_one_writer()
{
	$change = ws_change_vs_change(array(
		'variants' => workspace_variant_set_later_test_rows(),
		'axes'     => array(array('attribute' => 'Größe', 'options' => array('4XL'))),
		'remove'   => array('76', 77),
		'weight'   => '0.6614',
	));

	pg_assert_same(array('axes', 'variants', 'remove', 'measures'), array_keys($change), 'what pg_variant_change_plan() reads');
	pg_assert_same(array(76, 77), $change['remove']);
	pg_assert_same(array('weight' => 0.6614), $change['measures'], 'only what was given');
	pg_assert_same(array(1990, true, false), array($change['variants'][0]['price'], $change['variants'][0]['price_manual'], $change['variants'][0]['stock_given']));
	pg_assert_same(array(false, true, '1'), array($change['variants'][1]['price_manual'], $change['variants'][1]['stock_given'], $change['variants'][1]['inventory']), 'a stock of 0 is a stock said');
	pg_assert_same(array('axes' => array(), 'variants' => array(), 'remove' => array(), 'measures' => array()), ws_change_vs_change(array()));
}

// Shown before it is applied and after, when the plan already meets the
// variants it added.
function test_workspace_variant_set_update_card()
{
	$rows = workspace_variant_set_later_test_rows();
	$plan = array(
		'axes'     => array(6 => array('title' => 'Größe', 'options' => array(66 => '3XL')), 3 => array('title' => 'Farbe', 'options' => array(31 => 'Weiß', 32 => 'Blau'))),
		'variants' => array(
			array('attributes' => array(array('attribute_id' => 6, 'option_id' => 66), array('attribute_id' => 3, 'option_id' => 31))),
			array('attributes' => array(array('attribute_id' => 6, 'option_id' => 66), array('attribute_id' => 3, 'option_id' => 32))),
		),
		'prices'   => array(1990, null),
	);
	$item = ws_change_vs_matrix_item($rows, ws_change_vs_priced($rows, $plan), 'Variants', 'T-3XL-RED, T-3XL-BLUE');

	pg_assert_same(array('Größe', 'Farbe'), array_slice($item['matrix']['head'], 0, 2));
	pg_assert_same(array('3XL', 'Weiß'), $item['matrix']['rows'][0]['options']);
	pg_assert_same(true, $item['matrix']['rows'][0]['manual']);
	pg_assert_same('—', $item['matrix']['rows'][1]['price'], 'no price is not a price of 0');
	pg_assert_same(array('—', '0'), array($item['matrix']['rows'][0]['stock'], $item['matrix']['rows'][1]['stock']));
	pg_assert_same(3, $item['matrix']['price'], 'the column of the prices');
}

// One set of parts on both sides, whatever each calls the stock.
function test_workspace_variant_set_update_takes_what_the_route_takes()
{
	$fields = array_keys(pg_test_ws_change_types()['variant_set']['update']);
	$params = array();

	foreach (api_schema() as $route) {
		if ($route['id'] === 'product_groups.variant_sets_update') {
			$params = array_column($route['params'], 'name');
		}
	}

	$params = array_diff($params, array('id', 'weight_unit', 'dimension_unit'));
	sort($fields);
	sort($params);
	pg_assert_same($params, $fields);
}

function test_product_group_pictures_in_one_shape()
{
	$field = pg_test_ws_change_types()['product_group']['fields']['images'];

	pg_assert_same(array('images', '__images'), array($field[0], $field[3]));
	pg_assert_same(array('a.jpg', 'b.jpg'), ws_change_current_value($field, array('__images' => array('a.jpg', 'b.jpg'))));
	pg_assert_same(array('a.jpg', 'b.jpg'), pg_product_group_pictures_list('a.jpg', array('b.jpg', ' ', 'a.jpg')), 'the cover first, each once');
	pg_assert_same(array(), pg_product_group_pictures_list('', array()));

	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('product_groups.update', 'product_groups.create'), true)) {
			pg_assert_true(in_array('images', array_column($route['params'], 'name'), true), $route['id']);
		}
	}
}
