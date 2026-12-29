<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product that changed while it was in a cart
 * (includes/fn/cart_product_changes.php, its callers in
 * includes/fn/ecommerce.php, submit_order.php and shopping_cart.php): taken
 * off sale, deleted, its minimum quantity, its shipping, its item code or the
 * product it requires changed before the order was placed.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
}

// The body of a function, or the part of a file between two markers.
function cart_product_changes_test_between($file, $from, $to)
{
	$source = str_replace("\r\n", "\n", pg_test_checkout_source($file));
	$start = strpos($source, $from);
	$end = ($start !== false) ? strpos($source, $to, $start + strlen($from)) : false;

	return ($end !== false) ? substr($source, $start, $end - $start) : '';
}

// The pricing of the cart dropped the line of a product taken off sale
// without a word, often in a request that shows no page. Its name waits for
// the next cart or checkout page, which says it once.
function test_cart_product_changes_gone_line_is_named_once()
{
	$session = $_SESSION ?? null;
	$_SESSION = array('ecommerce' => array('order_id' => 7));

	pg_cart_gone_line_keep(7, array('product_name' => '20G', 'short_description' => 'Chair <b>'));
	pg_cart_gone_line_keep(7, array('product_name' => '20G', 'short_description' => 'Chair <b>'));
	pg_cart_gone_line_keep(7, array('product_name' => 'OLD-1', 'short_description' => null));
	pg_cart_gone_line_keep(7, array('product_name' => '', 'short_description' => null));

	$notices = pg_cart_gone_line_notices(7);
	pg_assert_same(3, count($notices), 'each product once');
	pg_assert_contains('Chair &lt;b&gt;', $notices[0], 'by its name, escaped');
	pg_assert_contains('OLD-1', $notices[1], 'a deleted product by the name the line kept');
	pg_assert_contains(lang('an item'), $notices[2], 'a line without a name');
	pg_assert_same(array(), pg_cart_gone_line_notices(7), 'told once');

	pg_cart_gone_line_keep(7, array('product_name' => '20G'));
	pg_assert_same(array(), pg_cart_gone_line_notices(8), 'not on another cart');

	$_SESSION = $session;
}

function test_cart_product_changes_gone_line_callers()
{
	$prices = cart_product_changes_test_between('includes/fn/ecommerce.php', 'function update_order_item_prices()', "\n}\n");
	$keep = strpos($prices, 'pg_cart_gone_line_keep(');
	pg_assert_true($keep !== false && $keep < strpos($prices, 'remove_order_item('), 'the pricing keeps the name first');

	$check = cart_product_changes_test_between('includes/fn/ecommerce.php', 'function check_quantity($liveform)', '$order_items = db_items(');
	pg_assert_contains('pg_cart_take_gone_lines(', $check, 'the check every cart page starts with takes gone lines off');
	pg_assert_contains('$liveform->add_notice($gone_notice);', $check, 'and says so');
}

// The submit took a line off and sent the shopper back to the order preview,
// which does not price the cart: the discount and the gifts of the old cart
// stayed on what was left of it (10% of 514.90 made a 14.95 product free).
function test_cart_product_changes_submit_weighs_the_offers_again()
{
	$back = cart_product_changes_test_between('submit_order.php', '// if an error or notice exists, then send user back to previous screen', "header('Location: ");
	pg_assert_contains('check_form_notices() == TRUE) && !pg_payment_is_return_mode(', $back, 'after a change, not on a payment\'s return');
	pg_assert_true(strpos($back, 'update_order_item_prices();') !== false && strpos($back, 'update_order_item_prices();') < strpos($back, 'apply_offers_to_cart();'), 'the cart is priced, then the offers');

	$hold = cart_product_changes_test_between('includes/fn/order_checks.php', '$stock_hold = pg_stock_hold_place(', "\n}\n");
	pg_assert_true(strpos($hold, 'apply_offers_to_cart();') > strpos($hold, 'check_inventory($liveform);'), 'also when the stock could not be held');
}

// A minimum quantity raised after the shipping step raised the line and left
// the shipping of the old quantity on the order.
function test_cart_product_changes_quantity_limit_charges_shipping_again()
{
	$check = cart_product_changes_test_between('includes/fn/ecommerce.php', 'function check_quantity($liveform)', "\n}\n");
	$update = strpos($check, 'UPDATE order_items SET quantity');
	pg_assert_true($update !== false && strpos($check, 'update_shipping_cost_for_ship_to($order_item[\'ship_to_id\'])') > $update, 'worked out for the new quantity');
	pg_assert_contains("\$order_item['ship_to_complete'] == 1", $check, 'only where a method is chosen');
}

// A required product that was off sale, sold out or deleted was "added to
// your order" on every submit, never was, and the order never went through.
function test_cart_product_changes_required_product_sold()
{
	$product = array('enabled' => '1', 'selection_type' => 'checkbox', 'inventory' => '1', 'inventory_quantity' => '2', 'backorder' => '0');
	pg_assert_same(true, pg_required_product_sold($product), 'in stock');
	pg_assert_same(true, pg_required_product_sold(array('inventory_quantity' => '0', 'backorder' => '1') + $product), 'back order');
	pg_assert_same(false, pg_required_product_sold(array('inventory_quantity' => '0') + $product), 'sold out');
	pg_assert_same(false, pg_required_product_sold(array('enabled' => '0') + $product), 'off sale');
	pg_assert_same(false, pg_required_product_sold(null), 'deleted');
	pg_assert_contains('Chair &lt;b&gt;', pg_required_product_error('Chair <b>'), 'the product that needs it is named, escaped');
}

function test_cart_product_changes_required_product_callers()
{
	foreach (array('submit_order.php', 'shopping_cart.php') as $file) {
		$source = pg_test_checkout_source($file);
		pg_assert_contains('if (!pg_required_product_add(', $source, $file . ' asks whether it went in');
		pg_assert_contains('if (!isset(pg_required_products_held(', $source, $file . ' looks inside the sets too');
		pg_assert_same(false, strpos($source, "['required_product'], 1, 0, '', '')") !== false, $file . ' does not add it unasked');
	}

	$loop = cart_product_changes_test_between('submit_order.php', '// loop through all order items in order to determine if all required products', "\$product['required_product']");
	pg_assert_contains('$lines_in_order, true)', $loop, 'a line just taken off requires nothing');
}

// A product switched off, or a quantity limit changed, while the shopper was
// at the bank: the payment's return took the line off and sent the paid
// shopper back, and the service's own message then refused to complete the
// order, as its lines no longer made the amount paid.
function test_cart_product_changes_payment_return_keeps_the_lines()
{
	$checks = cart_product_changes_test_between('submit_order.php', '$payment_returned = pg_payment_is_return_mode(', '/* begin: check that there are no free order items alone in a ship to */');
	pg_assert_same(2, substr_count($checks, 'foreach ($payment_returned ? array() : $products as $product) {'), 'gone lines stay, no required product is added');
	pg_assert_contains("if (!\$payment_returned) {\n        check_quantity(\$liveform);", $checks, 'quantities stay');
}

// A product switched to "shippable" after it was added stayed on a line that
// goes to nobody: the order was placed with no address and no shipping.
function test_cart_product_changes_line_needs_recipient()
{
	pg_assert_same(true, pg_cart_line_needs_recipient(true, '1', '0'), 'ships now, goes to nobody');
	pg_assert_same(false, pg_cart_line_needs_recipient(true, '1', '9'), 'has a recipient');
	pg_assert_same(false, pg_cart_line_needs_recipient(true, '0', '0'), 'does not ship');
	pg_assert_same(false, pg_cart_line_needs_recipient(false, '1', '0'), 'shipping is off');

	$prices = cart_product_changes_test_between('includes/fn/ecommerce.php', 'function update_order_item_prices()', "\n}\n");
	pg_assert_contains('pg_cart_line_give_recipient(', $prices, 'given when the cart is priced');
}

// The line kept the item code the product had when it was added, so an order
// placed later named a code the shop no longer had.
function test_cart_product_changes_line_takes_the_current_item_code()
{
	$prices = cart_product_changes_test_between('includes/fn/ecommerce.php', 'function update_order_item_prices()', "\n}\n");
	pg_assert_contains('UPDATE order_items SET product_name = ? WHERE id = ?', $prices, 'written when the cart is priced');
	pg_assert_contains('products.name AS current_name', $prices, 'from the product');
}

// A shop that changed its prices said nothing in an open cart: the line and
// the total moved, up or down, without a word before the payment.
function test_cart_product_changes_price_change_is_told()
{
	$line = array('offer_id' => 0, 'saved' => 0, 'quantity' => 1, 'product_selection_type' => 'checkbox', 'price' => '3995', 'product_price' => '4995');

	pg_assert_same(true, pg_cart_line_price_moved($line, 4995, false, true), 'raised');
	pg_assert_same(true, pg_cart_line_price_moved($line, 2495, false, true), 'lowered');
	pg_assert_same(false, pg_cart_line_price_moved($line, '3995', false, true), 'the same price');
	pg_assert_same(false, pg_cart_line_price_moved($line, 4995, false, false), 'another market, currency or account prices the cart');
	pg_assert_same(false, pg_cart_line_price_moved(array('saved' => 1) + $line, 4995, false, true), 'saved for later: in no total');
	pg_assert_same(false, pg_cart_line_price_moved(array('product_price' => '3995') + $line, 3500, true, true), "a member's agreed price on a line just added at the list price");
	pg_assert_same(true, pg_cart_line_price_moved($line, 3500, true, true), "a member's agreed price that changed");
}

function test_cart_product_changes_price_notice_is_told_once()
{
	$session = $_SESSION ?? null;
	$_SESSION = array('ecommerce' => array('order_id' => 7));

	pg_cart_price_change_keep(7, 31, array('short_description' => 'Pen <b>'), 3995, 4995);
	pg_cart_price_change_keep(7, 31, array('short_description' => 'Pen <b>'), 4995, 2495);
	pg_cart_price_change_keep(7, 32, array('product_name' => 'MUG'), 1000, 1200);
	pg_cart_price_change_keep(7, 32, array('product_name' => 'MUG'), 1200, 1000);

	$kept = pg_cart_price_changes_take(7);
	pg_assert_same(1, count($kept), 'a price that came back is not told');
	pg_assert_same(3995, $kept[31]['from'], 'from the price last seen');
	pg_assert_same(2495, $kept[31]['to'], 'to the price of now');
	pg_assert_same(array(), pg_cart_price_changes_take(7), 'told once');

	pg_cart_price_change_keep(7, 31, array('short_description' => 'Pen'), 3995, 4995);
	pg_assert_same(array(), pg_cart_price_changes_take(8), 'not on another cart');

	$_SESSION = $session;
}

function test_cart_product_changes_price_change_callers()
{
	$pricing = cart_product_changes_test_between('includes/fn/ecommerce.php', 'function update_order_item_prices()', "\n}\n");
	pg_assert_contains('pg_cart_line_price_moved(', $pricing, 'the pricing looks for a moved price');

	$check = cart_product_changes_test_between('includes/fn/ecommerce.php', 'function check_quantity($liveform)', '$order_items = db_items(');
	pg_assert_contains('pg_cart_price_change_notices(', $check, 'every cart and checkout page tells it');
}
