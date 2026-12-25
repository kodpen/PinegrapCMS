<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of a quantity box (includes/fn/widgets_attrs.php): the
 * product page, the cart's rows and the order form's rows drew a bare number
 * box, of which a screen reader said only the number. A name the layout
 * gives is kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _qbn_product($html)
{
	return pg_sw_name_quantity_boxes($html, '/^quantity$/');
}

function _qbn_cart($html)
{
	return pg_sw_name_quantity_boxes($html, '/^quantities\[(\d+)\]$/', function ($ids) {
		return array_intersect_key(array(7 => 'Mug "Blue" & co', 8 => 'Tea', 9 => ' '), array_flip($ids));
	});
}

function test_quantity_box_product_page_is_named()
{
	pg_assert_same(
		'<div><input aria-label="Quantity" class="form-control" type="number" name="quantity" min="1" value="1"></div>',
		_qbn_product('<div><input class="form-control" type="number" name="quantity" min="1" value="1"></div>'),
		'a bare box is named'
	);
	pg_assert_same('<input aria-label="Quantity" type="number" name="quantity">',
		_qbn_product('<input type="number" aria-label="" name="quantity">'), 'a blank aria-label is replaced, not doubled');
}

function test_quantity_box_cart_rows_are_told_apart()
{
	$html = _qbn_cart('<p>ğ</p><input type="number" name="quantities[7]"><input type="number" name="quantities[8]"><input type="number" name="quantities[9]">');
	pg_assert_contains('aria-label="Quantity of Mug &quot;Blue&quot; &amp; co" type="number" name="quantities[7]"', $html, 'the product, escaped once');
	pg_assert_contains('aria-label="Quantity of Tea" type="number" name="quantities[8]"', $html, 'the second row');
	pg_assert_contains('aria-label="Quantity" type="number" name="quantities[9]"', $html, 'a product without a name');
}

function test_quantity_box_given_name_is_kept()
{
	$kept = array(
		'aria-label'        => '<input type="number" name="quantity" aria-label="How many">',
		'aria-labelledby'   => '<b id="t">Pieces</b><input type="number" name="quantity" aria-labelledby="t">',
		'title'             => "<input type='number' name='quantity' title='Pieces'>",
		'label before'      => '<label class="x" for="q">Pieces</label><input type="number" id="q" name="quantity">',
		'label after'       => '<input type="number" id="q" name="quantity"><label for="q">Pieces</label>',
		'wrapping label'    => '<label><span>Pieces</span> <input type="number" name="quantity"></label>',
		'label of a picture' => '<label for="q"><img src="a.png" alt="Pieces"></label><input type="number" id="q" name="quantity">',
	);
	foreach ($kept as $what => $html) pg_assert_same($html, _qbn_product($html), $what);
}

function test_quantity_box_label_that_names_nothing()
{
	$bare = array(
		'an empty label'       => '<label for="q"> &nbsp;<!-- x --></label><input type="number" id="q" name="quantity">',
		'another box\'s label' => '<label for="z">Size</label><input type="number" id="q" name="quantity">',
		'a closed label'       => '<label>Size <input name="size"></label><input type="number" name="quantity">',
		'the label\'s second'  => '<label>Size <input name="size"><input type="number" name="quantity"></label>',
	);
	foreach ($bare as $what => $html) pg_assert_contains('aria-label="Quantity"', _qbn_product($html), $what);
}

function test_quantity_box_other_markup_is_untouched()
{
	foreach (array(
		'',
		'<input type="hidden" name="quantity" value="1">',
		'<input type="checkbox" name="quantity" value="1">',
		'<input type="number" name="quantity_min">',
		'<script>var a = \'<input type="number" name="quantity">\';</script>',
		'<!-- <input type="number" name="quantity"> -->',
	) as $html) {
		pg_assert_same($html, _qbn_product($html), $html);
	}
	$asked = false;
	pg_sw_name_quantity_boxes('<input name="quantities[7]" aria-label="Pieces">', '/^quantities\[(\d+)\]$/', function () use (&$asked) {
		$asked = true;
		return array();
	});
	pg_assert_false($asked, 'the products are not read when every box has a name');
}

function test_quantity_box_order_form_row()
{
	$tree = function ($label) {
		$input = array('type' => 'semantic', 'props' => array('tag' => 'input', 'id' => 'q', 'cssClass' => '',
			'_attrs' => array(array('name' => 'type', 'value' => 'number'), array('name' => 'name', 'value' => 'product'))), 'children' => array());
		$for = array('type' => 'semantic', 'props' => array('tag' => 'label', 'text' => 'Pieces', 'cssClass' => '',
			'_attrs' => array(array('name' => 'for', 'value' => 'q'))), 'children' => array());
		return array('type' => 'root', 'props' => array(), 'children' => $label ? array($for, $input) : array($input));
	};
	$product = array('id' => 5, 'name' => 'T1', 'short_description' => 'Tea', 'full_description' => '', 'image_name' => '',
		'out_of_stock_message' => '', 'selection_type' => 'quantity', 'available' => true, 'default_quantity' => 1);
	pg_assert_contains('aria-label="Quantity of Tea"', pg_of_row_html($tree(false), $product, array(), true, '', 3), 'a bare box');
	pg_assert_true(strpos(pg_of_row_html($tree(true), $product, array(), true, '', 3), 'aria-label') === false, 'a labelled box');
}

// The widgets are named where every render passes, and the classic layouts'
// rows say their product.
function test_quantity_box_places()
{
	$designer = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_same(2, substr_count($designer, 'return pg_sw_name_quantity_boxes('), 'the product page and the cart');
	foreach (array('shopping_cart' => 2, 'express_order' => 2, 'order_form' => 1) as $file => $count) {
		$html = file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $file . '.php');
		pg_assert_same($count, substr_count($html, 'aria-label="<?=h(lang(\'Quantity\'))?>: <?=h($'), $file);
		pg_assert_same($count, substr_count($html, 'aria-label="<?=h(lang(\'Amount\'))?>: <?=h($'), $file . ', the amounts');
	}
	pg_assert_true(empty(_pg_st_cart_qty('x')['props']['_attrs']), 'the cart starter leaves the name to the site');
}

function test_quantity_box_older_order_form_and_catalog_detail()
{
	pg_assert_same('Quantity of Tea', pg_sw_quantity_label(' Tea '));
	pg_assert_same('Quantity', pg_sw_quantity_label(' '));
	pg_assert_same('Amount: Tea', pg_sw_amount_label('Tea'));
	pg_assert_same('Amount', pg_sw_amount_label());

	// The rows of the order form name their product; the single box takes
	// the "Qty" label in front of it.
	$form = file_get_contents(PG_FUNCTIONS_DIR . '/get_order_form.php');
	pg_assert_same(1, preg_match('/\'name\'=>\'product_\'[^\n]*default_quantity[^\n]*\'aria-label\'=>pg_sw_quantity_label\(/', $form), 'the row\'s quantity');
	pg_assert_same(1, preg_match('/\'name\'=>\'donation_\'[^\n]*\'aria-label\'=>pg_sw_amount_label\(/', $form), 'the donation');
	foreach (array('get_order_form.php', 'get_catalog_detail.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("<label for=\"quantity_' . \$page_id . '\">' . lang('Qty') . ':</label>", $source, $file . ', the label');
		pg_assert_contains("'name'=>'quantity', 'id'=>'quantity_' . \$page_id", $source, $file . ', the box');
	}
}

// The cart and express order system layouts print the same two boxes in table
// cells, with no label tied to them.
function test_quantity_box_older_cart_and_express_order()
{
	$words = "(trim((string)\$short_description) !== '') ? \$short_description : \$name";
	foreach (array('get_shopping_cart.php', 'get_express_order.php') as $file) {
		$code = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		foreach (array('quantity' => 'pg_sw_quantity_label', 'donations' => 'pg_sw_amount_label') as $field => $helper) {
			$found = preg_match_all('/<input[^>]*name="' . $field . '\[.*$/m', $code, $m);
			pg_assert_same(1, $found, $file . ' prints one ' . $field . ' box');
			pg_assert_true(strpos($m[0][0], 'aria-label="\' . h(' . $helper . '(' . $words . ')) . \'"') !== false, $file . ' names its ' . $field . ' box after the product');
		}
	}
}
