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

function cart_saved_lines_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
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
