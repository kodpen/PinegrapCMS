<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page of a sold-out product (catalog item view): when Add to
 * Cart is drawn disabled, which buttons that reaches, and the stock note's
 * fall-back to "Out of stock".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function sold_out_product_page_test_row($inventory, $quantity, $backorder = 0)
{
	return array('inventory' => $inventory, 'inventory_quantity' => $quantity, 'backorder' => $backorder);
}

// A product without a choice: only the tracked one with none left and no
// back order is sold out.
function test_sold_out_product_page_single_product()
{
	pg_assert_true(pg_civ_sold_out(sold_out_product_page_test_row(1, 0)), 'none left');
	pg_assert_true(pg_civ_sold_out(sold_out_product_page_test_row('1', '-2', '0')), 'oversold, string columns');
	pg_assert_false(pg_civ_sold_out(sold_out_product_page_test_row(1, 3)), 'in stock');
	pg_assert_false(pg_civ_sold_out(sold_out_product_page_test_row(0, 0)), 'stock not tracked');
	pg_assert_false(pg_civ_sold_out(sold_out_product_page_test_row(1, 0, 1)), 'back order');
	pg_assert_false(pg_civ_sold_out(null), 'no product');
}

// A choice the page offers keeps the button while one of its products can be
// bought; without a choice only the product shown counts.
function test_sold_out_product_page_variants()
{
	$out = sold_out_product_page_test_row(1, 0);
	$one = array(array('out_of_stock' => '1'), array('out_of_stock' => '0'));
	$all = array(array('out_of_stock' => '1'), array('out_of_stock' => '1'));

	pg_assert_false(pg_civ_sold_out($out, $one, true), 'a variant is left to pick');
	pg_assert_true(pg_civ_sold_out($out, $all, true), 'every variant is out');
	pg_assert_true(pg_civ_sold_out($out, $one, false), 'the page offers no choice');
	pg_assert_false(pg_civ_sold_out(sold_out_product_page_test_row(1, 2), $one, true), 'the variant shown is in stock');
}

// The submit buttons of the add-to-cart form are disabled and keep the rest
// of their markup; every other button stays as it is.
function test_sold_out_product_page_submits_disabled()
{
	pg_assert_same(
		'<button disabled type="submit" class="btn w-100" data-pg-civ-action="add_to_cart">Add to Cart</button>',
		pg_civ_submits_disabled('<button type="submit" class="btn w-100" data-pg-civ-action="add_to_cart">Add to Cart</button>'),
		'the button'
	);
	pg_assert_same('<input disabled value="a > b" type=submit>', pg_civ_submits_disabled('<input value="a > b" type=submit>'), 'an input, a ">" in a value');

	$left = '<button type="submit" form="pg-stock-notify-1">Notify me</button>'
		. '<button type="button" class="btn">Favourite</button>'
		. '<button type="submit" disabled>Off</button>'
		. '<input type="number" name="quantity" value="1">'
		. '<p title="submit">type="submit"</p>';
	pg_assert_same($left, pg_civ_submits_disabled($left), 'another form, a plain button, one already disabled');

	pg_assert_same(
		'<button disabled type="submit" data-form="x" aria-disabled="false">Buy</button>',
		pg_civ_submits_disabled('<button type="submit" data-form="x" aria-disabled="false">Buy</button>'),
		'attributes that only end in form and disabled'
	);
}

// The note is the product's own message, else the label; nothing in stock.
function test_sold_out_product_page_note()
{
	pg_assert_same('Back <b>soon</b>.', pg_civ_stock_note(true, '<p>Back <b>soon</b>.</p>', 'Out of stock'), 'the message as typed');
	pg_assert_same('Out of stock', pg_civ_stock_note(true, '', 'Out of stock'), 'no message');
	pg_assert_same('Out of stock', pg_civ_stock_note(true, '<p>&nbsp;</p>', 'Out of stock'), 'an emptied editor');
	pg_assert_same('Out &amp; gone', pg_civ_stock_note(true, null, 'Out & gone'), 'the label is text');
	pg_assert_same('', pg_civ_stock_note(true, '', ''), 'back order: no label, no note');
	pg_assert_same('Back soon.', pg_civ_stock_note(true, '<p>Back soon.</p>', ''), 'back order keeps a message');
	pg_assert_same('', pg_civ_stock_note(false, '<p>Back soon.</p>', ''), 'in stock');
}

// The item view asks both.
function test_sold_out_product_page_item_view()
{
	$view = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	pg_assert_contains('$_civ_html = pg_civ_submits_disabled($_civ_html);', $view, 'at the draw');
	pg_assert_contains("'__out_of_stock_message' => pg_civ_stock_note(", $view, 'the note');
}
