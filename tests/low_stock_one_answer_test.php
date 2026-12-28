<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for when a product is low in stock (pg_product_stock_low() and its
 * SQL twin pg_product_low_stock_where(), includes/fn/ecommerce.php): at or
 * under a minimum of its own while the ERP is on, else by the shop's
 * threshold; for the line a stock write crosses (pg_product_stock_low_line());
 * for where the threshold is read from (config.php first, then the box in
 * Site Settings); and that every panel reader asks these functions.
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');

function low_stock_one_answer_test_product($quantity, $minimum = 0, $more = array())
{
	return $more + array('enabled' => '1', 'inventory' => '1', 'backorder' => '0', 'inventory_quantity' => $quantity, 'min_quantity' => $minimum);
}

function low_stock_one_answer_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_low_stock_minimum_above_the_threshold()
{
	pg_assert_true(pg_product_stock_low(low_stock_one_answer_test_product(12, 20), 5), 'under its minimum, over the threshold');
	pg_assert_true(pg_product_stock_low(low_stock_one_answer_test_product(20, 20), 5), 'at its minimum');
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(21, 20), 5), 'over its minimum');
}

function test_low_stock_minimum_below_the_threshold()
{
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(4, 2), 5), 'the threshold is not asked');
	pg_assert_true(pg_product_stock_low(low_stock_one_answer_test_product(2, 2), 5), 'at its minimum');
	pg_assert_true(pg_product_stock_low(low_stock_one_answer_test_product(0, 2), 5), 'none left is under a minimum');
}

function test_low_stock_without_a_minimum()
{
	pg_assert_true(pg_product_stock_low(low_stock_one_answer_test_product(5), 5), 'at the threshold');
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(6), 5), 'over it');
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(0), 5), 'none left is out of stock, not low');
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(1), 0), 'no threshold, nothing is low');
}

function test_low_stock_off_sale_backorder_and_untracked()
{
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(1, 5, array('enabled' => '0')), 5), 'off sale with a minimum');
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(1, 0, array('enabled' => '0')), 5), 'off sale without one');
	pg_assert_true(pg_product_stock_low(low_stock_one_answer_test_product(1, 5, array('backorder' => '1')), 5), 'a minimum holds on backorder too');
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(1, 0, array('backorder' => '1')), 5), 'the threshold leaves backorder out');
	pg_assert_false(pg_product_stock_low(low_stock_one_answer_test_product(1, 5, array('inventory' => '0')), 5), 'no stock to be low');
}

function test_low_stock_line_a_write_crosses()
{
	pg_assert_same(20, pg_product_stock_low_line(20, 5), 'the minimum over the threshold');
	pg_assert_same(2, pg_product_stock_low_line(2, 5), 'the minimum under it');
	pg_assert_same(5, pg_product_stock_low_line(0, 5), 'no minimum: the threshold');
	pg_assert_same(0, pg_product_stock_low_line(20, 5, false), 'off sale with a minimum is never low');
	pg_assert_same(5, pg_product_stock_low_line(0, 5, false), 'without one the threshold is asked as before');

	$events = pg_product_stock_events(7, 'Mug', true, 21, 20, pg_product_stock_low_line(20, 5), 'panel');
	pg_assert_same('stock.low', $events[1][0], 'told on reaching its minimum');
	pg_assert_same(20, $events[1][1]['threshold'], 'the line it crossed');
	pg_assert_same(1, count(pg_product_stock_events(7, 'Mug', true, 6, 4, pg_product_stock_low_line(2, 5), 'panel')), 'the threshold passed, its minimum not');
}

function test_low_stock_sql()
{
	$threshold = "products.backorder != '1' AND products.inventory_quantity BETWEEN 1 AND 5";

	pg_assert_same('', pg_product_low_stock_where(0, false), 'neither a threshold nor a minimum');
	pg_assert_same("(products.enabled = '1' AND products.inventory = '1' AND " . $threshold . ')', pg_product_low_stock_where(5, false), 'no minimum in use: the query is what it was');

	$both = pg_product_low_stock_where(5, true);
	pg_assert_contains("products.enabled = '1' AND products.inventory = '1'", $both);
	pg_assert_contains($threshold, $both);
	pg_assert_contains('low_minimum.min_quantity >= products.inventory_quantity', $both, 'at or under its minimum');
	pg_assert_contains('NOT EXISTS', $both, 'the threshold is for a product without one');

	$minimums = pg_product_low_stock_where(0, true);
	pg_assert_contains('low_minimum.min_quantity', $minimums, 'minimums alone give the view');
	pg_assert_false(strpos($minimums, 'BETWEEN') !== false, 'no threshold to ask');
}

function test_low_stock_minimum_counts_only_while_the_erp_is_on()
{
	pg_assert_same('0', pg_product_stock_minimum_sql(false), 'the ERP off: no product has a minimum');
	pg_assert_contains('erp_stock_minimums', pg_product_stock_minimum_sql(true));

	if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
		pg_assert_false(pg_product_stock_minimums_on());
		pg_assert_false(pg_product_stock_minimums_used());
	}
}

function test_low_stock_threshold_config_php_wins()
{
	pg_assert_same(7, pg_product_stock_threshold_pick(null, '7'), 'not set in config.php: the box');
	pg_assert_same(0, pg_product_stock_threshold_pick(null, ''), 'set nowhere');
	pg_assert_same(3, pg_product_stock_threshold_pick(3, '7'), 'config.php wins');
	pg_assert_same(0, pg_product_stock_threshold_pick(0, '7'), 'a 0 in config.php turns it off');
	pg_assert_same(0, pg_product_stock_threshold_pick(null, '-4'));
}

function test_low_stock_threshold_box()
{
	$free = pg_low_stock_threshold_field(7, false);
	pg_assert_contains('name="ecommerce_low_stock_threshold"', $free);
	pg_assert_contains('value="7"', $free);
	pg_assert_false(strpos($free, ' disabled') !== false, 'changeable');
	pg_assert_false(strpos($free, 'config.php') !== false);

	pg_assert_contains('value=""', pg_low_stock_threshold_field(0, false), 'none is an empty box');

	$fixed = pg_low_stock_threshold_field(3, true);
	pg_assert_contains('value="3"', $fixed, 'the value that holds');
	pg_assert_contains(' disabled', $fixed, 'not changeable, and not posted');
	pg_assert_contains('config.php', $fixed, 'says where it is set');

	$save = low_stock_one_answer_test_source('includes/settings/commerce.save.php');
	pg_assert_contains("pg_low_stock_threshold_save(", $save);
	pg_assert_contains('pg_low_stock_threshold_field(', low_stock_one_answer_test_source('includes/settings/commerce.php'));
	pg_assert_same(array('commerce', 'pgset-store'), pg_settings_legacy_anchors()['ecommerce_low_stock_threshold']);
}

function test_low_stock_readers_ask_the_one_function()
{
	foreach (array('includes/fn/product_list.php', 'includes/dashboard/brief.php', 'includes/dashboard/widgets/widget_9.php') as $file) {
		pg_assert_contains('pg_product_low_stock_site_where()', low_stock_one_answer_test_source($file), $file);
	}

	foreach (array('includes/workspace/changes.php', 'includes/api/resources/inventory.php') as $file) {
		pg_assert_contains('pg_product_stock_low_line_of(', low_stock_one_answer_test_source($file), $file);
	}

	pg_assert_contains('pg_product_stock_low($row, 0)', low_stock_one_answer_test_source('includes/erp/stock_levels.php'), 'the ERP\'s Low badge');

	foreach (array('includes/workspace/changes.php', 'includes/dashboard/v2/cards/queue.php') as $file) {
		pg_assert_false(strpos(low_stock_one_answer_test_source($file), 'ECOMMERCE_LOW_STOCK_THRESHOLD') !== false, $file . ' reads the constant itself');
	}
}

function test_low_stock_cell_and_next_up()
{
	$cells = pg_pb_list_cells(low_stock_one_answer_test_product(12, 20) + array('short_description' => '', 'price' => 0));
	pg_assert_contains('fg-warning', $cells['inventory_quantity']['class'], 'amber under its minimum');
	$cells = pg_pb_list_cells(low_stock_one_answer_test_product(4, 2) + array('short_description' => '', 'price' => 0));
	pg_assert_contains('fg-success', $cells['inventory_quantity']['class'], 'green over it');

	$note = function ($stock) {
		$rows = pg_dashboard_v2_queue_rows(array('stock' => $stock + array('out' => 0, 'low' => 2)));

		return $rows[0]['note'];
	};
	pg_assert_same(lang(array('string' => '{var:1} or fewer left', 'vars' => '5')), $note(array('threshold' => 5, 'minimums' => false)));
	pg_assert_same(lang('At or under their minimum'), $note(array('threshold' => 0, 'minimums' => true)));
	pg_assert_same(lang(array('string' => 'At or under their minimum, or {var:1} or fewer left', 'vars' => '5')), $note(array('threshold' => 5, 'minimums' => true)));
}
