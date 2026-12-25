<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Reference column of the stock history: what an accounting
 * move came from in words (pg_stock_move_ref_cell(), includes/fn/stock_moves.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');

function test_stock_move_ref_names_its_source()
{
	$refs = array(
		'erp_count:12' => array('text' => 'Stock count: Year <end>', 'url' => 'erp_stock_count.php?id=12'),
		'erp:40' => array('text' => 'Invoice', 'url' => ''),
	);

	$cell = pg_stock_move_ref_cell('erp_count:12', $refs);
	pg_assert_contains('href="erp_stock_count.php?id=12"', $cell, 'the count opens');
	pg_assert_contains('Stock count: Year &lt;end&gt;', $cell, 'its title, escaped');
	pg_assert_same('Invoice', pg_stock_move_ref_cell('erp:40', $refs), 'no link without the right to the ERP');
	pg_assert_same('1001', pg_stock_move_ref_cell('1001', $refs), 'an order number stays');
	pg_assert_same('erp:41', pg_stock_move_ref_cell('erp:41', $refs), 'a source that is gone keeps its mark');
}

function test_stock_move_ref_ids()
{
	$ids = pg_stock_move_ref_ids(array('erp_count:12', 'erp:40', '1001', 'erp:x', 'erp_count:12', 'T5-1-2-3', ''));
	pg_assert_same(array('counts' => array(12), 'moves' => array(40)), $ids, 'only the ERP marks, each once');
}
