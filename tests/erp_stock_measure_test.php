<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an ERP document says of its lines in a unit of measure
 * (includes/erp/stock_measure.php): 240 square metres take 240 from a stock
 * that may count boxes, and the document names the line, the figure and what
 * the stock holds, on every door that issues, returns or cancels one.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');

function _erp_stock_measure_move($quantity, $unit_code, array $more = array())
{
	return array_merge(array('product_id' => 5, 'line_product_id' => 5, 'product_name' => 'Tile <b>', 'product_sku' => 'TL-60', 'line_description' => 'Tile',
		'kind' => 'sale', 'direction' => 'out', 'quantity' => $quantity, 'line_quantity' => $quantity, 'unit_code' => $unit_code,
		'stock_changed' => (string) -(int) $quantity, 'inventory_quantity' => '60'), $more);
}

function test_erp_stock_measure_rows_name_the_lines_in_a_measure()
{
	$rows = erp_stock_measure_rows(array(
		_erp_stock_measure_move('200.0000', 'MTK'),
		_erp_stock_measure_move('40.0000', 'mtk'),
		_erp_stock_measure_move('3.0000', 'C62'),
		_erp_stock_measure_move('2.0000', 'BX'),
		_erp_stock_measure_move('2.0000', ''),
		_erp_stock_measure_move('3.0000', 'DAY', array('product_id' => 6, 'line_product_id' => 6, 'product_name' => '', 'inventory_quantity' => '1')),
	));

	pg_assert_same(2, count($rows), 'pieces, boxes and a line without a unit are counted as they stand');
	pg_assert_same(array(240.0, -240, 60), array($rows[0]['quantity'], $rows[0]['changed'], $rows[0]['stock']), 'the lines of one product are added up');
	pg_assert_same(array('TL-60', 'DAY', -3), array($rows[1]['name'], $rows[1]['unit_code'], $rows[1]['changed']), 'three days took three machines');
}

function test_erp_stock_measure_rows_say_what_the_stock_really_did()
{
	$short = erp_stock_measure_rows(array(_erp_stock_measure_move('240.0000', 'MTK', array('stock_changed' => '-60', 'inventory_quantity' => '0'))));
	pg_assert_same(-60, $short[0]['changed'], 'the stock gave 60, as the shortage says');
	pg_assert_same(array(), erp_stock_measure_rows(array(_erp_stock_measure_move('240.0000', 'MTK', array('stock_changed' => '0')))), 'a stock that did not move is not named');

	$bought = erp_stock_measure_rows(array(_erp_stock_measure_move('222.0000', 'MTK', array('kind' => 'purchase', 'direction' => 'in', 'stock_changed' => null))));
	pg_assert_same(222, $bought[0]['changed'], 'without the kept figure the move\'s own');
}

function test_erp_stock_measure_rows_of_a_cancelled_document()
{
	$sale = _erp_stock_measure_move('240.0000', 'MTK', array('inventory_quantity' => '300'));
	$rows = erp_stock_measure_rows(array($sale, array_merge($sale, array('kind' => 'cancel', 'direction' => 'in', 'stock_changed' => '240'))));

	pg_assert_same(1, count($rows));
	pg_assert_same(array(240.0, 240), array($rows[0]['quantity'], $rows[0]['changed']), 'only what the cancel moved');
}

function test_erp_stock_measure_rows_of_a_bundle()
{
	$rows = erp_stock_measure_rows(array(_erp_stock_measure_move('6.0000', 'KGM', array('line_product_id' => 9, 'line_quantity' => '3.0000', 'line_description' => 'Gift set'))));

	pg_assert_same('Tile <b> (Gift set)', $rows[0]['name'], 'the part with the bundle on the line');
	pg_assert_same(array(3.0, -6), array($rows[0]['quantity'], $rows[0]['changed']));
}

function test_erp_stock_measure_html_is_one_notice()
{
	pg_assert_same('', erp_stock_measure_html(array(), 'x'));

	$rows = erp_stock_measure_rows(array(_erp_stock_measure_move('1240.0000', 'MTK')));
	$html = erp_stock_measure_html($rows, 'erp_stock_counts.php');
	pg_assert_contains('Tile &lt;b&gt;: ' . erp_quantity_text(1240) . ' ' . erp_waybill_unit_label('MTK'), $html);
	pg_assert_contains('−' . erp_quantity_text(1240), $html);
	pg_assert_contains('href="erp_stock_counts.php"', $html, 'the way to a stock count');

	$many = erp_stock_measure_html(array_fill(0, 12, $rows[0]), 'x');
	pg_assert_same(10, substr_count($many, 'Tile &lt;b&gt;'), 'a long document names the first ten');
	pg_assert_contains(h(lang(array('string' => 'And {var:1} more, listed on the Stock card.', 'vars' => '2'))), $many);
}

function test_erp_stock_measure_short_keeps_whole_sentences()
{
	$row = erp_stock_measure_rows(array(_erp_stock_measure_move('240.0000', 'MTK', array('product_name' => str_repeat('ç', 200)))))[0];

	pg_assert_same('', erp_stock_measure_short(array(), 254));
	pg_assert_same('', erp_stock_measure_short(array($row), 40), 'no room, no half sentence');

	$text = erp_stock_measure_short(array_fill(0, 9, $row), 254);
	pg_assert_true(($text !== '') && (mb_strlen($text) <= 254), 'it fits the column');
	pg_assert_contains(lang(array('string' => 'And {var:1} more, listed on the Stock card.', 'vars' => (string) (9 - substr_count($text, '…')))), $text, 'the rest is counted');
}

function test_erp_stock_measure_is_said_at_every_door_once()
{
	foreach (array('add_erp_manual_invoice.php', 'edit_erp_invoice_draft.php', 'add_erp_return.php', 'edit_erp_invoice.php') as $screen) {
		pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), 'erp_stock_measure_notice('), $screen);
	}

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_documents.php');
	pg_assert_same(3, substr_count($api, 'erp_stock_measure_api_warn('), 'issue, cancel and return over the API');
}

function test_erp_stock_measure_purchase_names_the_cost_of_one_in_stock()
{
	pg_assert_same(array(), erp_stock_measure_cost_texts(array()), 'no purchase in a measure, nothing to say');

	$row = array('product_name' => 'Larch board', 'product_sku' => 'LB-48', 'unit_code' => 'mtq', 'avg_cost' => '38000', 'avg_cost_fine' => '0');
	$texts = erp_stock_measure_cost_texts(array($row, $row, array('product_name' => ' ', 'unit_code' => 'KGM') + $row));

	pg_assert_same(3, count($texts), 'a product in one unit once, then what is left to do');
	pg_assert_contains('Larch board: ', $texts[0]);
	pg_assert_contains(erp_stock_cost_text($row, 'avg_cost'), $texts[0], 'the cost one in stock has now');
	pg_assert_contains(erp_waybill_unit_label('MTQ'), $texts[0], 'and the unit its price was given for');
	pg_assert_contains('LB-48: ', $texts[1], 'a product without a name goes by its code');

	$many = array();
	for ($i = 1; $i <= 12; $i++) {
		$many[] = array('product_name' => 'Board ' . $i) + $row;
	}
	$texts = erp_stock_measure_cost_texts($many);
	pg_assert_same(12, count($texts), 'ten products, how many more, what is left to do');
	pg_assert_contains(lang(array('string' => 'And {var:1} more, listed on the Stock card.', 'vars' => '2')), $texts[10]);
}
