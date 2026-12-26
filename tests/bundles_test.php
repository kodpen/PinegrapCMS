<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of includes/fn/bundles.php: the contents a form
 * hands over, which products may be components, the stock and the price a
 * bundle's components give it, and the discount typed as a percentage.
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

// Ids and quantities become whole numbers; the bundle itself, empty rows and
// quantities below one are left out; a product named twice adds up.
function test_bundle_items_normalize()
{
	$items = array(
		array('product_id' => '7', 'quantity' => '2'),
		array('product_id' => 9, 'quantity' => 0),
		array('product_id' => 5, 'quantity' => 1),
		array('product_id' => 7, 'quantity' => 1),
		array('product_id' => 0, 'quantity' => 3),
		array('quantity' => 3),
		'junk',
	);

	pg_assert_same(
		array(array('product_id' => 7, 'quantity' => 3)),
		pg_bundle_items_normalize($items, 5));

	pg_assert_same(
		array(array('product_id' => 4, 'quantity' => 1)),
		pg_bundle_items_normalize(array(array('product_id' => 4))),
		'a missing quantity is one');

	pg_assert_same(
		array(array('product_id' => 4, 'quantity' => PG_BUNDLE_MAX_QUANTITY)),
		pg_bundle_items_normalize(array(array('product_id' => 4, 'quantity' => 100000))),
		'the quantity is capped');
}

// No more than PG_BUNDLE_MAX_ITEMS components, the first ones kept.
function test_bundle_items_normalize_caps_the_rows()
{
	$items = array();

	for ($id = 1; $id <= PG_BUNDLE_MAX_ITEMS + 5; $id++) {
		$items[] = array('product_id' => $id, 'quantity' => 1);
	}

	$list = pg_bundle_items_normalize($items);

	pg_assert_same(PG_BUNDLE_MAX_ITEMS, count($list));
	pg_assert_same(1, $list[0]['product_id']);
}

// A bundle, a donation, a gift card and a recurring product are refused.
function test_bundle_component_problem()
{
	pg_assert_same('', pg_bundle_component_problem(array('bundle' => '0', 'selection_type' => 'quantity', 'gift_card' => '0', 'recurring' => '0')));
	pg_assert_true(pg_bundle_component_problem(array('bundle' => '1')) !== '', 'no nesting');
	pg_assert_true(pg_bundle_component_problem(array('selection_type' => 'donation')) !== '', 'donation');
	pg_assert_true(pg_bundle_component_problem(array('gift_card' => '1')) !== '', 'gift card');
	pg_assert_true(pg_bundle_component_problem(array('recurring' => '1')) !== '', 'recurring');
}

// The least of floor(stock / quantity) over the tracked components.
function test_bundle_stock_least_component()
{
	$components = array(
		array('quantity' => 2, 'inventory' => '1', 'inventory_quantity' => '9', 'backorder' => '0'),
		array('quantity' => 1, 'inventory' => '1', 'inventory_quantity' => '6', 'backorder' => '0'),
		array('quantity' => 5, 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0'),
	);

	pg_assert_same(
		array('inventory' => 1, 'inventory_quantity' => 4, 'backorder_allowed' => false),
		pg_bundle_stock($components));
}

// Negative stock allows none; a component short of one bundle allows none.
function test_bundle_stock_short_and_negative()
{
	$short = array(array('quantity' => 3, 'inventory' => 1, 'inventory_quantity' => 2, 'backorder' => 0));
	$negative = array(array('quantity' => 1, 'inventory' => 1, 'inventory_quantity' => -4, 'backorder' => 0));

	pg_assert_same(0, pg_bundle_stock($short)['inventory_quantity']);
	pg_assert_same(0, pg_bundle_stock($negative)['inventory_quantity']);
}

// No tracked component: the bundle tracks no stock. No contents: tracked
// with none, so an empty bundle cannot be sold.
function test_bundle_stock_untracked_and_empty()
{
	$untracked = array(array('quantity' => 1, 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0'));

	pg_assert_same(0, pg_bundle_stock($untracked)['inventory']);
	pg_assert_same(array('inventory' => 1, 'inventory_quantity' => 0, 'backorder_allowed' => false), pg_bundle_stock(array()));
}

// Back orders only when every tracked component takes them.
function test_bundle_stock_backorder()
{
	$all = array(
		array('quantity' => 1, 'inventory' => 1, 'inventory_quantity' => 0, 'backorder' => 1),
		array('quantity' => 1, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0),
	);
	$one_refuses = array(
		array('quantity' => 1, 'inventory' => 1, 'inventory_quantity' => 0, 'backorder' => 1),
		array('quantity' => 1, 'inventory' => 1, 'inventory_quantity' => 3, 'backorder' => 0),
	);

	pg_assert_true(pg_bundle_stock($all)['backorder_allowed'], 'an untracked component does not refuse');
	pg_assert_true(!pg_bundle_stock($one_refuses)['backorder_allowed']);
}

// The bundle's back order is its own choice while the components allow it,
// and comes back once they allow it again: the cached backorder going down
// never overwrites the choice.
function test_bundle_backorder_follows_the_choice()
{
	$stuck = array('backorder' => '0', 'bundle_backorder' => '1');

	pg_assert_same(1, pg_bundle_backorder($stuck, true), 'the choice comes back when the components allow it again');
	pg_assert_same(0, pg_bundle_backorder($stuck, false));
	pg_assert_same(0, pg_bundle_backorder(array('backorder' => '1', 'bundle_backorder' => '0'), true), 'no choice, no back order');
}

// Before the upgrade adds bundle_backorder the stored backorder is the choice.
function test_bundle_backorder_before_the_upgrade()
{
	pg_assert_same(1, pg_bundle_backorder(array('backorder' => '1'), true));
	pg_assert_same(0, pg_bundle_backorder(array('backorder' => '1'), false));
	pg_assert_same(0, pg_bundle_backorder(array('backorder' => '0'), true));
	pg_assert_same(0, pg_bundle_backorder(array(), true));
}

// A fixed price is the bundle's own; a sum adds the components and takes the
// discount off, rounded to the nearest minor unit.
function test_bundle_price()
{
	$components = array(
		array('price' => '1999', 'quantity' => '2'),
		array('price' => 501, 'quantity' => 1),
	);

	pg_assert_same(3000, pg_bundle_price('fixed', '3000', $components, 1000));
	pg_assert_same(4499, pg_bundle_price('sum', 0, $components, 0));
	pg_assert_same(4049, pg_bundle_price('sum', 0, $components, 1000), '4049.1 rounds down');
	pg_assert_same(3937, pg_bundle_price('sum', 0, $components, 1250), '3936.625 rounds up');
	pg_assert_same(0, pg_bundle_price('sum', 0, $components, 20000), 'the discount stops at 100%');
	pg_assert_same(0, pg_bundle_price('sum', 500, array(), 0), 'no contents, no price');
}

// A percentage typed with a dot or a comma; anything else is no discount.
function test_bundle_discount_bp_from_input()
{
	pg_assert_same(1250, pg_bundle_discount_bp_from_input('12.5'));
	pg_assert_same(1250, pg_bundle_discount_bp_from_input(' 12,5 '));
	pg_assert_same(10000, pg_bundle_discount_bp_from_input('100'));
	pg_assert_same(0, pg_bundle_discount_bp_from_input(''));
	pg_assert_same(0, pg_bundle_discount_bp_from_input('abc'));
	pg_assert_same(0, pg_bundle_discount_bp_from_input('-5'));
	pg_assert_same(0, pg_bundle_discount_bp_from_input('101'));
}

// A plain product's lines take its stock in order; a product that is not
// tracked, or takes back orders, is not limited.
function test_bundle_cart_allowance_plain_lines()
{
	$stock = array(
		7 => array('tracked' => true, 'quantity' => 5, 'backorder' => false),
		8 => array('tracked' => false, 'quantity' => 0, 'backorder' => false),
		9 => array('tracked' => true, 'quantity' => 0, 'backorder' => true),
	);
	$lines = array(
		array('id' => 1, 'product_id' => 7, 'quantity' => 3),
		array('id' => 2, 'product_id' => 7, 'quantity' => 3),
		array('id' => 3, 'product_id' => 7, 'quantity' => 1),
		array('id' => 4, 'product_id' => 8, 'quantity' => 4),
		array('id' => 5, 'product_id' => 9, 'quantity' => 2),
	);

	pg_assert_same(array(
		1 => array('allowed' => 3, 'unavailable' => false),
		2 => array('allowed' => 2, 'unavailable' => false),
		3 => array('allowed' => 0, 'unavailable' => false),
		4 => array('allowed' => 4, 'unavailable' => false),
		5 => array('allowed' => 2, 'unavailable' => false),
	), pg_bundle_cart_allowance($lines, $stock));
}

// A component bought alone and inside a bundle is counted once.
function test_bundle_cart_allowance_shared_component()
{
	$stock = array(
		7 => array('tracked' => true, 'quantity' => 5, 'backorder' => false),
		8 => array('tracked' => true, 'quantity' => 10, 'backorder' => false),
	);
	$bundle = array(array('product_id' => 7, 'quantity' => 2), array('product_id' => 8, 'quantity' => 1));
	$lines = array(
		array('id' => 1, 'product_id' => 7, 'quantity' => 2),
		array('id' => 2, 'product_id' => 50, 'quantity' => 3, 'components' => $bundle),
		array('id' => 3, 'product_id' => 8, 'quantity' => 10),
	);

	$answer = pg_bundle_cart_allowance($lines, $stock);

	pg_assert_same(2, $answer[1]['allowed']);
	pg_assert_same(1, $answer[2]['allowed'], '3 of 7 left after the plain line: one bundle of two');
	pg_assert_same(false, $answer[2]['unavailable']);
	pg_assert_same(9, $answer[3]['allowed'], 'the bundle took one of ten');
}

// A bundle its components cannot make, or with no contents, is unavailable.
function test_bundle_cart_allowance_unavailable_bundle()
{
	$stock = array(7 => array('tracked' => true, 'quantity' => 1, 'backorder' => false));
	$lines = array(
		array('id' => 1, 'product_id' => 50, 'quantity' => 1, 'components' => array(array('product_id' => 7, 'quantity' => 2))),
		array('id' => 2, 'product_id' => 51, 'quantity' => 1, 'components' => array()),
		array('id' => 3, 'product_id' => 52, 'quantity' => 2, 'components' => array(array('product_id' => 99, 'quantity' => 1))),
	);

	$answer = pg_bundle_cart_allowance($lines, $stock);

	pg_assert_same(array('allowed' => 0, 'unavailable' => true), $answer[1]);
	pg_assert_same(array('allowed' => 0, 'unavailable' => true), $answer[2], 'no contents');
	pg_assert_same(array('allowed' => 2, 'unavailable' => false), $answer[3], 'an untracked component sets no limit');
}

// A line the stock can only cover below its product's minimum quantity is
// removed, not cut: check_quantity() would raise it back to the minimum and
// the checkout would bounce between the two notices for good. The units it
// leaves go to the lines after it.
function test_bundle_cart_allowance_below_minimum()
{
	$stock = array(
		7 => array('tracked' => true, 'quantity' => 5, 'backorder' => false),
		8 => array('tracked' => true, 'quantity' => 2, 'backorder' => false),
	);
	$lines = array(
		array('id' => 1, 'product_id' => 7, 'quantity' => 3, 'minimum' => 3),
		array('id' => 2, 'product_id' => 7, 'quantity' => 3, 'minimum' => 3),
		array('id' => 3, 'product_id' => 8, 'quantity' => 3, 'minimum' => 3),
		array('id' => 4, 'product_id' => 50, 'quantity' => 2, 'minimum' => 2,
			'components' => array(array('product_id' => 7, 'quantity' => 1))),
		array('id' => 5, 'product_id' => 7, 'quantity' => 2, 'minimum' => 2),
	);

	pg_assert_same(array(
		1 => array('allowed' => 3, 'unavailable' => false),
		2 => array('allowed' => 0, 'unavailable' => false),
		3 => array('allowed' => 0, 'unavailable' => true),
		4 => array('allowed' => 2, 'unavailable' => false),
		5 => array('allowed' => 0, 'unavailable' => false),
	), pg_bundle_cart_allowance($lines, $stock));

	$stock = array(7 => array('tracked' => true, 'quantity' => 4, 'backorder' => false));
	$lines = array(
		array('id' => 1, 'product_id' => 50, 'quantity' => 3, 'minimum' => 3,
			'components' => array(array('product_id' => 7, 'quantity' => 2))),
		array('id' => 2, 'product_id' => 7, 'quantity' => 5, 'minimum' => 2),
	);

	pg_assert_same(array(
		1 => array('allowed' => 0, 'unavailable' => true),
		2 => array('allowed' => 4, 'unavailable' => false),
	), pg_bundle_cart_allowance($lines, $stock), 'a bundle the components make only twice of three; its units go to the plain line');
}

// The saving is the components' sum less the bundle's price, never negative.
function test_bundle_saving()
{
	$components = array(
		array('price' => 1000, 'quantity' => 2),
		array('price' => 550, 'quantity' => 1),
	);

	pg_assert_same(550, pg_bundle_saving($components, 2000));
	pg_assert_same(0, pg_bundle_saving($components, 2550), 'the same price saves nothing');
	pg_assert_same(0, pg_bundle_saving($components, 3000), 'a dearer bundle saves nothing');
	pg_assert_same(549, pg_bundle_saving($components, 2000.6), 'an offer price is rounded, not cut');
	pg_assert_same(0, pg_bundle_saving(array(), 100), 'no contents, no saving');
}

// A bundle whose own Backorder switch is off sells only what its components
// hold, even when each of them takes back orders on its own; a component
// bought alone first takes its stock before the bundle line. A line without
// the key (a bundle that takes back orders) is limited as before.
function test_bundle_cart_allowance_bundle_without_backorder()
{
	$stock = array(
		7 => array('tracked' => true, 'quantity' => 3, 'backorder' => true),
		8 => array('tracked' => true, 'quantity' => 10, 'backorder' => true),
	);
	$bundle = array(array('product_id' => 7, 'quantity' => 1), array('product_id' => 8, 'quantity' => 2));

	pg_assert_same(array(
		1 => array('allowed' => 2, 'unavailable' => false),
		2 => array('allowed' => 1, 'unavailable' => false),
	), pg_bundle_cart_allowance(array(
		array('id' => 1, 'product_id' => 7, 'quantity' => 2),
		array('id' => 2, 'product_id' => 50, 'quantity' => 4, 'backorder' => false, 'components' => $bundle),
	), $stock), 'the plain line takes two of three; the bundle gets the one left, no back order');

	pg_assert_same(array(
		1 => array('allowed' => 0, 'unavailable' => true),
	), pg_bundle_cart_allowance(array(
		array('id' => 1, 'product_id' => 50, 'quantity' => 1, 'backorder' => false, 'components' => $bundle),
	), array(7 => array('tracked' => true, 'quantity' => 0, 'backorder' => true))), 'none in stock');

	pg_assert_same(array(
		1 => array('allowed' => 4, 'unavailable' => false),
	), pg_bundle_cart_allowance(array(
		array('id' => 1, 'product_id' => 50, 'quantity' => 4, 'backorder' => true, 'components' => $bundle),
	), $stock), 'a bundle that takes back orders is not limited');
}

// A product inside a bundle cannot be switched into a bundle, even with no
// contents yet: the bundle holding it would hold a bundle. A bundle that
// already was one, or a product in no bundle, may be saved.
function test_bundle_switch_on_problem()
{
	pg_assert_same('A product that is part of a bundle cannot be a bundle itself.', pg_bundle_switch_on_problem(false, true));
	pg_assert_same('', pg_bundle_switch_on_problem(false, false));
	pg_assert_same('', pg_bundle_switch_on_problem(true, true), 'a bundle already: its contents are checked on their own');
}

// The saving is measured against what the visitor would pay for the
// components one by one: a component on offer, or at the visitor's account
// price, counts at that price (rounded), never above its own.
function test_bundle_saving_at_the_visitors_component_prices()
{
	$components = array(
		array('product_id' => 7, 'price' => 1000, 'quantity' => 2),
		array('product_id' => 8, 'price' => 550, 'quantity' => 1),
	);

	pg_assert_same(150, pg_bundle_saving($components, 2000, array(7 => 800.4)), 'two of 7 at 800 and 8 at 550');
	pg_assert_same(0, pg_bundle_saving($components, 2000, array(7 => 700, 8 => 500)), 'cheaper one by one: no saving');
	pg_assert_same(550, pg_bundle_saving($components, 2000, array(8 => 600)), 'a dearer figure is not the visitor\'s price');
	pg_assert_same(550, pg_bundle_saving($components, 2000, array()), 'no visitor prices: their own');
}

// The field asks for a percentage, so a typed per cent sign is read, not
// taken as no discount at all.
function test_bundle_discount_bp_from_input_with_the_sign()
{
	pg_assert_same(1000, pg_bundle_discount_bp_from_input('10%'));
	pg_assert_same(1250, pg_bundle_discount_bp_from_input('%12,5'));
	pg_assert_same(500, pg_bundle_discount_bp_from_input(' 5 % '));
	pg_assert_same(0, pg_bundle_discount_bp_from_input('%'));
	pg_assert_same(0, pg_bundle_discount_bp_from_input('10%%5'), 'two signs are no number');
}

// A product in the Recycle Bin cannot go into a bundle: the bundle would sell
// a product taken out of the shop, and the bin could never empty it.
function test_bundle_component_problem_in_the_bin()
{
	pg_assert_same('A product in the Recycle Bin cannot be part of a bundle.', pg_bundle_component_problem(array('bundle' => '0', 'recycled' => '1')), 'binned');
	pg_assert_same('', pg_bundle_component_problem(array('bundle' => '0', 'recycled' => '0')), 'live');
	pg_assert_same('', pg_bundle_component_problem(array('bundle' => '0')), 'a row read before the bin columns');
}

// The stock moves of a bundle's components carry the order number, as a
// plain line's do; the order id stands in only when there is none.
function test_bundle_sale_ref()
{
	pg_assert_same('10045', pg_bundle_sale_ref(array('order_id' => '31', 'order_number' => '10045')), 'the order number');
	pg_assert_same('31', pg_bundle_sale_ref(array('order_id' => '31', 'order_number' => '')), 'no number: the id');
	pg_assert_same('31', pg_bundle_sale_ref(array('order_id' => '31', 'order_number' => null)), 'no orders row: the id');
	pg_assert_same('', pg_bundle_sale_ref(null), 'no line');
}

// The Bundle card's product search (add_order.php?request=search_products)
// offered gift cards, bundles, donations and recurring products as if they
// could go in; the save then ended on an error page that named no product.
// The answer says why each such product is refused, and the card shows it
// beside the product instead of adding a row.
function test_bundle_card_search_says_why_a_product_is_refused()
{
	$search = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_order.php');
	$start = strpos($search, "if (\$request === 'search_products') {");
	$block = substr($search, $start, strpos($search, "if (\$request === 'search_customers')") - $start);

	pg_assert_contains('selection_type, recurring', $block, 'the columns the rule reads are selected');
	pg_assert_contains("pg_product_gift_select_sql('products')", $block, 'and those of what it gives');
	pg_assert_contains("pg_bundles_ready() ? ', bundle' : ''", $block, 'the bundle flag once the step ran');
	pg_assert_contains("'component_refusal' =>", $block, 'the answer says why');
	pg_assert_contains('pg_bundle_component_problem($row)', $block, 'by the rule the save applies');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_bundle.js');

	pg_assert_contains('product.component_refusal', $script, 'the card reads it');
	pg_assert_contains("refused.setAttribute('aria-disabled', 'true');", $script, 'and offers the product as not addable');
}

// The product screen names a component by its short description with the
// code in brackets, or by the code alone; the refused-save message uses the
// same name the card's rows show.
function test_bundle_item_label()
{
	pg_assert_same('Premium Gift Basket (CGB-077)', pg_bundle_item_label(array('name' => 'CGB-077', 'short_description' => ' Premium Gift Basket ')));
	pg_assert_same('CGB-077', pg_bundle_item_label(array('name' => 'CGB-077', 'short_description' => '  ')), 'a blank description');
	pg_assert_same('CGB-077', pg_bundle_item_label(array('name' => 'CGB-077')), 'no description column');
}

// The Bundle card says an empty bundle cannot be sold (pg_bundle_stock()
// gives it no stock) instead of a table with no rows, shows the discount only
// under the summed price, and a refused save names the refused product on
// its error page.
function test_bundle_card_empty_discount_and_refused_save()
{
	$builder = (string) file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
	$start = strpos($builder, 'function pg_pb_render_bundle_card(');
	$card = substr($builder, $start, strpos($builder, '<script src=', $start) - $start);

	pg_assert_contains("id=\"pg_pb_bundle_empty\"' . ((\$rows === '') ? '' : ' hidden')", $card, 'the empty notice shows with no rows');
	pg_assert_contains("id=\"pg_pb_bundle_table\"' . ((\$rows === '') ? ' hidden' : '')", $card, 'and the table hides');
	pg_assert_contains("id=\"pg_pb_bundle_discount_col\"' . ((\$pricing === 'sum') ? '' : ' hidden')", $card, 'the discount follows the pricing');

	$start = strpos($builder, 'function pg_pb_validate_product_post(');
	$validate = substr($builder, $start, strpos($builder, 'pg_pb_barcodes_problem(', $start) - $start);

	pg_assert_contains("output_error(\$problem . ' <a href=\"javascript:history.go(-1);\">'", $validate, 'the error page keeps Go back, so typed values stay');
	pg_assert_contains('h(pg_bundle_item_label($refusal[\'product\']))', $builder, 'the refused product is named');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_bundle.js');

	pg_assert_contains('function syncEmpty()', $script, 'the card follows added and removed rows');
	pg_assert_contains("pricing.addEventListener('change', syncDiscount);", $script, 'and the pricing');
}

// The price a bundle takes from its products is a change like a typed one:
// the audit trail gets its line, and only when the price moved.
function test_bundle_refresh_writes_the_price_to_the_audit_trail()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/bundles.php');
	$from = strpos($source, 'function pg_bundle_refresh(');
	$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);
	$branch = strpos($body, "if (\$price_changed) {\n        pg_audit('update', 'product', \$bundle_id,");

	pg_assert_true($branch !== false, 'inside the price branch');
	pg_assert_same(1, substr_count($body, 'pg_audit('), 'and nowhere else');
	pg_assert_contains('SELECT id, name, short_description, price,', pg_test_function_source('pg_bundle_rows_now'), 'the label\'s columns are read');
}

// A part's own price is kept in the currency the order's lines are in: as it
// is in the base, over the rate in another, 0 only when nothing is known.
function test_bundle_part_unit_price_in_the_orders_currency()
{
	pg_assert_same(4000, pg_bundle_part_unit_price('4000', array('charged_currency' => '', 'charged_rate' => '0'), 'TRY'), 'a base order');
	pg_assert_same(4000, pg_bundle_part_unit_price(4000, array('charged_currency' => 'TRY', 'charged_rate' => '0'), 'TRY'), 'the base code');
	pg_assert_same(4000, pg_bundle_part_unit_price(4000, null, 'TRY'), 'an order that cannot be read');
	pg_assert_same(100, pg_bundle_part_unit_price(4000, array('charged_currency' => 'USD', 'charged_rate' => '40.00000000'), 'TRY'));
	pg_assert_same(33, pg_bundle_part_unit_price(100, array('charged_currency' => 'USD', 'charged_rate' => '3'), 'TRY'), 'rounded, never cut');
	pg_assert_same(67, pg_bundle_part_unit_price(200, array('charged_currency' => 'USD', 'charged_rate' => '3'), 'TRY'), 'rounded, never cut');
	pg_assert_same(200, pg_bundle_part_unit_price(150, array('charged_currency' => 'JPY', 'charged_rate' => '1'), 'TRY'), 'whole yen');
	pg_assert_same(100, pg_bundle_part_unit_price(1, array('charged_currency' => 'JPY', 'charged_rate' => '1'), 'TRY'), 'a priced part is never "not kept"');
	pg_assert_same(1, pg_bundle_part_unit_price(1, array('charged_currency' => 'USD', 'charged_rate' => '40'), 'TRY'));
	pg_assert_same(0, pg_bundle_part_unit_price(4000, array('charged_currency' => 'USD', 'charged_rate' => '0'), 'TRY'), 'the rate is not known');
	pg_assert_same(0, pg_bundle_part_unit_price(0, array('charged_currency' => 'USD', 'charged_rate' => '40'), 'TRY'), 'a free part');
}

// Every sale of a set writes its parts through this one function: the price
// goes in beside the cost, and only when the column is there.
function test_bundle_take_stock_keeps_each_parts_price()
{
	$body = pg_test_function_source('pg_bundle_take_stock');

	pg_assert_contains("pg_schema_has('order_item_components', 'unit_price')", $body);
	pg_assert_contains("!pg_base_move_waits('catalogue')", $body, 'a price of the old base is never kept as one of the new');
	pg_assert_contains("pg_bundle_part_unit_price(\$component['price'], \$order)", $body);

	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if ((substr($file->getPathname(), -4) === '.php') && (strpos((string) file_get_contents($file->getPathname()), 'INSERT INTO order_item_components') !== false)) {
			$writers[] = basename($file->getPathname());
		}
	}

	pg_assert_same(array('bundles.php'), $writers, 'one writer of what a set was sold with');
}

// A set's page reads the parts a sale takes: one switched off, one in the
// Recycle Bin, never one whose product is gone. Those without an open page
// come without their address and image, their price kept for the saving.
function test_bundle_contents_are_what_a_sale_takes()
{
	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/bundle_contents_run.php')), true);
	pg_assert_true(is_array($out), 'the helper answers');
	$shown = $out['contents'][9];
	$sold = $out['sold'][9];

	pg_assert_same(array(1, 2, 3), array_map('intval', array_column($shown, 'product_id')));
	pg_assert_same(array_column($sold, 'product_id'), array_column($shown, 'product_id'), 'the parts the sale takes');
	pg_assert_same(array_column($sold, 'quantity'), array_column($shown, 'quantity'), 'as many of each');
	pg_assert_same(array('on', '', ''), array_column($shown, 'address_name'));
	pg_assert_same(array('on.jpg', '', ''), array_column($shown, 'image_name'));
	pg_assert_same(array(100, 200, 300), array_map('intval', array_column($shown, 'price')));
	pg_assert_same(1, $out['queries'], 'one query');
}
