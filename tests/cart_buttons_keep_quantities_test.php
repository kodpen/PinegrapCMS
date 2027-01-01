<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a quantity typed in the cart and followed by a button other than
 * Update. The designed cart wrote the quantities with Update and Checkout
 * only: Apply took the offer code and the page came back with the old figure,
 * and so did removing another line. includes/fn/cart_posted_lines.php writes
 * them for every button now, before the button's own work.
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

function test_cart_posted_lines_are_written_for_every_button()
{
	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/cart_posted_lines_run.php')), true);

	// lines left | refused boxes | recipients charged again | a line changed
	pg_assert_same(array(
		'typed' => '1:3 2:2 3:1 4:1 8:1 |  | 9 | true',
		'untouched' => '1:1 2:1 3:1 4:1 8:1 |  |  | false',
		'refused beside typed' => '1:1 2:2 3:1 4:1 8:1 | quantities[1],quantities[4] | 9 | true',
		'letter' => '1:1 2:1 3:1 4:1 8:1 | quantities[1] |  | false',
		'gift line' => '1:1 2:1 3:1 4:1 8:1 |  |  | false',
		'another order' => '1:1 2:1 3:1 4:1 8:1 |  |  | false',
		'zero' => '2:1 3:1 4:1 8:1 |  |  | true',
		'leaving line' => '1:3 2:1 3:1 4:1 8:1 |  |  | true',
		'donation' => '1:1 2:1 3:1 4:1@2550 8:1 |  |  | true',
		'donation without a figure' => '1:1 2:1 3:1 4:1 8:1 | donations[4] |  | false',
		'lists' => '1:1 2:1 3:1 4:1 8:1 |  |  | false',
		'update as drawn' => '1:1 2:1 3:1 4:1 8:1 |  |  | true',
		'apply over a newer one' => '1:5 2:1 3:1 4:1 8:1 |  |  | false',
		'link on the payment page' => 'express_order 1:6 2:1 3:1 4:1 8:1 |  |  | NULL',
		'plain link opens no form' => 'NULL',
	), $out);
}

function test_cart_form_says_what_its_boxes_were_drawn_with()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_posted_lines.php');

	$items = array(
		array('item_id' => 4, 'qty' => 2, 'selection_type' => 'quantity', 'added_by_offer' => 0),
		array('item_id' => 5, 'qty' => 1, 'selection_type' => 'quantity', 'added_by_offer' => 1),
		array('item_id' => 6, 'qty' => 1, 'selection_type' => 'donation', 'added_by_offer' => 0),
	);

	pg_assert_same('<input type="hidden" name="quantities_drawn[4]" value="2"><input type="hidden" name="donations_drawn[6]" value="25,50">',
		pg_cart_boxes_drawn_html($items, function ($item) { return '25,50'; }));
}

// Apply and save for later save the cart form first, the code is taken after
// it, and the notice of the save waits for a line that changed.
function test_cart_action_saves_the_form_before_the_button()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/cart_action.php');

	$sent  = strpos($source, "\$cart_sent = isset(\$_POST['checkout_to'])\n    && (isset(\$_POST['submit_special_offer_code']) || isset(\$_POST['submit_save_for_later']) || isset(\$_POST['submit_restore_saved']));");
	$save  = strpos($source, 'pg_cart_posted_lines_save($lf, $oid, $_POST, array(\'as_drawn\' => $cart_update));');
	$code  = strpos($source, 'pg_cart_posted_offer_code($_POST, $stored_code)');
	$later = strpos($source, "\$_save_iid = isset(\$_POST['save_item_id'])");

	pg_assert_true(($sent !== false) && ($sent < $save), 'the buttons of the cart form');
	pg_assert_true(($save < $code) && ($code < $later), 'the quantities first');
	pg_assert_contains('!$checkout && ($cart_update || $cart_lines_changed)) {', $source, 'no notice where nothing changed');
}

// The remove link saves the other lines before its own leaves and the offers
// are worked out; the pages that draw such a link carry the script.
function test_remove_links_keep_the_typed_quantities()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/remove_item_from_cart.php');
	$owner  = strpos($source, "if (\$order_item['order_id'] != (");
	$keep   = strpos($source, 'pg_cart_posted_lines_keep(');

	pg_assert_true(($keep !== false) && ($owner < $keep) && ($keep < strpos($source, 'DELETE FROM order_items')) && ($keep < strpos($source, 'apply_offers_to_cart();')), 'after the ownership check, before the line leaves');

	foreach (array('includes/fn/widgets_cart.php' => 3, 'get_shopping_cart.php' => 2, 'get_express_order.php' => 1) as $file => $count) {
		pg_assert_same($count, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_cart_remove_link_script()'), $file);
	}
}

// "Complete Order" with another donation amount comes back with the new total.
function test_payment_page_asks_again_for_a_changed_donation()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_posted_lines.php');

	$items = array(array('id' => '7', 'price' => '2500'), array('id' => '8', 'price' => '900'));
	pg_assert_same(false, pg_cart_donations_changed($items, null), 'no box on the page');
	pg_assert_same(false, pg_cart_donations_changed($items, array('7' => array('1'))), 'a list');
	pg_assert_same(true, pg_cart_donations_changed($items, array('7' => 'abc')), 'no figure');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');
	$asked  = strpos($source, "pg_cart_donations_changed(\$order_items, \$_POST['donations'] ?? null)");
	pg_assert_true(($asked !== false) && ($asked < strpos($source, '// if the order has not been submitted yet, then update order items')), 'before the order is placed');
}
