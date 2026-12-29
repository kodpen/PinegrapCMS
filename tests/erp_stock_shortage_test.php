<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a return or a cancel says when the stock no longer held all
 * the pieces it takes out (includes/erp/stock.php): the pieces missing and
 * the pieces taken, per product, and where the stock is corrected.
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

function test_erp_stock_shortage_is_what_the_stock_did_not_give()
{
	$moves = array(
		array('id' => 1, 'product_id' => 5, 'product_name' => 'Mug', 'product_sku' => 'M1'),
		array('id' => 2, 'product_id' => 6, 'product_name' => '', 'product_sku' => 'P1'),
	);

	$short = erp_stock_shortage_rows($moves, array(
		1 => array('asked' => -10, 'changed' => -7),
		2 => array('asked' => -4, 'changed' => -4),
	));

	pg_assert_same(array(5 => array('name' => 'Mug', 'asked' => 10, 'taken' => 7)), $short, 'only the product that fell short');
}

function test_erp_stock_shortage_adds_up_the_lines_of_a_product()
{
	$moves = array(
		array('id' => 1, 'product_id' => 5, 'product_name' => '', 'product_sku' => 'M1'),
		array('id' => 2, 'product_id' => 5, 'product_name' => '', 'product_sku' => 'M1'),
	);

	pg_assert_same(array(5 => array('name' => 'M1', 'asked' => 10, 'taken' => 7)), erp_stock_shortage_rows($moves, array(
		1 => array('asked' => -6, 'changed' => -6),
		2 => array('asked' => -4, 'changed' => -1),
	)), 'two lines are one product, named by its code when it has no name');
}

function test_erp_stock_shortage_is_about_goods_going_out()
{
	$moves = array(
		array('id' => 1, 'product_id' => 5, 'product_name' => 'Mug', 'product_sku' => 'M1'),
		array('id' => 2, 'product_id' => 6, 'product_name' => 'Cup', 'product_sku' => 'C1'),
	);

	pg_assert_same(array(), erp_stock_shortage_rows($moves, array(1 => array('asked' => 3, 'changed' => 3))),
		'goods coming in are never short, and a move not applied by this request says nothing');
}

function test_erp_stock_changed_keeps_what_a_move_did()
{
	pg_assert_same(array(), erp_stock_changed(array(901)), 'nothing is known of a move not applied here');
	erp_stock_changed_note(901, -10, -7);
	pg_assert_same(array(901 => array('asked' => -10, 'changed' => -7)), erp_stock_changed(array(901, 902)), 'asked and changed');
}

function test_erp_stock_shortage_texts_name_the_product_and_the_place()
{
	$short = array(5 => array('name' => 'Mug <b>', 'asked' => 10, 'taken' => 7));

	$plain = erp_stock_shortage_texts($short, '', 'erp_stock_counts.php');
	pg_assert_same(2, count($plain), 'a line for the product, then what to do');
	pg_assert_contains('Mug &lt;b&gt;: 3 of 10 pieces were already sold, 7 were taken from the stock.', $plain[0]);
	pg_assert_contains('href="erp_stock_counts.php"', $plain[1], 'the way to correct it');

	$place = erp_stock_shortage_texts($short, 'Depo & 1', 'erp_stock_counts.php');
	pg_assert_contains('3 of 10 pieces were no longer at Depo &amp; 1, 7 were taken from the stock there.', $place[0],
		'the missing pieces may stand at another location');

	pg_assert_same(array(), erp_stock_shortage_texts(array(), '', 'x'), 'nothing short, nothing said');
}

function test_erp_stock_shortage_is_noted_by_the_apply_and_said_by_the_screens()
{
	$stock = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	$apply = substr($stock, (int) strpos($stock, 'function erp_stock_apply_pending('));
	$apply = substr($apply, 0, (int) strpos($apply, "\n}\n"));

	pg_assert_contains('erp_stock_changed_note((int) $move[\'id\'], $delta,', $apply, 'the apply notes each move');

	$return = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php');
	pg_assert_contains('erp_stock_shortage_warnings((int) $result[\'invoice_id\'])', $return, 'the return screen says it');

	$invoice = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	$cancel = substr($invoice, (int) strpos($invoice, '$result = erp_invoice_cancel('), 900);
	pg_assert_contains('erp_stock_shortage_warnings($invoice_id)', $cancel, 'the cancel says it');
}

function test_erp_stock_sale_short_leaves_out_back_orders()
{
	$moves = array(
		array('id' => 1, 'product_id' => 5, 'product_name' => 'Used camera', 'product_sku' => 'CAM-1', 'backorder' => '0'),
		array('id' => 2, 'product_id' => 6, 'product_name' => 'Mug', 'product_sku' => 'M1', 'backorder' => '1'),
	);

	pg_assert_same(array(5 => array('name' => 'Used camera', 'asked' => 1, 'taken' => 0)), erp_stock_sale_short_rows($moves, array(
		1 => array('asked' => -1, 'changed' => 0),
		2 => array('asked' => -3, 'changed' => 0),
	)), 'the camera was sold elsewhere; a product on back order is sold past its stock on purpose');
}

function test_erp_stock_draft_short_adds_up_the_lines()
{
	$line = array('product_id' => '5', 'product_name' => 'Used camera', 'product_sku' => 'CAM-1', 'quantity' => '1.0000', 'inventory' => '1', 'inventory_quantity' => '1', 'backorder' => '0', 'bundle' => '0');

	pg_assert_same(array(), erp_stock_draft_short_rows(array($line)), 'the one piece is there');
	pg_assert_same(array(5 => array('name' => 'Used camera', 'asked' => 2, 'taken' => 1)), erp_stock_draft_short_rows(array($line, $line)), 'two lines of one piece');
	pg_assert_same(array(5 => array('name' => 'Used camera', 'asked' => 1, 'taken' => 0)), erp_stock_draft_short_rows(array(array('inventory_quantity' => '0') + $line)), 'sold meanwhile');

	foreach (array(array('inventory' => '0'), array('backorder' => '1'), array('bundle' => '1'), array('quantity' => '0.5000'), array('product_id' => '0')) as $other) {
		pg_assert_same(array(), erp_stock_draft_short_rows(array($other + array('inventory_quantity' => '0') + $line)), 'no warning: ' . key($other));
	}
}

// A set is sold out of its parts: the draft counts what issuing it would move.
function test_erp_stock_draft_short_counts_the_parts_of_a_set()
{
	$machine = array('product_id' => '5', 'product_name' => 'Washing machine', 'product_sku' => 'WM', 'inventory' => '1', 'inventory_quantity' => '1', 'backorder' => '0');
	$single = $machine + array('quantity' => '1.0000', 'bundle' => '0');
	$set = array('product_id' => '9', 'product_name' => 'Machine installed', 'product_sku' => 'SET', 'quantity' => '2.0000', 'inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '0', 'bundle' => '1');
	$contents = array(9 => array(
		array('product_id' => '5', 'short_description' => 'Washing machine', 'name' => 'WM', 'quantity' => '1', 'inventory' => '1', 'inventory_quantity' => '1', 'backorder' => '0'),
		array('product_id' => '6', 'short_description' => 'Installation', 'name' => 'INST', 'quantity' => '1', 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0'),
	));

	pg_assert_same(
		array(5 => array('name' => 'Washing machine', 'asked' => 3, 'taken' => 1)),
		erp_stock_draft_short_rows(erp_stock_draft_part_lines(array($single, $set), $contents)),
		'one machine alone and two in sets, one in the stock; the installation is no stock'
	);
	pg_assert_same(
		array(),
		erp_stock_draft_short_rows(erp_stock_draft_part_lines(array(array('quantity' => '1.0000') + $set), $contents)),
		'the one machine is there: the set\'s own figure is not asked'
	);
	pg_assert_same(array($single), erp_stock_draft_part_lines(array($single, $set), array(9 => array())), 'a set with no contents moves nothing');
}

function test_erp_stock_sale_short_texts()
{
	$rows = array(5 => array('name' => 'Camera <M6>', 'asked' => 1, 'taken' => 0));

	pg_assert_same(array(), erp_stock_sale_short_texts(array(), '', 'erp_stock_counts.php', 'make_undone'), 'nothing was short');

	$issued = erp_stock_sale_short_texts($rows, '', 'erp_stock_counts.php', 'make_undone');
	pg_assert_same(2, count($issued), 'a line for the product, then what is left to do');
	pg_assert_contains('Camera &lt;M6&gt;', $issued[0], 'the name is escaped');
	pg_assert_contains('href="erp_stock_counts.php"', $issued[1], 'where the stock is corrected');

	$draft = erp_stock_sale_short_texts($rows, 'Shop', 'erp_stock_counts.php', false);
	pg_assert_same(3, count($draft), 'with stock locations the place counted is named');
	pg_assert_contains('Shop', $draft[1], 'the location');
}

function test_erp_stock_sale_short_is_said_where_an_invoice_is_issued()
{
	foreach (array('add_erp_manual_invoice.php', 'edit_erp_invoice_draft.php') as $screen) {
		pg_assert_contains('erp_stock_sale_short_warnings(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}

	pg_assert_contains('erp_stock_draft_short_warnings($invoice)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice_draft.php'), 'the draft says it before it is issued');
}

function test_erp_stock_shortage_of_a_make_undone_names_the_next_make()
{
	$rows = array(5 => array('name' => 'Bar', 'asked' => 94, 'taken' => 64));
	$texts = erp_stock_shortage_texts($rows, '', 'erp_stock_counts.php', 'make_undone');

	pg_assert_same(2, count($texts));
	pg_assert_same(erp_stock_shortage_texts($rows, '', 'erp_stock_counts.php')[0], $texts[0], 'the pieces missing are said in the same words');
	pg_assert_contains(h(lang('If you enter this make again, the stock will be too high by the missing pieces. Correct it with a stock count.')), $texts[1]);
	pg_assert_contains('href="erp_stock_counts.php"', $texts[1]);
}

function test_erp_make_undone_says_which_made_goods_were_gone()
{
	$source = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	$undo = substr($source('includes/erp/makes.php'), strpos($source('includes/erp/makes.php'), 'function erp_make_undo('));
	pg_assert_contains("\$undone['short'] = erp_stock_shortage_rows(", $undo, 'the undo answers what the stock did not give');
	pg_assert_contains("erp_stock_shortage_texts(\$undone['short'], \$place, 'erp_stock_counts.php', 'make_undone')", $source('erp_make.php'), 'and the screen says it');
}

function test_erp_stock_shortage_of_a_make_saved_asks_for_a_count()
{
	$rows = array(5 => array('name' => 'Trial sugar', 'asked' => 7, 'taken' => 2));
	$texts = erp_stock_shortage_texts($rows, '', 'erp_stock_counts.php', 'make_saved');

	pg_assert_same(2, count($texts));
	pg_assert_same(erp_stock_shortage_texts($rows, '', 'erp_stock_counts.php')[0], $texts[0], 'the pieces missing are said in the same words');
	pg_assert_contains(h(lang('The make keeps the quantities you entered. Count these goods and correct their stock with a stock count.')), $texts[1]);
	pg_assert_false(strpos($texts[1], h(lang('If you enter these goods again on a new invoice, the stock will be too high by the missing pieces. Correct it with a stock count.'))), 'no invoice is to be entered again');
	pg_assert_contains('href="erp_stock_counts.php"', $texts[1]);
	pg_assert_contains("erp_stock_shortage_texts(\$saved['short'], \$place, 'erp_stock_counts.php', 'make_saved')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_make.php'), 'the screen says it of a make just saved');
}
