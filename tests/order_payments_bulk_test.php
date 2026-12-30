<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payment Received for many orders at once (includes/fn/order_payments_bulk.php):
 * which orders are taken, one sum for each currency, one order after another
 * whatever happens to one of them, and with a till a receipt on each open
 * invoice, together with the mark or not at all. The recording runs in a PHP
 * process of its own against stand-ins for the order and ERP writers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/card_charge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_payment_known.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_order_payments_bulk_takes_only_orders_that_wait_for_a_carrier_or_a_bank()
{
	$waiting = array('status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0, 'total' => 5000, 'type' => 'online');

	pg_assert_same('', pg_order_payments_left_reason($waiting));
	pg_assert_same('', pg_order_payments_left_reason(array('status' => 'exported') + $waiting));
	pg_assert_same('cancelled', pg_order_payments_left_reason(array('status' => 'cancelled') + $waiting));
	pg_assert_same('incomplete', pg_order_payments_left_reason(array('status' => 'incomplete') + $waiting));
	pg_assert_same('paid', pg_order_payments_left_reason(array('paid_at' => 1000) + $waiting));
	pg_assert_same('not_waiting', pg_order_payments_left_reason(array('total' => 0) + $waiting), 'nothing to pay');
	pg_assert_same('service', pg_order_payments_left_reason(array('payment_method' => 'PayPal Checkout', 'transaction_id' => 'P1') + $waiting), 'PayPal still holds the money');

	unset($waiting['paid_at']);
	pg_assert_same('not_waiting', pg_order_payments_left_reason($waiting), 'a schema without recorded payments');
}

function test_order_payments_bulk_never_sums_two_currencies()
{
	$sums = pg_order_payments_add(array(), 'USD', 5000);
	$sums = pg_order_payments_add($sums, 'EUR', 3000);
	$sums = pg_order_payments_add($sums, 'USD', 1);

	pg_assert_same(array('USD' => array('count' => 2, 'amount' => 5001), 'EUR' => array('count' => 1, 'amount' => 3000)), $sums);
}

function test_order_payments_bulk_reads_the_currency_of_a_till()
{
	pg_assert_same('EUR', pg_order_payments_till_currency('eur', 'USD', true));
	pg_assert_same('USD', pg_order_payments_till_currency('', 'USD', true), 'a blank one is the store\'s');
	pg_assert_same('TRY', pg_order_payments_till_currency('TRY', 'USD', true));
	pg_assert_same('USD', pg_order_payments_till_currency('TRY', 'USD', false), 'the code every till was once written with');
	pg_assert_same('EUR', pg_order_payments_till_currency('EUR', 'USD', false));
}

function test_order_payments_bulk_refuses_a_posted_list_it_cannot_read()
{
	pg_assert_same(array(12 => 5000, 13 => 1), pg_order_payments_posted('{"12":5000,"13":1}', 500));

	foreach (array(null, array('12' => 5000), '', '[]', '{"12":"5000"}', '{"12":0}', '{"x":5}', '{"12":[5]}', '{"-1":5}') as $bad) {
		pg_assert_same(null, pg_order_payments_posted($bad, 500), json_encode($bad));
	}

	pg_assert_same(null, pg_order_payments_posted('{"1":1,"2":1,"3":1}', 2), 'more than one run takes');
}

function test_order_payments_bulk_names_the_orders_left_alone()
{
	$texts = pg_order_payments_left_texts(array('paid' => array('1005', '1006'), 'cancelled' => array(), 'gone' => array('77')));

	pg_assert_same(2, count($texts));
	pg_assert_contains('#1005, #1006', $texts[0]);
	pg_assert_false(strpos($texts[1], '77'), 'a deleted order has no number to name');
}

function test_order_payments_bulk_result_says_a_receipt_failed_after_the_mark()
{
	$texts = pg_order_payments_result_texts(array('sums' => array(), 'left' => array(), 'no_invoice' => array('1003'), 'errors' => array(
		array('number' => '1001', 'error' => 'why', 'recorded' => false),
		array('number' => '1002', 'error' => 'why', 'recorded' => true),
	)));

	pg_assert_same(array('warning', 'error', 'error'), array_column($texts, 'type'));
	pg_assert_contains('#1003', $texts[0]['text']);
	pg_assert_true($texts[1]['text'] !== str_replace('1002', '1001', $texts[2]['text']), 'the two are told apart');
}

// Orders 1 to 3 have an open invoice, 4 has none, 5 gets one by its payment,
// 6 is in another currency, 7 is a part its gift cards left and a transfer.
// The stand-ins keep a copy of everything at erp_tx_begin() and put it back
// at erp_tx_rollback(), as the database does.
function order_payments_bulk_test_run($steps)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/stand_in_files.php';
pg_test_stand_in_files(array('/includes/erp/bootstrap.php'));
define('BASE_CURRENCY_CODE', 'USD');
$db = array('orders' => array(), 'invoices' => array(), 'receipts' => array(), 'pressed' => array());
foreach (range(1, 7) as $id) {
	$db['orders'][$id] = array('id' => $id, 'order_number' => 1000 + $id, 'status' => 'complete', 'paid_at' => 0, 'total' => 100 * $id, 'gift_card_short' => ($id === 7) ? 50 : 0, 'charged_currency' => ($id === 6) ? 'EUR' : 'USD');
}
foreach (array(1, 2, 3, 6) as $id) {
	$db['invoices'][$id] = array('id' => $id, 'account_id' => 10 + $id, 'full_number' => 'A' . $id, 'currency' => $db['orders'][$id]['charged_currency'], 'open' => 100 * $id);
}
$depth = 0; $kept = null; $audit = array(); $refuse = array(); $throw = 0; $smaller = 0;
function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => $text['vars'][0], '{var:2}' => $text['vars'][1] ?? '')) : $text; }
function db_item($sql) { preg_match("/FROM orders WHERE id = '(\d+)'/", $sql, $m); return $GLOBALS['db']['orders'][(int) $m[1]] ?? null; }
function pg_schema_has($table, $column = '') { return strncmp($table, 'erp_', 4) !== 0; }
function pg_order_log_number(array $order) { return (string) ($order['order_number'] ?? $order['id']); }
function pg_order_awaiting_payment(array $order) { return ($order['paid_at'] === 0) || ($order['gift_card_short'] > 0); }
function pg_order_payment_pending(array $order) { return false; }
function pg_order_card_uncharged(array $order) { return false; }
function pg_order_amount_currency($order, $base) { return $order['charged_currency']; }
function pg_order_cod_remainder($order) { return (($order['paid_at'] === 0) ? $order['total'] : 0) + $order['gift_card_short']; }
function pg_order_erp_received($id) { return 0; }
function pg_order_erp_returned($id) { return 0; }
function pg_order_record_payment_plan(array $order) { return ($order['gift_card_short'] > 0) ? 'gift_card_short' : (($order['paid_at'] === 0) ? 'payment' : ''); }
function pg_order_paid_mail_notice(array $order, $part, $sender = null) { return ($order['id'] === 4) ? 'none' : (($part === 'payment') ? 'email' : 'still_awaiting'); }
function pg_audit_fetch($table, $id) { return array('id' => $id); }
function pg_audit_record($action, $table, $id, $before) { $GLOBALS['audit'][] = $id; }
function pg_order_record_payment($id, $user_id, $only = '', $total = null) {
	global $db;
	if ($GLOBALS['smaller'] === $id) { $db['orders'][$id]['total'] = 50; }
	if (($total !== null) && ($total !== $db['orders'][$id]['total'])) { return false; }
	if ($GLOBALS['throw'] === $id) { throw new RuntimeException('test'); }
	$db['pressed'][] = $id . ':' . $user_id;
	$GLOBALS['held'][] = pg_order_auto_receipt_held();
	if ($id === 8 && isset($GLOBALS['late'])) { $db['invoices'][8] = $GLOBALS['late']; }
	if ($db['orders'][$id]['gift_card_short'] > 0) { $db['orders'][$id]['gift_card_short'] = 0; return true; }
	if ($db['orders'][$id]['paid_at'] > 0) { return false; }
	$db['orders'][$id]['paid_at'] = 1000;
	if ($id === 5) { $db['invoices'][5] = array('id' => 5, 'account_id' => 15, 'full_number' => 'A5', 'currency' => 'USD', 'open' => 500); }
	return true;
}
function pg_order_line_given_back_sql($alias) { return ''; }
function erp_invoice_for_order($id) { return isset($GLOBALS['db']['invoices'][$id]) ? $id : 0; }
function erp_receipt_invoice_row($id, $lock = false) { return $GLOBALS['db']['invoices'][$id] ?? null; }
function erp_invoice_open_amount($invoice) { return $invoice['open']; }
function erp_fx_money_currency($invoice) { return $invoice['currency']; }
function erp_tx_depth() { return $GLOBALS['depth']; }
function erp_tx_begin() { $GLOBALS['depth']++; $GLOBALS['kept'] = $GLOBALS['db']; return true; }
function erp_tx_commit() { $GLOBALS['depth'] = 0; return true; }
function erp_tx_rollback() { if ($GLOBALS['depth'] > 0) { $GLOBALS['db'] = $GLOBALS['kept']; } $GLOBALS['depth'] = 0; return true; }
function erp_tx_error() { return 'tx'; }
function erp_db_error() { return 'db'; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_receipt_series_lock($doc_kind, $date) { return true; }
function erp_post_receipt($data) {
	if (in_array($data['order_id'], $GLOBALS['refuse'], true)) { return array('success' => false, 'error' => 'refused'); }
	$GLOBALS['db']['receipts'][] = implode('|', array($data['order_id'], $data['invoice_id'], $data['account_id'], $data['cash_account_id'], $data['amount'], $data['currency'], $data['doc_date'], $data['payment_method'], $data['created_by']));
	$GLOBALS['db']['invoices'][$data['invoice_id']]['open'] -= $data['amount'];
	return array('success' => true, 'error' => '');
}
ini_set('error_log', (DIRECTORY_SEPARATOR === '/') ? '/dev/null' : 'NUL');
require $pg_dir . '/includes/fn/order_payments_bulk.php';
$till = array('user_id' => 9, 'till' => array('id' => 3, 'currency' => 'USD', 'method' => 'cash'), 'date' => '2026-12-20', 'rate' => array());
$paid = function () { return array_keys(array_filter(array_column($GLOBALS['db']['orders'], 'paid_at', 'id'))); };
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function order_payments_bulk_test_check($steps, $expected, $label)
{
	$run = order_payments_bulk_test_run($steps);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_order_payments_bulk_without_a_till_only_marks()
{
	order_payments_bulk_test_check('
		$r = pg_order_payments_record(array(1 => 100, 4 => 400, 6 => 600, 7 => 750), array("user_id" => 9, "till" => null));
		$again = pg_order_payments_record(array(1 => 100, 4 => 400), array("user_id" => 9, "till" => null));
		$out = array($paid(), $r["sums"], $db["receipts"], $audit, $db["pressed"], $again["sums"], $again["left"]);',
		array(
			array(1, 4, 6, 7),
			array('EUR' => array('count' => 1, 'amount' => 600), 'USD' => array('count' => 3, 'amount' => 1250)),
			array(),
			array(1, 4, 6, 7),
			array('1:9', '4:9', '6:9', '7:9', '7:9'),
			array(),
			array('paid' => array('1001', '1004')),
		), 'the order screen\'s function records each once; a second run records nothing');
}

function test_order_payments_bulk_leaves_out_an_order_made_smaller_meanwhile()
{
	order_payments_bulk_test_check('
		$smaller = 4;
		$r = pg_order_payments_record(array(1 => 100, 4 => 400), array("user_id" => 9, "till" => null));
		$out = array($paid(), $r["left"], $db["pressed"]);',
		array(array(1), array('changed' => array('1004')), array('1:9')), 'its total changed after it was read, before its payment was written');
}

function test_order_payments_bulk_with_a_till_receipts_each_open_invoice()
{
	order_payments_bulk_test_check('
		$r = pg_order_payments_record(array(1 => 100, 4 => 400, 5 => 500, 6 => 600), $till);
		$out = array($paid(), $r["sums"], $r["left"], $r["no_invoice"], $db["receipts"]);',
		array(
			array(1, 4, 5),
			array('USD' => array('count' => 3, 'amount' => 1000)),
			array('currency' => array('1006')),
			array('1004'),
			array('1|1|11|3|100|USD|2026-12-20|cash|9', '5|5|15|3|500|USD|2026-12-20|cash|9'),
		), 'the invoice the payment issued has its receipt too; another currency is left alone');
}

// Order 8 was made for a return that paid 700 of it: 100 is still to come,
// its invoice is open by both.
function order_payments_bulk_test_exchange()
{
	return '
		$db["orders"][8] = array("id" => 8, "order_number" => 1008, "status" => "complete", "paid_at" => 900, "total" => 800, "gift_card_short" => 100, "charged_currency" => "USD", "follows_kind" => "exchange", "return_paid" => 700);
		$db["invoices"][8] = array("id" => 8, "account_id" => 18, "full_number" => "A8", "currency" => "USD", "open" => 800);';
}

function test_order_payments_bulk_receipts_the_difference_of_an_exchange()
{
	order_payments_bulk_test_check(order_payments_bulk_test_exchange() . '
		$db["orders"][7] = array("id" => 7, "follows_kind" => "exchange", "return_paid" => 600) + $db["orders"][8]; $db["invoices"][7] = array("id" => 7, "open" => 60) + $db["invoices"][8];
		$review = pg_order_payments_review(array(8, 7), true);
		$wrong = pg_order_payments_record(array(8 => 800), $till);
		$r = pg_order_payments_record(array(8 => 100, 7 => 60), $till);
		$again = pg_order_payments_record(array(8 => 100), $till);
		$out = array($review["amounts"], $wrong["left"], $r["sums"], $db["receipts"], $db["invoices"][8]["open"], $again["left"]);',
		array(
			array(8 => 100, 7 => 60),
			array('changed' => array('1008')),
			array('USD' => array('count' => 2, 'amount' => 160)),
			array('8|8|18|3|100|USD|2026-12-20|cash|9', '7|7|18|3|60|USD|2026-12-20|cash|9'),
			700,
			array('paid' => array('1008')),
		), 'not the part the return paid; an invoice open by less takes no more');
}

// The invoice the payment itself issues: the rest is gone from the order by
// the time its receipt is written.
function test_order_payments_bulk_receipts_the_difference_on_an_invoice_issued_since()
{
	order_payments_bulk_test_check(order_payments_bulk_test_exchange() . '
		$late = $db["invoices"][8]; unset($db["invoices"][8]);
		$r = pg_order_payments_record(array(8 => 100), $till);
		$out = array($r["sums"], $db["receipts"], $db["invoices"][8]["open"]);',
		array(array('USD' => array('count' => 1, 'amount' => 100)), array('8|8|18|3|100|USD|2026-12-20|cash|9'), 700),
		'the order as it was before the mark says the part');
}

function test_order_payments_bulk_holds_back_the_automatic_receipt()
{
	order_payments_bulk_test_check('
		$held = array();
		$throw = 2;
		pg_order_payments_record(array(1 => 100, 5 => 500, 2 => 200), $till);
		$with = $held;
		$held = array();
		$throw = 0;
		pg_order_payments_record(array(4 => 400), array("user_id" => 9, "till" => null));
		$out = array($with, $held, pg_order_auto_receipt_held());',
		array(array(true, true), array(false), false),
		'while the till a person chose is written to; not in a run that writes none, nor after an error');
}

function test_order_payments_bulk_goes_on_past_an_order_that_fails()
{
	order_payments_bulk_test_check('
		$refuse = array(1, 5);
		$throw = 2;
		$db["orders"][3]["paid_at"] = 5;
		$r = pg_order_payments_record(array(1 => 100, 2 => 200, 3 => 300, 5 => 500, 99 => 1, 4 => 400), $till);
		$out = array($paid(), $r["left"], array_map(function ($e) { return array($e["number"], $e["recorded"]); }, $r["errors"]), $db["receipts"], $audit, erp_tx_depth());',
		array(
			array(3, 4, 5),
			array('paid' => array('1003'), 'gone' => array('99')),
			array(array('1001', false), array('1002', false), array('1005', true)),
			array(),
			array(5, 4),
			0,
		), 'a refused receipt leaves its order waiting; an error in one stops none after it');
}

function test_order_payments_bulk_leaves_an_order_whose_amount_changed()
{
	order_payments_bulk_test_check('
		$db["invoices"][1]["open"] = 60;
		$r = pg_order_payments_record(array(1 => 100, 2 => null), $till);
		$out = array($paid(), $r["left"], $r["sums"]);',
		array(array(2), array('changed' => array('1001')), array('USD' => array('count' => 1, 'amount' => 200))),
		'the amount that was shown is what is recorded; a caller that knows none is not held to one');
}

function test_order_payments_bulk_review_writes_nothing()
{
	order_payments_bulk_test_check('
		$db["orders"][3]["status"] = "cancelled";
		$before = $db;
		$r = pg_order_payments_review(array(1, 1, 3, 4, 6, 99), true);
		$out = array($r, $db === $before);',
		array(
			array(
				'amounts' => array(1 => 100, 4 => 400, 6 => 600),
				'sums' => array('EUR' => array('count' => 1, 'amount' => 600), 'USD' => array('count' => 2, 'amount' => 500)),
				'left' => array('cancelled' => array('1003'), 'gone' => array('99')),
				'no_invoice' => array('1004'),
				'mailed' => 2,
			),
			true,
		), 'an order named twice is counted once');
}

// The fee: a stand-in for the expense module that notes what it was asked.
function order_payments_bulk_test_fee($steps)
{
	return '
		$saved = array();
		function erp_expense_number_typed($v, $signed) { return ($v === "") || is_numeric($v); }
		function erp_kurus($v) { return (int) round((float) $v * 100); }
		function erp_quantity_in($v) { return (float) $v; }
		function pg_money_fraction_refusal($label, $minor, $code) { return (($code === "JPY") && ($minor % 100)) ? "fraction" : ""; }
		function erp_expenses_ready() { return true; }
		function erp_expense_category_deductible($id) { return true; }
		function erp_expense_save_check($d) { return array("error" => $d["pay"] ? "paid too early" : (($d["category_id"] > 0) ? "" : "category")); }
		function erp_expense_till_refusal($id, $currency, $rate) { return ""; }
		function erp_expense_save($d, $user_id) { $GLOBALS["saved"][] = array($d["amount"], $d["tax_rate"], $d["includes_tax"], $d["pay"], $d["cash_account_id"], $d["expense_date"], $d["supplier"], $user_id); return array("success" => true); }
		function pg_order_money($o, $a) { return $a . " " . $o["charged_currency"]; }
		function pg_format_number($n) { return (string) $n; }
		function pg_shipping_default_carrier() { return ""; }
		function pg_shipment_methods($ids) { return array(); }
		function pg_shipment_view($row, $method, $default) { return array("carrier_name" => $row["carrier"]); }
		function db_items($sql) { return $GLOBALS["parcels"]; }
		$parcels = array();
		$usd = array("USD" => array("count" => 2, "amount" => 300));
		$fee = function ($typed, $sums, $more = array()) use ($till) { return pg_order_payments_fee(array("payments_fee" => $typed, "payments_fee_category" => "4") + $more, $sums, $till); };
		' . $steps;
}

function test_order_payments_bulk_fee_is_refused_before_anything_is_recorded()
{
	order_payments_bulk_test_check(order_payments_bulk_test_fee('
		$two = $usd + array("EUR" => array("count" => 1, "amount" => 900));
		$no = function ($answer) { return ($answer["error"] !== "") && ($answer["expense"] === null); };
		$out = array(
			$fee("", $two) === array("error" => "", "expense" => null),
			$no($fee("abc", $usd)), $no($fee("3.01", $usd)), $no($fee("-1", $usd)), $no($fee("1", $two)),
			$no($fee("1", array("EUR" => array("count" => 1, "amount" => 900)))),
			$no($fee("1", $usd, array("payments_fee_tax_rate" => "x"))),
			$no(pg_order_payments_fee(array("payments_fee" => "1"), $usd, $till)),
			$fee("3.00", $usd)["error"], $saved);'),
		array(true, true, true, true, true, true, true, true, '', array()),
		'no fee is no refusal; text, more than the sum, a minus, two currencies, another currency, a rate or a category that is none');
}

function test_order_payments_bulk_fee_is_one_paid_expense_and_receipts_stay_full()
{
	order_payments_bulk_test_check(order_payments_bulk_test_fee('
		$parcels = array(array("order_id" => 1, "carrier" => "UPS", "ship_to_id" => 0), array("order_id" => 2, "carrier" => "UPS", "ship_to_id" => 0));
		$checked = $fee("0.30", $usd, array("payments_fee_tax_rate" => "20"));
		$first = pg_order_payments_record(array(1 => 100, 2 => 200), $till);
		$one = pg_order_payments_fee_record($checked["expense"], $first, array(1, 2), 9);
		$again = pg_order_payments_fee_record($checked["expense"], pg_order_payments_record(array(1 => 100, 2 => 200), $till), array(1, 2), 9);
		$out = array($first["receipted"], $one["type"], $again["type"], $saved);'),
		array(300, 'notice', 'error', array(array(30, 20, true, true, 3, '2026-12-20', 'UPS', 9))),
		'a second press records neither the receipts nor the fee again');
}

function test_order_payments_bulk_fee_names_a_carrier_only_when_all_share_it()
{
	order_payments_bulk_test_check(order_payments_bulk_test_fee('
		$row = function ($id, $carrier) { return array("order_id" => $id, "carrier" => $carrier, "ship_to_id" => 0); };
		$out = array();
		foreach (array(array($row(1, "UPS"), $row(2, "UPS")), array($row(1, "UPS")), array($row(1, "UPS"), $row(2, "DHL")), array($row(1, "UPS"), $row(2, "")), array()) as $parcels) {
			$out[] = pg_order_payments_carrier(array(1, 2));
		}'),
		array('UPS', '', '', '', ''), 'one order without a parcel, two carriers, an unknown one, no parcel');
}

// The dialog counts the buyers a run e-mails: the run records a gift card
// part and the order's own payment, so an order waiting for both gets one.
function test_order_payments_bulk_says_who_is_told()
{
	$order = array('status' => 'complete', 'type' => '', 'total' => 5000, 'paid_at' => 0, 'gift_card_short' => 0, 'order_date' => time(),
		'payment_method' => 'Offline Payment', 'transaction_id' => '', 'billing_email_address' => 'ada@example.test');
	$sender = 'shop@example.test';

	pg_assert_same(true, pg_order_payments_mails($order, $sender));
	pg_assert_same(true, pg_order_payments_mails(array('gift_card_short' => 700) + $order, $sender), 'both parts are recorded');
	pg_assert_same(false, pg_order_payments_mails(array('billing_email_address' => '') + $order, $sender));
	pg_assert_same(false, pg_order_payments_mails(array('type' => 'marketplace') + $order, $sender));
	pg_assert_same(false, pg_order_payments_mails($order, ''));

	pg_assert_contains('its customer is told by e-mail', pg_order_payments_mail_text(3, 3));
	pg_assert_contains('of 2 of these 3 orders', pg_order_payments_mail_text(3, 2));
	pg_assert_contains('No customer is told by e-mail.', pg_order_payments_mail_text(3, 0));
}
