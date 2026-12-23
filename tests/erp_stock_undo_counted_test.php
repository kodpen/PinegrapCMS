<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ERP moves that undo another one (includes/erp/stock.php): a
 * cancelled sales invoice, or a return of its line, gives the stock back the
 * pieces the sale really took, not the pieces the invoice names. With the
 * goods at another stock location the sale took fewer.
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

function test_erp_stock_undo_is_used_by_the_apply()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	$apply = substr($source, (int) strpos($source, 'function erp_stock_apply_pending('));
	$limit = strpos($apply, 'erp_stock_undo_delta($delta, erp_stock_undone_counts($move))');

	pg_assert_true($limit !== false, 'the apply limits an undoing move');
	pg_assert_true($limit < strpos($apply, 'pg_stock_total_write('), 'before the count is written');
	pg_assert_true(strpos($apply, 'SELECT id, product_id, line_id, kind, direction, quantity, reverses_id FROM erp_stock_moves') !== false, 'with the columns it reads');
}
