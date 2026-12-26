<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the correction of a placed order's tax number on View Order
 * (includes/fn/order_tax_edit.php, edit_order_tax_number.php): when it is
 * closed, what is checked, the write with its trail, and the held automatic
 * invoice asked again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

@include_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php');

function order_tax_edit_test_pair($number, $office = '')
{
	return array('tax_number' => $number, 'tax_office' => $office);
}

function test_order_tax_edit_is_closed_by_a_document()
{
	pg_assert_same('', pg_order_tax_edit_refusal('complete', false));
	pg_assert_same('', pg_order_tax_edit_refusal('exported', false));
	pg_assert_same('document', pg_order_tax_edit_refusal('complete', true));

	foreach (array('incomplete', 'cancelled', '') as $status) {
		pg_assert_same('status', pg_order_tax_edit_refusal($status, false), $status);
	}

	foreach (array('document', 'status', 'busy', 'missing') as $refusal) {
		pg_assert_true(pg_order_tax_edit_refusal_text($refusal) !== '', $refusal . ' says why');
	}

	pg_assert_same('', pg_order_tax_edit_refusal_text(''));
}

function test_order_tax_edit_checks_as_the_checkout_does()
{
	$check = function ($number, $office, $country, $stored = array('tax_number' => 'DE111', 'tax_office' => 'Berlin'), $was = null) {
		return pg_order_tax_edit_check($stored, order_tax_edit_test_pair($number, $office), ($was === null) ? $stored : $was, $country);
	};

	pg_assert_same(order_tax_edit_test_pair('DE222', 'Mitte'), $check(' DE222 ', ' Mitte ', 'DE')['values']);
	pg_assert_same(order_tax_edit_test_pair('3130557669', 'Kadıköy'), $check('313 055 7669', 'Kadıköy', 'TR')['values'], 'separators go');
	pg_assert_true($check('12345', '', 'TR')['error'] !== '', 'the Turkish form');
	pg_assert_same('', $check('12345', '', 'DE')['error'], 'no form is checked elsewhere');
	pg_assert_same(20, mb_strlen($check(str_repeat('7', 40), '', 'DE')['values']['tax_number']), 'cut to the column');

	$emptied = $check('', 'Berlin', 'TR');
	pg_assert_same(array('', order_tax_edit_test_pair('')), array($emptied['error'], $emptied['values']), 'emptied with its office: the card again');

	pg_assert_true($check('DE222', 'Berlin', 'DE')['changed']);
	pg_assert_false($check('DE111', 'Berlin', 'DE')['changed']);
	pg_assert_true($check('DE222', '', 'DE', order_tax_edit_test_pair('DE999'), order_tax_edit_test_pair('DE111'))['conflict'], 'somebody else changed it meanwhile');
	pg_assert_false($check('DE999', '', 'DE', order_tax_edit_test_pair('DE999'), order_tax_edit_test_pair('DE111'))['conflict'], 'to the same value');
}

// The invoice is asked for again only when the correction ended a hold, and
// where it waits for the shipment, only of an order that shipped.
function test_order_tax_edit_asks_the_held_invoice_again()
{
	pg_assert_true(pg_order_tax_edit_asks_again('order_paid', true, false, false));
	pg_assert_false(pg_order_tax_edit_asks_again('order_paid', false, false, false), 'it was not held');
	pg_assert_false(pg_order_tax_edit_asks_again('order_paid', true, true, false), 'the numbers still differ');
	pg_assert_false(pg_order_tax_edit_asks_again('order_shipped', true, false, false), 'not shipped yet');
	pg_assert_true(pg_order_tax_edit_asks_again('order_shipped', true, false, true));
	pg_assert_false(pg_order_tax_edit_asks_again('off', true, false, true));
}

// The trail names both values, and an erasure empties the same keys.
function test_order_tax_edit_the_trail_is_erased_with_the_person()
{
	$row = pg_audit_row('update', 'order', 9, order_tax_edit_test_pair('DE111', 'Berlin'), order_tax_edit_test_pair('DE222', 'Mitte'), '1001');
	$text = json_encode($row, JSON_UNESCAPED_UNICODE);

	foreach (array('DE111', 'Berlin', 'DE222', 'Mitte') as $value) {
		pg_assert_contains($value, $text, 'the trail keeps ' . $value);
	}

	$erased = pg_privacy_erase_audit_fields()['order'];
	pg_assert_same(array('', ''), array($erased['tax_number'] ?? null, $erased['tax_office'] ?? null));
}

function test_order_tax_edit_the_screen_and_the_save()
{
	$screen = (string) @file_get_contents(PG_FUNCTIONS_DIR . '/edit_order_tax_number.php');
	$module = (string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php');
	$view = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_contains('validate_ecommerce_access($user)', $screen);
	pg_assert_contains('validate_token_field()', $screen);

	$save = substr($module, (int) strpos($module, 'function pg_order_tax_edit_save('));
	$lock = strpos($save, 'pg_order_ship_mark_lock(');
	$asked = strpos($save, 'pg_order_tax_edit_refusal(');
	$write = strpos($save, 'pg_order_tax_write(');
	pg_assert_true(($lock !== false) && ($lock < $asked) && ($asked < $write), 'asked again under the lock, before the write');
	pg_assert_contains('last_modified_timestamp', $save, 'the API finds the order');
	pg_assert_contains("pg_audit('update', 'order'", $save);

	pg_assert_contains('pg_order_tax_view_rows(', $view, 'View Order reads the order\'s number');
	pg_assert_contains('pg_order_tax_edit_url(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php'), 'the ERP\'s line points here');
}
