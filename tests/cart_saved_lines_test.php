<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Lines saved for later in the cart (cart_action.php, includes/fn/ecommerce.php):
 * what a cart update leaves alone, what bringing one back does, and
 * recipients whose every line is saved.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');

function cart_saved_lines_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// Updating the cart wrote the product's own schedule over the one chosen on a
// saved subscription line (its boxes are not on the page), and on a gateway
// that needs a number of payments held the checkout up for it.
function test_cart_saved_lines_keep_their_schedule()
{
	$source = cart_saved_lines_test_source('cart_action.php');
	$from = strpos($source, '$_rec_rows = db_items(');

	pg_assert_true($from !== false, 'the schedule query is found');
	pg_assert_contains("pg_order_item_active_sql('oi')", substr($source, $from, strpos($source, ');', $from) + 60 - $from), 'only the lines in the cart');
}

// A plain line joins the cart's line of the same product; one with answers of
// its own does not.
function test_cart_saved_lines_restore_joins()
{
	$line = array('added_by_offer' => '0', 'form' => '0', 'part_form' => '0', 'gift_card' => '0', 'recurring' => '0');

	pg_assert_same(true, pg_cart_restore_joins($line), 'a plain product');

	foreach (array_keys($line) as $own) {
		pg_assert_same(false, pg_cart_restore_joins(array($own => '1') + $line), $own);
	}
}

// A sold out line was brought back, reported as restored, and deleted by the
// stock check of the page it led to; brought back beside a line of the same
// product it passed the product's maximum quantity.
function test_cart_saved_lines_restore_goes_through_its_helpers()
{
	$source = cart_saved_lines_test_source('cart_action.php');

	pg_assert_contains('pg_cart_restore_unavailable($_save_iid)', $source, 'the stock is asked first');
	pg_assert_contains('pg_cart_restore_line($_save_iid)', $source, 'the line joins the cart');
	pg_assert_same(0, preg_match('/SET saved_for_later = 0/', $source), 'no bare switch left');
}

// A recipient whose every line is saved for later was still asked for an
// address and a shipping method: the designer express order drew its empty
// form, the classic checkout sent the shopper to it, and the order preview
// refused the order until it was filled in.
function test_cart_saved_lines_recipient_is_not_asked_for()
{
	foreach (array('express_order.php' => 2, 'includes/fn/widgets_cart.php' => 2, 'shopping_cart.php' => 1, 'includes/fn/cart_restored_shipping.php' => 1, 'includes/fn/checkout_next_recipient.php' => 1, 'submit_order.php' => 1) as $file => $uses) {
		pg_assert_same($uses, substr_count(cart_saved_lines_test_source($file), 'pg_ship_to_active_sql()'), $file);
	}
}

// The placed order drops such a recipient with its saved lines.
function test_cart_saved_lines_recipient_leaves_the_placed_order()
{
	$source = cart_saved_lines_test_source('includes/fn/ecommerce.php');
	$from = strpos($source, 'function pg_order_drop_saved_lines(');

	pg_assert_contains('DELETE FROM ship_tos', substr($source, $from, strpos($source, "\n}\n", $from) - $from));
}

// A saved line of a product that was switched off was refused with one
// message and then taken off with a second one by the pricing after it.
function test_cart_saved_lines_outlive_a_product_that_is_switched_off()
{
	pg_assert_same(false, pg_cart_line_gone('9', '1', '0'), 'on sale, in the cart');
	pg_assert_same(true, pg_cart_line_gone('9', '0', '0'), 'switched off, in the cart');
	pg_assert_same(false, pg_cart_line_gone('9', '0', '1'), 'switched off, saved for later');
	pg_assert_same(true, pg_cart_line_gone(null, null, '1'), 'deleted: a saved line cannot come back');
	pg_assert_same(true, pg_cart_line_gone(null, null, '0'), 'deleted, in the cart');

	pg_assert_contains("pg_cart_line_gone(\$order_items[\$key]['product_id'], \$order_items[\$key]['product_enabled'], \$order_items[\$key]['saved'])", cart_saved_lines_test_source('includes/fn/ecommerce.php'), 'the pricing asks it');
	pg_assert_contains("pg_cart_line_gone(\$line['product_id'], \$line['enabled'], \$line['saved'])", cart_saved_lines_test_source('includes/fn/cart_product_changes.php'), 'and the check every cart page starts with');
}
