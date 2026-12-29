<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card's type and number on an order's receipts, on the buyer's
 * order page and on the printed order: a row is drawn only when the order
 * keeps the value (a renewal's order keeps neither).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The statements of a file from $start up to the $end that follows it, run
// with these values; what they left in $name.
function order_card_rows_run($file, $start, $end, $name, array $values)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$from = strpos($source, $start);
	$to = ($from !== false) ? strpos($source, $end, $from) : false;
	pg_assert_true($to !== false, $file . ': found');

	if ($to === false) {
		return '';
	}

	extract($values);
	${$name} = '';
	eval(substr($source, $from, $to - $from));

	return ${$name};
}

// A template's payment list, drawn with these values.
function order_card_rows_template($file, array $values)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $file);
	$from = strpos($source, "<h2><?=h(lang('Payment'))?></h2>");
	$to = strpos($source, '</dl>', (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), $file . ': found');
	extract($values);
	ob_start();
	eval('?>' . substr($source, $from, $to - $from));

	return ob_get_clean();
}

function order_card_rows_all($type, $number)
{
	$values = array('payment_method' => 'Credit/Debit Card', 'payment_method_label' => 'Credit/Debit Card', 'card_type' => $type, 'card_number' => $number,
		'paid_with' => pg_order_paid_with_method('Credit/Debit Card', $type) ? $type : '',
		'cardholder_row' => '', 'expiration_row' => '', 'card_verification_number_row' => '');
	$start = 'if (pg_order_paid_with_method($payment_method, $card_type)) {';
	$name = 'output_credit_debit_card_information';

	return array(
		'receipt'       => order_card_rows_run('get_order_receipt.php', $start, '$output_payment_information =', $name, $values),
		'plain receipt' => order_card_rows_run('get_order_receipt_in_plain_text.php', $start, '$output_payment_information .=', $name, $values),
		'order page'    => order_card_rows_run('get_view_order_screen_content.php', $start, '$output_payment_information =', $name, $values),
		'print'         => order_card_rows_run('print_order.php', '$output_credit_debit_card_information =' . "\n", "\n        \n", $name, $values),
		'receipt layout' => order_card_rows_template('order_receipt.php', $values),
		'order layout'  => order_card_rows_template('view_order.php', $values),
	);
}

function test_order_card_rows_of_a_renewal_are_left_out()
{
	foreach (order_card_rows_all('', '') as $where => $drawn) {
		pg_assert_false(strpos($drawn, 'Card Type'), $where . ': no empty card type');
		pg_assert_false(strpos($drawn, 'Card Number'), $where . ': no empty card number');
	}
}

function test_order_card_rows_of_a_card()
{
	foreach (order_card_rows_all('Visa', '************4242') as $where => $drawn) {
		pg_assert_true((strpos($drawn, 'Card Type') !== false) && (strpos($drawn, 'Visa') !== false), $where . ': card type');
		pg_assert_true((strpos($drawn, 'Card Number') !== false) && (strpos($drawn, '4242') !== false), $where . ': card number');
	}
}

// Klarna has no card: the buyer's order page names it as the receipt does.
function test_order_card_rows_of_a_method_that_is_no_card()
{
	$drawn = order_card_rows_all('Klarna', '');

	foreach (array('receipt', 'plain receipt', 'order page', 'receipt layout', 'order layout') as $where) {
		pg_assert_true((strpos($drawn[$where], 'Paid with') !== false) && (strpos($drawn[$where], 'Klarna') !== false), $where . ': paid with');
		pg_assert_false(strpos($drawn[$where], 'Card Number'), $where . ': no card number');
	}
}
