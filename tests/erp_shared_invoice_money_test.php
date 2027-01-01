<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The money of one invoice that several orders stand on: a person records no
 * payment on one of the orders, a payment a service reports leaves the
 * invoice open and its order says so, a part of the money belongs to none of
 * them, and what is asked for is at most the unpaid ones. Three orders of
 * 120, 240 and 410 on an invoice of 770, beside an order with an invoice of
 * its own. What reads the database runs in a process of its own on SQLite.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/credit_paid_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');

// Orders 1 to 3 on invoice 5, order 4 on invoice 6 of its own; the steps fill
// $out. The writers of the order and of the receipt are stand-ins.
function erp_shared_invoice_money_test_run($steps)
{
	return pg_test_php_run(<<<'PHP'
define('PG_ERP_ENTRY', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
define('BASE_CURRENCY_CODE', 'USD');
require $pg_dir . '/../tests/helpers/stand_in_files.php';
require $pg_dir . '/../tests/helpers/sqlite.php';
pg_test_stand_in_files(array('/includes/erp/bootstrap.php'));
$pdo = pg_test_sqlite(array('GREATEST' => 'max'));
function db($sql) { $GLOBALS['pdo']->exec($sql); return true; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { return db_values($sql)[0] ?? ''; }
db('CREATE TABLE orders (id INTEGER, order_number INTEGER, status TEXT, paid_at INTEGER, total INTEGER, gift_card_short INTEGER, erp_invoice_id INTEGER, return_paid INTEGER DEFAULT 0, follows_kind TEXT DEFAULT "", follows_order_id INTEGER DEFAULT 0, cancelled_at INTEGER)');
db('CREATE TABLE erp_invoices (id INTEGER, order_id INTEGER, direction TEXT DEFAULT "sales", doc_type TEXT DEFAULT "invoice", status TEXT DEFAULT "issued", full_number TEXT, grand_total INTEGER, paid_total INTEGER DEFAULT 0, parent_invoice_id INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0)');
db('CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER, line_no INTEGER, line_total INTEGER DEFAULT 0, discount_amount INTEGER DEFAULT 0, tax_total INTEGER DEFAULT 0, withholding_amount INTEGER DEFAULT 0)');
db('CREATE TABLE erp_settlements (id INTEGER, invoice_id INTEGER, account_txn_id INTEGER, amount INTEGER, amount_base INTEGER, reverses_id INTEGER DEFAULT 0, opening_txn_id INTEGER DEFAULT 0, doc_date TEXT DEFAULT "2026-02-01", created_at INTEGER DEFAULT 0)');
db('CREATE TABLE erp_account_transactions (id INTEGER, doc_type TEXT)');
foreach (array(1 => 12000, 2 => 24000, 3 => 41000, 4 => 5000) as $id => $total) {
	db("INSERT INTO orders (id, order_number, status, paid_at, total, gift_card_short, erp_invoice_id) VALUES ($id, 100$id, 'complete', 0, $total, 0, " . (($id === 4) ? 6 : 5) . ')');
	db("INSERT INTO erp_invoice_items (invoice_id, order_id, line_no) VALUES (" . (($id === 4) ? 6 : 5) . ", $id, $id)");
}
db("INSERT INTO erp_invoices (id, order_id, full_number, grand_total) VALUES (5, 0, 'PGF5', 77000), (6, 4, 'PGF6', 5000)");
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function pg_schema_has($table, $column = '') { return true; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_format_number($number) { return (string) $number; }
function pg_order_log_number(array $order) { return (string) $order['order_number']; }
function pg_order_awaiting_payment(array $order) { return (int) $order['paid_at'] === 0; }
function pg_order_payment_pending(array $order) { return false; }
function pg_order_card_uncharged(array $order) { return false; }
function pg_order_amount_currency($order, $base) { return 'USD'; }
function pg_order_record_payment_plan(array $order) { return ((int) $order['paid_at'] === 0) ? 'payment' : ''; }
function pg_order_paid_mail_notice(array $order, $part, $sender = null) { return 'none'; }
function pg_audit_fetch($table, $id) { return array('id' => $id); }
function pg_audit_record($action, $table, $id, $before) { }
function pg_order_record_payment($id, $user_id, $only = '', $total = null) { db("UPDATE orders SET paid_at = 1000 WHERE id = $id AND paid_at = 0"); return true; }
function erp_invoice_for_order($id) { return erp_invoice_of_order($id); }
function erp_receipt_invoice_row($id, $lock = false) { return db_item("SELECT *, 11 AS account_id FROM erp_invoices WHERE id = $id"); }
function erp_invoice_open_amount($invoice) { return $invoice['grand_total'] - $invoice['paid_total']; }
function erp_fx_money_currency($invoice) { return 'USD'; }
function erp_tx_depth() { return 0; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { return true; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_receipt_series_lock($doc_kind, $date) { return true; }
function erp_post_receipt($data) {
	receipt($data['invoice_id'], $data['amount']);
	return array('success' => true, 'error' => '');
}
function receipt($invoice, $amount) {
	static $id = 0;
	$id++;
	db("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base) VALUES ($id, $invoice, $id, $amount, $amount)");
	db("INSERT INTO erp_account_transactions VALUES ($id, 'collection')");
	db("UPDATE erp_invoices SET paid_total = paid_total + $amount WHERE id = $invoice");
	db("UPDATE erp_invoices SET status = CASE WHEN paid_total >= grand_total THEN 'paid' ELSE 'partially_paid' END WHERE id = $invoice");
}
ini_set('error_log', (DIRECTORY_SEPARATOR === '/') ? '/dev/null' : 'NUL');
require $pg_dir . '/includes/erp/invoice_orders.php';
require $pg_dir . '/includes/fn/cash_on_delivery.php';
require $pg_dir . '/includes/fn/order_payments_bulk.php';
require_once($pg_dir . '/includes/fn/order_payment_received.php');
$till = array('user_id' => 9, 'till' => array('id' => 3, 'currency' => 'USD', 'method' => 'cash'), 'date' => '2026-12-20', 'rate' => array());
$paid = function () { return array_map('intval', db_values('SELECT id FROM orders WHERE paid_at > 0 ORDER BY id')); };
$open = function ($id) { return (int) db_value("SELECT grand_total - paid_total FROM erp_invoices WHERE id = $id"); };
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function erp_shared_invoice_money_test_check($steps, $expected, $label)
{
	$run = erp_shared_invoice_money_test_run($steps);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_erp_shared_invoice_money_the_bulk_run_asks_nothing_for_its_orders()
{
	erp_shared_invoice_money_test_check('
		define("ERP_ENABLED", true);
		$r = pg_order_payments_review(array(1, 2, 3, 4), true);
		$out = array($r["amounts"], $r["sums"], $r["left"], pg_order_payments_left_texts($r["left"]));',
		array(
			array(4 => 5000),
			array('USD' => array('count' => 1, 'amount' => 5000)),
			array('shared' => array('1001', '1002', '1003')),
			array('3 order(s) stand on one invoice together with other orders; record the payment on that invoice: #1001, #1002, #1003'),
		), 'not 770 for each of them; the order with an invoice of its own as before');
}

function test_erp_shared_invoice_money_the_bulk_run_records_none_of_them()
{
	erp_shared_invoice_money_test_check('
		define("ERP_ENABLED", true);
		$r = pg_order_payments_record(array(1 => 12000, 2 => 24000, 4 => 5000), $till);
		$without = pg_order_payments_record(array(3 => null), array("user_id" => 9, "till" => null));
		$out = array($r["left"], $without["left"], $paid(), $open(5), $open(6));',
		array(array('shared' => array('1001', '1002')), array('shared' => array('1003')), array(4), 77000, 0),
		'the first does not close the invoice, and without a till none is marked');
}

function test_erp_shared_invoice_money_a_person_is_sent_to_the_invoice()
{
	erp_shared_invoice_money_test_check('
		define("ERP_ENABLED", true);
		$out = array(pg_order_shared_invoice_refusal(2, true), pg_order_shared_invoice_refusal(2, false), pg_order_shared_invoice_refusal(4, true));
		receipt(5, 77000);
		$out[] = pg_order_shared_invoice_refusal(2, true);
		db("UPDATE erp_invoices SET status = \'cancelled\'");
		$out[] = pg_order_shared_invoice_refusal(2, true);',
		array(
			'This order stands on invoice PGF5 together with other orders, so its payment is recorded on that invoice.',
			'This order stands on one invoice together with other orders, so its payment is recorded on that invoice.',
			'', '', '',
		), 'the number only for who may see invoices; a paid or cancelled invoice sends nobody');
	erp_shared_invoice_money_test_check('$out = array(pg_order_shared_invoice_refusal(2, true)); define("ERP_ENABLED", false); $out[] = pg_order_shared_invoice_refusal(2, true);',
		array('', ''), 'with the ERP off there is no invoice to send them to');
}

function test_erp_shared_invoice_money_a_part_belongs_to_no_order()
{
	erp_shared_invoice_money_test_check('
		$read = function () { return array_map("pg_order_erp_received", array(1, 2, 3, 4)); };
		$out = array($read());
		receipt(5, 20000); receipt(6, 2000);
		$out[] = $read();
		receipt(5, 57000);
		$out[] = $read();
		db("INSERT INTO erp_invoices (id, order_id, doc_type, grand_total, parent_invoice_id) VALUES (7, 4, \'return\', 900, 6)");
		$out[] = array_map("pg_order_erp_returned", array(1, 2, 3, 4));',
		array(array(0, 0, 0, 0), array(0, 0, 0, 2000), array(12000, 24000, 41000, 2000), array(0, 0, 0, 900)),
		'each its own total once the invoice is paid; the return of an order\'s own invoice is its own');
}

// A return of the shared invoice holds 0 on its header, as the writer leaves
// it: its lines name the orders. Order 2 gives goods back before the payment,
// orders 1 and 3 after it.
function test_erp_shared_invoice_money_what_went_back_is_the_orders_own()
{
	erp_shared_invoice_money_test_check('
		$back = function ($id, $at, $lines) {
			$total = 0;
			foreach ($lines as $n => $line) {
				db("INSERT INTO erp_invoice_items VALUES ($id, $line[0], $n, $line[1], $line[2], $line[3], 0)");
				$total += $line[1] - $line[2] + $line[3];
			}
			db("INSERT INTO erp_invoices (id, order_id, doc_type, grand_total, parent_invoice_id, created_at) VALUES ($id, 0, \'return\', $total, 5, $at)");
		};
		$read = function ($of) { return array_map($of, array(1, 2, 3)); };
		$back(7, 900, array(array(2, 8000, 500, 1500)));
		$out = array($read("pg_order_erp_returned"));
		receipt(5, 68000);
		db("UPDATE erp_invoices SET status = \'paid\' WHERE id = 5");
		db("UPDATE orders SET paid_at = 1000 WHERE erp_invoice_id = 5");
		$out[] = $read("pg_order_erp_received");
		$back(8, 1100, array(array(1, 12000, 0, 0), array(3, 1000, 0, 200)));
		$out[] = $read("pg_order_erp_returned");
		$out[] = $read("pg_order_erp_received");
		db("UPDATE erp_invoices SET status = \'cancelled\' WHERE id = 8");
		$out[] = $read("pg_order_erp_returned");
		db("UPDATE orders SET paid_at = 0 WHERE id = 2");
		$out[] = $read("pg_order_erp_received");',
		array(array(0, 9000, 0), array(12000, 15000, 41000), array(12000, 9000, 1200), array(12000, 15000, 41000), array(0, 9000, 0), array(12000, 15000, 41000)),
		'the parts come to the receipt of 680.00; what goes back once it is paid had been paid for');
}

function test_erp_shared_invoice_money_finds_an_invoice_by_one_of_its_orders()
{
	erp_shared_invoice_money_test_check('
		db("UPDATE orders SET paid_at = 1000 WHERE id = 2");
		$ask = function () { return array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_has_order_sql("i", "its_order.paid_at > 0") . " ORDER BY i.id")); };
		$out = array($ask());
		db("UPDATE orders SET paid_at = 1000 WHERE id = 4");
		$out[] = $ask();',
		array(array(5), array(5, 6)), 'on a line or on the header');
}

// Orders as erp_overdue_orders() gives them, all on invoice 5.
function erp_shared_invoice_money_test_orders($paid, $status = array())
{
	$orders = array();

	foreach (array(1 => 12000, 2 => 24000, 3 => 41000) as $id => $total) {
		$orders[] = array('id' => $id, 'status' => $status[$id] ?? 'complete', 'paid_at' => $paid[$id] ?? 0, 'total' => $total, 'returned' => 0, 'invoices' => array(5));
	}

	return $orders;
}

function test_erp_shared_invoice_money_reminds_of_the_unpaid_orders_alone()
{
	$row = array('id' => 5, 'order_id' => 0, 'grand_total' => 77000, 'open' => 77000, 'open_base' => 77000);
	$asked = function ($paid, $open = 77000) use ($row) {
		return array_column(erp_overdue_unpaid_documents(array(array('open' => $open, 'open_base' => $open) + $row), erp_shared_invoice_money_test_orders($paid)), 'open');
	};

	pg_assert_same(array(77000), $asked(array()));
	pg_assert_same(array(53000), $asked(array(2 => 1000)), 'one paid through a service');
	pg_assert_same(array(30000), $asked(array(), 30000), 'never more than is open');
	pg_assert_same(array(6000), $asked(array(2 => 1000), 30000), 'the paid one is off what is open');
	pg_assert_same(array(), $asked(array(1 => 1, 2 => 1, 3 => 1)), 'all of them paid');

	$cancelled = function ($which) use ($row) {
		return count(erp_overdue_cancelled_documents(array($row), erp_shared_invoice_money_test_orders(array(), array_fill_keys($which, 'cancelled'))));
	};
	pg_assert_same(array(0, 1), array($cancelled(array(1, 2)), $cancelled(array(1, 2, 3))), 'cancelled when every order is');
}

function test_erp_shared_invoice_money_counts_a_paid_order_and_its_receipt_once()
{
	$day = strtotime('2026-12-10 12:00:00');
	$off = function ($booked) use ($day) {
		$orders = erp_shared_invoice_money_test_orders(array(2 => $day));
		$orders[0]['receipts'] = array_map(function ($row) {
			return array('receipt' => 1) + $row;
		}, $booked);

		return erp_overdue_shared_reductions($orders, $booked);
	};

	pg_assert_same(array(array('date' => '2026-12-10', 'amount' => 24000)), $off(array()));
	pg_assert_same(array(array('date' => '2026-12-10', 'amount' => 24000), array('date' => '2026-12-12', 'amount' => -24000)),
		$off(array(array('date' => '2026-12-12', 'amount' => 24000))), 'its receipt takes the place of the payment');
	pg_assert_same(array(array('date' => '2026-12-10', 'amount' => 24000)), $off(array(array('date' => '2026-12-05', 'amount' => 10000))), 'another sum is other money');
	pg_assert_same(array(array('date' => '2026-12-10', 'amount' => 24000)), $off(array(array('date' => '2026-12-05', 'amount' => 10000, 'returned' => true))), 'goods that went back are no money');
}

function test_erp_shared_invoice_money_the_credit_limit_holds_the_paid_part()
{
	$row = array('id' => 5, 'order_id' => 0, 'open' => 77000, 'open_base' => 154000);
	$parts = erp_credit_paid_parts(array($row), erp_shared_invoice_money_test_orders(array(2 => 1000)), array());

	pg_assert_same(array(24000, 48000), array($parts[5]['open'] ?? null, $parts[5]['open_base'] ?? null));
	pg_assert_same(array(), erp_credit_paid_parts(array($row), erp_shared_invoice_money_test_orders(array()), array()));
}

function test_erp_shared_invoice_money_shares_the_receipts_without_a_unit_lost()
{
	$receipts = array(array('amount' => 10000, 'amount_base' => 10001), array('amount' => 67000, 'amount_base' => 67003));
	$sums = array('amount' => 0, 'amount_base' => 0);

	foreach (array(12000, 24000, 41000) as $own) {
		$share = erp_order_money_share($receipts, $own);
		pg_assert_same($own, array_sum(array_column($share, 'amount')), 'each order its own total');
		$sums['amount'] += array_sum(array_column($share, 'amount'));
	}

	pg_assert_same(77000, $sums['amount']);
	pg_assert_same(array(), erp_order_money_share($receipts, 0), 'none before the invoice is paid');
	pg_assert_same(array(), erp_order_money_share(array(), 12000));
}

function test_erp_shared_invoice_money_an_order_waits_for_the_receipt_of_its_payment()
{
	$paid = array(2 => 24000, 7 => 24000, 1 => 12000);
	$waits = function ($receipts) use ($paid) {
		$out = array();

		foreach (array(2, 7, 1, 3) as $id) {
			$out[$id] = erp_auto_receipt_shared_waits($id, $paid, $receipts);
		}

		return array_keys(array_filter($out));
	};

	pg_assert_same(array(2, 7, 1), $waits(array()), 'an unpaid one waits for none');
	pg_assert_same(array(2, 7, 1), $waits(array(5000)), 'another sum is no order\'s');
	pg_assert_same(array(7, 1), $waits(array('24000')), 'one receipt is one order\'s, the first paid');
	pg_assert_same(array(1), $waits(array(24000, 24000)));
	pg_assert_same(array(), $waits(array(60000)), 'paid out together');
}

// The card's note over the database, with the order's own amount on its button.
function test_erp_shared_invoice_money_the_card_opens_the_receipt_with_the_orders_amount()
{
	erp_shared_invoice_money_test_check('
		define("ERP_ENABLED", true);
		function erp_can_record_receipt() { return true; }
		require_once $pg_dir . "/includes/erp/auto_receipt_writer.php";
		db("UPDATE orders SET paid_at = 1000 WHERE id = 2");
		$url = function ($id) { preg_match("/href=\\"([^\\"]+)/", erp_auto_receipt_shared_note($id), $found); return html_entity_decode($found[1] ?? ""); };
		$out = array($url(2), $url(1));
		receipt(5, 10000);
		$out[] = ($url(2) !== "");
		receipt(5, 24000);
		$out[] = $url(2);',
		array('add_erp_receipt.php?direction=collection&invoice_id=5&amount=24000&back_order=2', '', true, ''),
		'only the paid order, until the invoice has a receipt of its amount');
}

// The order's and the form's screens draw the sentence where the button would
// be, with the invoice to open for who may see invoices.
function test_erp_shared_invoice_money_the_screens_say_it_instead_of_the_button()
{
	erp_shared_invoice_money_test_check('
		define("ERP_ENABLED", true);
		db("UPDATE erp_invoices SET full_number = \'P<5\' WHERE id = 5");
		$out = array(pg_order_shared_invoice_refusal_html(2, true), pg_order_shared_invoice_refusal_html(2, false), pg_order_shared_invoice_refusal_html(4, true));
		receipt(5, 77000);
		$out[] = pg_order_shared_invoice_refusal_html(2, true);',
		array(
			'This order stands on invoice P&lt;5 together with other orders, so its payment is recorded on that invoice. <a href="edit_erp_invoice.php?id=5">Open the invoice</a>',
			'This order stands on one invoice together with other orders, so its payment is recorded on that invoice.',
			'', '',
		), 'an order with an invoice of its own and a paid one keep their button');

	$order = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains("if (\$order_awaiting_payment && (\$order_shared_invoice === '')) {\n        \$output_mark_paid_button =", $order);
	pg_assert_contains("' . \$output_shared_invoice_banner . '", $order);

	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$asks = strpos($form, 'pg_order_shared_invoice_refusal_html(');
	pg_assert_true(($asks !== false) && ($asks < strpos($form, 'name="record_offline_payment"')), 'asked before the button is drawn');
}


function test_erp_shared_invoice_money_is_refused_at_the_other_doors()
{
	$order = array('id' => 2, 'status' => 'complete', 'paid_at' => 0, 'total' => 24000, 'gift_card_short' => 0);
	$plan = function ($shared) use ($order) {
		return ws_order_money_plan('paid', $order, array('awaited' => array('part' => 'payment', 'amount' => 24000), 'shared' => $shared), array());
	};

	pg_assert_same(array('', 'It shares one.'), array($plan('It shares one.')['run'], $plan('It shares one.')['why']), 'the card of the Workspace');
	pg_assert_same('paid', $plan('')['run']);

	$api = function ($shared) use ($order) {
		return array_intersect_key(api_order_payment_decide(array('received' => 0, 'returned' => 0, 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'type' => 'online', 'shared_invoice' => $shared) + $order, array(), 'USD'), array('do' => 1, 'http' => 1, 'code' => 1, 'message' => 1));
	};
	pg_assert_same(array('do' => 'refuse', 'http' => 409, 'code' => 'shared_invoice', 'message' => 'It shares one.'), $api('It shares one.'), 'the general way of the API');
	pg_assert_same('record', $api('')['do']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php') . file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_same(2, substr_count($source, "pg_order_shared_invoice_refusal("), 'the order\'s and the submitted form\'s screens');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php'), 'pg_order_shared_invoice_refusal'), 'a service\'s own report is never refused');
}

// None of the files that count an invoice's money reads its order itself; a
// column in the rows handed to the readers is no such read.
function test_erp_shared_invoice_money_asks_which_orders_an_invoice_is_for()
{
	foreach (array(
		'erp/settlement.php', 'erp/auto_receipt_writer.php', 'erp/api_allocations.php', 'erp/over_allocated.php', 'erp/late_fee.php',
		'erp/order_exchange_money.php', 'erp/credit_paid_orders.php', 'erp/open_deposits.php', 'erp/held_money.php', 'erp/bank_import.php',
		'erp/order_credit_tie.php', 'erp/credit.php', 'workspace/change_erp_payment.php', 'fn/order_payments_bulk.php',
		'fn/order_part_payment.php', 'fn/order_paid_mail.php', 'fn/cash_rounding.php', 'fn/cash_on_delivery.php', 'fn/erp_settled.php',
	) as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file);
		preg_match_all('/\$invoice\[.order_id.\]|\b(?:i|ei|fi|n|last_bill|erp_invoices)\.order_id\s*(?:[=<>]|IN\b)|(?:=|IN) (?:i|ei|fi|n|last_bill)\.order_id\b|FROM erp_invoices\s+WHERE order_id/', $source, $found);
		pg_assert_same(array(), $found[0], $file . ' asks invoice_orders.php');
	}
}

// The Refund step counts the receipts of the whole invoice over all its
// orders; what is one order's own is asked of the narrower reader.
function test_erp_shared_invoice_money_two_readers_of_an_orders_receipts()
{
	$rows = pg_test_function_source('erp_order_money_own_rows');

	pg_assert_contains('$rows = erp_order_money_rows($invoice, $order_id);', $rows);
	pg_assert_same(array(array(33000), array(12000), array(0, 500)), json_decode(json_encode(pg_test_php_run('
function erp_invoice_is_shared($invoice) { return $invoice["shared"]; }
function pg_order_erp_received($order_id) { return $GLOBALS["own"]; }
function erp_order_money_rows($invoice, $order_id) { return array("receipts" => $GLOBALS["all"], "refunds" => array()); }
define("PG_FUNCTIONS_DIR", sys_get_temp_dir() . "/none");
' . pg_test_function_source('erp_order_money_share') . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');", '', $rows) . '
$sums = function ($shared) { return array_map("intval", array_column(erp_order_money_own_rows(array("shared" => $shared), 1)["receipts"], "amount")); };
$all = array(array("amount" => 33000, "amount_base" => 33000)); $own = 12000;
$out = array($sums(false), $sums(true));
$all[] = array("id" => 9, "amount" => 500, "amount_base" => 500); $own = 0;
$out[] = array_merge(array(0), $sums(true));
echo json_encode($out);')), true), 'an invoice of one order, one of several, and before that one is paid');
}

// My Invoices of the customer: the real list over the real orders, with the
// open amount and the days of the aging rows the staff's reminders read too.
function test_erp_shared_invoice_money_my_invoices_asks_what_the_reminders_ask()
{
	erp_shared_invoice_money_test_check(<<<'PHP'
foreach (array('account_id INTEGER DEFAULT 11', 'issue_date TEXT DEFAULT "2026-01-05"', 'due_date TEXT DEFAULT "2026-01-20"', 'currency TEXT DEFAULT "USD"', 'grand_total_base INTEGER') as $column) {
	db('ALTER TABLE erp_invoices ADD COLUMN ' . $column);
}
db('ALTER TABLE orders ADD COLUMN order_date INTEGER DEFAULT 0');
db('ALTER TABLE orders ADD COLUMN type TEXT DEFAULT ""');
db('ALTER TABLE orders ADD COLUMN po_number TEXT DEFAULT ""');
db("INSERT INTO erp_invoices (id, order_id, full_number, grand_total) VALUES (8, 0, 'TYPED', 900), (9, 0, 'LATER', 77000)");
db("UPDATE erp_invoices SET grand_total_base = grand_total * 2");
db("UPDATE erp_invoices SET issue_date = '2999-01-01' WHERE id = 9");
db("INSERT INTO erp_invoice_items (invoice_id, order_id, line_no) VALUES (8, 0, 1), (9, 1, 1), (9, 2, 2), (9, 3, 3)");
function erp_aging_due_sql($alias) { return $alias . '.due_date'; }
function erp_aging_invoices($direction, $day, $filters = array()) {
	$rows = db_items("SELECT *, grand_total - paid_total AS open, (grand_total - paid_total) * 2 AS open_base FROM erp_invoices WHERE issue_date < '2999' AND doc_type = 'invoice' AND paid_total < grand_total ORDER BY id");
	return array_map(function ($row) { return $row + array('days' => $GLOBALS['days']); }, $rows);
}
function erp_invoice_returned_total($id) { return 0; }
function erp_opening_lines_joined($rows, $today, $accounts) { return $rows; }
pg_test_stand_in_files(array('/includes/fn/erp_opening_lines.php'));
require_once $pg_dir . '/includes/fn/order_return_paid.php';
require_once $pg_dir . '/includes/erp/notify.php';
require_once $pg_dir . '/includes/erp/storefront.php';
$days = 12;
$list = function () {
	$seen = array();
	foreach (erp_storefront_documents(11) as $row) { $seen[$row['id']] = array($row['open'], $row['open_base'], $row['days'], $row['state']); }
	$aged = erp_aging_invoices('sales', '');
	$staff = array_column(erp_overdue_unpaid_documents($aged, erp_overdue_orders($aged)), 'open', 'id');
	return array($seen[5], (int) ($staff[5] ?? 0) === $seen[5][0], $seen[6], $seen[8], $seen[9][0], count($seen));
};
$out = array($list());
db('UPDATE orders SET paid_at = 1000 WHERE id = 2');
$out[] = $list();
$days = 0;
$out[] = $list();
receipt(5, 30000);
$out[] = $list();
db('UPDATE orders SET paid_at = 1000 WHERE id IN (1, 3)');
$out[] = $list();
PHP
, array(
		array(array(77000, 154000, 12, 'overdue'), true, array(5000, 10000, 12, 'overdue'), array(900, 1800, 12, 'overdue'), 77000, 4),
		array(array(53000, 106000, 12, 'overdue'), true, array(5000, 10000, 12, 'overdue'), array(900, 1800, 12, 'overdue'), 53000, 4),
		array(array(53000, 106000, 0, 'open'), true, array(5000, 10000, 0, 'open'), array(900, 1800, 0, 'open'), 53000, 4),
		array(array(23000, 46000, 0, 'partial'), true, array(5000, 10000, 0, 'open'), array(900, 1800, 0, 'open'), 53000, 4),
		array(array(0, 0, 0, 'paid'), true, array(5000, 10000, 0, 'open'), array(900, 1800, 0, 'open'), 0, 4),
	), 'one of three paid through a service, a receipt beside it, all of them paid; an invoice of one order and a typed one as they were');
}
