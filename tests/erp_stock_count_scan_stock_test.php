<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock a count's line keeps at its last scan
 * (erp_stock_count_items.scan_stock, includes/erp/stock_counts.php): the
 * apply keeps the sales and purchases booked after the scan, and a line with
 * no stock kept sets the counted figure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');

// counted + (stock now - stock at the scan); NULL kept sets the count.
function test_erp_stock_count_target()
{
	pg_assert_same(10, erp_stock_count_target(10, 10, 10), 'no movement');
	pg_assert_same(12, erp_stock_count_target(12, 10, 10), 'shelf difference only');
	pg_assert_same(7, erp_stock_count_target(10, 10, 7), 'three sold after the scan');
	pg_assert_same(10, erp_stock_count_target(12, 10, 8), 'shelf difference and a sale');
	pg_assert_same(15, erp_stock_count_target(10, 10, 15), 'five received after the scan');
	pg_assert_same(10, erp_stock_count_target(10, null, 7), 'nothing kept sets the count');
	pg_assert_same(4, erp_stock_count_target(4, 0, 0), 'stock of 0 at the scan is kept, not unknown');
	pg_assert_same(6, erp_stock_count_target(4, 0, 2), 'received on a stock of 0');
	pg_assert_same(0, erp_stock_count_target(1, 5, 2), 'below zero stops at 0, as a sale does');
}

// The figure kept at the scan is the shelf's: the stock and the units orders
// waiting to be sent hold. Ten on the shelf, three of them held, stock 7.
function test_erp_stock_count_keeps_the_units_of_waiting_orders()
{
	$kept = 7 + 3;

	pg_assert_same(7, erp_stock_count_target(10, $kept, 7), 'the held units do not turn sellable');
	pg_assert_same(6, erp_stock_count_target(10, $kept, 6), 'an order placed after the scan is taken off once');
	pg_assert_same(10, erp_stock_count_target(10, $kept, 10), 'a held order cancelled before the apply gives its units back');
	pg_assert_same(7, erp_stock_count_target(10, $kept, 7), 'one sent before the apply moves no stock');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');

	foreach (array('erp_stock_count_add' => 'erp_stock_count_product_name', 'erp_stock_count_save' => 'erp_stock_count_changed_values') as $function => $next) {
		$from = (int) strpos($source, 'function ' . $function . '(');
		$body = substr($source, $from, (int) strpos($source, 'function ' . $next . '(') - $from);
		pg_assert_contains('pg_stock_count_held', $body, $function . '() keeps them');
		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php')", $body, $function . '() loads their module, which no other door of the count does');
	}

	pg_assert_contains('Count the pieces of orders waiting to be sent or for their payment too', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock_count.php'), 'the screen says to count them');
}

// Units that orders hold did not go out after the scan; the two kinds of
// order are named apart.
function test_erp_stock_count_line_note_names_waiting_orders()
{
	$sending = array('sending' => 3, 'paying' => 0);
	pg_assert_same('10 counted (3 for orders waiting to be sent), stock becomes 7', erp_stock_count_line_note(10, 10, 7, $sending), 'held units only');
	pg_assert_same('10 counted (3 for orders waiting to be sent), 2 went out after the scan, stock becomes 5', erp_stock_count_line_note(10, 10, 5, $sending), 'and two gone');
	pg_assert_same('10 counted (3 for orders waiting to be sent), 5 came in after the scan, stock becomes 12', erp_stock_count_line_note(10, 10, 12, $sending), 'and five received');
	pg_assert_same('10 counted (4 for orders waiting for their payment), stock becomes 6', erp_stock_count_line_note(10, 10, 6, array('sending' => 0, 'paying' => 4)), 'an unpaid order');
	pg_assert_same('10 counted (3 for orders waiting to be sent, 2 for orders waiting for their payment), stock becomes 5', erp_stock_count_line_note(10, 10, 5, array('sending' => 3, 'paying' => 2)), 'both kinds');
	pg_assert_same('10 counted, 3 went out after the scan, stock becomes 7', erp_stock_count_line_note(10, 10, 7, array('sending' => 0, 'paying' => 0)), 'the held order was sent');
	pg_assert_same('', erp_stock_count_line_note(10, 7, 7, $sending), 'a line whose stock did not move says nothing');
}

// The line's note says what the apply will do when the stock moved, and
// that a line with nothing kept sets the counted figure.
function test_erp_stock_count_line_note()
{
	pg_assert_same('', erp_stock_count_line_note(10, 10, 10), 'no movement, no note');
	pg_assert_same('', erp_stock_count_line_note(12, 10, 10), 'a shelf difference alone has no note');
	pg_assert_true(strpos(erp_stock_count_line_note(12, 10, 8), '2') !== false, 'names the two that went out');
	pg_assert_true(strpos(erp_stock_count_line_note(12, 10, 8), '10') !== false, 'names the stock it becomes');
	pg_assert_true(strpos(erp_stock_count_line_note(10, 10, 15), '15') !== false, 'a purchase names the stock it becomes');
	pg_assert_true(erp_stock_count_line_note(10, null, 7) !== '', 'nothing kept is said');
	pg_assert_true(erp_stock_count_line_note(10, 10, 13) !== erp_stock_count_line_note(10, 10, 7), 'in and out read differently');
}

// An applied line whose stock is not the counted figure says why: stock 7,
// counted 10 and no difference read as a mistake a year later.
function test_erp_stock_count_applied_line_explains_its_stock()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php');

	pg_assert_same('', erp_stock_count_applied_note(10, 10), 'the counted figure needs no word');
	pg_assert_contains('The stock became 7', erp_stock_count_applied_note(10, 7), 'names the stock it became');
}
