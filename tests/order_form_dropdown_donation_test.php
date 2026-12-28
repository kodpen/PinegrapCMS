<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a donation ordered through the order form's drop-down layout
 * (order_form.php): the cart follows the visitor's market before the line
 * is priced, and a donation with no price takes the amount typed in the
 * page's box, which every layout of the page draws.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');
}

// The drop-down layout's branch of the handler.
function _order_form_dropdown_donation_branch()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_form.php'));
	$start = strpos($source, "case 'drop-down selection':");
	return ($start === false) ? '' : substr($source, $start);
}

// pg_market_cart_sync() runs before pg_market_cart_price(), as on the
// product page: add_order_item() syncs only after the amount is fixed, and
// a donation line keeps its amount.
function test_order_form_dropdown_donation_syncs_market_first()
{
	$branch = _order_form_dropdown_donation_branch();
	$sync = strpos($branch, 'pg_market_cart_sync();');
	$price = strpos($branch, '$donation_amount = pg_market_cart_price(');
	pg_assert_true($sync !== false, 'the cart follows the market');
	pg_assert_true($price !== false, 'the donation is priced');
	pg_assert_true($sync !== false && $price !== false && $sync < $price, 'the sync comes first');
}

// A donation whose price is 0 takes the amount typed in the page's box; one
// that cannot be taken is said and no line is written.
function test_order_form_dropdown_donation_reads_the_amount()
{
	$branch = _order_form_dropdown_donation_branch();
	$guard = strpos($branch, 'if ($donation_amount <= 0) {');
	$read = strpos($branch, "pg_product_donation_read(\$liveform->get_field_value('donation_amount'),");
	$said = strpos($branch, "\$liveform->mark_error('donation_amount', h(\$donation_refusal));");
	$add = strpos($branch, 'add_order_item($liveform');
	pg_assert_true($guard !== false && $read !== false && $said !== false && $add !== false, 'read, said, added');
	pg_assert_true($guard < $read && $read < $said && $said < $add, 'in this order');
}

function _order_form_dropdown_donation_row($id, $name, $price, $more = array())
{
	return $more + array('id' => (string) $id, 'name' => 'P' . $id, 'short_description' => $name, 'selection_type' => 'donation',
		'price' => (string) $price, 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0');
}

// The box stands for the donations without a price the page can sell, and its
// label names them beside products with one.
function test_order_form_dropdown_donation_box()
{
	$open = _order_form_dropdown_donation_row(31, 'Any gift', 0);
	$gift = _order_form_dropdown_donation_row(32, 'Gift of 20', 2000);
	$gone = _order_form_dropdown_donation_row(33, 'Past drive', 0, array('inventory' => '1'));

	$box = pg_product_donation_list_box(array($open), 'order_form', 'amount-1');
	pg_assert_same(array(31), $box['ids']);
	pg_assert_same('', $box['for'], 'all of them ask');
	pg_assert_contains(' name="donation_amount" id="amount-1"', $box['html']);

	$box = pg_product_donation_list_box(array($open, $gift, $gone), 'order_form', 'amount-1');
	pg_assert_same(array(31, 33), $box['ids'], 'the ones shown without a price');
	pg_assert_same('Any gift', $box['for'], 'one sold out is not named');

	pg_assert_same('', pg_product_donation_list_box(array($gift, $gone), 'order_form', 'amount-1')['html'], 'none to ask for');
	pg_assert_same('', pg_product_donation_list_box(array(), 'order_form', 'amount-1')['html'], 'the list layout');
}

// What was typed before a refusal comes back in the box.
function test_order_form_dropdown_donation_box_keeps_what_was_typed()
{
	$before = $_SESSION['software']['liveforms']['order_form'] ?? null;
	$_SESSION['software']['liveforms']['order_form'] = array(array('product_id' => array('value' => '31'), 'donation_amount' => array('value' => 'abc', 'error' => true)));
	$box = pg_product_donation_list_box(array(_order_form_dropdown_donation_row(31, 'Any gift', 0)), 'order_form', 'amount-1');

	if ($before === null) {
		unset($_SESSION['software']['liveforms']['order_form']);
	} else {
		$_SESSION['software']['liveforms']['order_form'] = $before;
	}

	pg_assert_contains(' value="abc" aria-invalid="true"', $box['html']);
}

// Every way the page is drawn has the box: the two classic layouts and the
// widget.
function test_order_form_dropdown_donation_every_layout()
{
	$page = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_order_form.php'));
	pg_assert_contains("' . \$output_amount_row . '", $page, 'the system layout');
	pg_assert_contains("pg_product_donation_place(\$content, \$amount['html'],", $page, 'a layout file');
	pg_assert_same(2, substr_count($page, "in_array((int) \$product['id'], \$amount['ids'], true) ? ''"), 'no price in either pick list');

	$widget = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_form.php'));
	pg_assert_contains("pg_product_donation_place(\$rendered, \$amount['html'],", $widget, 'the widget');
}
