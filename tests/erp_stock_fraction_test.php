<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the ERP says of a document that moves a fraction of a unit
 * (includes/erp/stock.php): the stock counts whole units, so 24.35 kg bought
 * or 1.62 kg sold leaves it as it was, and the document's page says so with
 * the reason and what to do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');

function pg_test_erp_stock_fraction_move($product_id, $quantity, array $more = array())
{
	return array_merge(array('id' => 1, 'product_id' => $product_id, 'product_name' => 'Cheese <b>', 'product_sku' => 'CH-KG',
		'inventory' => 1, 'quantity' => $quantity, 'direction' => 'in', 'stock_wanted' => 0, 'stock_applied' => 0), $more);
}

function test_erp_stock_fraction_rows_name_the_tracked_products_not_counted()
{
	$rows = erp_stock_fraction_rows(array(
		pg_test_erp_stock_fraction_move(5, '24.3500'),
		pg_test_erp_stock_fraction_move(5, '1.6200'),
		pg_test_erp_stock_fraction_move(6, '2.0000', array('stock_wanted' => 1)),
		pg_test_erp_stock_fraction_move(7, '0.3850', array('inventory' => 0)),
		pg_test_erp_stock_fraction_move(8, '3.0000'),
		pg_test_erp_stock_fraction_move(9, '0.3850', array('product_name' => '')),
	));

	pg_assert_same(array(5, 9), array_keys($rows), 'an untracked product and whole units are left out');
	pg_assert_same(25.97, $rows[5]['quantity'], 'the lines of one product are added up');
	pg_assert_same('CH-KG', $rows[9]['name'], 'a product without a name goes by its code');
}

function test_erp_stock_fraction_texts_say_why_and_what_to_do()
{
	$texts = erp_stock_fraction_texts(array(5 => array('name' => 'Cheese <b>', 'quantity' => 24.35)), 'erp_stock_counts.php');

	pg_assert_same(2, count($texts), 'a line for the product, then what to do');
	pg_assert_contains('Cheese &lt;b&gt;', $texts[0]);
	pg_assert_contains(erp_quantity_text(24.35), $texts[0]);
	pg_assert_contains('whole units', $texts[0], 'the reason');
	pg_assert_contains('href="erp_stock_counts.php"', $texts[1], 'the way to correct it');
	pg_assert_same(array(), erp_stock_fraction_texts(array(), 'x'), 'nothing to say of whole units');
}

function test_erp_stock_effect_text_gives_the_reason_of_a_fraction()
{
	pg_assert_contains('counted in whole units', erp_stock_effect_text(pg_test_erp_stock_fraction_move(5, '24.3500')));
	pg_assert_true(strpos(erp_stock_effect_text(pg_test_erp_stock_fraction_move(5, '24.0000')), 'whole units') === false, 'a whole quantity has another reason');
	pg_assert_true(strpos(erp_stock_effect_text(pg_test_erp_stock_fraction_move(5, '0.3850', array('inventory' => 0))), 'whole units') === false, 'a product without stock');
}

function test_erp_stock_fraction_is_said_where_a_document_is_issued()
{
	foreach (array('add_erp_manual_invoice.php', 'edit_erp_invoice_draft.php', 'add_erp_return.php') as $screen) {
		pg_assert_contains('erp_stock_fraction_warnings(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}
