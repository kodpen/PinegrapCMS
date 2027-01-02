<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the amount box of a donation without a price on its product page
 * (includes/fn/product_donation_box.php): which products ask for an amount,
 * how the typed one is read and refused, what the box prints and where it
 * stands, the quantity box it takes the place of, what is kept of a refused
 * post, and that both product pages and catalog_detail.php use it. The
 * variant script switches the two boxes for the variant picked.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');
}

function product_page_donation_test_box($more = array())
{
	return pg_product_donation_box_html($more + array('id' => 'amount-7', 'value' => '', 'error' => false, 'symbol' => '&euro;', 'code' => ''));
}

function test_product_page_donation_asked()
{
	pg_assert_true(pg_product_donation_asked(array('id' => 31, 'selection_type' => 'donation', 'price' => '0')), 'no price');
	pg_assert_false(pg_product_donation_asked(array('id' => 31, 'selection_type' => 'donation', 'price' => '2000')), 'a fixed gift');
	pg_assert_false(pg_product_donation_asked(array('id' => 31, 'selection_type' => 'quantity', 'price' => '0')), 'a free product');
	pg_assert_false(pg_product_donation_asked(array('id' => 31, 'price' => 0)), 'no selection type read');
}

function test_product_page_donation_box_html()
{
	$box = product_page_donation_test_box(array('value' => '12,5"><b>', 'error' => true, 'code' => 'EUR'));
	pg_assert_contains('<label class="form-label" for="amount-7">', $box, 'named by its label');
	pg_assert_contains(' id="amount-7"', $box);
	pg_assert_contains(' name="donation_amount"', $box);
	pg_assert_contains(' value="12,5&quot;&gt;&lt;b&gt;"', $box, 'what was typed, escaped');
	pg_assert_contains(' aria-invalid="true"', $box);
	pg_assert_contains('>€</span>', $box, 'the symbol once decoded');
	pg_assert_contains('>EUR</span>', $box);
	pg_assert_false(strpos($box, 'data-pg-variant-flag'), 'not switched');

	$box = product_page_donation_test_box(array('switched' => true, 'hidden' => true));
	pg_assert_contains(' data-pg-variant-flag="amount_asked" hidden>', $box, 'switched and off');
	pg_assert_false(strpos($box, 'aria-invalid'), 'nothing wrong yet');
	pg_assert_contains(h(lang('Amount') . ': Another <amount>') . '</label>', product_page_donation_test_box(array('for' => 'Another <amount>')));
}

function test_product_page_donation_no_brackets()
{
	pg_assert_same('<li>Gift <span data-pg-bind="text:x"></span></li>', pg_product_donation_no_brackets('<li>Gift (<span data-pg-bind="text:x"></span>)</li>'));
	$html = '<li>Mug (<span>$4.00</span>)</li><p>run()</p>';
	pg_assert_same($html, pg_product_donation_no_brackets($html), 'a price and a text about code stay');
}

function test_product_page_donation_box_for()
{
	$gift = array('name' => 'Gift of 20', 'asked' => false);
	$open = array('name' => 'Another amount', 'asked' => true);
	pg_assert_same('Another amount', pg_product_donation_box_for(array(1 => $gift, 2 => $open)), 'beside a price');
	pg_assert_same('', pg_product_donation_box_for(array(2 => $open)), 'all of them ask');
	pg_assert_same('', pg_product_donation_box_for(array()), 'none');
}

function test_product_page_donation_place()
{
	$button = '/<button\b[^>]*\sdata-pg-civ-action="add_to_cart"/';
	$add = '<button type="submit" data-pg-civ-action="add_to_cart">Add</button>';

	pg_assert_same('<h1>Gift</h1><p>Text</p>[box]' . $add, pg_product_donation_place('<h1>Gift</h1><p>Text</p>' . $add, '[box]', $button), 'alone');
	pg_assert_same('<div><p>Text</p>[box]<div class="d-flex"><div class="col">' . $add . '</div></div></div>',
		pg_product_donation_place('<div><p>Text</p><div class="d-flex"><div class="col">' . $add . '</div></div></div>', '[box]', $button), 'above the row of the button');
	pg_assert_same('<div class="row"><ul><li>a</li></ul>[box]' . $add . '</div>',
		pg_product_donation_place('<div class="row"><ul><li>a</li></ul>' . $add . '</div>', '[box]', $button), 'below what the page says');
	pg_assert_same('<p>No button</p>', pg_product_donation_place('<p>No button</p>', '[box]', $button));

	$own = '<input type="text" name="donation_amount">' . $add;
	pg_assert_same($own, pg_product_donation_place($own, '[box]', $button), 'a layout with a box of its own');

	// The search form above is not the one that adds to the cart.
	$page = '<form action="/search"><button type="submit">Find</button></form><form action="/catalog_detail.php"><button type="submit">Add</button></form>';
	pg_assert_same(str_replace('<form action="/catalog_detail.php">', '<form action="/catalog_detail.php">[box]', $page),
		pg_product_donation_place($page, '[box]', '/<(?:button|input)\b[^>]*\stype=["\']?submit\b/i', strpos($page, '<form action="/catalog_detail')));
}

function test_product_page_donation_quantity_condition()
{
	$input = array('type' => 'element', 'props' => array('tag' => 'input', '_bindings' => array('value' => 'quantity')), 'children' => array());
	$label = array('type' => 'element', 'props' => array('tag' => 'label'), 'children' => array());
	$button = array('type' => 'element', 'props' => array('tag' => 'button', '_bindings' => array('action' => 'add_to_cart')), 'children' => array());
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'element', 'props' => array('tag' => 'div'), 'children' => array($label, $input)),
		$button,
	));
	pg_product_quantity_condition($tree);
	pg_assert_same('quantity_asked', $tree['children'][0]['props']['_bindings']['eo_visible_if'] ?? null, 'the box with its caption');
	pg_assert_false(isset($tree['children'][0]['children'][1]['props']['_bindings']['eo_visible_if']), 'once');
	pg_assert_false(isset($tree['children'][1]['props']['_bindings']['eo_visible_if']), 'never the button');

	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'element', 'props' => array('tag' => 'div'), 'children' => array($input, $button)),
	));
	pg_product_quantity_condition($tree);
	pg_assert_false(isset($tree['children'][0]['props']['_bindings']['eo_visible_if']), 'a row with the button stays');
	pg_assert_same('quantity_asked', $tree['children'][0]['children'][0]['props']['_bindings']['eo_visible_if'] ?? null);

	$tree['children'][0]['children'][0]['props']['_bindings']['eo_visible_if'] = 'in_stock';
	pg_product_quantity_condition($tree);
	pg_assert_same('in_stock', $tree['children'][0]['children'][0]['props']['_bindings']['eo_visible_if'], 'a condition of its own stays');
}

function test_product_page_donation_typed()
{
	$fields = array('product_id' => array('value' => '31'), 'donation_amount' => array('value' => 'abc', 'error' => true));
	pg_assert_same(array('value' => 'abc', 'error' => true), pg_product_donation_typed($fields, array('31', 29)));
	pg_assert_same(array('value' => '', 'error' => false), pg_product_donation_typed($fields, array(29)), 'typed for another product');
	pg_assert_same(array('value' => '', 'error' => false), pg_product_donation_typed(null, array(31)), 'nothing sent back');
	$fields['product_id']['value'] = array('31');
	pg_assert_same(array('value' => '', 'error' => false), pg_product_donation_typed($fields, array(31)), 'a value that is a list');
}

function test_product_page_donation_read()
{
	foreach (array('' => 'Please enter an amount.', 'abc' => 'Please enter an amount.', '0' => 'The amount must be greater than 0.', '-5' => 'The amount must be greater than 0.', '99999999999' => 'The amount is too large.') as $typed => $says) {
		pg_assert_same(lang($says), pg_product_donation_read((string) $typed, 31)[1], 'typed: ' . $typed);
	}

	pg_assert_same(lang('Please enter an amount.'), pg_product_donation_read(array('5'), 31)[1], 'a list');
	pg_assert_same(array(1250, ''), pg_product_donation_read('12.50', 31));
	pg_assert_same(array(1250, ''), pg_product_donation_read('12,50', 31), 'the comma as decimal sign');
}

// The post is refused before a line is written, and both pages draw the box.
function test_product_page_donation_wiring()
{
	$post = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/catalog_detail.php');
	$read = strpos($post, "pg_product_donation_read(\$liveform->get_field_value('donation_amount'), \$product_id)");
	pg_assert_true(($read !== false) && ($read < strpos($post, "\nadd_order_item(")), 'read before the line');
	pg_assert_contains("\$liveform->mark_error('donation_amount', h(\$donation_refusal));", $post, 'said, and kept in the box');
	pg_assert_contains('pg_product_page_refused_path($liveform, $address_name)', $post, 'back to the variant');

	$view = pg_test_function_source('_render_system_widget_catalog_item_view');
	pg_assert_contains('pg_product_donation_box_html(', $view, 'the Product Detail widget');
	pg_assert_same(1, substr_count($view, 'products.price, products.selection_type,'), 'the columns of each way the product is read');
	pg_assert_contains("'amount_asked'       => pg_product_donation_asked(", $view, 'each variant');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');
	pg_assert_contains('$output_amount_row', $page, 'the system layout');
	pg_assert_contains('pg_product_donation_place($content, $amount_box,', $page, 'a layout file');
}
