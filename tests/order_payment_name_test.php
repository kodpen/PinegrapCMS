<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the payment method's name on the customer's receipt, its mail and
 * the classic View Order page (pg_order_payment_name(), includes/fn/payments.php).
 * They read the label the checkout left in the session, so after an order put
 * on the account every bank transfer order of the customer read "Put it on my
 * account", and the order on the account read "Offline Payment" on the next
 * visit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_payment_name_follows_the_order()
{
	pg_assert_same('Put it on my account', pg_order_payment_name('Offline Payment', true, ''), 'on the account, a later visit');
	pg_assert_same('Put it on my account', pg_order_payment_name('Offline Payment', true, 'Bill Me Later'), 'on the account, another order\'s label in the session');
	pg_assert_same('Offline Payment', pg_order_payment_name('Offline Payment', false, 'Put it on my account'), 'a transfer after an order on the account');
	pg_assert_same('Bill Me Later', pg_order_payment_name('Offline Payment', false, 'Bill Me Later'), 'the name the checkout page gave it');
	pg_assert_same('Offline Payment', pg_order_payment_name('Offline Payment', 0, null));
	pg_assert_same('Credit/Debit Card', pg_order_payment_name('Credit/Debit Card', false, 'Bill Me Later'), 'another method is never called that');
}

// The four classic screens ask the order, none reads the session itself.
function test_order_payment_name_is_what_the_screens_print()
{
	foreach (array('get_order_receipt.php' => 2, 'get_order_receipt_in_plain_text.php' => 1, 'get_view_order_screen_content.php' => 2) as $file => $count) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($count, substr_count($source, 'pg_order_payment_name_of($order_id, $payment_method)'), $file);
		pg_assert_false(strpos($source, 'offline_payment_label') !== false, $file . ' does not read the session\'s label');
	}
}
