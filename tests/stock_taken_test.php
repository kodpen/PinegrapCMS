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

	foreach (array(array('includes/fn/bundles.php', 'pg_bundle_return_stock', 'order_item_components', 'pg_stock_dropped_put_back('), array('includes/fn/stock_sales.php', 'pg_order_stock_put_back', 'order_items', 'pg_stock_taken_put_back(')) as $reader) {
		$body = stock_taken_test_function($reader[0], $reader[1]);

		pg_assert_contains($reader[3], $body, $reader[1] . ' puts back only what was taken');
		pg_assert_contains("pg_stock_put_back_units('" . $reader[2] . "'", $body, $reader[1] . ' records what it put back, so a second cancel gives nothing');
		pg_assert_contains('if ($units === 0)', $body, $reader[1] . ': nothing taken, nothing written or announced');
	}

	pg_assert_contains("pg_stock_put_back_record(\$table, \$row_id, \$units, \$held);", stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_put_back_units'), 'every put-back write is recorded on its row');
	pg_assert_contains('process_order_cancellation($order_id, $reason, true, 0, false, true, null, null, null, array(\'sent_stock_back\' => true))', stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_cancel'), 'the marketplace cancel forces the shared put-back');
	pg_assert_false(strpos(stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_cancel'), 'pg_order_stock_put_back(') !== false, 'the marketplace cancel puts back only through the cancel');

	// The record and the lowering touch only these two tables.
	pg_assert_contains("in_array(\$table, array('order_items', 'order_item_components'), true)", stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_taken_record'));
	pg_assert_contains('stock_taken IS NOT NULL', stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_taken_returned'), 'a row with nothing recorded is left alone');
}

// 1. What a sale took is answered by the statement that lowers the stock
// (#19232): with the stock read first, two orders for the last piece in the
// same moment both recorded it, and their two cancels gave back two.
function test_stock_taken_comes_from_the_write()
{
	$sql = preg_replace('/\s+/', ' ', pg_stock_order_take_sql('7', '3'));
	pg_assert_same("UPDATE products SET inventory_quantity = LAST_INSERT_ID(inventory_quantity) - LEAST(inventory_quantity, 3) WHERE (id = '7') AND (inventory = '1') AND (inventory_quantity > 0)", $sql, 'lowers, stops at 0 and keeps the stock it found');
	pg_assert_contains('LEAST(inventory_quantity, 0)', pg_stock_order_take_sql(7, -2), 'never raises the stock');

	$take = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_order_take');
	$without = substr($take, (int) strpos($take, 'db(pg_stock_order_take_sql($product_id, $units));'));
	pg_assert_contains('mysqli_affected_rows(db::$con) < 1', $without, 'no row changed: nothing taken');
	pg_assert_contains('$before = (int) mysqli_insert_id(db::$con);', $without, 'the stock found is the write\'s own answer');
	pg_assert_false(stripos($without, 'SELECT') !== false, 'no read of the stock without locations');
	pg_assert_contains("'before' => (int) \$sale['total_before']", $take, 'with locations: what the writer saw under its lock');
	pg_assert_false(stripos($take, 'TRANSACTION') !== false, 'a take of its own, so two orders never wait for each other');

	// Stock 3, two lines of 2: 2, then what the first one left.
	pg_assert_same(array(2, 1, 0), array(pg_stock_sale_amount(2, 3), pg_stock_sale_amount(2, 1), pg_stock_sale_amount(2, 0)));
}

// Every seller takes through the one function and records its answer; none
// reads the stock before it or lowers it by a statement of its own.
function test_stock_taken_every_seller_takes_through_one_function()
{
	$sellers = array(
		array('includes/fn/order_completion.php', 'pg_order_complete_line_stock', "pg_stock_order_take(\$product_id, \$line['quantity'], \$location_id, \$source, \$ref)"),
		array('includes/fn/bundles.php', 'pg_bundle_take_stock', 'pg_stock_order_take($product_id, $per_bundle * $quantity, $location_id, $source, $ref)'),
		array('includes/api/outbound/orders.php', 'mp_order_take_stock', "pg_stock_order_take(\$product_id, \$quantity, 0, 'marketplace', \$order_ref)"),
		array('includes/fn/order_restore_stock.php', 'pg_order_stock_take_again', 'pg_stock_order_take($product_id, $row[\'again\'], $location_id, $reason, $ref)'),
	);

	foreach ($sellers as $seller) {
		$body = stock_taken_test_function($seller[0], $seller[1]);
		$take = strpos($body, $seller[2]);

		pg_assert_true($take !== false, $seller[1] . ' takes through the one function');
		pg_assert_same(0, preg_match('/SELECT[^"]*inventory_quantity/', substr($body, 0, (int) $take)), $seller[1] . ' reads no stock before it');
		pg_assert_same(0, preg_match('/SET\s+inventory_quantity\s*=/', $body), $seller[1] . ' has no decrement of its own');

		if ($seller[1] !== 'pg_order_stock_take_again') {
			pg_assert_contains("\$take['taken']);", $body, $seller[1] . ' records what the write took');
		}
	}

	pg_assert_contains("(inventory_quantity <= 0) AND (out_of_stock != '1')", stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_take_stock'), 'marketplace: a restock between the take and the flag leaves the product on sale');
}

// 2. An untracked product's line records 0 (#13097): every taker writes it
// in the untracked branch, before it leaves, so a cancel after tracking is
// switched on puts nothing back. NULL then means only a line from before
// the step.
function test_stock_taken_untracked_records_zero()
{
	// The take answers 0 for one: the statement matches tracked products
	// only, and with locations it is asked before the location is.
	pg_assert_contains("(inventory = '1')", pg_stock_order_take_sql(7, 1));
	pg_assert_contains("((string) \$now['inventory'] !== '1')", stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_order_take'));

	// The checkout and a bundle record that answer before they leave.
	foreach (array(
		array('includes/fn/order_completion.php', 'pg_order_complete_line_stock', 'return;'),
		array('includes/fn/bundles.php', 'pg_bundle_take_stock', 'continue;'),
	) as $check) {
		$body = stock_taken_test_function($check[0], $check[1]);
		$record = strpos($body, "\$take['taken']);");
		$leave = strpos($body, "if (\$take['taken'] === 0) {");

		pg_assert_true(($record !== false) && ($leave !== false) && ($record < $leave), $check[1] . ': recorded before it leaves');
		pg_assert_contains($check[2], substr($body, (int) $leave, 60), $check[1]);
	}

	// The marketplace leaves an untracked product before any of it.
	$body = stock_taken_test_function('includes/api/outbound/orders.php', 'mp_order_take_stock');
	$branch = strpos($body, "if (empty(\$product['inventory'])) {");
	$record = strpos($body, "pg_stock_taken_record('order_items', (int) (\$entry['order_item_id'] ?? 0), 0);", (int) $branch);
	pg_assert_true(($branch !== false) && ($record !== false) && ($record < strpos($body, 'continue;', $branch)), 'marketplace: records 0 before it leaves');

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
	pg_assert_same(array(1, 3), pg_stock_put_back_after(null, null, 3, 4), 'no figure, a part back: the sent unit stays taken');
	pg_assert_same(0, pg_stock_taken_put_back(0, 4), 'the second cancel of that line puts nothing back');
	pg_assert_same(array(0, 1), pg_stock_put_back_after(0, null, 1), 'never below 0');

	$record = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_stock_put_back_record');
	pg_assert_contains('stock_taken = GREATEST(0, CAST(COALESCE(stock_taken, " . max((int) $units, (int) $held) . ") AS SIGNED) - ', $record, 'the SQL writes what the pure function works out');
	pg_assert_contains('stock_returned = COALESCE(stock_returned, 0) + ', $record);
	pg_assert_contains('pg_stock_taken_returned($table, $id, $units);', $record, 'before the step: stock_taken lowered, as before');
}

// 6. A restore takes again what was put back, as far as the stock holds.
function test_stock_taken_take_again()
{
	$again = stock_taken_test_function('includes/fn/order_restore_stock.php', 'pg_order_stock_take_again');
	$rows = stock_taken_test_function('includes/fn/order_restore_stock.php', 'pg_order_stock_again_rows');
	pg_assert_contains('(order_items.stock_returned > 0)', $rows, 'only lines that gave units back');
	pg_assert_contains('(order_item_components.stock_returned > 0)', $rows, 'the stored component rows');
	pg_assert_false(strpos($again, 'pg_bundle_take_stock(') !== false, 'never through the bundle taker, which inserts new rows');
	pg_assert_contains('SET stock_taken = COALESCE(stock_taken, 0) + " . $taken . ", stock_returned = " . (($kept > 0) ? $kept : \'NULL\') . "', $again, 'taken raised, returned cleared but for refunded units');
	pg_assert_contains("\$result['short'] += \$row['again'] - \$take['taken'];", $again, 'what the stock could not give is counted');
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
	$put_back = strpos($cancel, 'pg_order_cancel_stock_back(');

	pg_assert_contains('$attempt_refund = null, $put_stock_back = null,', $cancel, 'sixth parameter, default null');
	pg_assert_true(($update !== false) && ($put_back > $update), 'after the guarded status write');
	pg_assert_true($put_back < strpos($cancel, '_send_order_cancellation_email('), 'before the mail');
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
	pg_assert_contains('name="\' . $cancel_stock_switch[\'name\'] . \'_shown"', $view, 'the switches are drawn');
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

	$again = stock_taken_test_function('includes/fn/order_restore_stock.php', 'pg_order_stock_again_rows');
	pg_assert_contains('pg_stock_row_moves_stock($row[\'inventory\'], $row[\'bundle\'])', $again, 'the restore leaves a bundle alone');

	$preview = stock_taken_test_function('includes/fn/stock_sales.php', 'pg_orders_stock_put_back_rows');
	pg_assert_contains('pg_stock_row_moves_stock($item[\'inventory\'], $item[\'bundle\'])', $preview, 'the cancel box counts as the put-back');

	pg_assert_same(0, pg_order_stock_put_back_preview(array(
		array('inventory' => pg_stock_row_moves_stock('1', '1') ? '1' : '0', 'stock_taken' => 3, 'asked' => 3),
	)), 'a bundle row previews nothing');
}

// A marketplace drops units of a line: the units the sale took are for those
// that stay.
function test_stock_taken_dropped_units_leave_the_others_theirs()
{
	pg_assert_same(1, pg_stock_dropped_put_back('3', 1, 2), 'all taken');
	pg_assert_same(0, pg_stock_dropped_put_back('2', 1, 3), 'the rest was short');
	pg_assert_same(1, pg_stock_dropped_put_back('3', 2, 2), 'one more than the rest needs');
	pg_assert_same(2, pg_stock_dropped_put_back(null, 2, 1), 'nothing recorded: all of them, as before');
	pg_assert_same(2, pg_stock_dropped_put_back('2', 2, 0), 'the whole line');
}
