<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an offer or affiliate code typed on the express order page and
 * sent with "Complete Order" (pg_express_order_code_changed(),
 * includes/fn/widgets_express_order.php): the order is not placed without
 * the code, the page comes back with it and the new total.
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

// The box as the order holds it, or no box on the page: the order goes on.
function test_express_order_code_submit_unchanged()
{
	pg_assert_false(pg_express_order_code_changed('YAZ', 'YAZ'), 'same code');
	pg_assert_false(pg_express_order_code_changed(' yaz ', 'YAZ'), 'case and outer spaces make no other code');
	pg_assert_false(pg_express_order_code_changed('', ''), 'an empty box, no code on the order');
	pg_assert_false(pg_express_order_code_changed('', null), 'an empty box, no order row');
	pg_assert_false(pg_express_order_code_changed(null, 'YAZ'), 'no box on the page');
	pg_assert_false(pg_express_order_code_changed(array('KIS'), 'YAZ'), 'a list is no code');
}

// A code typed, replaced or emptied holds the purchase back.
function test_express_order_code_submit_changed()
{
	pg_assert_true(pg_express_order_code_changed('YAZ', ''), 'a first code');
	pg_assert_true(pg_express_order_code_changed('KIS', 'YAZ'), 'another code');
	pg_assert_true(pg_express_order_code_changed('', 'YAZ'), 'the code taken out');
	pg_assert_true(pg_express_order_code_changed('10', '1e1'), 'numbers are compared as text');
}

// The page asks it for a purchase only, never on the way back from a payment
// service, and before the block that takes the code. The notice belongs to a
// code that was taken: a refused one has its own words.
function test_express_order_code_submit_asked_before_the_update()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');

	$asked  = strpos($source, 'if ($order_submitted && !$is_gateway_return && pg_express_order_code_changed(');
	$update = strpos($source, '// if the order has not been submitted yet, then update order items');
	$else   = strpos($source, '} else {', (int) strpos($source, 'if ($special_offer_code_refused) {'));
	$notice = strpos($source, "lang('Your offer code has been updated. Please review the new total and submit the order again.')");

	pg_assert_true($asked !== false, 'the purchase asks whether the code changed');
	pg_assert_true(($asked !== false) && ($asked < $update), 'asked before the update block');
	pg_assert_true(($notice !== false) && ($notice > $else), 'the notice is in the branch of a code that is kept');
}
