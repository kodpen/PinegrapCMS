<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the part of the overdue reminders that writes to one account
 * (erp_overdue_notify_customer(), includes/erp/notify.php), run through the
 * automatic reminder with the mail and the database noted down: who is
 * written to, in which language, about which documents and what is stamped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

function _erp_overdue_customers_ran($more = '')
{
	$scene = '
		$orders = array(array("id" => 90, "paid_at" => 5, "gift_card_short" => 0), array("id" => 91, "status" => "cancelled", "paid_at" => 0));
		$site["refuse"] = array("account7@example.test");
		$rows = array(
			document(1, 1), document(2, 1, array("open" => 2500, "money_left" => 500, "money_held" => 2000, "held_deposits" => array("USD" => 700))),
			document(3, 2, array("currency" => "EUR", "phase" => "second", "notified_at" => 100, "customer_notified_at" => 100)), document(4, 2),
			document(5, 3, array("customer_wanted" => false)), document(6, 4, array("account_email" => "none")),
			document(7, 5, array("customer_notified_at" => 9)), document(8, 6, array("order_id" => 90)), document(9, 7),
			document(10, 8, array("money_left" => 0)), document(11, 9, array("order_id" => 91, "order_cancelled" => true)),
		);' . $more;
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_overdue_customers_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

function _erp_overdue_customers_did($ran, $what)
{
	return array_column($ran['did'], $what);
}

// Passed over: no wish to be written to, no address, already mailed at this
// notice, the order paid or cancelled, covered by the money on the account.
function test_erp_overdue_customer_account_who_and_what_is_stamped()
{
	$ran = _erp_overdue_customers_ran();

	pg_assert_same(array('sent' => 2, 'skipped' => 2, 'failed' => 1, 'texted' => 6), $ran['result']);
	pg_assert_same(array('account1@example.test', 'account2@example.test', 'account7@example.test'), array_column(_erp_overdue_customers_did($ran, 'email'), 'to'));
	// A refused mail stamps nothing.
	pg_assert_same(array(
		"UPDATE erp_invoices SET customer_notified_at = '1764800000' WHERE id IN (1,2)",
		"UPDATE erp_invoices SET customer_notified_at = '1764800000' WHERE id IN (3,4)",
	), _erp_overdue_customers_did($ran, 'db'));
	pg_assert_same(array('text', 'email', 'wait', 'db', 'email', 'wait', 'db', 'email', 'wait'), array_map('key', $ran['did']), 'the text first, the wait before each stamp');
}

function test_erp_overdue_customer_account_the_shop_reads_a_cancelled_order()
{
	$rows = explode('</tr>', _erp_overdue_customers_ran()['digest']);
	$told = array_filter($rows, function ($row) {
		return strpos($row, 'Its order was cancelled: the customer is not reminded of it.') !== false;
	});

	pg_assert_same(1, count($told));
	pg_assert_contains('INV-11<', reset($told));
}

function test_erp_overdue_customer_account_the_letter()
{
	$mails = _erp_overdue_customers_did(_erp_overdue_customers_ran(), 'email');
	$body = $mails[0]['body'];
	unset($mails[0]['body']);

	pg_assert_same(array(
		'to' => 'account1@example.test', 'from_name' => 'Shop & Co', 'from_email_address' => 'shop@example.test', 'reply_to' => 'shop@example.test',
		'subject' => '[site] Shop & Co - payment reminder', 'format' => 'html', 'type' => 'system', 'queue' => true, 'keep_refused' => 'handed',
	), $mails[0]);

	foreach (array('Dear Account 1,', 'INV-1', 'INV-2', 'Total outstanding: 125.00 USD', 'holds 20.00 USD', 'leaves 5.00 USD', '+1 555 0100') as $said) {
		pg_assert_contains($said, $body);
	}

	pg_assert_false(strpos($body, 'second reminder'), 'a first notice');
	// The account's own language, two currencies without one sum, the second notice.
	pg_assert_same('[tr] Shop & Co - payment reminder', $mails[1]['subject']);
	pg_assert_contains('[tr] This is our second reminder', $mails[1]['body']);
	pg_assert_contains('100.00 EUR', $mails[1]['body']);
	pg_assert_false(strpos($mails[1]['body'], '[site]'), 'one language in the whole letter');
	pg_assert_false(strpos($mails[1]['body'], 'Total outstanding'), 'two currencies have no one sum');
}

// The text message goes whatever the mail switch says.
function test_erp_overdue_customer_account_nothing_mailed_when_off()
{
	foreach (array('$site["switch"] = 0;' => 6, '$site["ready"] = false;' => 0) as $more => $texted) {
		$ran = _erp_overdue_customers_ran($more);
		pg_assert_same(array('sent' => 0, 'skipped' => 0, 'failed' => 0, 'texted' => $texted), $ran['result'], $more);
		pg_assert_same(array(), _erp_overdue_customers_did($ran, 'email'), $more);
	}
}

function test_erp_overdue_customer_account_address()
{
	pg_assert_same('a@example.test', erp_overdue_customer_address(array('account_email' => 'a@example.test', 'customer_wanted' => true)));
	pg_assert_same('', erp_overdue_customer_address(array('account_email' => 'a@example.test', 'customer_wanted' => false)));
	pg_assert_same('', erp_overdue_customer_address(array('account_email' => 'none', 'customer_wanted' => true)));
	pg_assert_same('', erp_overdue_customer_address(array('account_email' => '', 'customer_wanted' => true)));
}
