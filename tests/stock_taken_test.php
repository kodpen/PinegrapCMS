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

require_once(__DIR__ . '/helpers/source_reader.php');

function stock_taken_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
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

	foreach (array(array('includes/fn/bundles.php', 'pg_bundle_return_stock', 'order_item_components'), array('includes/fn/stock_sales.php', 'pg_order_stock_put_back', 'order_items')) as $reader) {
		$body = stock_taken_test_function($reader[0], $reader[1]);

		pg_assert_contains('pg_stock_taken_put_back(', $body, $reader[1] . ' puts back only what was taken');
		pg_assert_contains("pg_stock_put_back_units('" . $reader[2] . "'", $body, $reader[1] . ' records what it put back, so a second cancel gives nothing');
		pg_assert_contains('if ($units === 0)', $body, $reader[1] . ': nothing taken, nothing written or announced');
	}

	pg_assert_contains("pg_stock_put_back_record(\$table, \$row_id, \$units);", stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_put_back_units'), 'every put-back write is recorded on its row');
	pg_assert_contains('process_order_cancellation($order_id, $reason, true, 0, false, true)', stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_cancel'), 'the marketplace cancel forces the shared put-back');
	pg_assert_false(strpos(stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_cancel'), 'pg_order_stock_put_back(') !== false, 'the marketplace cancel puts back only through the cancel');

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

// 2. An untracked product's line records 0 (#13097): every taker writes it
// in the untracked branch, before it leaves, so a cancel after tracking is
// switched on puts nothing back. NULL then means only a line from before
// the step.
function test_stock_taken_untracked_records_zero()
{
	$checks = array(
		array('includes/fn/order_completion.php', 'pg_order_complete_line_stock', 'if ($inventory != 1) {', "pg_stock_taken_record('order_items', (int) (\$line['order_item_id'] ?? 0), 0);"),
		array('includes/api/outbound/orders.php', 'mp_order_take_stock', "if (empty(\$product['inventory'])) {", "pg_stock_taken_record('order_items', (int) (\$entry['order_item_id'] ?? 0), 0);"),
		array('includes/fn/bundles.php', 'pg_bundle_take_stock', "if (!\$now || ((string) \$now['inventory'] !== '1')) {", "pg_stock_taken_record('order_item_components', \$component_row, 0);"),
	);

	foreach ($checks as $check) {
		$body = stock_taken_test_function($check[0], $check[1]);
		$branch = strpos($body, $check[2]);
		$record = ($branch === false) ? false : strpos($body, $check[3], $branch);
		$leave = ($branch === false) ? false : min(array_filter(array(strpos($body, 'return;', $branch), strpos($body, 'continue;', $branch)), 'is_int'));

		pg_assert_true(($record !== false) && ($record < $leave), $check[1] . ': an untracked product records 0 before it leaves');
	}

	// What a cancel and its preview give for such a line once tracked.
	pg_assert_same(0, pg_stock_taken_put_back(0, 4), 'untracked at sale, tracked now: nothing back');
	pg_assert_same(0, pg_order_stock_put_back_preview(array(array('inventory' => '1', 'stock_taken' => '0', 'asked' => 4))), 'the cancel box counts none');

	// A line from before the step keeps the column's NULL default.
	pg_assert_contains('"INT UNSIGNED NULL DEFAULT NULL"', stock_taken_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_stock_taken'));
}

// 3. A cancel on a line with stock_taken 0 writes no stock and announces
// nothing: the skip comes before the write and the announcement.
function test_stock_taken_zero_writes_and_announces_nothing()
{
	pg_assert_same(0, pg_stock_taken_put_back(0, 5));

	$readers = array(
		array('includes/fn/stock_sales.php', 'pg_order_stock_put_back', array('pg_stock_put_back_units(')),
		array('includes/fn/bundles.php', 'pg_bundle_return_stock', array('pg_stock_put_back_units(')),
	);

	foreach ($readers as $reader) {
		$body = stock_taken_test_function($reader[0], $reader[1]);
		$skip = strpos($body, 'if ($units === 0) {');

		pg_assert_true($skip !== false, $reader[1] . ' skips a line that took nothing');

		foreach ($reader[2] as $after) {
			pg_assert_true(strpos($body, $after, (int) $skip) !== false, $reader[1] . ': ' . $after . ' comes after the skip');
			pg_assert_true(strpos($body, $after) > $skip, $reader[1] . ': no ' . $after . ' before the skip');
		}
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

// 5. What a cancel's put-back leaves on the row (stock_returned, step
// 11.0.299): taken lowered, returned raised; a tracked line with no figure
// gives its quantity once and is recorded 0.
function test_stock_taken_put_back_after()
{
	pg_assert_same(array(0, 3), pg_stock_put_back_after(3, null, 3), 'all taken, all back');
	pg_assert_same(array(2, 1), pg_stock_put_back_after(3, null, 1), 'part back: the rest stays taken');
	pg_assert_same(array(0, 5), pg_stock_put_back_after('2', '3', 2), 'as the database gives it, added to what is already back');
	pg_assert_same(array(0, 4), pg_stock_put_back_after(null, null, 4), 'no figure: recorded 0, so a second cancel gives nothing');
	pg_assert_same(0, pg_stock_taken_put_back(0, 4), 'the second cancel of that line puts nothing back');
	pg_assert_same(array(0, 1), pg_stock_put_back_after(0, null, 1), 'never below 0');

	$record = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_put_back_record');
	pg_assert_contains('stock_taken = IF(stock_taken IS NULL, 0, GREATEST(0, CAST(stock_taken AS SIGNED) - ', $record, 'the SQL writes what the pure function works out');
	pg_assert_contains('stock_returned = COALESCE(stock_returned, 0) + ', $record);
	pg_assert_contains('pg_stock_taken_returned($table, $id, $units);', $record, 'before the step: stock_taken lowered, as before');
}

// 6. A restore takes again the smaller of what was put back and the stock.
function test_stock_taken_take_again_amount()
{
	pg_assert_same(3, pg_stock_take_again_amount(3, 10), 'stock enough: all of it');
	pg_assert_same(2, pg_stock_take_again_amount('3', 2), 'stock short: what is there');
	pg_assert_same(0, pg_stock_take_again_amount(3, 0), 'no stock: nothing');
	pg_assert_same(0, pg_stock_take_again_amount(3, -2), 'never below 0');
	pg_assert_same(0, pg_stock_take_again_amount(null, 5), 'nothing put back: nothing taken');

	$again = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_take_again');
	pg_assert_contains('(order_items.stock_returned > 0)', $again, 'only lines a cancel put back');
	pg_assert_contains('(order_item_components.stock_returned > 0)', $again, 'the stored component rows');
	pg_assert_false(strpos($again, 'pg_bundle_take_stock(') !== false, 'never through the bundle taker, which inserts new rows');
	pg_assert_contains('SET stock_taken = COALESCE(stock_taken, 0) + " . $taken . ", stock_returned = NULL', $again, 'taken raised, returned cleared');
	pg_assert_contains("\$result['short'] += \$returned - \$taken;", $again, 'what the stock could not give is counted');
	pg_assert_true(strpos($again, 'if ($sale === null) {') < strpos($again, 'inventory_quantity = GREATEST(0, CAST(inventory_quantity AS SIGNED) - '), 'the total is written only without locations');
}

// 7. The put-back reads only the lines in the order, at the order's location.
function test_stock_taken_put_back_active_lines_at_the_order_location()
{
	$put = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_put_back');
	pg_assert_contains('pg_order_item_active_sql()', $put, 'a line saved for later took nothing');
	pg_assert_contains("\$location_id = pg_stock_order_item_location(\$items[0]['id']);", $put, 'the order\'s own location');
	pg_assert_true(strpos($put, "if ((string) \$item['inventory'] !== '1') {") < strpos($put, 'pg_stock_taken_put_back('), 'an untracked product is skipped');
	pg_assert_contains('pg_product_stock_changed($product_id, $before, null, $source, $location);', stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_put_back_units'), 'announced as a sale\'s take is');

	$step = stock_taken_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_stock_returned');
	pg_assert_contains('upgrade_2026_11_0_stock_returned();          // 11.0.299', stock_taken_test_source('includes/migrations/2026.11.0.php'), 'called from the open version with its label');
	pg_assert_contains("install_add_column('order_items', 'stock_returned', \"INT UNSIGNED NULL DEFAULT NULL\");", $step);
	pg_assert_contains("install_add_column('order_item_components', 'stock_returned', \"INT UNSIGNED NULL DEFAULT NULL\");", $step);
	pg_assert_contains('install_note(', $step);
	pg_assert_false(strpos($step, 'db(') !== false, 'no data moved');
}

// A cancel's put-back without a choice follows the tracking number; a
// caller's true or false is followed whatever the order holds.
function test_stock_taken_cancel_default_follows_the_tracking_number()
{
	pg_assert_true(pg_order_cancel_puts_stock_back(null, false), 'no tracking number: put back');
	pg_assert_false(pg_order_cancel_puts_stock_back(null, true), 'shipped: kept');
	pg_assert_true(pg_order_cancel_puts_stock_back(true, true), 'forced on a shipped order');
	pg_assert_false(pg_order_cancel_puts_stock_back(false, false), 'forced off');
}

// The restore's log line: nothing when nothing went back, the short units
// named only when the stock could not give them.
function test_stock_taken_restore_line()
{
	pg_assert_same('', pg_order_restore_stock_line('1001', 0, 0));
	pg_assert_contains('3', pg_order_restore_stock_line('1001', 3, 0));
	pg_assert_false(strpos(pg_order_restore_stock_line('1001', 3, 0), ';') !== false, 'no short part');
	pg_assert_contains('2', pg_order_restore_stock_line('1001', 1, 2));
	pg_assert_contains(';', pg_order_restore_stock_line('1001', 0, 2), 'all short still logged');
}

// The cancel puts back after its guarded status write, before the mail, and
// says how much; the restore takes it again. The API passes its option on.
function test_stock_taken_cancel_and_restore_call_the_put_back()
{
	$cancel = stock_taken_test_function('includes/fn/ecommerce.php', 'process_order_cancellation_locked');
	$update = strpos($cancel, "status              = 'cancelled'");
	$put_back = strpos($cancel, 'pg_order_stock_put_back(');

	pg_assert_contains('$attempt_refund = null, $put_stock_back = null,', $cancel, 'sixth parameter, default null');
	pg_assert_true(($update !== false) && ($put_back > $update), 'after the guarded status write');
	pg_assert_true($put_back < strpos($cancel, '_send_order_cancellation_email('), 'before the mail');
	pg_assert_contains('pg_order_cancel_puts_stock_back($put_stock_back, _order_has_shipped($order_id))', $cancel);
	pg_assert_contains("'stock_put_back' => \$stock_put_back", $cancel);

	pg_assert_contains("pg_order_stock_take_again(\$order_id, 'panel')", stock_taken_test_function('includes/fn/ecommerce.php', 'pg_order_restore_cancelled_locked'));

	$api = stock_taken_test_function('includes/api/resources/orders.php', 'api_orders_update');
	pg_assert_contains("isset(\$params['put_stock_back']) ? (bool)\$params['put_stock_back'] : null", $api);
	pg_assert_contains(', null, $put_stock_back,', $api);
	pg_assert_contains("array('name' => 'put_stock_back',      'in' => 'body', 'type' => 'bool'", stock_taken_test_source('includes/api/schema.php'));
}

// What the cancel box counts before the cancel: the units the put-back would
// give, the same rule per row (untracked skipped, a row with no figure gives
// what was asked).
function test_stock_taken_put_back_preview_counts_as_the_put_back()
{
	pg_assert_same(0, pg_order_stock_put_back_preview(array()), 'no rows');
	pg_assert_same(5, pg_order_stock_put_back_preview(array(
		array('inventory' => '1', 'stock_taken' => '2', 'asked' => 3),
		array('inventory' => '1', 'stock_taken' => null, 'asked' => 3),
		array('inventory' => '0', 'stock_taken' => '4', 'asked' => 4),
		array('inventory' => '1', 'stock_taken' => '0', 'asked' => 2),
	)), 'short line 2, not recorded 3, untracked and nothing taken 0');
}

// The order screen's cancel hands the switch to the cancel; the full-refund
// cancel, with no box, keeps the default.
function test_stock_taken_order_screen_passes_the_switch()
{
	$view = stock_taken_test_source('view_order.php');
	pg_assert_contains("pg_order_cancel_stock_asked(\$liveform->get_field_value('put_stock_back_shown'), \$liveform->get_field_value('put_stock_back'))", $view, 'the switch is read');
	pg_assert_contains('$cancel_put_stock_back', $view);
	pg_assert_contains('name="put_stock_back"', $view, 'the switch is drawn');
	pg_assert_false(strpos($view, 'The stock is not put back') !== false, 'the old line is gone');
	pg_assert_same(2, substr_count($view, "(\$status == 'cancelled') ? '' : pg_order_view_stock_taken_fact("), 'a cancelled order\'s lines carry no taken note');
}

// A product sold as a plain product and switched into a bundle since: its
// stock is a cache of its components' (pg_bundle_refresh()), so a cancel of
// the old line gives nothing back to it and a restore takes nothing from it.
function test_stock_taken_bundle_row_moves_no_stock()
{
	pg_assert_true(pg_stock_row_moves_stock('1', '0'), 'a tracked plain product');
	pg_assert_true(pg_stock_row_moves_stock(1, null), 'no bundle column before the step');
	pg_assert_false(pg_stock_row_moves_stock('0', '0'), 'an untracked product');
	pg_assert_false(pg_stock_row_moves_stock('1', '1'), 'a bundle, whose stock is a cache');
	pg_assert_false(pg_stock_row_moves_stock('1', 1), 'a bundle read as a number');

	$put_back = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_put_back_units');
	pg_assert_contains('pg_bundle_ids_among(array($product_id))', $put_back, 'the shared put-back refuses a bundle');

	$again = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_order_stock_take_again');
	pg_assert_contains('pg_stock_row_moves_stock($row[\'inventory\'], $row[\'bundle\'])', $again, 'the restore leaves a bundle alone');

	$preview = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_orders_stock_put_back_rows');
	pg_assert_contains('pg_stock_row_moves_stock($item[\'inventory\'], $item[\'bundle\'])', $preview, 'the cancel box counts as the put-back');

	pg_assert_same(0, pg_order_stock_put_back_preview(array(
		array('inventory' => pg_stock_row_moves_stock('1', '1') ? '1' : '0', 'stock_taken' => 3, 'asked' => 3),
	)), 'a bundle row previews nothing');
}
