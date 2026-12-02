<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a sale took from the stock (order_items.stock_taken and
 * order_item_components.stock_taken, step 11.0.268): how much a cancel puts
 * back, the migration step's shape, and that every taker records what it
 * took and every marketplace cancel reads it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function stock_taken_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The body of one function in a file, up to the next top-level function.
function stock_taken_test_function($file, $name)
{
	$source = stock_taken_test_source($file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	// Up to the function's closing brace, so a comment above the next
	// function is not read as part of this one.
	$end = strpos($source, "\n}\n", $start);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end + 3 - $start);
}

function test_stock_taken_put_back_is_the_smaller_of_taken_and_asked()
{
	// The issue's case: a bundle of 2 x C sold while C had no stock (back
	// orders on) took nothing, so its cancel puts nothing back.
	pg_assert_same(0, pg_stock_taken_put_back(0, 2), 'nothing taken, nothing back');
	pg_assert_same(0, pg_stock_taken_put_back('0', 2), 'as the database gives it');
	pg_assert_same(1, pg_stock_taken_put_back(1, 3), 'short stock: only what was there');
	pg_assert_same(3, pg_stock_taken_put_back(3, 3), 'all taken, all back');
	pg_assert_same(2, pg_stock_taken_put_back(5, 2), 'never more than asked');
	pg_assert_same(4, pg_stock_taken_put_back(null, 4), 'not recorded (an earlier order, an untracked product): the whole quantity, as before');
	pg_assert_same(0, pg_stock_taken_put_back(null, -1), 'never below 0');
}

function test_stock_taken_migration_step()
{
	$migration = stock_taken_test_source('includes/migrations/2026.11.0.php');
	$step = stock_taken_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_stock_taken');

	pg_assert_contains("upgrade_2026_11_0_stock_taken();             // 11.0.268", $migration, 'called from the open version with its label');
	pg_assert_contains("install_add_column('order_items', 'stock_taken', \"INT UNSIGNED NULL DEFAULT NULL\");", $step, 'the order line\'s column');
	pg_assert_contains("install_add_column('order_item_components', 'stock_taken', \"INT UNSIGNED NULL DEFAULT NULL\");", $step, 'the component line\'s column');
	pg_assert_contains('install_note(', $step, 'a note for the operator');
	pg_assert_false(strpos($step, 'db(') !== false, 'no data moved');
	pg_assert_false(stripos($step, 'KEY') !== false, 'no key');
}

function test_stock_taken_every_taker_records_and_every_cancel_reads()
{
	$takers = array(
		array('includes/fn/bundles.php', 'pg_bundle_take_stock', "pg_stock_taken_record('order_item_components'"),
		array('includes/fn/order_completion.php', 'pg_order_complete_line_stock', "pg_stock_taken_record('order_items'"),
		array('includes/api/outbound/orders.php', 'mp_order_take_stock', "pg_stock_taken_record('order_items'"),
	);

	foreach ($takers as $taker) {
		pg_assert_contains($taker[2], stock_taken_test_function($taker[0], $taker[1]), $taker[1] . ' records what it took');
	}

	// The bundle taker serves the checkout, the counter sale and the
	// marketplace: each reaches it.
	pg_assert_contains('pg_bundle_take_stock(', stock_taken_test_function('includes/fn/order_completion.php', 'pg_order_complete_line_stock'), 'checkout and counter sale');
	pg_assert_contains('pg_bundle_take_stock(', stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_take_stock'), 'marketplace');

	// One put-back serves a line and a bundle's components: it gives only
	// what was taken and records it, so a second cancel gives nothing.
	$body = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_put_back_row');

	pg_assert_contains('pg_stock_taken_put_back(', $body, 'puts back only what was taken');
	pg_assert_contains('pg_stock_put_back_sql($table,', $body, 'lowers what was taken and records what went back');
	pg_assert_contains('if ($units === 0)', $body, 'nothing taken, nothing written or announced');
	pg_assert_contains("pg_order_stock_put_back_row('order_items'", stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_put_back'));
	pg_assert_contains("pg_order_stock_put_back_row('order_item_components'", stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_put_back'));
	pg_assert_contains("pg_order_stock_put_back(\$order_id, 'marketplace')", stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_return_stock'), 'the marketplace cancel is a call to it');

	// The record and the lowering touch only these two tables.
	pg_assert_contains("in_array(\$table, array('order_items', 'order_item_components'), true)", stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_taken_record'));
	pg_assert_contains('stock_taken IS NOT NULL', stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_taken_returned'), 'a row with nothing recorded is left alone');
}

// 1. A product on two lines of one order: each line records its own share,
// the second from the stock the first one left.
function test_stock_taken_two_lines_of_one_product_record_their_own_share()
{
	$stock = 3;
	$first = pg_stock_taken_of($stock, 2);
	$stock -= $first;
	$second = pg_stock_taken_of($stock, 2);

	pg_assert_same(array(2, 1), array($first, $second), 'stock 3, two lines of 2: 2 then 1');
	pg_assert_same(0, pg_stock_taken_of(0, 2), 'nothing left: 0');
	pg_assert_same(1, pg_stock_taken_of(9, 2, 1), 'with locations: what the location gave');
	pg_assert_same(0, pg_stock_taken_of(9, 2, -3), 'never below 0');

	// The checkout's second line starts from what the first left ($stock_left).
	$checkout = stock_taken_test_function('includes/fn/order_completion.php', 'pg_order_complete_line_stock');
	pg_assert_contains('$inventory_quantity = $stock_left[$product_id];', $checkout, 'checkout: a later line reads what the line above left');
	pg_assert_contains("pg_stock_taken_of(\$inventory_quantity, \$line['quantity']", $checkout);

	// A bundle's component reads the carried stock too.
	$bundle = stock_taken_test_function('includes/fn/bundles.php', 'pg_bundle_take_stock');
	pg_assert_contains('$before = $stock_left[$product_id];', $bundle, 'bundle: a component starts from the carried stock');
	pg_assert_contains('pg_stock_taken_of($before, $per_bundle * $quantity', $bundle);

	// The marketplace's plain line reads the stock right before its own
	// write, and leaves it for a bundle line further down.
	$marketplace = stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_take_stock');
	pg_assert_true(strpos($marketplace, '$before = max(0, (int) db_value(') < strpos($marketplace, "pg_stock_total_write(\$product_id, 'adjust', -\$quantity"), 'marketplace: the stock is read before this line writes');
	pg_assert_contains('$stock_left[$product_id] = $left;', $marketplace, 'marketplace: a later bundle line starts from what this line left');
}

// 2. An untracked product keeps NULL: every taker leaves before recording.
function test_stock_taken_untracked_keeps_null()
{
	$checks = array(
		array('includes/fn/order_completion.php', 'pg_order_complete_line_stock', 'if ($inventory != 1) {', "pg_stock_taken_record('order_items'"),
		array('includes/api/outbound/orders.php', 'mp_order_take_stock', "if (empty(\$product['inventory'])) {", "pg_stock_taken_record('order_items'"),
		array('includes/fn/bundles.php', 'pg_bundle_take_stock', "if (!\$now || ((string) \$now['inventory'] !== '1')) {", "pg_stock_taken_record('order_item_components'"),
	);

	foreach ($checks as $check) {
		$body = stock_taken_test_function($check[0], $check[1]);
		$leave = strpos($body, $check[2]);

		pg_assert_true(($leave !== false) && ($leave < strpos($body, $check[3])), $check[1] . ': an untracked product leaves before anything is recorded');
	}

	// A line from before the step keeps the column's NULL default.
	pg_assert_contains('"INT UNSIGNED NULL DEFAULT NULL"', stock_taken_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_stock_taken'));
}

// 3. A cancel on a line with stock_taken 0 writes no stock and announces
// nothing: the skip comes before the write and the announcement.
function test_stock_taken_zero_writes_and_announces_nothing()
{
	pg_assert_same(0, pg_stock_taken_put_back(0, 5));

	$body = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_put_back_row');
	$skip = strpos($body, 'if ($units === 0) {');

	pg_assert_true($skip !== false, 'a row that took nothing is skipped');

	foreach (array('pg_stock_total_write(', 'inventory_quantity = inventory_quantity +', 'pg_order_stock_announce(') as $after) {
		pg_assert_true(strpos($body, $after) > $skip, 'no ' . $after . ' before the skip');
	}
}

// 4. A fresh install runs every step from the starter site, so it gets both
// columns from this step; a second run finds them and skips each
// (install_add_column() asks install_column_exists() first).
function test_stock_taken_step_is_rerunnable()
{
	$runner = stock_taken_test_function('includes/migrations/runner.php', 'install_add_column');

	pg_assert_contains('if (install_column_exists($table, $column)) {', $runner, 'an existing column is skipped');
	pg_assert_contains('return install_skipped(', $runner);
	pg_assert_same(2, substr_count(stock_taken_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_stock_taken'), 'install_add_column('), 'two columns, through the idempotent helper only');
}

// 5. CK1 of cancel-stock-put-back: the stock_returned step (11.0.299).
function test_stock_returned_migration_step()
{
	$migration = stock_taken_test_source('includes/migrations/2026.11.0.php');
	$step = stock_taken_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_stock_returned');

	pg_assert_contains("upgrade_2026_11_0_stock_returned();          // 11.0.299", $migration, 'called from the open version with its label');
	pg_assert_contains("install_add_column('order_items', 'stock_returned', \"INT UNSIGNED NULL DEFAULT NULL\");", $step);
	pg_assert_contains("install_add_column('order_item_components', 'stock_returned', \"INT UNSIGNED NULL DEFAULT NULL\");", $step);
	pg_assert_same(2, substr_count($step, 'install_add_column('), 'two columns, through the idempotent helper only');
	pg_assert_contains('install_note(', $step);
	pg_assert_false(strpos($step, 'db(') !== false, 'no data moved');
}

// A put-back lowers stock_taken and adds to stock_returned; a row with no
// figure gave its whole quantity and is left at 0, so a second cancel gives
// nothing.
function test_stock_put_back_sql()
{
	pg_assert_same(
		"UPDATE order_items SET stock_taken = GREATEST(0, CAST(COALESCE(stock_taken, 3) AS SIGNED) - 3), stock_returned = COALESCE(stock_returned, 0) + 3 WHERE id = '7'",
		pg_stock_put_back_sql('order_items', 7, 3, true, true));
	pg_assert_same(
		"UPDATE order_item_components SET stock_taken = GREATEST(0, CAST(COALESCE(stock_taken, 2) AS SIGNED) - 2) WHERE id = '4'",
		pg_stock_put_back_sql('order_item_components', 4, 2, true, false), 'before the step: only stock_taken');
	pg_assert_same('', pg_stock_put_back_sql('order_items', 7, 0, true, true), 'nothing put back, nothing written');
	pg_assert_same('', pg_stock_put_back_sql('order_items', 0, 3, true, true), 'no row');
	pg_assert_same('', pg_stock_put_back_sql('products', 7, 3, true, true), 'only the two tables');
	pg_assert_same('', pg_stock_put_back_sql('order_items', 7, 3, false, false), 'neither column');
}

// A restore takes the smaller of what went back and what the stock holds.
function test_stock_take_again_amount()
{
	pg_assert_same(3, pg_stock_take_again_amount(3, 10), 'stock enough: all of it');
	pg_assert_same(2, pg_stock_take_again_amount(5, 2), 'stock short: what is there');
	pg_assert_same(0, pg_stock_take_again_amount(4, 0), 'no stock: nothing');
	pg_assert_same(0, pg_stock_take_again_amount(null, 9), 'nothing went back: nothing');
	pg_assert_same(0, pg_stock_take_again_amount('3', -2), 'never below 0');
	pg_assert_same(3, pg_stock_take_again_amount('3', '7'), 'as the database gives it');
}

function test_stock_take_again_sql()
{
	pg_assert_same(
		"UPDATE order_items SET stock_taken = COALESCE(stock_taken, 0) + 2, stock_returned = NULL WHERE id = '9'",
		pg_stock_take_again_sql('order_items', 9, 2), 'taken goes up, the record is cleared');
	pg_assert_same(
		"UPDATE order_item_components SET stock_taken = COALESCE(stock_taken, 0) + 0, stock_returned = NULL WHERE id = '5'",
		pg_stock_take_again_sql('order_item_components', 5, -1), 'nothing taken: cleared all the same');
	pg_assert_same('', pg_stock_take_again_sql('orders', 9, 2));
	pg_assert_same('', pg_stock_take_again_sql('order_items', 0, 2));
}

// Quiet only where the order's take was: a marketplace order's plain line.
function test_stock_put_back_quiet()
{
	pg_assert_true(pg_stock_put_back_quiet('marketplace', false), 'marketplace plain line: quiet, as mp_order_take_stock()');
	pg_assert_false(pg_stock_put_back_quiet('marketplace', true), 'marketplace bundle component: announced, as pg_bundle_take_stock()');
	pg_assert_false(pg_stock_put_back_quiet('cancel', false), 'a shop cancel announces');
	pg_assert_false(pg_stock_put_back_quiet('checkout', true));
}

// The put-back reads active lines only and sends plain lines to the
// order's own location; the take-again works on the stored rows.
function test_stock_put_back_and_take_again_shape()
{
	$lines = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_lines');
	pg_assert_contains('pg_order_item_active_sql()', $lines, 'a line saved for later took nothing');

	$put_back = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_put_back');
	pg_assert_contains('$location_id = pg_stock_order_item_location(', $put_back, 'the order\'s own location');

	$row = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_put_back_row');
	pg_assert_contains("if ((string) \$row['inventory'] !== '1') {", $row, 'an untracked product is skipped');
	pg_assert_contains("pg_stock_total_write(\$product_id, 'adjust', \$units, \$location_id, 'cancel', \$ref);", $row);

	$again = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_take_again');
	pg_assert_false(strpos($again, 'pg_bundle_take_stock(') !== false, 'never adds component rows');
	pg_assert_contains('$location_id = pg_stock_order_item_location(', $again, 'at the order\'s location');

	$again_row = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_take_again_row');
	pg_assert_contains('pg_stock_sale_take($product_id, $returned, $location_id,', $again_row, 'with locations: what the location gives');
	pg_assert_contains('pg_stock_take_again_amount($returned, $before)', $again_row, 'without: what the total holds');
	pg_assert_contains("return array('taken' => \$taken, 'short' => \$returned - \$taken);", $again_row);
}
