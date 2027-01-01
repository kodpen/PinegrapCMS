<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the oversold warning (#10682): which lines of a completed sale
 * took fewer units than they asked while the product takes no back orders,
 * how they are counted on the one bell line, the bell line's words, the
 * order screen's "taken from stock" note, and that every taker raises it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

function stock_oversold_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_stock_oversold_products_counts_short_lines_without_back_orders()
{
	$rows = array(
		// The issue's case: two orders of the last unit, this one took none.
		array('product_id' => 7, 'asked' => 1, 'taken' => 0, 'backorder' => 0),
		// A bundle's component line of 2 x C with one C left.
		array('product_id' => 9, 'asked' => 2, 'taken' => '1', 'backorder' => '0'),
		// The same product short on a second line counts once.
		array('product_id' => 7, 'asked' => 3, 'taken' => 1, 'backorder' => 0),
		// Back orders on: selling beyond the stock is what the shop allows.
		array('product_id' => 11, 'asked' => 5, 'taken' => 0, 'backorder' => 1),
		// Fully taken.
		array('product_id' => 12, 'asked' => 2, 'taken' => 2, 'backorder' => 0),
		// Not recorded: an untracked product or an earlier order.
		array('product_id' => 13, 'asked' => 2, 'taken' => null, 'backorder' => 0),
		array('product_id' => 14, 'asked' => 2, 'taken' => '', 'backorder' => 0),
		// Untracked when sold: the line records 0, but nothing was short.
		array('product_id' => 15, 'asked' => 2, 'taken' => 0, 'backorder' => 0, 'inventory' => '0'),
		array('product_id' => 16, 'asked' => 2, 'taken' => 0, 'backorder' => 0, 'inventory' => '1'),
	);

	pg_assert_same(array(7, 9, 16), pg_stock_oversold_products($rows), 'short lines of tracked products without back orders, each product once');
	pg_assert_same(array(), pg_stock_oversold_products(array()), 'no lines, no warning');
}

// Two orders for the last piece in the same moment (#19232): the one whose
// write took it is covered, the other records 0 and raises one bell line,
// for a plain product and for a bundle's part alike. When both recorded the
// piece, neither rang.
function test_stock_oversold_rings_once_for_the_second_order_of_the_last_piece()
{
	$line = function ($had) {
		return array(array('product_id' => 7, 'asked' => 1, 'taken' => (string) pg_stock_sale_amount(1, $had), 'backorder' => '0', 'inventory' => '1'));
	};

	pg_assert_same(array(), pg_stock_oversold_products($line(1)), 'the write found the piece: no bell');
	pg_assert_same(array(7), pg_stock_oversold_products($line(0)), 'the write found none: the bell');
	pg_assert_same(array(7), pg_stock_oversold_products(array_merge($line(0), $line(0))), 'on two lines of the order still one product');

	// One line for the order, after every line has recorded what it took.
	$completion = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$lines = substr($completion, (int) strpos($completion, 'function pg_order_complete_lines('));
	$lines = substr($lines, 0, (int) strpos($lines, "\n}\n"));
	pg_assert_same(1, substr_count($lines, 'pg_stock_oversold_warn('), 'checkout and counter sale: once an order');
	pg_assert_true(strpos($lines, 'pg_order_complete_line_stock(') < strpos($lines, 'pg_stock_oversold_warn('), 'after the takes');

	$import = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
	pg_assert_same(1, substr_count($import, 'pg_stock_oversold_warn('), 'marketplace import: once an order');
	pg_assert_true(strpos($import, 'mp_order_take_stock($matched,') < strpos($import, 'pg_stock_oversold_warn('), 'after the take');

	$warn = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/stock_sales.php');
	$warn = substr($warn, (int) strpos($warn, 'function pg_stock_oversold_warn('));
	pg_assert_same(1, substr_count(substr($warn, 0, (int) strpos($warn, "\n}\n")), 'create_notification(array('), 'one bell line, not one a product');
}

function test_stock_oversold_line_note_only_below_the_quantity()
{
	pg_assert_same(true, pg_stock_taken_short(0, 1), 'none taken');
	pg_assert_same(true, pg_stock_taken_short('1', '3'), 'as the database gives it');
	pg_assert_same(false, pg_stock_taken_short(3, 3), 'all taken');
	pg_assert_same(false, pg_stock_taken_short(null, 3), 'not recorded');
	pg_assert_same(false, pg_stock_taken_short('', 3), 'not recorded, empty');
	pg_assert_same(false, pg_stock_taken_short(0, 3, false), 'untracked product: its 0 is not short');
	pg_assert_same(false, pg_stock_taken_short('0', 3, '0'), 'untracked, as the database gives it');
	pg_assert_same(true, pg_stock_taken_short(0, 3, '1'), 'tracked product');
}

function test_stock_oversold_bell_line()
{
	$notifications = stock_oversold_test_source('includes/notifications.php');
	$core = stock_oversold_test_source('includes/fn/core.php');
	$sales = stock_oversold_test_source('includes/fn/stock_sales.php');

	pg_assert_contains("(\$action == 'out_stock') || (\$action == 'oversold')", $notifications, 'reaches whoever the out_stock line reaches');
	pg_assert_contains("\$action == 'oversold'", $notifications, 'has its own words');
	pg_assert_contains("'Sold beyond stock #{var:1}'", $notifications, 'short title with the order number');
	pg_assert_contains("array('new_order', 'order_return', 'out_stock', 'oversold',", $notifications, 'a shop row');
	pg_assert_contains("'action'      => 'oversold'", $sales, 'one line per order');
	pg_assert_contains("'order_total' => pg_stock_oversold_counts(count(\$products), \$places)", $sales, 'the products counted on the line');
	pg_assert_contains("'oversold'      => array('order', 'order_id')", stock_oversold_test_source('includes/api/resources/account.php'), 'the API names the order');
	pg_assert_same(false, strpos($core, "(\$action == 'oversold')"), 'no device push: found when the panel is next opened, as out_stock');
}

function test_stock_oversold_every_taker_raises_it()
{
	$completion = stock_oversold_test_source('includes/fn/order_completion.php');
	$marketplace = stock_oversold_test_source('includes/api/outbound/orders.php');

	pg_assert_contains('pg_stock_oversold_warn($order_id, $actor', $completion, 'checkout and the counter sale, after their lines');
	pg_assert_contains("pg_stock_oversold_warn(\$order_id, 'system'", $marketplace, 'marketplace import');
}

function test_stock_oversold_order_screen_note()
{
	$view = stock_oversold_test_source('view_order.php');

	pg_assert_same(2, substr_count($view, 'pg_order_view_stock_taken_fact('), 'both line lists');
	pg_assert_same(3, substr_count($view, '$stock_taken_column'), 'set in one place, read by both queries');

	$fact = pg_order_view_stock_taken_fact(1, 3);
	pg_assert_contains(lang('Taken from stock'), $fact, 'the caption');
	pg_assert_contains(lang(array('string' => '{var:1} of {var:2}', 'vars' => array(1, 3))), $fact, 'a of b');
	pg_assert_same('', pg_order_view_stock_taken_fact(3, 3), 'all taken: no note');
	pg_assert_same('', pg_order_view_stock_taken_fact(null, 3), 'not recorded: no note');
	pg_assert_same('', pg_order_view_stock_taken_fact(1, 3, 1, 2), 'two refunded: nothing missing');
	pg_assert_contains(lang(array('string' => '{var:1} of {var:2}', 'vars' => array(1, 2))), pg_order_view_stock_taken_fact(1, 3, 1, 1), 'one refunded, one missing');
	pg_assert_same('', pg_order_view_stock_taken_fact(0, 3, '0'), 'untracked product: no note');
	pg_assert_true(pg_order_view_stock_taken_fact(0, 3, '1') !== '', 'tracked product with none taken: the note');
	pg_assert_same(2, substr_count($view, 'AS stock_tracked'), 'both queries read the tracking');
	pg_assert_same(2, substr_count($view, "\$order_item['stock_tracked'], \$order_units[(int) \$order_item_id]['refunded'] ?? 0)"), 'both line lists pass it, with the units refunded before sending');
	pg_assert_same(2, substr_count($view, "\$status != 'cancelled', \$order_units[(int) \$order_item_id]['refunded'] ?? 0)"), 'the contents of a set too');
	pg_assert_same(1, substr_count($view, 'pg_orders_units_to_send('), 'the units are read once for the whole order');
	pg_assert_true(strpos($view, '$order_units = pg_orders_units_to_send(') < strpos($view, 'if ($ship_to_exists == true) {'), 'also for lines without an address');
}

// Three units ordered of a product, or three sets with two of it in each:
// taken, put back and refunded by lines as the rows and the refunds keep
// them, and what the note says ('' for none).
function test_stock_oversold_note_asks_for_the_units_still_needed()
{
	$now = 1798000000;
	$cases = array(
		'refunded before it came in'                   => array(2, null, 1, ''),
		'refunded after it came in'                    => array(2, 1, 1, ''),
		'refunded after it came in, not put back'      => array(3, null, 1, ''),
		'one refunded before it came in and one after' => array(1, 1, 2, ''),
		'one refunded, a kept one still missing'       => array(1, null, 1, array(1, 2)),
		'one refunded, none came in'                   => array(0, null, 1, array(0, 2)),
		'nothing refunded, one missing'                => array(2, null, 0, array(2, 3)),
		'everything refunded'                          => array(0, null, 3, ''),
		'a restore could take one of three again'      => array(1, 2, 0, array(1, 3)),
	);
	$words = function (array $note) {
		return lang(array('string' => '{var:1} of {var:2}', 'vars' => $note));
	};

	foreach ($cases as $name => $case) {
		list($taken, $returned, $back, $note) = $case;
		$line = array('id' => 7, 'quantity' => 3, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0, 'refunded' => $back);
		$refunded = pg_units_to_send(array('type' => '', 'order_date' => $now - 86400), array($line), $now, 90)[7]['refunded'];
		pg_assert_same($back, $refunded, $name . ': none was sent');

		$fact = pg_order_view_stock_taken_fact((string) $taken, 3, '1', $refunded);
		pg_assert_same(($note === '') ? '' : h(lang('Taken from stock')) . ': ' . h($words($note)), $fact, $name);
		pg_assert_same('', pg_order_view_stock_taken_fact('0', 3, '0', $refunded), $name . ': no longer tracked');

		// The same units in sets, two in each; the second part has all.
		$parts = array(
			array('quantity' => 2, 'code' => 'LAMP', 'short_description' => '', 'stock_taken' => 2 * $taken, 'stock_returned' => $returned ? 2 * $returned : null, 'stock_tracked' => 1),
			array('quantity' => 1, 'code' => 'BOX', 'short_description' => '', 'stock_taken' => 3, 'stock_returned' => null, 'stock_tracked' => 1),
		);
		$short = ($note === '') ? '' : ' (' . h(lang('Taken from stock')) . ': ' . h($words(array(2 * $note[0], 2 * $note[1]))) . ')';
		pg_assert_same(h(lang('Contents')) . ': 6 × LAMP' . $short . ', 3 × BOX', pg_order_view_contents_fact($parts, 3, true, $refunded), $name . ': a part of a set');
	}

	// Units that were sent are no refund before sending: they are asked for.
	$line = array('id' => 7, 'quantity' => 3, 'shipped_quantity' => 3, 'show_shipped_quantity' => 1, 'refunded' => 1);
	pg_assert_same(0, pg_units_to_send(array('type' => '', 'order_date' => $now - 86400), array($line), $now, 90)[7]['refunded'], 'all were sent');
}

// db() hands back rows as arrays (one row, a list of rows, or ''), never a
// mysqli result: the oversold check walked it with mysqli_fetch_assoc(), a
// TypeError as soon as an order's line had taken stock, so every completed
// sale of a stock-tracked product (the site's checkout, a counter sale, a
// marketplace import) ended in "An unexpected error occurred." after its
// stock was taken, before its invoice and payment were written.
function test_stock_oversold_warn_reads_rows_it_can_walk()
{
	$source = stock_oversold_test_source('includes/fn/stock_sales.php');
	$from = strpos($source, 'function pg_stock_oversold_warn(');
	pg_assert_true($from !== false, 'pg_stock_oversold_warn() is in stock_sales.php');
	$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);

	pg_assert_false(strpos($body, 'mysqli_fetch_assoc(') !== false, 'no db() answer is walked as a mysqli result');
	pg_assert_contains('db_items(', $body, 'the lines are read with db_items()');
}
