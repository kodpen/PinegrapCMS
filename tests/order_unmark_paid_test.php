<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order that waits for its payment again: when its ERP invoice
 * stops being paid (erp_invoice_refresh_paid(), includes/erp/settlement.php)
 * and when Payment Received is taken back by hand on the order screen
 * (includes/fn/order_status.php). The ERP part runs on SQLite in a PHP
 * process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

// Payment Received from a page left open records the payment it showed, or
// nothing.
function test_order_payment_shown_refusal()
{
	$transfer = array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0, 'status' => 'complete', 'total' => 125050, 'order_date' => 1766000000, 'gift_card_short' => 0);
	$both = array('gift_card_short' => 700) + $transfer;

	pg_assert_same('', pg_order_payment_shown_refusal($transfer, 'payment'));
	pg_assert_same('', pg_order_payment_shown_refusal($both, 'gift_card_short'));
	pg_assert_same('', pg_order_payment_shown_refusal($transfer, ''), 'an older page, one payment waits');
	pg_assert_true(pg_order_payment_shown_refusal($transfer, 'gift_card_short') !== '', 'the part was recorded since: the transfer is not');
	pg_assert_true(pg_order_payment_shown_refusal($both, 'payment') !== '');
	pg_assert_true(pg_order_payment_shown_refusal($both, '') !== '', 'an older page, two wait');
}

// Runs $steps after the shared setup: invoice 5 of order 9 (total 13634) is
// closed by movements 70 (5000) and 71 (8634) and the order is marked paid.
// Returns what the steps put in $out, null when PHP or SQLite is missing.
function order_unmark_paid_test_run($steps)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !class_exists('PDO')
		|| !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgunpaid');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number TEXT, payment_method TEXT, paid_at INTEGER, status TEXT, last_modified_timestamp INTEGER, transaction_id TEXT DEFAULT '', order_date INTEGER DEFAULT 500, type TEXT DEFAULT 'online')");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, full_number TEXT, doc_type TEXT, direction TEXT, parent_invoice_id INTEGER DEFAULT 0, order_id INTEGER, grand_total INTEGER, paid_total INTEGER, status TEXT, currency TEXT, exchange_rate REAL DEFAULT 1, payment_date TEXT, is_internet_sale INTEGER DEFAULT 0, updated_at INTEGER)");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER, invoice_id INTEGER, account_txn_id INTEGER, amount INTEGER, amount_base INTEGER, doc_date TEXT, created_at INTEGER DEFAULT 0, account_id INTEGER DEFAULT 3)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER, doc_type TEXT, doc_id INTEGER, created_by INTEGER DEFAULT 1)");

$pdo->exec("INSERT INTO orders (id, order_number, payment_method, paid_at, status, last_modified_timestamp) VALUES (9, '1009', 'Offline Payment', 0, 'complete', 0)");
$pdo->exec("INSERT INTO erp_invoices (id, full_number, doc_type, direction, order_id, grand_total, paid_total, status, currency, payment_date) VALUES (5, 'A-5', 'invoice', 'sales', 9, 13634, 0, 'issued', 'TRY', '0000-00-00')");
$pdo->exec("INSERT INTO erp_account_transactions (id, doc_type, doc_id) VALUES (70, 'collection', 40), (71, 'collection', 41)");
$pdo->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (1, 5, 70, 5000, 5000, '2026-11-01'), (2, 5, 71, 8634, 8634, '2026-11-02')");

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function erp_query($sql) { return $GLOBALS['pdo']->exec($sql); }
function erp_db_error() { return ''; }
function erp_lock_refusal($date) { return ''; }
function erp_locked($date) { return false; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { return true; }
function erp_base_currency() { return 'TRY'; }
function erp_document_in_base($document) { return ($document['currency'] === 'TRY'); }
function erp_event_invoice($id, $event) {}
// The several-orders cases give the lines their column.
$line_orders = false;
function pg_schema_has($table, $column = '') { return $GLOBALS['line_orders'] && ($table === 'erp_invoice_items') && ($column === 'order_id'); }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, line_no INTEGER, order_id INTEGER, line_total INTEGER DEFAULT 0, discount_amount INTEGER DEFAULT 0, tax_total INTEGER DEFAULT 0)");
function erp_cash_rounding_take_back($cash_id, $created_by = 0, $invoice_id = 0) { return true; }
function erp_overdue_column_exists($table, $column) { return false; }
PHP;

	// The writers around the UPDATE need a MySQL connection
	// (mysqli_affected_rows()), so the two of them are stood in for here; the
	// UPDATE itself is the real one, but for UNIX_TIMESTAMP(), which SQLite
	// lacks (PDO::sqliteCreateFunction() is deprecated from PHP 8.5).
	$script .= '
function pg_order_mark_paid($order_id, $user_id = 0) { return $GLOBALS["pdo"]->exec("UPDATE orders SET paid_at = 1000 WHERE id = " . (int) $order_id . " AND paid_at = 0") > 0; }
' . order_unmark_paid_test_source(array('pg_order_touch_sql', 'pg_order_to_ship_sql', 'pg_order_unmark_paid_sql')) . '
function pg_order_unmark_paid($order_id, $user_id = 0) { return $GLOBALS["pdo"]->exec(str_replace("UNIX_TIMESTAMP()", (string) time(), pg_order_unmark_paid_sql($order_id))) > 0; }
require $pg_dir . "/includes/fn/card_charge.php";
require $pg_dir . "/includes/fn/counter_sale.php";
// No deposit stands in these cases.
function erp_fx_positions_allocated() {}
require $pg_dir . "/includes/erp/settlement.php";
require $pg_dir . "/includes/erp/returns.php";
require $pg_dir . "/includes/erp/cash.php";
function paid_at() { return (int) db_value("SELECT paid_at FROM orders WHERE id = 9"); }
function invoice_status() { return (string) db_value("SELECT status FROM erp_invoices WHERE id = 5"); }
$out = array();
erp_invoice_refresh_paid(5);
$out["start"] = array(invoice_status(), paid_at());
';

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . "\n" . $steps . "\necho json_encode(\$out);\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('error' => implode("\n", $lines));
}

function order_unmark_paid_test_source(array $names)
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$code = '';
	foreach ($names as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	return $code;
}

function order_unmark_paid_test_check($steps, array $expected, $label)
{
	$run = order_unmark_paid_test_run($steps);

	if ($run === null) {
		pg_assert_true(true, 'PHP or SQLite is not available here');
		return;
	}

	if (isset($run['error'])) {
		pg_assert_true(false, $label . ': ' . $run['error']);
		return;
	}

	pg_assert_same(array('paid', 1000), $run['start'], $label . ': paid to begin with');
	unset($run['start']);
	pg_assert_same($expected, $run, $label);
}

// erp_txn_unsettle_all() is what a cancelled receipt and a bounced cheque
// both run. The receipt that closes the invoice again marks the order again.
function test_order_unmark_paid_receipt_cancelled_and_cheque_bounced()
{
	order_unmark_paid_test_check('
		$out["named"] = erp_txn_orders_to_wait(71);
		erp_txn_unsettle_all(71, 1);
		$out["after"] = array(invoice_status(), paid_at());
		$out["put_back"] = count(erp_orders_put_back($out["named"]));
		$pdo->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (3, 5, 72, 8634, 8634, \'2026-11-05\')");
		erp_invoice_refresh_paid(5);
		$out["again"] = array(invoice_status(), paid_at());
	', array(
		'named' => array('2' => array('id' => 9, 'order_number' => '1009')),
		'after' => array('partially_paid', 0),
		'put_back' => 1,
		'again' => array('paid', 1000),
	), 'the movement is withdrawn');

	$cash = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
	$cheques = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/cheques.php');
	pg_assert_contains("erp_txn_unsettle_all(\$ledger_id, \$created_by, date('Y-m-d'))", $cash, 'the receipt cancel takes its allocations off');
	pg_assert_contains("erp_txn_unsettle_all((int) \$opened['ledger_id']", $cheques, 'the bounce takes its allocations off');
}

function test_order_unmark_paid_allocation_removed()
{
	order_unmark_paid_test_check('
		$removed = erp_settlement_remove(1, 1, array("invoice_id" => 5));
		$out["after"] = array($removed["success"], invoice_status(), paid_at());
	', array('after' => array(true, 'partially_paid', 0)), 'the allocation is removed');
}

// An invoice that was never paid leaves a mark staff made alone; so does an
// order that is cancelled or was paid by card.
function test_order_unmark_paid_leaves_the_others_alone()
{
	order_unmark_paid_test_check('
		erp_txn_unsettle_all(71, 1);
		pg_order_mark_paid(9);
		erp_txn_unsettle_all(70, 1);
		$out["marked by hand on a part paid invoice"] = array(invoice_status(), paid_at());
	', array('marked by hand on a part paid invoice' => array('issued', 1000)), 'not a move away from paid');

	foreach (array("status = 'cancelled'", "payment_method = 'Credit/Debit Card'") as $set) {
		order_unmark_paid_test_check('
			$pdo->exec("UPDATE orders SET ' . $set . '");
			$out["named"] = erp_txn_orders_to_wait(71);
			erp_txn_unsettle_all(71, 1);
			$out["after"] = array(invoice_status(), paid_at());
		', array('named' => array(), 'after' => array('partially_paid', 1000)), $set);
	}
}

// A counter sale paid at the till by a cheque that bounces is owed again: its
// buyer is reminded as before orders.paid_at was written for it.
function test_order_unmark_paid_counter_sale()
{
	order_unmark_paid_test_check('
		function pg_order_paid_mail_counter_undone($order_id, $set = null) { return true; }
		$pdo->exec("UPDATE orders SET type = \'local\', payment_method = \'\', order_date = 1000");
		$out["named"] = array_column(erp_txn_orders_to_wait(71), "id");
		erp_txn_unsettle_all(71, 1);
		$out["after"] = array(invoice_status(), paid_at());
	', array('named' => array(9), 'after' => array('partially_paid', 0)), 'a counter sale');
}

// A payment its service left pending and then reported (a PayPal capture, a
// Stripe payment) arrived: no receipt taken back from the invoice, its own or
// one shared with other orders, has the order wait for it again.
function test_order_unmark_paid_keeps_what_a_service_reported()
{
	order_unmark_paid_test_check('
		$line_orders = true;
		$pdo->exec("INSERT INTO orders (id, order_number, payment_method, paid_at, status, transaction_id) VALUES (10, \'1010\', \'PayPal Checkout\', 0, \'complete\', \'3C679\'),
			(11, \'1011\', \'Credit/Debit Card\', 0, \'complete\', \'pi_77\'), (12, \'1012\', \'Offline Payment\', 0, \'complete\', \'\')");
		$pdo->exec("INSERT INTO erp_invoices (id, full_number, doc_type, direction, order_id, grand_total, paid_total, status, currency, payment_date) VALUES (6, \'A-6\', \'invoice\', \'sales\', 0, 1000, 0, \'issued\', \'TRY\', \'0000-00-00\')");
		$pdo->exec("INSERT INTO erp_invoice_items (invoice_id, line_no, order_id) VALUES (6, 1, 10), (6, 2, 11), (6, 3, 12)");
		function all_paid() { return array_map("intval", db_values("SELECT paid_at FROM orders WHERE id > 9 ORDER BY id")); }
		pg_order_mark_paid(10);
		pg_order_mark_paid(11);
		$out["reported"] = all_paid();
		$pdo->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (9, 6, 81, 1000, 1000, \'2026-11-05\')");
		erp_invoice_refresh_paid(6);
		$out["full"] = all_paid();
		erp_settlement_remove(9, 1, array("invoice_id" => 6));
		$out["back"] = all_paid();
	', array('reported' => array(1000, 1000, 0), 'full' => array(1000, 1000, 1000), 'back' => array(1000, 1000, 0)), 'only the transfer waits again');
}

// An invoice of several orders: paid in full each of them is, by a part none,
// and all of them wait again. One paid through a card service before it, and
// one that is cancelled, are left as they were.
function test_order_unmark_paid_invoice_of_several_orders()
{
	order_unmark_paid_test_check('
		$line_orders = true;
		$pdo->exec("INSERT INTO orders (id, order_number, payment_method, paid_at, status) VALUES (10, \'1010\', \'Offline Payment\', 0, \'complete\'), (11, \'1011\', \'Offline Payment\', 0, \'complete\'),
			(12, \'1012\', \'Credit/Debit Card\', 700, \'complete\'), (13, \'1013\', \'Offline Payment\', 800, \'cancelled\')");
		$pdo->exec("INSERT INTO erp_invoices (id, full_number, doc_type, direction, order_id, grand_total, paid_total, status, currency, payment_date) VALUES (6, \'A-6\', \'invoice\', \'sales\', 0, 1000, 0, \'issued\', \'TRY\', \'0000-00-00\')");
		$pdo->exec("INSERT INTO erp_invoice_items (invoice_id, line_no, order_id) VALUES (6, 1, 11), (6, 2, 10), (6, 3, 10), (6, 4, 12), (6, 5, 13)");
		function all_paid() { return db_values("SELECT paid_at FROM orders WHERE id > 9 ORDER BY id"); }
		function pay_shared($id, $txn, $amount) { $GLOBALS["pdo"]->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (" . $id . ", 6, " . $txn . ", " . $amount . ", " . $amount . ", \'2026-11-05\')"); erp_invoice_refresh_paid(6); }
		pay_shared(8, 80, 400);
		$out["part"] = array_map("intval", all_paid());
		pay_shared(9, 81, 600);
		$out["full"] = array_map("intval", all_paid());
		$pdo->exec("UPDATE erp_settlements SET account_txn_id = 81 WHERE id = 2");
		$named = erp_txn_orders_to_wait(81);
		$out["named"] = array_column($named, "order_number");
		$out["of one"] = array_column(erp_orders_to_wait_of($named, 9), "order_number");
		$out["of the other"] = array_column(erp_orders_to_wait_of($named, 2), "order_number");
		erp_settlement_remove(9, 1, array("invoice_id" => 6));
		$out["back"] = array_map("intval", all_paid());
		$out["put back"] = array_column(erp_orders_put_back(erp_orders_to_wait_of($named, 9)), "order_number");
		$out["first"] = array(invoice_status(), paid_at());
	', array(
		'part' => array(0, 0, 700, 800),
		'full' => array(1000, 1000, 700, 800),
		'named' => array('1009', '1011', '1010'),
		'of one' => array('1011', '1010'),
		'of the other' => array('1009'),
		'back' => array(0, 0, 700, 800),
		'put back' => array('1010', '1011'),
		'first' => array('paid', 1000),
	), 'an invoice of several orders');
}

// Orders 10 (6.00), 11 (4.00) and 12 (0.00) on one invoice. All of order 11
// went back before the rest was paid: no money came for it, so it is not
// paid, until its return is cancelled and the invoice paid in full.
function test_order_unmark_paid_an_order_given_back_is_not_paid_by_the_others()
{
	order_unmark_paid_test_check('
		$line_orders = true;
		$pdo->exec("INSERT INTO orders (id, order_number, payment_method, paid_at, status) VALUES (10, \'1010\', \'Offline Payment\', 0, \'complete\'), (11, \'1011\', \'Offline Payment\', 0, \'cancelled\'), (12, \'1012\', \'Offline Payment\', 0, \'complete\')");
		$pdo->exec("INSERT INTO erp_invoices (id, full_number, doc_type, direction, parent_invoice_id, order_id, grand_total, paid_total, status, currency, payment_date) VALUES
			(6, \'A-6\', \'invoice\', \'sales\', 0, 0, 1000, 0, \'issued\', \'TRY\', \'0000-00-00\'), (7, \'R-7\', \'return\', \'sales\', 6, 0, 500, 0, \'issued\', \'TRY\', \'0000-00-00\')");
		$pdo->exec("INSERT INTO erp_invoice_items (invoice_id, line_no, order_id, line_total, discount_amount, tax_total) VALUES (6, 1, 10, 600, 0, 0), (6, 2, 11, 450, 100, 50), (6, 3, 12, 0, 0, 0),
			(7, 1, 11, 450, 100, 50), (7, 2, 10, 100, 0, 0)");
		function all_paid() { return array_map("intval", db_values("SELECT paid_at FROM orders WHERE id > 9 ORDER BY id")); }
		function pay_shared($id, $amount) { $GLOBALS["pdo"]->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (" . $id . ", 6, 80, " . $amount . ", " . $amount . ", \'2026-11-05\')"); erp_invoice_refresh_paid(6); }
		pay_shared(8, 500);
		$out["rest"] = all_paid();
		$pdo->exec("UPDATE erp_invoices SET status = \'cancelled\' WHERE id = 7");
		erp_invoice_refresh_paid(6);
		$out["return cancelled"] = all_paid();
		pay_shared(9, 500);
		$out["whole"] = all_paid();
	', array('rest' => array(1000, 0, 1000), 'return cancelled' => array(0, 0, 0), 'whole' => array(1000, 1000, 1000)), 'only money makes an order paid');
}

// A receipt taken back after one of the orders was given back: that order was
// paid and its goods are back, so it waits for no payment, as its own invoice
// would leave it. Once the return is cancelled it stands with the others again.
function test_order_unmark_paid_an_order_given_back_does_not_wait_again()
{
	order_unmark_paid_test_check('
		$GLOBALS["line_orders"] = true;
		$pdo->exec("INSERT INTO orders (id, order_number, payment_method, paid_at, status) VALUES (11, \'1011\', \'Offline Payment\', 0, \'complete\'), (12, \'1012\', \'Offline Payment\', 0, \'complete\')");
		$pdo->exec("INSERT INTO erp_invoices (id, full_number, doc_type, direction, order_id, grand_total, paid_total, status, currency, payment_date) VALUES (6, \'A-6\', \'invoice\', \'sales\', 0, 1000, 0, \'issued\', \'TRY\', \'0000-00-00\')");
		$pdo->exec("INSERT INTO erp_invoice_items (invoice_id, line_no, order_id, line_total) VALUES (6, 1, 11, 400), (6, 2, 12, 600)");
		$pdo->exec("INSERT INTO erp_account_transactions (id, doc_type, doc_id) VALUES (80, \'collection\', 50)");
		$pdo->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (10, 6, 80, 1000, 1000, \'2026-11-05\')");
		function all_paid() { return array_map("intval", db_values("SELECT paid_at FROM orders WHERE id > 9 ORDER BY id")); }
		erp_invoice_refresh_paid(6);
		$out["paid"] = all_paid();
		$pdo->exec("INSERT INTO erp_invoices (id, full_number, doc_type, direction, order_id, grand_total, paid_total, status, currency, parent_invoice_id) VALUES (7, \'R-7\', \'return\', \'sales\', 0, 400, 0, \'issued\', \'TRY\', 6)");
		$pdo->exec("INSERT INTO erp_invoice_items (invoice_id, line_no, order_id, line_total) VALUES (7, 1, 11, 400)");
		$out["named"] = array_values(array_column(erp_txn_orders_to_wait(80), "id"));
		$pdo->exec("DELETE FROM erp_settlements WHERE id = 10");
		erp_invoice_refresh_paid(6);
		$out["back"] = all_paid();
		$pdo->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (11, 6, 80, 600, 600, \'2026-11-06\')");
		erp_invoice_refresh_paid(6);
		$out["again"] = all_paid();
		$pdo->exec("UPDATE erp_invoices SET status = \'cancelled\' WHERE id = 7");
		erp_invoice_refresh_paid(6);
		$out["return cancelled"] = all_paid();',
		array('paid' => array(1000, 1000), 'named' => array(12), 'back' => array(1000, 0), 'again' => array(1000, 1000), 'return cancelled' => array(0, 0)),
		'the order given back keeps its payment while its return stands');
}

function test_order_unmark_paid_status_rule()
{
	pg_assert_same('issued', erp_invoice_paid_status(0, 100));
	pg_assert_same('partially_paid', erp_invoice_paid_status(99, 100));
	pg_assert_same('paid', erp_invoice_paid_status(100, 100));

	pg_assert_true(erp_invoice_stops_being_paid('paid', 'issued', 100));
	pg_assert_true(erp_invoice_stops_being_paid('paid', 'partially_paid', 100));
	pg_assert_false(erp_invoice_stops_being_paid('paid', 'paid', 100), 'still paid');
	pg_assert_false(erp_invoice_stops_being_paid('partially_paid', 'issued', 100), 'was not paid');
	pg_assert_false(erp_invoice_stops_being_paid('paid', 'issued', 0), 'returned in full: nothing is asked for');
}

function test_order_unmark_paid_waiting_text()
{
	$one = array(array('id' => 9, 'order_number' => '1009'));
	$two = array($one[0], array('id' => 12, 'order_number' => '1012'));

	pg_assert_same('', erp_orders_waiting_text(array(), true));
	pg_assert_same('Order 1009 is marked paid and will wait for its payment again.', erp_orders_waiting_text($one, false, true), 'the question carries no link');
	pg_assert_same('Order <a href="view_order.php?id=9">1009</a> waits for its payment again.', erp_orders_waiting_text($one, true, true));
	pg_assert_same('Order 1009 waits for its payment again.', erp_orders_waiting_text($one, true, false), 'no link without the orders right');
	pg_assert_same('Order 1009 is marked paid and will wait for its payment again. Its buyer can be sent overdue reminders again.', erp_orders_waiting_text(array(array('counter_sale' => true) + $one[0]), false), 'a counter sale');
	pg_assert_same('Orders 1009, 1012 wait for their payment again.', erp_orders_waiting_text($two, true, false));
}

function test_order_payment_undo_refusals()
{
	$order = array('status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 1000,
		'gift_card_short' => 0, 'refunded_amount' => 0, 'refund_status' => '');
	$none = 'This order has no bank transfer recorded as received.';
	$back = 'This order has a refund or a return, so its payment cannot be taken back.';

	pg_assert_same('', pg_order_payment_undo_refusal($order));
	pg_assert_same('', pg_order_payment_undo_refusal(array('status' => 'exported') + $order));
	pg_assert_same($none, pg_order_payment_undo_refusal(array('paid_at' => 0) + $order), 'already waiting');
	pg_assert_same($none, pg_order_payment_undo_refusal(array('gift_card_short' => 500) + $order), 'still waits for a part');
	pg_assert_same($none, pg_order_payment_undo_refusal(array('payment_method' => 'Credit/Debit Card') + $order), 'a card payment');
	pg_assert_same($none, pg_order_payment_undo_refusal(array('status' => 'incomplete') + $order), 'a cart');
	pg_assert_same('This order was cancelled, so its payment cannot be taken back.', pg_order_payment_undo_refusal(array('status' => 'cancelled') + $order));
	pg_assert_same($back, pg_order_payment_undo_refusal(array('refunded_amount' => 1) + $order));
	pg_assert_same($back, pg_order_payment_undo_refusal(array('refund_status' => 'refunded') + $order));
	pg_assert_same($back, pg_order_payment_undo_refusal($order, true), 'a return');
}

function test_order_payment_undo_question()
{
	$plain = pg_order_payment_undo_question('', 0);

	pg_assert_contains('Take the recorded payment back?', $plain);
	pg_assert_same(false, strpos($plain, 'Invoice'), 'no invoice, no line about it');
	pg_assert_contains('Invoice A-5 still reads paid', pg_order_payment_undo_question('A-5', 0));
	pg_assert_contains('after 7 day(s)', pg_order_payment_undo_question('', 7));

	$now = 100 * 86400;
	$old = array('status' => 'complete', 'order_date' => 90 * 86400, 'erp_invoice_id' => 0, 'erp_on_account' => 0);
	pg_assert_same(7, pg_order_payment_undo_cancel_days($old, 7, $now));
	pg_assert_same(0, pg_order_payment_undo_cancel_days($old, 0, $now), 'the setting is off');
	pg_assert_same(0, pg_order_payment_undo_cancel_days($old, 30, $now), 'not old enough');
	pg_assert_same(0, pg_order_payment_undo_cancel_days(array('erp_invoice_id' => 5) + $old, 7, $now), 'invoiced');
	pg_assert_same(0, pg_order_payment_undo_cancel_days(array('erp_on_account' => 1) + $old, 7, $now), 'on account');
	pg_assert_same(0, pg_order_payment_undo_cancel_days(array('erp_invoiced_outside' => 1) + $old, 7, $now), 'invoiced outside Pinegrap');
}

function test_order_unpaid_log_text()
{
	pg_assert_same('Order (#1009) waits for its payment again: Payment Received was taken back.', pg_order_unpaid_log_text('1009', 4));
	pg_assert_same('Order (#1009) waits for its payment again: its invoice is no longer paid.', pg_order_unpaid_log_text('1009', 0));
}

// The order screen asks again before it writes, for a press from an old page.
function test_order_payment_undo_screen_asks_before_it_writes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$handler = substr($source, strpos($source, "get_field_value('submit_undo_paid') == 'undo'"));
	$refusal = strpos($handler, 'pg_order_payment_undo_refusal($paid_row, pg_order_has_return($order_id))');
	$write = strpos($handler, 'pg_order_unmark_paid($order_id');

	pg_assert_true(($refusal !== false) && ($write !== false) && ($refusal < $write));
}

// Two people pressing it together: the one whose write changed nothing reads
// why, from the order as it is now, instead of a page that says nothing.
function test_order_payment_undo_screen_answers_the_second_press()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$handler = substr($source, strpos($source, "get_field_value('submit_undo_paid') == 'undo'"));
	$handler = substr($handler, 0, strpos($handler, 'go(URL_SCHEME'));
	$write = strpos($handler, 'pg_order_unmark_paid($order_id');

	pg_assert_true($write !== false);
	pg_assert_same(1, preg_match('/\} else \{.*db_item\("SELECT \* FROM orders.*pg_order_payment_undo_refusal\(.*mark_error\(/s', substr($handler, $write)), 'an unchanged order is answered');
}

// Payment Received pressed on a partly paid invoice, and the receipt of the
// rest recorded later: the invoice closes, the order keeps the date it was
// marked, and nothing of a paid order runs a second time.
function test_order_marked_on_a_part_payment_is_not_marked_twice()
{
	order_unmark_paid_test_check('
		erp_txn_unsettle_all(71, 1);
		$pdo->exec("UPDATE orders SET paid_at = 500");
		$pdo->exec("INSERT INTO erp_settlements (id, invoice_id, account_txn_id, amount, amount_base, doc_date) VALUES (3, 5, 72, 8634, 8634, \'2026-11-05\')");
		erp_invoice_refresh_paid(5);
		$out["after"] = array(invoice_status(), paid_at());
	', array('after' => array('paid', 500)), 'the rest came after Payment Received');

	$source = order_unmark_paid_test_source(array('pg_order_mark_paid'));
	$guard = strpos($source, 'AND paid_at = 0');
	$leaves = strpos($source, 'return false;', (int) $guard);
	$steps = strpos($source, 'pg_order_paid_steps(');
	pg_assert_true(($guard !== false) && ($leaves !== false) && ($leaves < $steps), 'an order already paid leaves before its steps');
}

// "The money was not taken": the sale's own way back, as it has no receipt to
// cancel. Everything is asked again in the write, under the invoice's lock.
function test_order_unmark_paid_money_not_taken()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	$code = pg_test_function_source('erp_counter_payment_not_taken');

	pg_assert_true(strpos($code, "erp_lock_rows('erp_invoices'") < strpos($code, 'UPDATE orders SET paid_at = 0'), 'locked first');
	pg_assert_contains("type = 'local' AND paid_at > 0", $code, 'a second press changes nothing');
	pg_assert_contains("i.status = 'issued'", $code, 'only an open invoice');
	pg_assert_contains('pg_erp_settled_sql("e.invoice_id = \'" . $invoice_id . "\'") . " = 0"', $code, 'no money stands on it');
	pg_assert_contains("pg_audit_record('update', 'orders'", $code, 'who and when');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoices.php');
	$from = strpos($screen, "=== 'counter_not_taken')) {");
	$gate = strpos($screen, 'validate_token_field();', (int) $from);
	pg_assert_true(($from !== false) && ($gate !== false) && ($gate < strpos($screen, 'erp_counter_payment_not_taken(')), 'behind the token');
	pg_assert_contains('$can_record_counter = erp_can_record_receipt();', $screen, 'the right that records the payment');
}
