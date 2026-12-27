<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an account's cart before the sign-in (includes/fn/cart_held.php):
 * for whom it waits, that its page carries nothing of a person, what a post
 * changes, and that no other reader of the cart learns of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_saved.php');

function cart_held_test_row(array $change = array())
{
	return $change + array('id' => '11', 'product_name' => 'MUG-1', 'quantity' => '2', 'price' => '1250', 'ship_to_id' => '901',
		'added_by_offer' => '0', 'offer_id' => '0', 'offer_action_id' => '0', 'short_description' => 'Blue <mug>', 'image_name' => 'mug.jpg',
		'address_name' => 'blue-mug', 'enabled' => '1', 'selection_type' => 'quantity', 'form' => '0', 'gift_card' => '0');
}

function cart_held_test_lines()
{
	return pg_cart_held_lines_read(array(
		cart_held_test_row(array('id' => '10', 'ship_to_id' => '0')),
		cart_held_test_row(),
		cart_held_test_row(array('id' => '12', 'ship_to_id' => '950', 'form' => '1')),
		cart_held_test_row(array('id' => '13', 'ship_to_id' => '950', 'gift_card' => '1')),
		cart_held_test_row(array('id' => '14', 'ship_to_id' => '950', 'added_by_offer' => '1', 'offer_id' => '3', 'offer_action_id' => '4')),
		cart_held_test_row(array('id' => '15', 'ship_to_id' => '950', 'selection_type' => 'donation')),
	), 'product', '/shop/');
}

function test_cart_held_waits_for_its_account_alone()
{
	pg_assert_same(true, pg_cart_held_waits(array('user_id' => '7'), 0), 'a guest');
	pg_assert_same(true, pg_cart_held_waits(array('user_id' => '7'), 9), 'another account');
	pg_assert_same(false, pg_cart_held_waits(array('user_id' => '7'), 7), 'its own account');
	pg_assert_same(false, pg_cart_held_waits(array('user_id' => '0'), 0), 'a guest\'s cart');
	pg_assert_same(false, pg_cart_held_waits(null, 0));
}

// A recipient is a number; only a plain line's quantity can be changed.
function test_cart_held_lines()
{
	$lines = cart_held_test_lines();

	pg_assert_same(array(10 => 0, 11 => 1, 12 => 2, 13 => 2, 14 => 2, 15 => 2), array_combine(array_keys($lines), array_column($lines, 'recipient')));
	pg_assert_same(array(true, true, false, false, false, false), array_column($lines, 'counted'));
	pg_assert_same('/shop/product/blue-mug', $lines[11]['url']);
	pg_assert_same(false, strpos(json_encode($lines), '901'), 'the recipient\'s id stays out');
}

function test_cart_held_changes()
{
	$lines = cart_held_test_lines();
	$english = array('decimal' => '.', 'thousands' => ',');

	pg_assert_same(array(10 => 3, 11 => 0), pg_cart_held_changes($lines, array('quantities' => array('10' => '3', '11' => '0', '12' => '5', '13' => '5', '14' => '5', '15' => '5', '99' => '1')), $english));
	pg_assert_same(array(), pg_cart_held_changes($lines, array('quantities' => array('10' => '2', '11' => '-1')), $english), 'unchanged and no number');
	pg_assert_same(array(), pg_cart_held_changes($lines, array('quantities' => array('10' => array('1'), '11' => '')), $english));
	pg_assert_same(array(), pg_cart_held_changes($lines, array('quantities' => 'x'), $english));
	pg_assert_same(array(12 => 0), pg_cart_held_changes($lines, array('held_remove' => '12', 'quantities' => array('10' => '9')), $english));
	pg_assert_same(array(), pg_cart_held_changes($lines, array('held_remove' => '99')), 'a line of another cart');
	pg_assert_same(array(), pg_cart_held_changes($lines, array('held_remove' => array('12'))));
}

// The query names what is read: no recipient, form answer, gift card
// recipient or billing column is among it.
function test_cart_held_reads_nothing_of_a_person()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_held.php');
	preg_match_all('/"\s*(?:SELECT|UPDATE).*?"/s', $source, $queries);
	$read = implode("\n", $queries[0]);

	pg_assert_contains('order_items.price', $read);

	foreach (array('ship_tos', 'billing', 'form_data', 'gift_cards', 'address_book', 'contacts', 'reference_code', 'user_', 'email') as $word) {
		pg_assert_same(false, strpos($read, $word), $word);
	}

	pg_assert_same(false, strpos($source, "['reference_code']"), 'the cart\'s link is not drawn');
	pg_assert_same(false, strpos($source, "\$_SESSION['ecommerce']['order_id'] ="), 'it never becomes the session\'s order');
}

// The header's mini cart names no recipient and offers no removal: its
// address works on the session's cart, which this one is not.
function test_cart_held_list_items()
{
	$items = pg_cart_held_list_items(array(array('name' => 'Chair', 'qty' => 2, 'remove_url' => '/pinegrap/remove_item_from_cart.php?order_item_id=4', 'ship_to_id' => 31)));

	pg_assert_same(array(array('name' => 'Chair', 'qty' => 2, 'remove_url' => '', 'ship_to_id' => 0)), $items);
}

// Whatever else reads a cart goes by the session's order, which a waiting
// cart never is: only these files know of the cookie's cart at all.
function test_cart_held_is_known_to_no_other_reader()
{
	$allowed = array(
		'includes/fn/cart_held.php', 'includes/fn/cart_saved.php', 'includes/fn/designer.php', 'get_page_content.php', 'cart_action.php',
		'includes/fn/widgets_cart.php', 'includes/fn/widgets_cart_link.php', 'includes/fn/consent.php',
	);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($name, -4) === '.php') && (strpos($name, 'vendor/') === false) && (strpos($name, 'data/') !== 0)
			&& preg_match('/PG_CART_SAVED_COOKIE|pg_cart_held|pg_cart_saved_(?:kept|row)\b|\[\'cart_held\'\]/', (string) file_get_contents($file->getPathname()))) {
			$found[] = $name;
		}
	}

	pg_assert_same(array(), array_values(array_diff($found, $allowed)));

	// The pages that would read a cart are replaced before they are drawn.
	$designer = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$gate = strpos($designer, 'pg_cart_held_page($region_type)');
	pg_assert_true($gate !== false);

	foreach (array('shopping_cart', 'express_order', 'shipping_address_and_arrival', 'shipping_method', 'billing_information', 'order_preview') as $kind) {
		pg_assert_true($gate < strpos($designer, '_render_system_widget_' . $kind . '('), $kind);
	}

	$action = file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');
	pg_assert_true(strpos($action, "validate_token_field();\n") < strpos($action, 'pg_cart_held_post('));
	pg_assert_true(strpos($action, 'pg_cart_held_post(') < strpos($action, "\ninitialize_order();"));
}
