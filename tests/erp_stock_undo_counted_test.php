<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ERP moves that undo another one (includes/erp/stock.php): a
 * cancelled sales invoice, or a return of its line, gives the stock back the
 * pieces the sale really took, not the pieces the invoice names. With the
 * goods at another stock location, or fewer pieces in stock than the invoice
 * names, the sale took fewer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');

function test_erp_stock_undo_gives_back_what_the_sale_took()
{
	pg_assert_same(0, erp_stock_undo_delta(3, array(0)), 'the location held none: a cancel gives none');
	pg_assert_same(1, erp_stock_undo_delta(3, array(-1)), 'one piece left, one comes back');
	pg_assert_same(3, erp_stock_undo_delta(3, array(-3)), 'the whole sale comes back');
}

function test_erp_stock_undo_counts_the_returns_before_it()
{
	// Sold 3, took 2; a return of 1 came back, so one piece is still out.
	pg_assert_same(1, erp_stock_undo_delta(2, array(-2, 1)), 'only the piece still out');
	pg_assert_same(0, erp_stock_undo_delta(1, array(-2, 1, 1)), 'nothing is out any more');
	pg_assert_same(1, erp_stock_undo_delta(1, array(-2, 1, 1, -1)), 'a cancelled return is out again');
}

function test_erp_stock_undo_takes_out_what_came_in()
{
	pg_assert_same(-1, erp_stock_undo_delta(-3, array(1)), 'a cancelled return takes what the return gave');
	pg_assert_same(0, erp_stock_undo_delta(-3, array(0)), 'nothing came in');
	pg_assert_same(-3, erp_stock_undo_delta(-3, array(3)), 'a cancelled purchase goes out whole');
}

function test_erp_stock_undo_leaves_what_is_not_known()
{
	pg_assert_same(3, erp_stock_undo_delta(3, array()), 'a move that undoes nothing');
	pg_assert_same(3, erp_stock_undo_delta(3, array(null)), 'a site without locations keeps no figure');
	pg_assert_same(-3, erp_stock_undo_delta(-3, array(0, null)), 'one unknown makes the sum unknown');
}

// A site without stock locations: the move itself keeps what it changed.
function test_erp_stock_undo_reads_the_figure_on_the_move()
{
	$move = array('id' => 5, 'product_id' => 9, 'stock_applied' => '1', 'created_at' => '1');

	pg_assert_same(-1, erp_stock_move_counted($move + array('stock_changed' => '-1')), 'one piece was there, one left');
	pg_assert_same(0, erp_stock_move_counted($move + array('stock_changed' => '0')), 'none was there');
	pg_assert_same(null, erp_stock_move_counted($move + array('stock_changed' => null)), 'a move from before the column');
	pg_assert_same(null, erp_stock_move_counted($move), 'no column');
	pg_assert_same(0, erp_stock_move_counted(array('stock_applied' => '2', 'stock_changed' => null) + $move), 'not counted when it was applied');
	pg_assert_same(null, erp_stock_move_counted(array('stock_applied' => '0', 'stock_changed' => null) + $move), 'not applied yet');

	// Stock 1, a sale of 3, its cancellation.
	pg_assert_same(1, erp_stock_undo_delta(3, array(erp_stock_move_counted($move + array('stock_changed' => '-1')))), 'one piece comes back');
	pg_assert_same(3, erp_stock_undo_delta(3, array(erp_stock_move_counted($move))), 'without the figure the whole quantity, as before');
}

// Only where the column is there; without it nothing is read or written.
function test_erp_stock_undo_asks_for_the_column()
{
	foreach (array('erp_stock_undone_counts', 'erp_stock_apply_pending') as $function) {
		$body = pg_test_function_source($function);
		pg_assert_contains("pg_schema_has('erp_stock_moves', 'stock_changed')", $body, $function);
	}

	pg_assert_same(array(), array_filter(explode("\n", pg_test_function_source('erp_stock_apply_pending')), function ($line) {
		return (strpos($line, 'SELECT') !== false) && (strpos($line, 'stock_changed') !== false);
	}), 'the pending moves are read without it');
}

function test_erp_stock_undo_is_used_by_the_apply()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	$apply = substr($source, (int) strpos($source, 'function erp_stock_apply_pending('));
	$limit = strpos($apply, 'erp_stock_undo_delta($delta, erp_stock_undone_counts($move))');

	pg_assert_true($limit !== false, 'the apply limits an undoing move');
	pg_assert_true($limit < strpos($apply, 'pg_stock_total_write('), 'before the count is written');
	pg_assert_true(strpos($apply, 'SELECT id, product_id, line_id, kind, direction, quantity, reverses_id FROM erp_stock_moves') !== false, 'with the columns it reads');
}
