<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the quantity limit of a line whose product asks its form once a
 * piece (the text engraved on each cup): the cart, the order pages and the
 * prints handle 100 forms, so a line of more pieces would be charged for
 * pieces nobody was asked about. Every door refuses it with one sentence.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

function pg_test_form_line_product(array $own = array())
{
	return $own + array('name' => 'CUP-1', 'short_description' => 'Engraved cup', 'form' => '1',
		'form_quantity_type' => 'One Form per Quantity', 'gift_card' => '0', 'selection_type' => 'checkbox',
		'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0', 'maximum_quantity' => '0');
}

function test_product_form_line_holds_as_many_pieces_as_it_has_forms()
{
	$each = 'One Form per Quantity';

	pg_assert_true(pg_product_form_line_quantity_allowed(1, $each, 1), 'one piece');
	pg_assert_true(pg_product_form_line_quantity_allowed(1, $each, 100), '100 pieces');
	pg_assert_false(pg_product_form_line_quantity_allowed(1, $each, 101), '101 pieces would be charged for 100 forms');
	pg_assert_false(pg_product_form_line_quantity_allowed('1', $each, '130'), 'as the database hands the values');
	pg_assert_true(pg_product_form_line_quantity_allowed(1, 'One Form per Product', 5000), 'a form asked once a line');
	pg_assert_true(pg_product_form_line_quantity_allowed(0, $each, 5000), 'a form switched off');
	pg_assert_true(pg_product_form_line_quantity_allowed(null, null, 5000), 'no form at all');
}

function test_one_reader_speaks_for_both_line_limits()
{
	$cup = pg_test_form_line_product();
	$text = pg_line_quantity_refusal_text($cup, 130);

	pg_assert_same('', pg_line_quantity_refusal_text($cup, 100), 'inside the limit');
	pg_assert_true(strpos($text, 'Engraved cup') === 0, 'the sentence names the product');
	pg_assert_true(strpos($text, '100') !== false, 'and the limit');
	pg_assert_same($text, pg_product_form_line_quantity_error($cup), 'one sentence');
	pg_assert_true(strpos(pg_line_quantity_refusal_text(pg_test_form_line_product(array('short_description' => '')), 130), 'CUP-1') === 0, 'a product without a title goes by its code');

	pg_assert_same(pg_gift_card_line_quantity_error(), pg_line_quantity_refusal_text(pg_test_form_line_product(array('gift_card' => '1', 'form' => '0')), 101), 'a gift card keeps its own sentence');
	pg_assert_same('', pg_line_quantity_refusal_text(pg_test_form_line_product(array('gift_card' => '1', 'selection_type' => 'donation')), 101), 'a donation is one unit of an amount');
	pg_assert_same('', pg_line_quantity_refusal_text(pg_test_form_line_product(array('form' => '0')), 5000), 'any other product');
}

function test_the_smaller_limit_speaks_in_the_cart()
{
	$maximum = pg_test_form_line_product(array('maximum_quantity' => '50'));
	$short = pg_test_form_line_product(array('inventory' => '1', 'inventory_quantity' => '60'));

	pg_assert_same('', pg_line_quantity_refusal_text($maximum, 130, 'cart'), 'the cart lowers it to the maximum and says so');
	pg_assert_same('', pg_line_quantity_refusal_text($short, 130, 'cart'), 'the stock check speaks');
	pg_assert_true(pg_line_quantity_refusal_text($maximum, 130) !== '', 'where nothing else checks, the forms do');
	pg_assert_true(pg_line_quantity_refusal_text($short, 130) !== '', 'the same for the stock');

	foreach (array(
		'a larger maximum' => array('maximum_quantity' => '500'),
		'a larger stock'   => array('inventory' => '1', 'inventory_quantity' => '110'),
		'back orders'      => array('inventory' => '1', 'inventory_quantity' => '60', 'backorder' => '1'),
		'stock not kept'   => array('inventory' => '0', 'inventory_quantity' => '60'),
	) as $case => $own) {
		pg_assert_true(pg_line_quantity_refusal_text(pg_test_form_line_product($own), 130, 'cart') !== '', $case . ' leaves the word to the forms');
	}

	pg_assert_true(pg_line_quantity_refusal_text($maximum, 130, 'staff') !== '', 'the counter has no maximum');
	pg_assert_same('', pg_line_quantity_refusal_text($short, 130, 'staff'), 'but it has the stock');
	pg_assert_same('', pg_line_quantity_refusal_text($maximum, 130, 'quote'), 'a quote fills a cart, which has both');
}

function test_the_staff_is_not_told_to_write_to_the_shop()
{
	$cup = pg_test_form_line_product();
	$buyer = pg_line_quantity_refusal_text($cup, 130, 'cart');

	pg_assert_true(strpos($buyer, 'write to the shop') !== false, 'the buyer has two ways out');

	foreach (array('staff', 'quote') as $reader) {
		$text = pg_line_quantity_refusal_text($cup, 130, $reader);

		pg_assert_false(strpos($text, 'write to the shop'), $reader . ' is the shop');
		pg_assert_contains('Engraved cup', $text, 'the product');
		pg_assert_contains('100', $text, 'the limit');
		pg_assert_contains('second order', $text, 'the way out');
	}
}

function test_a_custom_layout_prints_the_missing_pieces_with_the_last_form()
{
	$each = 'One Form per Quantity';
	$forms = array(array('quantity_number' => 1, 'fields' => array()), array('quantity_number' => 100, 'fields' => array()));
	$out = pg_product_form_reviews_with_pieces_without($forms, $each, 130, 100);

	pg_assert_same(array(), $out[0]['fields'], 'only the last form');
	pg_assert_same('information', $out[1]['fields'][0]['type'] ?? '', 'a field type every layout prints');
	pg_assert_contains('30', $out[1]['fields'][0]['information'] ?? '', 'with the figure');
	pg_assert_same($forms, pg_product_form_reviews_with_pieces_without($forms, $each, 100, 100), 'every piece has its form');
	pg_assert_same(array(), pg_product_form_reviews_with_pieces_without(array(), $each, 130, 100), 'no form to add it to');
}

function test_a_cart_quote_takes_no_more_pieces_than_forms()
{
	$clean = array('problem' => '', 'lines' => array(array('product_id' => 7, 'quantity' => 130)));
	$cup = pg_test_form_line_product(array('id' => '7', 'enabled' => '1'));
	$refusal = pg_cart_quote_create_refusal(0, false, $clean, array(7 => $cup), 0, 1700000000);

	pg_assert_same('quantity_too_many', $refusal['code'] ?? '', 'a new quote is refused');
	pg_assert_same('lines', $refusal['field'] ?? '', 'on its lines');
	pg_assert_same(pg_product_form_line_quantity_error($cup, 'staff'), $refusal['error'] ?? '', 'with the sentence for the staff');

	$clean['lines'][0]['quantity'] = 100;
	pg_assert_same(null, pg_cart_quote_create_refusal(0, false, $clean, array(7 => $cup), 0, 1700000000), '100 pieces are quoted');

	$plan = pg_cart_quote_plan(array(array('product_id' => 7, 'quantity' => 130)), array(7 => $cup));
	pg_assert_same(100, $plan['add'][0]['quantity'], 'a quote made before the limit gives what one line holds');

	$once = pg_test_form_line_product(array('id' => '7', 'enabled' => '1', 'form_quantity_type' => 'One Form per Product'));
	$plan = pg_cart_quote_plan(array(array('product_id' => 7, 'quantity' => 130)), array(7 => $once));
	pg_assert_same(130, $plan['add'][0]['quantity'], 'a form asked once a line cuts nothing');
}

function test_a_placed_line_says_how_many_pieces_have_no_text()
{
	$each = 'One Form per Quantity';

	pg_assert_same(30, pg_product_form_pieces_without($each, 130, 100), '130 pieces, 100 forms');
	pg_assert_same(3, pg_product_form_pieces_without($each, 130, 127), 'the last forms the older cart kept');
	pg_assert_same(0, pg_product_form_pieces_without($each, 100, 100), 'every piece has its form');
	pg_assert_same(0, pg_product_form_pieces_without('One Form per Product', 130, 1), 'one form speaks for the whole line');
	pg_assert_same(0, pg_product_form_pieces_without($each, 130, 0), 'nothing was asked on this order');
	pg_assert_same('', pg_product_form_pieces_without_text($each, 5, 5), 'no line when none is missing');
	pg_assert_true(strpos(pg_product_form_pieces_without_text($each, 130, 100), '30') !== false, 'the line gives the figure');
}

function test_every_order_page_names_the_missing_pieces()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	foreach (array('print_packing_slip.php' => 1, 'print_order.php' => 2, 'view_order.php' => 2, 'get_order_receipt.php' => 2,
		'get_view_order_screen_content.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $lists) {
		$source = (string) file_get_contents($root . $file);

		pg_assert_same($lists, preg_match_all('/pg_product_form_(pieces_without_html|pieces_without_text|reviews_with_pieces_without)\(/', $source), $file . ' names them on each of its lists');
		pg_assert_contains('/includes/fn/product_form_pieces.php', $source, $file . ' loads the module');
	}
}

function test_every_door_checks_the_line_limits()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$doors = array(
		'includes/fn/ecommerce.php'              => 'pg_line_quantity_refusal($refusal)',
		'shopping_cart.php'                      => 'pg_order_item_quantity_refusal(',
		'express_order.php'                      => 'pg_order_item_quantity_refusal(',
		'cart_action.php'                        => 'pg_order_item_quantity_refusal(',
		'submit_order.php'                       => 'pg_product_form_lines_over_limit(',
		'includes/local_sale.php'                => 'pg_order_item_quantity_refusal(',
		'includes/local_sale.php '               => 'pg_product_form_quantity_refusals(',
		'includes/fn/local_order.php'            => 'pg_product_form_quantity_refusals(',
		'includes/fn/cart_quotes.php'            => 'pg_line_quantity_refusal_text(',
		'includes/fn/customer_rhythm_link.php'   => 'pg_line_quantity_refusal_take()',
		'order_history_reorder.php'              => 'pg_line_quantity_refusal_take()',
	);

	foreach ($doors as $file => $call) {
		pg_assert_true(strpos(pg_test_checkout_source(trim($file)), $call) !== false, $file . ' checks the line limits');
	}

	foreach (array('add_to_cart.php', 'catalog_detail.php', 'order_form.php') as $file) {
		$source = (string) file_get_contents($root . $file);
		$forms = strpos($source, 'pg_product_form_add_refusal(');
		$stock = strrpos($source, 'Not enough stock. Available');

		pg_assert_true(($forms !== false) && ($stock !== false) && ($forms < $stock), $file . ' names the forms before a larger stock');
	}
}

/**
 * The rows the designed order page draws for a line of cups, each of the
 * answered pieces with its own text.
 */
function pg_test_form_line_designed_rows($quantity, $answered, array $item = array())
{
	$data = array();

	for ($piece = 1; $piece <= $answered; $piece++) {
		$data[] = array('form_field_id' => 41, 'name' => 'engraving', 'type' => 'standard', 'data' => 'Text ' . $piece, 'quantity_number' => $piece);
	}

	return pg_sw_list_order_item_form_rows(
		$item + array('id' => 5, 'qty' => $quantity, 'form_name' => '', 'form_quantity_type' => 'One Form per Quantity'),
		array(array('id' => 41, 'name' => 'engraving', 'label' => 'Engraving', 'type' => 'text box', 'information' => '', 'wysiwyg' => 0)), $data);
}

function test_the_designed_order_page_leaves_a_line_within_the_limit_as_it_was()
{
	$rows = pg_test_form_line_designed_rows(100, 100);

	pg_assert_same(100, count($rows['order.item_forms'][5]), 'a form a piece');
	pg_assert_same(1, count($rows['order.item_form_fields']['5100']), 'the last form holds its field alone');

	$once = pg_test_form_line_designed_rows(130, 1, array('form_quantity_type' => 'One Form per Product'));
	pg_assert_same(1, count($once['order.item_forms'][5]), 'one form speaks for the line');
	pg_assert_same(1, count($once['order.item_form_fields']['5001']), 'and says nothing more');

	pg_assert_same(array('order.item_forms' => array(), 'order.item_form_fields' => array()), pg_test_form_line_designed_rows(130, 0),
		'an order that was asked nothing shows no form');
}

function test_the_designed_order_page_says_how_many_pieces_have_no_text()
{
	$each = 'One Form per Quantity';
	$rows = pg_test_form_line_designed_rows(130, 100);
	$last = end($rows['order.item_form_fields']['5100']);

	pg_assert_same(100, count($rows['order.item_forms'][5]), 'no form for a piece nobody was asked about');
	pg_assert_same('1', $last['__field_is_info'], 'an information field, which the item\'s form part draws');
	pg_assert_same(pg_product_form_pieces_without_html($each, 130, 100), $last['__field_info_html'], 'the sentence of the other order pages');
	pg_assert_same('', $last['__field_label'], 'without a label');
	pg_assert_same(1, count($rows['order.item_form_fields']['5099']), 'on the last form only');

	$few = pg_test_form_line_designed_rows(130, 2);
	pg_assert_same($last, end($few['order.item_form_fields']['5100']), 'the last form drawn, whether or not it was answered');

	$old = pg_test_form_line_designed_rows(130, 127);
	pg_assert_same(pg_product_form_pieces_without_html($each, 130, 127), end($old['order.item_form_fields']['5127'])['__field_info_html'], 'the forms the older cart kept');

	// Read through the item lists, with one piece answered and the product gone.
	$items = array(array('id' => 5, 'product_id' => 7, 'qty' => 130, 'form_name' => '', 'form_quantity_type' => $each));
	$data = array(array('form_field_id' => 41, 'name' => 'engraving', 'type' => 'standard', 'data' => 'ADA', 'quantity_number' => 1));
	$parts = pg_sw_list_order_item_parts_rows($items, array(), array(5 => $data), array(), 'strval', 'strval');
	pg_assert_same($last, end($parts['order.item_form_fields']['5100']), 'the sentence follows the answer that is left');
}
