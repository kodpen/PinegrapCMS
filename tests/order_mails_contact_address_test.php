<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mails of an order that stores no e-mail address, a counter
 * sale above all: they go to its contact's (includes/fn/order_mail_address.php),
 * and a sale paid later tells its buyer (includes/fn/order_paid_mail.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Sends the payment mail of an order on rows of the test's own.
 *
 * @param array  $order   orders row
 * @param string $address pg_order_mail_address()'s answer
 * @param array  $invoice what the receipts of a counter sale's invoice add up to
 * @param bool   $undone  the sale was paid once and its receipt undone
 * @return array to, log (Site Log lines written)
 */
function order_mails_contact_address_paid(array $order, $address, array $invoice = array(), $undone = false)
{
	$space = 'PgOrderMailsContactAddressTest';

	if (!function_exists($space . '\\db_item')) {
		$code = 'namespace ' . $space . '; use Throwable; const EMAIL_ADDRESS = "shop@example.test";'
			. ' function defined($name) { return $name === "EMAIL_ADDRESS"; }'
			. ' function db_item($sql) { return $GLOBALS["pg_contact_address_rows"][(strpos($sql, "erp_invoices") !== false) ? "invoice" : "order"]; }'
			. ' function pg_schema_has($table, $column = null) { return true; }'
			. ' function pg_order_paid_mail_counter_undone($order_id) { return $GLOBALS["pg_contact_address_rows"]["undone"]; }'
			. ' function pg_order_mail_address($order_id) { return $GLOBALS["pg_contact_address_rows"]["address"]; }'
			. ' function pg_order_mail_lang($order, $build) { return $build(); }'
			. ' function pg_order_paid_mail_url($order) { return ""; }'
			. ' function pg_order_paid_mail_memberships($order, $to) { return array(); }'
			. ' function pg_order_money($order, $amount) { return (string) $amount; }'
			. ' function pg_order_mail_to_contact_log($order, $to, $subject) { if (pg_order_mail_to_contact($order, $to)) { $GLOBALS["pg_contact_address_rows"]["log"]++; } }'
			. ' function email($mail) { $GLOBALS["pg_contact_address_rows"]["to"] = $mail["to"]; return true; }';

		foreach (array('pg_order_paid_mail_send', 'pg_order_paid_mail_to', 'pg_order_paid_mail_counter_paid_at') as $name) {
			$code .= "\n" . pg_test_function_source($name);
		}

		eval($code);
	}

	$GLOBALS['pg_contact_address_rows'] = array('order' => $order, 'invoice' => $invoice, 'address' => $address, 'undone' => $undone, 'to' => '', 'log' => 0);
	call_user_func($space . '\\pg_order_paid_mail_send', 9);

	return array($GLOBALS['pg_contact_address_rows']['to'], $GLOBALS['pg_contact_address_rows']['log']);
}

function order_mails_contact_address_sale(array $more = array())
{
	return $more + array('id' => 9, 'order_number' => '1004', 'status' => 'complete', 'type' => 'local', 'total' => 1618, 'paid_at' => 0, 'billing_email_address' => null);
}

function test_order_mails_contact_address_counter_sale_paid_later()
{
	$sale = order_mails_contact_address_sale();
	$paid = array('grand_total' => 1618, 'paid' => 1618, 'paid_at' => time());

	pg_assert_same(array('ada@example.test', 1), order_mails_contact_address_paid($sale, 'ada@example.test', $paid), 'the contact is told, and the log says so');
	pg_assert_same(array('', 0), order_mails_contact_address_paid($sale, '', $paid), 'a walk-in sale');
	pg_assert_same(array('', 0), order_mails_contact_address_paid($sale, 'ada@example.test'), 'no receipt stands');
	pg_assert_same(array('', 0), order_mails_contact_address_paid($sale, 'ada@example.test', $paid, true), 'paid before, undone and recorded again');
	pg_assert_same(array('', 0), order_mails_contact_address_paid(array('status' => 'cancelled') + $sale, 'ada@example.test', $paid), 'cancelled');
}

function test_order_mails_contact_address_online_order()
{
	$order = order_mails_contact_address_sale(array('type' => 'online', 'paid_at' => 1765000000, 'billing_email_address' => 'Ada@example.test'));

	pg_assert_same(array('ada@example.test', 0), order_mails_contact_address_paid($order, 'ada@example.test'), 'the order\'s own address needs no line');
	pg_assert_same(array('new@example.test', 1), order_mails_contact_address_paid($order, 'new@example.test'), 'the customer has another since');
}

// Money recorded long ago and allocated now, or goods brought back, is no
// payment that just arrived.
function test_order_mails_contact_address_counter_sale_payment_of_now()
{
	$now = 1766000000;
	$row = array('grand_total' => 1618, 'paid' => 1618, 'paid_at' => $now - 60);

	pg_assert_same($now - 60, pg_order_paid_mail_counter_told($row, $now));
	pg_assert_same(0, pg_order_paid_mail_counter_told(array('paid_at' => $now - 90 * 86400) + $row, $now), 'a receipt from before');
	pg_assert_same(0, pg_order_paid_mail_counter_told(array('paid' => 1000) + $row, $now), 'the rest was closed by a return');
	pg_assert_same(0, pg_order_paid_mail_counter_told(array('grand_total' => 0, 'paid' => 0) + $row, $now), 'nothing to pay');
	pg_assert_same(0, pg_order_paid_mail_counter_told(array(), $now));
}

// Money taken while the sale is completed waited for nobody.
function test_order_mails_contact_address_the_till_sends_none()
{
	pg_assert_false(pg_order_paid_mail_at_till(9));
	pg_order_paid_mail_at_till(9, true);
	pg_assert_true(pg_order_paid_mail_at_till(9));
	pg_assert_false(pg_order_paid_mail_at_till(10), 'another order');
	pg_order_paid_mail_at_till(9, false);
	pg_assert_false(pg_order_paid_mail_at_till(9), 'a receipt later in the same request');

	$sale = pg_test_function_source('pg_local_order_complete');
	$held = strpos($sale, 'pg_order_paid_mail_at_till($order_id, true);');
	pg_assert_true(($held !== false) && ($held < strpos($sale, 'erp_invoice_from_order(')), 'before the first receipt can be written');
	pg_assert_same(substr_count(substr($sale, $held), 'return local_sale_'), substr_count($sale, 'pg_order_paid_mail_at_till($order_id, false);'), 'let go at every end');

	$ask = pg_test_function_source('pg_order_paid_mail');
	pg_assert_true(strpos($ask, 'pg_order_paid_mail_at_till($order_id)') < strpos($ask, 'pg_order_paid_mail_send('));
}

function test_order_mails_contact_address_the_receipt_asks_once()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

	pg_assert_contains("if (((string) \$invoice['status'] !== 'paid') && is_array(\$order_row) && pg_order_is_counter_sale(\$order_row)) {", $source, 'only when the invoice becomes paid');
	pg_assert_contains("pg_order_paid_mail_counter_undone((int) \$invoice['order_id'], true);", $source, 'and not again after an undo');
}

function test_order_mails_contact_address_asked_by_every_mail()
{
	foreach (array('order_paid_mail', 'order_state_mails', 'order_refund_mail', 'feedback_sends') as $file) {
		pg_assert_contains('pg_order_mail_address(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'), $file);
	}

	foreach (array('calendar_event_notice', 'calendar_event_back') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
		pg_assert_contains('pg_order_mail_addresses(', $source, $file);
		pg_assert_false(strpos($source, "\$row['billing_email_address']"), $file);
	}

	pg_assert_same(0, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_mail.php'), 'billing_email_address'));
}

/**
 * The address the mail "Your pre-order is out" goes to, on an address of the
 * test's own.
 *
 * @param array  $order   orders row
 * @param string $address pg_order_mail_address()'s answer
 * @return string '' when nothing went out
 */
function order_mails_contact_address_preorder(array $order, $address)
{
	$space = 'PgPreorderOutAddressTest';

	if (!function_exists($space . '\\pg_preorder_open_mail')) {
		eval('namespace ' . $space . '; use Throwable; const EMAIL_ADDRESS = "shop@example.test"; const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "shop.example.test"; const PATH = "/";'
			. ' const PG_FUNCTIONS_DIR = "' . PG_FUNCTIONS_DIR . '";'
			. ' function defined($name) { return $name === "EMAIL_ADDRESS"; }'
			. ' function db_value($sql) { return ""; }'
			. ' function get_page_type_url($type) { return ""; }'
			. ' function pg_order_mail_address($order_id) { return $GLOBALS["pg_preorder_out"]["address"]; }'
			. ' function pg_order_mail_to_contact_log($order, $to, $subject) {}'
			. ' function pg_order_mail_lang($order, $build) { return array("subject" => "Out", "body" => "Out"); }'
			. ' function email($mail) { $GLOBALS["pg_preorder_out"]["to"] = $mail["to"]; return true; }'
			. "\n" . pg_test_function_source('pg_preorder_open_mail'));
	}

	$GLOBALS['pg_preorder_out'] = array('address' => $address, 'to' => '');
	call_user_func($space . '\\pg_preorder_open_mail', $order, array(), 5);

	return $GLOBALS['pg_preorder_out']['to'];
}

function test_order_mails_contact_address_preorder_out_months_later()
{
	$order = array('id' => 9, 'type' => '', 'contact_id' => 4, 'billing_email_address' => 'old@example.test', 'billing_first_name' => 'Ada', 'billing_last_name' => 'Berk');

	pg_assert_same('new@example.test', order_mails_contact_address_preorder($order, 'new@example.test'), 'the address the customer has on the day the files open');
	pg_assert_same('old@example.test', order_mails_contact_address_preorder($order, 'old@example.test'), 'no other address since');
	pg_assert_same('', order_mails_contact_address_preorder($order, ''), 'no address at all');
}
