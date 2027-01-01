<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fee of a submission typed in by staff
 * (includes/fn/typed_submission_fee.php): it is owed whatever the form
 * offers a visitor, its order is an unpaid offline payment billed to the
 * person of the answers, and the form's e-mails wait for the payment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/wide_address_lines.php');
require_once(__DIR__ . '/helpers/source_reader.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/typed_submission_fee.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_submission_fee.php');
}

function _test_typed_fee_settings($extra = array())
{
	return array_merge(array(
		'product_id' => 7, 'product_price' => 15000, 'amount_source' => 'product',
		'amount_field' => '', 'amount_min' => 0, 'amount_max' => 0, 'offline' => 0,
	), $extra);
}

function test_typed_fee_is_owed_whatever_the_form_offers()
{
	$fee = pg_typed_fee_owed(_test_typed_fee_settings(), array());

	pg_assert_same(true, $fee['ok']);
	pg_assert_same(15000, $fee['amount'], 'the product price');
	pg_assert_same(1, $fee['offline'], 'offline, though the form offers a visitor none');

	pg_assert_same(null, pg_typed_fee_owed(null, array()), 'no fee');
	pg_assert_same(null, pg_typed_fee_owed(_test_typed_fee_settings(array('product_price' => 0)), array()), 'a product priced 0');
}

function test_typed_fee_from_a_field()
{
	$settings = _test_typed_fee_settings(array('amount_source' => 'field', 'amount_field' => 'fee', 'amount_min' => 1000, 'amount_max' => 50000));

	pg_assert_same(12550, pg_typed_fee_owed($settings, array('fee' => '125.50'))['amount']);
	pg_assert_same(12550, pg_typed_fee_owed($settings, array('fee' => '125,50'))['amount'], 'a decimal comma');

	foreach (array('0', '0.00', '0,00', ' 0 ', array('0')) as $zero) {
		pg_assert_same(null, pg_typed_fee_owed($settings, array('fee' => $zero)), 'a fee of 0 writes no order');
	}

	foreach (array('', 'free', '-5') as $unread) {
		pg_assert_same('no_amount', pg_typed_fee_owed($settings, array('fee' => $unread))['error'], 'not a figure: refused, not lost');
	}

	pg_assert_same('no_amount', pg_typed_fee_owed($settings, array())['error'], 'the field is gone');
	pg_assert_same('below_min', pg_typed_fee_owed($settings, array('fee' => '5'))['error']);
	pg_assert_same('above_max', pg_typed_fee_owed($settings, array('fee' => '900'))['error']);
}

function test_typed_fee_answers_about_to_be_saved()
{
	$fields = array(
		array('id' => '3', 'contact_field' => '', 'type' => 'email address'),
		array('id' => '4', 'contact_field' => '', 'type' => 'email address'),
		array('id' => '5', 'contact_field' => '', 'type' => 'check box'),
	);
	$row = function ($id, $data, $type = 'email address') {
		return array('form_field_id' => $id, 'contact_field' => '', 'type' => $type, 'data' => $data);
	};
	$address = function ($rows, $given) use ($fields) {
		return pg_typed_fee_payer(pg_typed_fee_answers_given($rows, $fields, $given))['email_address'];
	};

	pg_assert_same('new@example.com', $address(array($row('3', 'old@example.com')), array('3' => 'new@example.com')), 'in the place of the stored one');
	pg_assert_same('new@example.com', $address(array(), array('3' => 'new@example.com')), 'a field without an answer yet');
	pg_assert_same('', $address(array($row('3', 'old@example.com')), array('3' => '')), 'emptied');
	pg_assert_same('', $address(array($row('3', 'a@example.com')), array('4' => 'b@example.com')), 'two addresses name nobody');
	pg_assert_same('a@example.com', $address(array($row('3', 'a@example.com')), array('5' => array('x', 'y'))), 'the other answers stay');
	pg_assert_same(array('x', 'y'), array_column(pg_typed_fee_answers_given(array($row('5', 'z', 'check box')), $fields, array('5' => array('x', 'y'))), 'data'), 'a choice of several');
}

function test_typed_fee_mails_page()
{
	$source = pg_test_function_source('pg_typed_fee_mails_page');

	pg_assert_contains('pg_typed_fee_payer(pg_typed_fee_answers($record_id, $given))', $source, 'the address the order is billed to');
	pg_assert_contains('pg_order_mail_page_kept($page_id)', $source, 'a deleted page sends nothing');
	pg_assert_contains('$answers = pg_typed_fee_answers($record_id);', pg_test_function_source('pg_typed_fee_write'), 'one reader for both');
	pg_assert_contains('pg_order_mail_page_kept($page_id)', pg_test_function_source('pg_order_mail_page_exists'));
}

function test_typed_fee_payer_is_the_person_of_the_answers()
{
	$payer = pg_typed_fee_payer(array(
		array('contact_field' => 'first_name', 'type' => 'text box', 'data' => ' Ada '),
		array('contact_field' => 'home_city', 'type' => 'text box', 'data' => 'Leeds'),
		array('contact_field' => 'opt_in_sms', 'type' => 'check box', 'data' => '1'),
		array('contact_field' => 'id', 'type' => 'text box', 'data' => '12'),
		array('contact_field' => '', 'type' => 'email address', 'data' => 'ada@example.com'),
	));

	pg_assert_same(array('first_name' => 'Ada', 'home_city' => 'Leeds', 'email_address' => 'ada@example.com'), $payer);

	$two = pg_typed_fee_payer(array(
		array('contact_field' => '', 'type' => 'email address', 'data' => 'a@example.com'),
		array('contact_field' => '', 'type' => 'email address', 'data' => 'b@example.com'),
	));
	pg_assert_same('', $two['email_address'], 'two addresses: nobody is guessed');

	$connected = pg_typed_fee_payer(array(
		array('contact_field' => '', 'type' => 'email address', 'data' => 'a@example.com'),
		array('contact_field' => 'email_address', 'type' => 'email address', 'data' => 'b@example.com'),
	));
	pg_assert_same('b@example.com', $connected['email_address'], 'the connected field decides');
}

function test_typed_fee_order_is_an_unpaid_offline_payment()
{
	$order = array('id' => 5, 'subtotal' => 15000, 'total' => 15000, 'reference_code' => 'ABC', 'billing_first_name' => 'Ada', 'payment_method' => '', 'transaction_id' => '');
	$done = pg_typed_fee_completion($order, array('recurring' => array()), array(array('id' => 1)), array('id' => 3, 'username' => 'clerk'), array(), 1700000000, false);

	pg_assert_same('Offline Payment', $done['values']['payment_method']);
	pg_assert_same(0, $done['values']['paid_at'], 'unpaid until staff record the payment');
	pg_assert_same(15000, $done['values']['total']);
	pg_assert_same('', $done['values']['user_id'], 'not an order of the member of staff');
	pg_assert_same(3, $done['context']['created_user_id']);
	pg_assert_same('Ada', $done['context']['order']['billing_first_name']);
	pg_assert_same(array(), $done['context']['receipt'], 'no receipt unless asked for');
	pg_assert_false(pg_order_complete_keeps_legal_documents($done['context']), 'nobody accepted a document');
	pg_assert_true(pg_order_awaiting_payment($done['values'] + array('status' => 'complete')), 'Record an offline payment is offered');
}

function test_typed_fee_wiring()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_submitted_form.php');
	$check = strpos($screen, 'pg_typed_fee_check(');
	$create = strpos($screen, 'pg_submitted_form_create($liveform');
	$write = strpos($screen, 'pg_typed_fee_write(');

	pg_assert_true(($check !== false) && ($check < $create) && ($create < $write), 'checked before the record, written after it');
	pg_assert_contains('$typed_fee = $complete_clicked ? pg_typed_fee_check(', $screen, 'a record saved for later owes nothing yet');
	pg_assert_contains("(\$typed_fee === null) && (\$liveform->get_field_value('send_notifications') == 1)", $screen, 'the form\'s e-mails wait for the payment');
	pg_assert_contains('pg_typed_fee_text(', $screen, 'the screen names the fee');
}
