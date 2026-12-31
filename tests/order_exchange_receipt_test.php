<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an exchange order that follows the receipts on its ERP invoice:
 * the buyer's own money there lowers what the order asks for, records the
 * difference as paid once it covers it, and lets it be asked for again once
 * it does not. What a return moved there never counts. Also what a bank
 * statement line is matched to. Runs on SQLite in a PHP process of its own.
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

// Order 6 (18.00, made at 200) was exchanged for a return of order 5 that
// paid 14.00: 4.00 are left. Invoice 2 is its own, invoice 1 the first
// order's. Movement 10 is the first order's receipt, 11 to 13 the buyer's
// later ones, 14 a gift card's. Order 9 is an ordinary transfer, invoice 3.
function order_exchange_receipt_test_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$own = class_exists('Pdo\\Sqlite');
$class = $own ? 'Pdo\\Sqlite' : 'PDO';
$add = $own ? 'createFunction' : 'sqliteCreateFunction';
$pdo = new $class('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->$add('GREATEST', function () { $all = func_get_args(); return in_array(null, $all, true) ? null : max(array_map('intval', $all)); });
$pdo->$add('LEAST', function () { return min(array_map('intval', func_get_args())); });
foreach (array(
	"CREATE TABLE orders (id INT, order_number TEXT, status TEXT DEFAULT 'complete', payment_method TEXT DEFAULT 'Offline Payment', transaction_id TEXT DEFAULT '', type TEXT DEFAULT 'online', order_date INT, paid_at INT, total INT, return_paid INT DEFAULT 0, gift_card_short INT DEFAULT 0, follows_order_id INT DEFAULT 0, follows_kind TEXT DEFAULT '', last_modified_timestamp INT DEFAULT 0)",
	"INSERT INTO orders (id, order_number, order_date, paid_at, total) VALUES (5, '1005', 100, 100, 1400), (9, '1009', 100, 0, 1800)",
	"INSERT INTO orders (id, order_number, order_date, paid_at, total, return_paid, gift_card_short, follows_order_id, follows_kind) VALUES (6, '1006', 200, 200, 1800, 1400, 400, 5, 'exchange')",
	"CREATE TABLE order_items (id INT, order_id INT, quantity INT, back INT DEFAULT 0)",
	"INSERT INTO order_items (id, order_id, quantity) VALUES (61, 6, 1)",
	"CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER DEFAULT 0, line_no INTEGER DEFAULT 1)",
	"CREATE TABLE erp_invoices (id INT, account_id INT DEFAULT 3, full_number TEXT DEFAULT '', doc_type TEXT DEFAULT 'invoice', direction TEXT DEFAULT 'sales', parent_invoice_id INT DEFAULT 0, order_id INT, grand_total INT, paid_total INT DEFAULT 0, status TEXT DEFAULT 'issued', currency TEXT DEFAULT 'EUR', exchange_rate REAL DEFAULT 1, issue_date TEXT DEFAULT '2026-11-01', payment_date TEXT DEFAULT '0000-00-00', is_internet_sale INT DEFAULT 0, updated_at INT)",
	"INSERT INTO erp_invoices (id, order_id, grand_total) VALUES (1, 5, 1400), (2, 6, 1800), (3, 9, 1800)",
	"CREATE TABLE erp_cash_transactions (id INT, order_id INT)",
	"INSERT INTO erp_cash_transactions VALUES (20, 5), (21, 6), (22, 0), (23, 0)",
	"CREATE TABLE erp_account_transactions (id INT, doc_type TEXT, doc_id INT, created_at INT, created_by INT DEFAULT 1)",
	"INSERT INTO erp_account_transactions (id, doc_type, doc_id, created_at) VALUES (10, 'collection', 20, 300), (11, 'collection', 21, 300), (12, 'collection', 22, 300), (13, 'collection', 23, 300), (14, 'gift_card', 2, 300)",
	"CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INT DEFAULT 0, opening_txn_id INT DEFAULT 0, account_txn_id INT, account_id INT, doc_date TEXT, amount INT, amount_base INT, created_by INT, created_at INT)",
) as $sql) {
	$pdo->exec($sql);
}
$log = array(); $mails = array();
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), (array) $text['vars'], $text['string']) : (string) $text; }
function pg_log_lang($text) { return lang($text); }
function pg_staff_lang($build) { return $build(); }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function exchange_sql($sql) { return str_replace(array(' AS SIGNED)', ' SET invoice_id'), array(' AS INTEGER)', ' SET invoice_id'), $sql); }
function db_items($sql) { return array_map(function ($row) { return array_map('strval', $row); }, $GLOBALS['pdo']->query(exchange_sql($sql))->fetchAll(PDO::FETCH_ASSOC)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
// SQLite has no INSERT ... SET.
function erp_query($sql) {
	if (preg_match('/^INSERT INTO (\w+) SET(.*)$/s', $sql, $found)) {
		preg_match_all("/(\w+) = '([^']*)'/", $found[2], $set);
		$sql = 'INSERT INTO ' . $found[1] . ' (' . implode(', ', $set[1]) . ") VALUES ('" . implode("', '", $set[2]) . "')";
	}
	return $GLOBALS['pdo']->exec($sql);
}
function pg_schema_has($table, $column = '') { return $column !== 'changed_on'; }
function erp_db_error() { return ''; }
function erp_locked($date) { return false; }
function erp_fx_open_day($date) { return $date; }
function erp_fx_positions_allocated() {}
function erp_event_invoice($id, $event) {}
function pg_order_touch_sql() { return 'last_modified_timestamp = 1'; }
function pg_order_to_ship_sql() { return "status IN ('complete', 'exported')"; }
function pg_order_charged_ready() { return false; }
function pg_order_money($order, $minor) { return sprintf('%.2f', $minor / 100); }
function pg_order_item_active_sql($alias) { return ''; }
function pg_order_line_given_back_sql($alias) { return $alias . '.back'; }
function pg_order_is_counter_sale($order) { return is_array($order) && ($order['type'] === 'local'); }
function pg_order_card_by_hand($order) { return false; }
function pg_order_card_by_hand_sql($table = 'orders') { return '(1 = 0)'; }
function pg_order_mark_paid($id, $user_id = 0) { return $GLOBALS['pdo']->exec('UPDATE orders SET paid_at = 1000 WHERE paid_at = 0 AND id = ' . (int) $id) > 0; }
function pg_order_unmark_paid($id, $user_id = 0) { return $GLOBALS['pdo']->exec('UPDATE orders SET paid_at = 0 WHERE id = ' . (int) $id) > 0; }
function erp_fx_enabled() { return true; }
function erp_invoice_returned_total($id) { return 0; }
// The two writers need a MySQL connection (mysqli_affected_rows()).
function pg_order_gift_card_short_paid($id, $user_id = 0) {
	$order = db_item('SELECT * FROM orders WHERE id = ' . (int) $id);
	if (pg_order_short_waited($order) <= 0) { return 0; }
	$GLOBALS['pdo']->exec('UPDATE orders SET gift_card_short = 0 WHERE id = ' . (int) $id);
	$GLOBALS['mails'][] = (int) $order['gift_card_short'];
	return (int) $order['gift_card_short'];
}
PHP
	. str_replace(
		array("    db(\"UPDATE orders", 'if (mysqli_affected_rows(db::$con) <= 0)', "    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');\n    pg_order_payment_taken_back_keep((int) \$order['id']);\n"),
		array("    \$changed = erp_query(\"UPDATE orders", 'if ($changed <= 0)', ''),
		preg_replace('/^<\?php/', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php')))
	. <<<'PHP'

// Loaded above with its writer reading the row count from SQLite.
$copy = tempnam(sys_get_temp_dir(), 'pgexch');
$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');", '', file_get_contents($pg_dir . '/includes/erp/settlement.php'));
file_put_contents($copy, $source);
require $copy;
unlink($copy);
function pay($txn, $amount, $invoice = 2) { return erp_settlement_write(array('invoice_id' => $invoice, 'account_txn_id' => $txn, 'account_id' => 3, 'doc_date' => '2026-11-05'), $amount, $amount); }
// What the order's column says, what it asks for, the same in SQL, the
// buyer's money and its paid_at.
function said($id = 6) {
	$order = db_item('SELECT * FROM orders WHERE id = ' . (int) $id);
	return array((int) $order['gift_card_short'], pg_order_short_asked($order), (int) db_value('SELECT ' . pg_order_short_asked_sql() . ' FROM orders WHERE id = ' . (int) $id), pg_order_exchange_received($id), (int) $order['paid_at']);
}
$out = array();
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function order_exchange_receipt_test_check($steps, array $expected, $label)
{
	$run = order_exchange_receipt_test_run($steps);

	pg_assert_same(($run === null) ? null : $expected, $run, $label);
}

function test_order_exchange_receipt_of_the_difference_records_it()
{
	order_exchange_receipt_test_check('pay(12, 400); $out[] = said(); $out[] = $mails; erp_invoice_refresh_paid(2); $out[] = $mails;
		$out[] = db_value("SELECT status FROM erp_invoices WHERE id = 2");',
		array(array(0, 0, 0, 400, 200), array(400), array(400), 'partially_paid'), 'though the invoice stays open by the return\'s part; one mail, of the difference');
}

function test_order_exchange_receipt_of_a_part_lowers_what_is_asked()
{
	order_exchange_receipt_test_check('pay(11, 100); $out[] = said(); $out[] = pg_order_revenue(db_item("SELECT * FROM orders WHERE id = 6"));
		$out[] = (int) db_value("SELECT " . pg_order_revenue_sql() . " FROM orders WHERE id = 6"); $out[] = $mails;
		$out[] = pg_order_short_text(db_item("SELECT * FROM orders WHERE id = 6"), "label");
		pay(12, 300); $out[] = said(); $out[] = $mails;',
		array(array(400, 300, 300, 100, 200), 400, 400, array(), 'Awaiting 3.00 (exchange difference)', array(0, 0, 0, 400, 200), array(400)),
		'the revenue stays the difference; the second receipt closes it');
}

function test_order_exchange_receipt_moved_by_the_return_never_counts()
{
	order_exchange_receipt_test_check('pay(10, 1400); $out[] = said(); pay(14, 50); $out[] = said(); pay(14, 0); pay(12, 400); $out[] = said();
		$out[] = db_value("SELECT status FROM erp_invoices WHERE id = 2"); $out[] = array_values(erp_txn_orders_to_wait(10)); pay(10, 0); $out[] = said(); $out[] = $log;',
		array(array(400, 400, 400, 0, 200), array(400, 400, 400, 0, 200), array(0, 0, 0, 400, 200), 'paid', array(), array(0, 0, 0, 400, 200), array()),
		'nor a gift card; taken off a paid invoice it leaves the order paid, its paid_at untouched');
	order_exchange_receipt_test_check('$pdo->exec("UPDATE erp_account_transactions SET created_at = 150 WHERE id IN (12, 13)"); pay(12, 1400); $out[] = said(); pay(13, 400); $out[] = said();',
		array(array(400, 400, 400, 0, 200), array(0, 0, 0, 400, 200)), 'filed before the order was made: the return\'s, up to its part');
}

function test_order_exchange_receipt_taken_off_asks_again()
{
	order_exchange_receipt_test_check('pay(11, 100); pay(12, 300); $out[] = erp_txn_orders_to_wait(12); $named = erp_txn_orders_to_wait(12); pay(12, 0);
		$out[] = said(); $out[] = $log; $out[] = count(erp_orders_put_back($named)); $out[] = erp_txn_orders_to_wait(11);',
		array(array('2' => array('id' => 6, 'order_number' => '1006')), array(400, 300, 300, 100, 200),
			array('Order (#1006) waits for the 3.00 the exchange left to pay again: the receipts on its invoice no longer cover it.'), 1, array()),
		'the confirmation names the order, the log its rest');
	order_exchange_receipt_test_check('pay(12, 400); $pdo->exec("UPDATE orders SET status = \'cancelled\' WHERE id = 6"); $out[] = erp_txn_orders_to_wait(12); pay(12, 0); $out[] = said();',
		array(array(), array(0, 0, 0, 0, 200)), 'a cancelled order waits for nothing');
}

// Payment Received was pressed: the column is 0 before any receipt.
function test_order_exchange_receipt_after_payment_received()
{
	order_exchange_receipt_test_check('$pdo->exec("UPDATE orders SET gift_card_short = 0 WHERE id = 6"); erp_invoice_refresh_paid(2); $out[] = said();
		pay(11, 100); pay(11, 0); $out[] = said(); pay(12, 400); $out[] = $mails; pay(12, 0); $out[] = said();',
		array(array(0, 0, 0, 0, 200), array(0, 0, 0, 0, 200), array(), array(400, 400, 400, 0, 200)),
		'the press stands without a receipt, and falls with the one that covered it');
}

function test_order_exchange_receipt_leaves_other_orders_as_they_were()
{
	order_exchange_receipt_test_check('$pdo->exec("UPDATE orders SET gift_card_short = 50 WHERE id = 9"); $out[] = said(9); $pdo->exec("UPDATE orders SET gift_card_short = 0 WHERE id = 9");
		pay(13, 1800, 3); $out[] = said(9); $out[] = array_values(erp_txn_orders_to_wait(13)); pay(13, 0, 3); $out[] = said(9);',
		array(array(50, 50, 50, 0, 0), array(0, 0, 0, 0, 1000), array(array('id' => 9, 'order_number' => '1009')), array(0, 0, 0, 0, 0)),
		'a transfer follows its invoice\'s status, a gift card\'s rest is not lowered');
	order_exchange_receipt_test_check('$pdo->exec("UPDATE order_items SET back = 1"); pay(12, 100); $out[] = said(); pay(12, 400); $out[] = said(); $out[] = $mails;',
		array(array(400, 0, 0, 100, 200), array(400, 0, 0, 400, 200), array()), 'goods given back are asked for no more');
}

// What a Workspace flow and the store's account call read as still due.
function test_order_exchange_amount_due_follows_the_receipts()
{
	$source = '';

	foreach (array('pg_order_cod_remainder', 'pg_order_amount_due', 'pg_order_amount_due_sql') as $name) {
		$source .= pg_test_function_source($name);
	}

	order_exchange_receipt_test_check('eval(preg_replace("/require_once[^;]*;/", "", ' . var_export($source, true) . '));
		function pg_order_awaiting_payment($order) { return (int) $order["gift_card_short"] > 0; }
		function pg_order_list_quick_sql() { return "(orders.gift_card_short > 0)"; }
		function pg_order_gift_card_short_ready() { return true; }
		function pg_order_erp_received_ready() { return false; }
		function pg_order_erp_returned_amount_sql() { return "0"; }
		$due = function () { return array(pg_order_amount_due(db_item("SELECT * FROM orders WHERE id = 6")), (int) db_value("SELECT " . str_replace("AS SIGNED", "AS INTEGER", pg_order_amount_due_sql()) . " FROM orders WHERE id = 6")); };
		$out[] = $due(); pay(11, 100); $out[] = $due(); pay(12, 300); $out[] = $due();',
		array(array(400, 400), array(300, 300), array(0, 0)), 'for one order and for the search of many');
}

function test_order_exchange_bank_line_is_matched_to_the_difference()
{
	order_exchange_receipt_test_check('eval(preg_replace("/require_once[^;]*order_return_paid[^;]*;/", "", ' . var_export(pg_test_function_source('erp_bank_open_invoice_query'), true) . '));
		$find = function () { $found = array(); foreach (db_items(erp_bank_open_invoice_query("sales", "EUR", true, array(1800, 400, 300, 1400))) as $row) { $found[$row["id"]] = (int) $row["open_amount"]; } ksort($found); return $found; };
		$out[] = $find(); pay(11, 100); $out[] = $find(); pay(12, 300); $out[] = $find();',
		array(array('1' => 1400, '2' => 400, '3' => 1800), array('1' => 1400, '2' => 300, '3' => 1800), array('1' => 1400, '3' => 1800)),
		'not to the return\'s part, and to none once it is paid');
}

function test_order_exchange_difference()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
	$order = array('total' => 1800, 'return_paid' => 1400, 'follows_kind' => 'exchange');

	pg_assert_same(400, pg_order_exchange_difference($order));
	pg_assert_same(0, pg_order_exchange_difference(array('return_paid' => 1800) + $order));
	pg_assert_same(0, pg_order_exchange_difference(array('follows_kind' => 'resend') + $order));
	pg_assert_same(0, pg_order_exchange_difference(array('return_paid' => 0) + $order), 'an order made before the column was kept');
}
