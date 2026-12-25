<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mails an order sends its customer: the receipt (HTML from the classic
 * order receipt page, and plain text) and the cancellation e-mail. Which
 * order the receipt draws, how its shipping line, billing address and
 * payment method read, and in which currency the cancellation names the
 * total.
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

// A file's source with its comments blanked out.
function order_emails_test_code($file)
{
	$code = '';
	foreach (token_get_all((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)) as $token) {
		if (is_array($token)) {
			$code .= in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true) ? preg_replace('/[^\n]/', ' ', $token[1]) : $token[1];
		} else {
			$code .= $token;
		}
	}
	return $code;
}

// The body of a named function, from its signature to the closing brace at
// the start of a line.
function order_emails_test_function($file, $name)
{
	$code = order_emails_test_code($file);
	$start = strpos($code, 'function ' . $name . '(');
	if ($start === false) {
		return '';
	}
	$end = strpos($code, "\n}\n", $start);
	return substr($code, $start, ($end === false ? strlen($code) : $end + 3) - $start);
}

// The receipt e-mail draws the order it is sent for; a page shown to the
// visitor draws the order the session completed.
function test_order_emails_receipt_order_id()
{
	pg_assert_same(42, pg_order_receipt_order_id(array('order_id' => 42), array('completed_order_id' => 7)));
	pg_assert_same(42, pg_order_receipt_order_id(array('order_id' => '42'), array()));
	pg_assert_same(7, pg_order_receipt_order_id(array(), array('completed_order_id' => '7')));
	pg_assert_same(7, pg_order_receipt_order_id(array('order_id' => 0), array('completed_order_id' => 7)));
	pg_assert_same(0, pg_order_receipt_order_id(array(), null));
}

// The classic receipt page is told the e-mail's order, and reads it through
// the helper, never the session alone.
function test_order_emails_receipt_page_gets_the_mailed_order()
{
	$case = order_emails_test_code('get_page_content.php');
	$at = strpos($case, "get_order_receipt(array(");
	pg_assert_true($at !== false, 'get_page_content() draws the classic receipt');
	pg_assert_true(strpos(substr($case, $at, 400), "'order_id'") !== false, 'the e-mail\'s order id is passed to the classic receipt');

	$receipt = order_emails_test_code('get_order_receipt.php');
	pg_assert_same(2, substr_count($receipt, 'pg_order_receipt_order_id('), 'the display and the order query read the same order');
	pg_assert_same(false, strpos($receipt, "\$_SESSION['ecommerce']['completed_order_id'] ?? ''"), 'the order query no longer reads the session alone');
}

// A shipping method without a description leaves no "; " behind.
function test_order_emails_shipping_line()
{
	pg_assert_same('Standard', pg_order_receipt_shipping_line(array('Standard', '')));
	pg_assert_same('Standard; Requested Arrival Date: Friday', pg_order_receipt_shipping_line(array('Standard', 'Requested Arrival Date: Friday', ' ')));
	pg_assert_same('Standard; 2-3 days', pg_order_receipt_shipping_line(array('Standard', '2-3 days')));
	pg_assert_same('', pg_order_receipt_shipping_line(array('', '')));

	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php') as $file) {
		pg_assert_same(false, strpos(order_emails_test_code($file), "\$shipping_description .= '; ' . \$shipping_method_description"), $file . ' joins the description through the helper');
	}
}

// The billing city line drops the parts the address does not have.
function test_order_emails_city_line()
{
	pg_assert_same(array('Tire, İzmir 35900'), pg_address_lines(array('city' => 'Tire', 'state' => 'İzmir', 'zip_code' => '35900'), 'receipt'));
	pg_assert_same(array('Tire 35900'), pg_address_lines(array('city' => 'Tire', 'state' => '', 'zip_code' => '35900'), 'receipt'));
	pg_assert_same(array('İzmir 35900'), pg_address_lines(array('city' => '', 'state' => 'İzmir', 'zip_code' => '35900'), 'receipt'));
	pg_assert_same(array('Tire, İzmir'), pg_address_lines(array('city' => 'Tire', 'state' => 'İzmir', 'zip_code' => ''), 'receipt'));
	pg_assert_same(array(), pg_address_lines(array('city' => ' ', 'state' => '', 'zip_code' => ''), 'receipt'));

	$plain = order_emails_test_function('get_order_receipt_in_plain_text.php', 'get_order_receipt_in_plain_text_content');
	pg_assert_same(false, strpos($plain, "\$billing_city . ', ' . \$billing_state"), 'the plain-text receipt writes no lone comma');
	pg_assert_true(strpos($plain, "), 'receipt'))") !== false, 'the plain-text receipt asks the one function');
}

// A recurring line names its payment period in the order's language.
function test_order_emails_plain_text_recurring_period()
{
	$plain = order_emails_test_code('get_order_receipt_in_plain_text.php');
	pg_assert_same(false, strpos($plain, "', ' . \$recurring_payment_period . ', '"), 'the recurring line prints the period untranslated');
}

// The payment method is named as the checkout named it, in the order's
// language, and the HTML receipt's card type label is translated.
function test_order_emails_payment_method_label()
{
	$plain = order_emails_test_code('get_order_receipt_in_plain_text.php');
	pg_assert_same(false, strpos($plain, '$output_payment_method = $payment_method;'), 'plain text: raw method');
	pg_assert_true(strpos($plain, 'pg_order_payment_name_of($order_id, $payment_method)') !== false, 'plain text: method label');

	$html = order_emails_test_code('get_order_receipt.php');
	pg_assert_same(false, strpos($html, 'h($payment_method);'), 'HTML: raw method');
	pg_assert_same(false, strpos($html, '$payment_method_label = $payment_method;'), 'HTML layout: raw method');
	pg_assert_same(false, strpos($html, "'Card Type: '"), 'HTML: English card type label');
	pg_assert_true(substr_count($html, 'pg_order_payment_name_of($order_id, $payment_method)') >= 2, 'HTML: method label in both drawings');

	$name = order_emails_test_function('includes/fn/payments.php', 'pg_order_payment_name');
	pg_assert_true(strpos($name, 'return pg_payment_method_label($payment_method);') !== false, 'the name is the translated label');
}

// The cancellation e-mail names the total in the currency the order was
// charged in.
function test_order_emails_cancellation_total_currency()
{
	$send = order_emails_test_function('includes/fn/ecommerce.php', '_send_order_cancellation_email');
	pg_assert_same(false, strpos($send, 'BASE_CURRENCY_SYMBOL'), 'the total is not written with the base symbol');
	pg_assert_true(strpos($send, 'pg_order_money($order') !== false, 'the total is written in the order\'s currency');

	$select = order_emails_test_function('includes/fn/ecommerce.php', 'process_order_cancellation_locked');
	pg_assert_true(strpos($select, 'charged_currency') !== false, 'the cancellation reads the order\'s currency');
}

// A plain-text receipt writes a symbol kept as an entity (&#8378;) as its
// character; before, the amounts went out with no currency at all.
function test_order_emails_plain_text_symbol()
{
	pg_assert_same('₺', pg_plain_text_currency_symbol('&#8378;'));
	pg_assert_same('€', pg_plain_text_currency_symbol('&euro;'));
	pg_assert_same('$', pg_plain_text_currency_symbol('$'));
	pg_assert_same('', pg_plain_text_currency_symbol(''));
}

// A receipt leaves out a shipping or billing form field the customer left
// empty, and a form with no answer at all.
function test_order_emails_form_skips_empty_answers()
{
	$renderer = order_emails_test_function('includes/fn/content.php', 'get_submitted_form_content_with_form_fields');
	pg_assert_true(strpos($renderer, "\$properties['skip_empty']") !== false, 'the renderer takes skip_empty');

	foreach (array('get_order_receipt.php' => 3, 'get_order_receipt_in_plain_text.php' => 3) as $file => $count) {
		pg_assert_same($count, substr_count(order_emails_test_code($file), "'skip_empty' => true"), $file . ' asks for the answered fields only');
	}
}

// The e-mail copy of the receipt layout carries no phone-only label.
function test_order_emails_phone_labels_removed()
{
	pg_assert_same('<td>Chair</td>', pg_order_receipt_email_labels_removed('<td><span class="visible-xs-inline">Item:</span> Chair</td>'));
	pg_assert_same('<td><span class="other">x</span></td>', pg_order_receipt_email_labels_removed('<td><span class="other">x</span></td>'));
}
