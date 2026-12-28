<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bank account a buyer who pays by transfer is told
 * (includes/fn/transfer_buyer_account.php): which account is taken, what is
 * said of it, and which orders say nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function transfer_buyer_account_test_account(array $over = array())
{
	return array_merge(array(
		'name' => 'Main till, do not show',
		'kind' => 'bank',
		'is_active' => 1,
		'currency' => 'TRY',
		'bank_name' => 'Ziraat',
		'iban' => 'TR330006100519786457841326',
		'balance' => 987654,
	), $over);
}

function transfer_buyer_account_test_order(array $over = array())
{
	return array_merge(array(
		'status' => 'complete',
		'payment_method' => 'Offline Payment',
		'transaction_id' => '',
		'paid_at' => 0,
		'total' => 25000,
		'refunded_amount' => 0,
		'refund_status' => '',
		'gift_card_short' => 0,
		'erp_on_account' => 0,
	), $over);
}

function test_transfer_account_pick_takes_the_first_that_fits()
{
	$account = 'transfer_buyer_account_test_account';
	$fits = array('bank' => 'Ziraat', 'iban' => 'TR330006100519786457841326', 'account' => '', 'code' => '', 'swift' => '');

	pg_assert_same($fits, pg_transfer_account_pick(array($account()), 'TRY', 'TRY'), 'the bank and the IBAN, nothing else');
	pg_assert_same('Second', pg_transfer_account_pick(array(
		$account(array('kind' => 'cash')),
		$account(array('is_active' => 0)),
		$account(array('iban' => '')),
		$account(array('iban' => '6457841-326')),
		$account(array('currency' => 'EUR')),
		$account(array('bank_name' => 'Second')),
		$account(array('bank_name' => 'Third')),
	), 'TRY', 'TRY')['bank']);
	pg_assert_same($fits, pg_transfer_account_pick(array($account(array('iban' => 'tr33 0006 1005 1978 6457 8413 26'))), 'TRY', 'TRY'), 'stored with spaces');
}

function test_transfer_account_pick_takes_an_account_number_where_no_iban_fits()
{
	$account = 'transfer_buyer_account_test_account';
	$number = $account(array('bank_name' => 'Maple', 'iban' => ' 003 01234 1234567 ', 'routing_code' => ' 01234-003 ', 'swift_code' => 'ABCDCA2T'));
	$fits = array('bank' => 'Maple', 'iban' => '', 'account' => '003 01234 1234567', 'code' => '01234-003', 'swift' => 'ABCDCA2T');

	pg_assert_same($fits, pg_transfer_account_pick(array($number), 'TRY', 'TRY'), 'the number as it was written');
	pg_assert_same('Ziraat', pg_transfer_account_pick(array($number, $account()), 'TRY', 'TRY')['bank'], 'an account with an IBAN goes first');
	pg_assert_same('Maple', pg_transfer_account_pick(array($number, $account(array('currency' => 'EUR'))), 'TRY', 'TRY')['bank'], 'an IBAN in another currency does not');
	pg_assert_same('Maple', pg_transfer_account_pick(array($number, $account(array('bank_name' => 'Second', 'iban' => '99999'))), 'TRY', 'TRY')['bank'], 'the first of two');
	pg_assert_same(null, pg_transfer_account_pick(array($account(array('iban' => 'ask us'))), 'TRY', 'TRY'), 'words are no number');
	pg_assert_same(null, pg_transfer_account_pick(array($account(array('iban' => '', 'swift_code' => 'ABCDCA2T'))), 'TRY', 'TRY'), 'codes alone are nothing to pay to');
	pg_assert_same(null, pg_transfer_account_pick(array($account(array('kind' => 'cash', 'iban' => '12345'))), 'TRY', 'TRY'), 'a cash till');
}

function test_transfer_words_name_only_what_is_filled_in()
{
	$account = array('bank' => 'Maple', 'iban' => '', 'account' => '003 01234 1234567', 'code' => '01234-003', 'swift' => 'ABCDCA2T');
	$words = pg_transfer_words($account, '1042', '$150.00', 0, 'CA');

	pg_assert_same(array('bank', 'account', 'code', 'swift', 'reference', 'amount'), array_keys($words['rows']));
	pg_assert_same("Pay by bank transfer to this account:\nBank: Maple\nAccount number: 003 01234 1234567\nTransit and institution number: 01234-003\nSWIFT code: ABCDCA2T\nPayment reference: 1042\nAmount to pay: \$150.00", pg_transfer_text($words));

	$page = pg_transfer_html($words, $account['account']);
	pg_assert_contains('data-pg-transfer-copy="003 01234 1234567"', $page, 'copied as written');
	pg_assert_contains('dir="ltr"', $page, 'its groups keep their order on a page read from right to left');

	$plain = pg_transfer_words(array('bank' => '', 'code' => '', 'swift' => '') + $account, '1042', '', 0, 'CA');
	pg_assert_same(array('account', 'reference'), array_keys($plain['rows']), 'no label without a value');

	$british = pg_transfer_words(array('bank' => '', 'iban' => 'GB82WEST12345698765432', 'account' => '', 'code' => '12-34-56', 'swift' => ''), '7', '', 0, 'GB');
	pg_assert_same(array(lang('Sort code'), '12-34-56'), $british['rows']['code'], 'a code beside an IBAN');
}

function test_transfer_is_said_on_the_classic_payment_steps()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	foreach (array('get_order_preview.php', 'get_express_order.php') as $file) {
		pg_assert_same(2, substr_count($read($file), "pg_transfer_checkout_label('Offline Payment')"), $file . ': system and custom layout');
		pg_assert_contains('pg_transfer_checkout_html();', $read($file), $file);
		pg_assert_contains('pg_transfer_checkout_html(true)', $read($file), $file);
	}
}

function test_transfer_account_pick_never_offers_another_currency()
{
	$blank = transfer_buyer_account_test_account(array('currency' => ''));

	pg_assert_same(null, pg_transfer_account_pick(array(transfer_buyer_account_test_account()), 'EUR', 'TRY'));
	pg_assert_same(null, pg_transfer_account_pick(array($blank), 'EUR', 'TRY'), 'a blank currency is the store\'s');
	pg_assert_same('Ziraat', pg_transfer_account_pick(array($blank), 'TRY', 'TRY')['bank']);
	pg_assert_same(null, pg_transfer_account_pick(array(transfer_buyer_account_test_account()), '', 'TRY'), 'an order whose currency is not known');
	pg_assert_same(null, pg_transfer_account_pick(array(), 'TRY', 'TRY'));
}

function test_transfer_days_are_said_only_while_they_last()
{
	pg_assert_same(5, pg_transfer_pay_days(5, 0, 1000000), 'the payment step');
	pg_assert_same(5, pg_transfer_pay_days(5, 1000000, 1000000 + 5 * 86400));
	pg_assert_same(0, pg_transfer_pay_days(5, 1000000, 1000001 + 5 * 86400));
	pg_assert_same(0, pg_transfer_pay_days(0, 1000000, 1000000), 'the setting is off');
}

function test_transfer_order_awaits_only_what_is_open()
{
	$order = 'transfer_buyer_account_test_order';

	pg_assert_same(25000, pg_transfer_order_awaits($order(), 0));
	pg_assert_same(15000, pg_transfer_order_awaits($order(), 10000), 'paid in part');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('paid_at' => 1765000000)), 0), 'paid');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('status' => 'cancelled')), 0), 'cancelled');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('refunded_amount' => 100)), 0), 'refunded');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('refund_status' => 'refunded')), 0), 'refunded');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('total' => 0)), 0), 'nothing to pay');
	pg_assert_same(0, pg_transfer_order_awaits($order(), 25000), 'all of it came');

	$exchange = array('paid_at' => 1765000000, 'gift_card_short' => 100, 'follows_kind' => 'exchange');
	pg_assert_same(100, pg_transfer_order_awaits($order($exchange), 0), 'an exchange asks for the difference alone');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('gift_card_short' => 0) + $exchange), 0), 'paid');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('status' => 'cancelled') + $exchange), 0), 'cancelled');
	pg_assert_same(0, pg_transfer_order_awaits($order(array('follows_kind' => '') + $exchange), 0), 'a rest of gift cards beside a payment that came');
}

function test_transfer_order_is_not_on_account_or_on_delivery()
{
	$order = 'transfer_buyer_account_test_order';

	pg_assert_same(true, pg_transfer_order_is_one($order(), false));
	pg_assert_same(false, pg_transfer_order_is_one($order(array('hands_over' => 1)), true), 'cash on delivery');
	pg_assert_same(true, pg_transfer_order_is_one($order(array('hands_over' => 0)), true), 'no goods: paid by transfer');
	pg_assert_same(false, pg_transfer_order_is_one($order(array('erp_on_account' => 1)), false));
	pg_assert_same(false, pg_transfer_order_is_one($order(array('payment_method' => 'Credit/Debit Card')), false));
}

function test_transfer_words_on_the_payment_step_name_no_number()
{
	$account = array('bank' => 'Ziraat <b>', 'iban' => 'TR330006100519786457841326');
	$step = pg_transfer_html(pg_transfer_words($account, '', '', 5), $account['iban'], 'here');

	pg_assert_contains('TR33 0006 1005 1978 6457 8413 26', $step);
	pg_assert_contains('Ziraat &lt;b&gt;', $step);
	pg_assert_contains('Your order number is the payment reference.', $step);
	pg_assert_contains('Please pay within 5 day(s) of your order.', $step);
	pg_assert_same(false, strpos($step, 'Payment reference'));
	pg_assert_contains('data-pg-transfer="here"', $step);
}

function test_transfer_box_goes_where_nothing_is_due()
{
	// The designed checkout disables its methods at a total of 0.
	pg_assert_contains('box.hidden=!(p&&!p.disabled&&p.value==="Offline Payment")', pg_transfer_script());
}

function test_transfer_words_of_an_order_in_the_mail()
{
	$words = pg_transfer_words(array('bank' => '', 'iban' => 'DE89370400440532013000'), '1042', '€150.00', 0);
	$mail = pg_transfer_html($words);

	pg_assert_same(false, strpos($mail, '<script'));
	pg_assert_same(false, strpos($mail, '<button'));
	pg_assert_same("Pay by bank transfer to this account:\nIBAN: DE89 3704 0044 0532 0130 00\nPayment reference: 1042\nAmount to pay: €150.00", pg_transfer_text($words));
}

function test_transfer_box_in_an_order_view_tree_keeps_its_nodes()
{
	$card = array('type' => 'el', 'props' => array('tag' => 'div', '_bindings' => array('text' => '__payment_method')), 'children' => array());
	$messages = array('type' => 'content', 'props' => array('contentType' => 'messages'), 'children' => array());

	foreach (array(
		'under the messages' => array(array($messages, $card), 1),
		'at the top without them' => array(array($card), 0),
	) as $label => $case) {
		$tree = array('type' => 'root', 'children' => $case[0]);
		pg_transfer_html_into_tree($tree, '');
		pg_assert_same($case[0], $tree['children'], $label . ': nothing to say');

		pg_transfer_html_into_tree($tree, '<p>box</p>');
		$box = array_splice($tree['children'], $case[1], 1);
		pg_assert_same('<p>box</p>', $box[0]['props']['html'], $label);
		pg_assert_same($case[0], $tree['children'], $label . ': the payment card is as it was');
	}
}

function test_transfer_without_the_erp_changes_nothing()
{
	if (defined('ERP_ENABLED') && ERP_ENABLED) {
		return;
	}

	pg_assert_same(null, pg_transfer_checkout_account());
	pg_assert_same('', pg_transfer_checkout_html());
	pg_assert_same('Offline Payment', pg_transfer_checkout_label('Offline Payment'));
	pg_assert_same('Offline Payment', pg_transfer_order_name('Offline Payment', 5));
	pg_assert_same('', pg_transfer_order_html(5));
	pg_assert_same('', pg_transfer_order_text(5));
}

// The designed one-page checkout: every design template's shop has it.
function test_transfer_account_on_the_designed_checkout()
{
	pg_assert_contains('pg_transfer_checkout_label($method)', pg_test_function_source('_eo_payment_method_label_html'));

	foreach (array('_eo_render_payment_methods_only', '_eo_render_payment_methods') as $function) {
		pg_assert_contains('_eo_transfer_box_html($methods)', pg_test_function_source($function), $function);
	}

	pg_assert_same('', _eo_transfer_box_html(array('Credit/Debit Card')), 'no transfer among the methods');
}
