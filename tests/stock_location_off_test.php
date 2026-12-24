<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for turning a stock location off while something is still there
 * (includes/fn/stock_moves.php): which locations a save turns off, when it is
 * asked again, what the question says, and that the save decides before
 * anything is written.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');

function stock_off_test_locations()
{
	return array(
		array('id' => 7, 'name' => 'Warehouse', 'address' => '', 'enabled' => 1, 'is_default' => 1, 'sort_order' => 1),
		array('id' => 3, 'name' => 'Shop', 'address' => '', 'enabled' => 1, 'is_default' => 0, 'sort_order' => 2),
		array('id' => 9, 'name' => 'Old shop', 'address' => '', 'enabled' => 0, 'is_default' => 0, 'sort_order' => 3),
	);
}

// The locations a posted card turns off; $on are the ids whose switch is on.
function stock_off_test_off(array $on, $default = '7')
{
	$plan = pg_stock_locations_save_plan(array(
		'name' => array(7 => 'Warehouse', 3 => 'Shop', 9 => 'Old shop'),
		'enabled' => array_fill_keys($on, '1'),
		'default' => $default,
	), stock_off_test_locations());

	pg_assert_same(array(), $plan['errors'], 'the card itself is accepted');

	return pg_stock_locations_turned_off($plan, stock_off_test_locations());
}

function test_stock_location_off_which_locations_a_save_turns_off()
{
	pg_assert_same(array(), stock_off_test_off(array(7, 3)), 'an unchanged card; one already off is not turned off');
	pg_assert_same(array(3), stock_off_test_off(array(7)), 'the shop');
	pg_assert_same(array(), stock_off_test_off(array(7, 3, 9)), 'one turned on');
	pg_assert_same(array(7), stock_off_test_off(array(3), '3'), 'the old default, once another is the default');
	pg_assert_same(array(7, 3), stock_off_test_off(array(9), '9'), 'two in one save');
}

function test_stock_location_off_is_asked_while_something_is_there()
{
	$empty = array('products' => 0, 'units' => 0, 'orders' => 0);
	$units = array('products' => 1, 'units' => 5, 'orders' => 0);
	$orders = array('products' => 0, 'units' => 0, 'orders' => 2);

	pg_assert_same(array(), pg_stock_locations_off_ask(array(3), array(3 => $empty), null), 'nothing there, no question');
	pg_assert_same(array(3), pg_stock_locations_off_ask(array(3), array(3 => $units), null), 'units');
	pg_assert_same(array(3), pg_stock_locations_off_ask(array(3), array(3 => $orders), null), 'pickup orders alone');
	pg_assert_same(array(), pg_stock_locations_off_ask(array(3), array(3 => $units), array(3 => '1')), 'answered');
	pg_assert_same(array(3), pg_stock_locations_off_ask(array(7, 3), array(7 => $units, 3 => $orders), array(7 => '1')), 'one answer is for one location');
	pg_assert_same(array(3), pg_stock_locations_off_ask(array(3), array(3 => $units), '1'), 'a plain value answers nothing');
	pg_assert_same(array(3), pg_stock_locations_off_ask(array(3), array(3 => $units), array(3 => array('1'))), 'nor does a list');
	pg_assert_same(array(), pg_stock_locations_held(array()), 'no location, no query');
}

function test_stock_location_off_question_says_what_is_left()
{
	$shop = array('id' => 3, 'name' => 'Shop <b>', 'address' => '', 'enabled' => 1, 'is_default' => 0, 'sort_order' => 2);
	$note = pg_stock_location_left_note($shop, array('products' => 2, 'units' => 40, 'orders' => 3));

	pg_assert_contains('id="stock_location_left_3" hidden>', $note, 'closed while the switch is on');
	pg_assert_contains('2 product(s), 40 unit(s) in total.', $note, 'the products and units');
	pg_assert_contains('Pickup orders waiting at Shop &lt;b&gt;: 3.', $note, 'the orders, the name escaped');
	pg_assert_contains('href="view_stock_moves.php?location_id=3&amp;transfer=1"', $note, 'the transfer from this location');
	pg_assert_contains('name="stock_location_off[3]"', $note, 'the answer the save reads');
	pg_assert_true(strpos($note, 'Shop <b>') === false, 'never the raw name');
	pg_assert_same(substr_count($note, '<div'), substr_count($note, '</div>'), 'every div closed');

	$orders_only = pg_stock_location_left_note($shop, array('products' => 0, 'units' => 0, 'orders' => 1));

	pg_assert_true(strpos($orders_only, 'view_stock_moves.php') === false, 'nothing to transfer without units');
	pg_assert_true(strpos($orders_only, 'unit(s)') === false, 'and no line about units');
}

function test_stock_location_off_save_decides_before_it_writes()
{
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');
	$ask = strpos($save, 'pg_stock_locations_off_errors(');

	pg_assert_true($ask !== false, 'the save asks');
	pg_assert_true($ask < strpos($save, "if (\$stock_locations_plan['errors']) {"), 'before a refused plan returns');
	pg_assert_true($ask < strpos($save, 'pg_stock_locations_save($stock_locations_plan)'), 'and before the locations are written');

	// A name the category does not list is refused as a forged list.
	$registry = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	pg_assert_contains("'stock_location_left' => 1", $registry, 'the question is a list the card may post');
	pg_assert_contains("'stock_location_off' => 1", $registry, 'and so is its answer');

	pg_assert_contains('data-pg-stock-left', pg_stock_location_left_script(), 'the switch opens the question');
	pg_assert_contains('data-pg-stock-left="stock_location_left_', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php'), 'and the card names it on the switch');
}
