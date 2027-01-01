<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pre-order date an order line keeps (2026.11.0, 11.0.313):
 * order_items.preorder_date, its upgrade step, the date stored when the
 * order is placed and the note the order page and receipts read from it
 * (includes/fn/preorder.php).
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

function order_item_preorder_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// The source of one top-level function, up to the next one.
function order_item_preorder_test_body($source, $name)
{
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// The step is called once with its label and adds the column with the
// idempotent helper, so a second run changes nothing.
function test_order_item_preorder_step()
{
	$source = order_item_preorder_test_source('includes/migrations/2026.11.0.php');
	$entry = order_item_preorder_test_body($source, 'upgrade_to_2026_11_0');
	$step = order_item_preorder_test_body($source, 'upgrade_2026_11_0_order_item_preorder');

	pg_assert_true(preg_match('/upgrade_2026_11_0_order_item_preorder\(\);\s+\/\/ 11\.0\.313\b/', $entry) === 1, 'called with its label');
	pg_assert_same(1, preg_match_all('/\/\/ 11\.0\.313\b/', $entry), 'the label is used once');
	pg_assert_contains("install_add_column('order_items', 'preorder_date', \"DATE NULL DEFAULT NULL\")", $step);
	pg_assert_contains('install_note(', $step);
	pg_assert_false(strpos($step, 'db(') !== false, 'no raw statement');
}

function test_order_item_preorder_select_sql()
{
	pg_assert_same(', NULL AS line_preorder_date', pg_preorder_line_select_sql('oi', false), 'before the upgrade');
	pg_assert_same(', oi.preorder_date AS line_preorder_date', pg_preorder_line_select_sql('oi', true));
	pg_assert_same(', order_items.preorder_date AS line_preorder_date', pg_preorder_line_select_sql('order_items', true));
}

// The note comes from the date the line stored, whatever today's product says.
function test_order_item_preorder_note_from_stored_date()
{
	$today = '2026-12-04';

	// Sold on pre-order; the stock has come in since and the product's
	// pre-order is over: the order keeps its note.
	$row = array('line_preorder_date' => '2027-01-15', 'preorder_ships' => '1', 'preorder' => '0', 'preorder_date' => '2027-01-15', 'inventory' => '1', 'inventory_quantity' => '20');
	$label = pg_preorder_order_line_label($row, $today, true);
	pg_assert_contains(pg_preorder_date_text('2027-01-15'), $label, 'the stored date');
	pg_assert_true($label !== '', 'a note after the stock came in');

	// The date has passed: the note still says what the sale promised.
	pg_assert_true(pg_preorder_order_line_label($row, '2027-02-01', true) !== '', 'a note after the date passed');
}

// Goods put off since the sale: the buyer of a line that still waits reads
// the day they are expected now, as the shop reads it on the order.
function test_order_item_preorder_note_follows_a_moved_day()
{
	$today = '2026-12-28';
	$row = array('order_item_id' => '7', 'preorder' => '1', 'preorder_date' => '2027-06-01', 'inventory' => '1', 'inventory_quantity' => '0');
	$asked = array();
	$waits = function ($id, $today) use (&$asked) { $asked[] = $id; return '2027-06-01'; };
	$sent = function () { return ''; };

	pg_assert_same('2027-06-01', pg_preorder_line_date_now('2027-02-01', $row, $today, $waits), 'still waiting');
	pg_assert_same('2027-02-01', pg_preorder_line_date_now('2027-02-01', $row, $today, $sent), 'sent or given its units');
	pg_assert_same('2027-06-01', pg_preorder_line_date_now('2027-02-01', array('item_id' => 8) + array_diff_key($row, array('order_item_id' => 1)), $today, $waits), 'the order view widget');
	pg_assert_same(array(7, 8), $asked);

	// No query for a day that stands, a pre-order that ended and goods in hand.
	pg_assert_same('2027-06-01', pg_preorder_line_date_now('2027-06-01', $row, $today, $waits));
	pg_assert_same('2027-02-01', pg_preorder_line_date_now('2027-02-01', array('preorder' => '0') + $row, $today, $waits));
	pg_assert_same('2027-02-01', pg_preorder_line_date_now('2027-02-01', array('inventory_quantity' => '9') + $row, $today, $waits));
	pg_assert_same(array(7, 8), $asked, 'nothing more is asked');

	// A set that sold out names no day of now; its line knows the parts it waits for.
	$set = array('preorder' => '0', 'preorder_date' => null, 'preorder_parts_date' => null, 'preorder_set' => '1') + $row;
	pg_assert_same('2027-06-01', pg_preorder_line_date_now('2027-02-01', $set, $today, $waits), 'a set that cannot be bought any more');
	pg_assert_same('2027-02-01', pg_preorder_line_date_now('2027-02-01', $set, $today, $sent), 'and has all it waited for');
	pg_assert_contains('pg_preorder_line_closed_sql()', pg_test_function_source('pg_preorder_line_waits_for'), 'a file that opened waits for no later run');
	pg_assert_contains('pg_preorder_line_date_now($date, $row, $today)', pg_test_function_source('pg_preorder_order_line_label'));
}

// A line with no date (sold from stock, or placed before the upgrade) shows
// no note, even when its product is on pre-order today.
function test_order_item_preorder_line_without_date()
{
	$today = '2026-12-04';
	$product_now = array('preorder_ships' => '1', 'preorder' => '1', 'preorder_date' => '2027-03-01', 'inventory' => '1', 'inventory_quantity' => '0');

	pg_assert_same('', pg_preorder_order_line_label($product_now + array('line_preorder_date' => null), $today, true), 'NULL');
	pg_assert_same('', pg_preorder_order_line_label($product_now + array('line_preorder_date' => '0000-00-00'), $today, true), 'zero date');
	pg_assert_same('', pg_preorder_order_line_label($product_now, $today, true), 'no key');

	// Before the upgrade the note is decided from today's product.
	pg_assert_same(pg_preorder_label($product_now, $today), pg_preorder_order_line_label($product_now, $today, false), 'before the upgrade');
	pg_assert_true(pg_preorder_order_line_label($product_now, $today, false) !== '');
}

// The date stored when the order is placed: the product's running pre-order
// only. An order placed during a pre-order after the stock came in ships from
// stock and stores none.
function test_order_item_preorder_line_date()
{
	$today = '2026-12-04';

	pg_assert_same('2027-01-15', pg_preorder_line_date(array('preorder' => '1', 'preorder_date' => '2027-01-15', 'inventory' => '1', 'inventory_quantity' => '0'), $today), 'running, no stock');
	pg_assert_same('2027-01-15', pg_preorder_line_date(array('preorder' => '1', 'preorder_date' => '2027-01-15', 'inventory' => '0', 'inventory_quantity' => '0'), $today), 'untracked: the date alone');
	pg_assert_same('', pg_preorder_line_date(array('preorder' => '1', 'preorder_date' => '2027-01-15', 'inventory' => '1', 'inventory_quantity' => '5'), $today), 'the stock came in');
	pg_assert_same('', pg_preorder_line_date(array('preorder' => '1', 'preorder_date' => '2026-12-04', 'inventory' => '0', 'inventory_quantity' => '0'), $today), 'the date has come');
	pg_assert_same('', pg_preorder_line_date(array('preorder' => '0', 'preorder_date' => '2027-01-15', 'inventory' => '0', 'inventory_quantity' => '0'), $today), 'no pre-order');
}

// Checkout stores the date before the line takes stock, and both readers
// take the note from the line.
function test_order_item_preorder_writer_and_readers()
{
	$lines = order_item_preorder_test_body(order_item_preorder_test_source('includes/fn/order_completion.php'), 'pg_order_complete_lines');
	$store = strpos($lines, 'pg_preorder_line_store(');
	$stock = strpos($lines, 'pg_order_complete_line_stock(');
	pg_assert_true(($store !== false) && ($stock !== false) && ($store < $stock), 'stored before the stock is taken');

	$store_body = order_item_preorder_test_body(order_item_preorder_test_source('includes/fn/preorder.php'), 'pg_preorder_line_store');
	pg_assert_contains('pg_order_item_preorder_ready()', $store_body, 'nothing written before the upgrade');

	$widgets = order_item_preorder_test_source('includes/fn/widgets.php');
	pg_assert_contains("pg_preorder_line_select_sql('oi', \$_ov_line_preorder)", $widgets);
	pg_assert_contains('pg_preorder_order_line_label($r, $_ov_today, $_ov_line_preorder)', $widgets, 'the order view');

	$receipt = order_item_preorder_test_source('get_order_receipt_in_plain_text.php');
	pg_assert_contains("pg_preorder_line_select_sql('order_items', pg_order_item_preorder_ready())", $receipt);
	pg_assert_contains('pg_preorder_order_line_label($order_item,', $receipt, 'the plain-text receipt');
	pg_assert_false(strpos($receipt, 'pg_preorder_label($order_item') !== false, 'no live note left');
}
