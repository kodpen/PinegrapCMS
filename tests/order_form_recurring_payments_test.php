<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number of payments a recurring product's schedule posts to
 * the order form (pg_of_payments_check()). Only the two gateways with a
 * range were checked, so on any other site "3.5", "-2" or "abc" reached the
 * unsigned order_items.recurring_number_of_payments column after the line
 * was added, and the visitor saw "Query failed.".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A blank box is no limit (0); a whole number is stored as one.
function test_order_form_recurring_payments_whole_numbers()
{
	pg_assert_same(array(0, ''), pg_of_payments_check('', false, ''), 'blank');
	pg_assert_same(array(0, ''), pg_of_payments_check('  ', false, ''), 'spaces');
	pg_assert_same(array(12, ''), pg_of_payments_check('12', false, ''), 'twelve');
	pg_assert_same(array(12, ''), pg_of_payments_check(' 12 ', true, 'PayPal'), 'spaces around');
}

// 0 is stored for "no limit": typed, it is refused with the way to ask for
// that, however it is written. A gateway that needs a number names its range.
function test_order_form_recurring_payments_refuses_a_typed_zero()
{
	$error = lang('Number of Payments may not be 0. Leave it empty for no limit.');
	$separators = array('decimal' => ',', 'thousands' => '.');
	foreach (array('0', '00', ' 0 ', '0,0', '0.0', '0,00', '000.000') as $value) {
		pg_assert_same(array(0, $error), pg_of_payments_check($value, false, '', $separators), '"' . $value . '"');
		pg_assert_same(array(0, $error), pg_of_payments_check($value, true, 'Authorize.Net', $separators), '"' . $value . '" with a gateway without a range');
		pg_assert_same(array(0, $error), pg_of_payments_check($value, false, 'ClearCommerce', $separators), '"' . $value . '" without card payments');
		pg_assert_same(array(0, lang('Number of Payments requires a value from 2-999.')), pg_of_payments_check($value, true, 'ClearCommerce', $separators), '"' . $value . '" on ClearCommerce');
		pg_assert_same(array(0, lang('Number of Payments requires a value from 1-99.')), pg_of_payments_check($value, true, 'First Data Global Gateway', $separators), '"' . $value . '" on First Data');
	}
	pg_assert_same(array(0, lang('Number of Payments must be a whole number.')), pg_of_payments_check('0,5', false, '', $separators), 'a fraction is no zero');
	pg_assert_same(array(10, ''), pg_of_payments_check('10', false, '', $separators), 'ten');
}

// A stored 0 is an empty box on every screen, so a line posted back
// untouched is not refused.
function test_order_form_recurring_payments_stored_zero_is_an_empty_box()
{
	foreach (array('get_order_form.php' => 2, 'get_shopping_cart.php' => 2, 'get_express_order.php' => 2) as $file => $screens) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($screens, preg_match_all("/if \(trim\(\(string\) \\\$form->get(?:_field_value)?\('recurring_number_of_payments_' \. [^)]+\)\) === '0'\) \{\s+\\\$form->(?:set|assign_field_value)\('recurring_number_of_payments_' \. [^,]+, ''\);/", $source), $file);
	}

	pg_widget_load('cart');
	$row = array('item_id' => 7, 'recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => '0', 'recurring_start_date' => '2030-01-02');
	pg_assert_same('', _pg_cart_recurring_schedule($row, null)['payments'], 'the designed cart and express order');

	$product = array('id' => 7, 'payment_period' => 'Monthly', 'number_of_payments' => '0', 'start' => 0);
	pg_assert_same('', _pg_of_schedule_values($product, new pg_liveform_snapshot(array()), true)['count'], 'the designed order form');
}

// Anything that is not a whole number of at most nine digits is refused.
function test_order_form_recurring_payments_refuses_junk()
{
	$error = lang('Number of Payments must be a whole number.');
	foreach (array('3.5', '-2', 'abc', '1e3', '2,5', '1234567890', '+3') as $value) {
		pg_assert_same(array(0, $error), pg_of_payments_check($value, false, ''), $value);
	}
	pg_assert_same(array(0, $error), pg_of_payments_check(array('3'), false, ''), 'an array');
}

// The two gateways keep their ranges, only when the card is a payment method.
function test_order_form_recurring_payments_gateway_ranges()
{
	$cc = lang('Number of Payments requires a value from 2-999.');
	$fd = lang('Number of Payments requires a value from 1-99.');
	pg_assert_same(array(1, $cc), pg_of_payments_check('1', true, 'ClearCommerce'), 'ClearCommerce one');
	pg_assert_same(array(1000, $cc), pg_of_payments_check('1000', true, 'ClearCommerce'), 'ClearCommerce 1000');
	pg_assert_same(array(2, ''), pg_of_payments_check('2', true, 'ClearCommerce'), 'ClearCommerce two');
	pg_assert_same(array(100, $fd), pg_of_payments_check('100', true, 'First Data Global Gateway'), 'First Data 100');
	pg_assert_same(array(99, ''), pg_of_payments_check('99', true, 'First Data Global Gateway'), 'First Data 99');
	pg_assert_same(array(1000, ''), pg_of_payments_check('1000', false, 'ClearCommerce'), 'no card payments');
}

// The handler stores the checked number, never the posted text.
function test_order_form_recurring_payments_handler_uses_check()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_form.php');
	pg_assert_contains('pg_of_payments_check(', $source, 'the handler checks the number');
	pg_assert_false(strpos($source, "\$recurring_number_of_payments = \$liveform->get_field_value(") !== false, 'the posted text is not stored');
}
