<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The receipt a paid order writes by itself
 * (includes/erp/auto_receipt_writer.php, includes/fn/order_auto_receipt.php):
 * one for one payment whoever wrote it, for what the provider or the shop
 * took, into the till of its method and currency, and tied to an invoice
 * issued later. The writer runs on SQLite in a PHP process of its own, against
 * stand-ins for the ledger's writers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/books_start.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_erp_auto_receipt_which_orders_are_left()
{
	$order = array('id' => 9, 'status' => 'complete', 'type' => 'online', 'payment_method' => 'Credit/Debit Card', 'paid_at' => 2000, 'order_date' => 2000, 'erp_on_account' => 0);

	pg_assert_same('', erp_auto_receipt_left_reason($order), 'a paid order');
	pg_assert_same('', erp_auto_receipt_left_reason(array('status' => 'exported') + $order), 'an exported one');
	pg_assert_same('status', erp_auto_receipt_left_reason(array('status' => 'cancelled') + $order), 'a cancelled one');
	pg_assert_same('counter_sale', erp_auto_receipt_left_reason(array('type' => 'local') + $order), 'the cashier chose the till');
	pg_assert_same('marketplace', erp_auto_receipt_left_reason(array('type' => 'marketplace') + $order), 'the money comes with the payout');
	pg_assert_same('account', erp_auto_receipt_left_reason(array('erp_on_account' => 1) + $order), 'a debt is no payment');
	pg_assert_same('unpaid', erp_auto_receipt_left_reason(array('paid_at' => 0) + $order), 'not paid yet');
	pg_assert_same('no_method', erp_auto_receipt_left_reason(array('payment_method' => '') + $order), 'nothing names how it was paid');
	pg_assert_same('invoiced_outside', erp_auto_receipt_left_reason(array('erp_invoiced_outside' => 1) + $order), 'no invoice of it comes here');
	pg_assert_same('before_books', erp_auto_receipt_left_reason($order, 3000), 'placed before the books start');
}

function test_erp_auto_receipt_never_covers_what_a_gift_card_paid()
{
	$card = array('payment_method' => 'Credit/Debit Card', 'total' => 3000, 'gift_card_discount' => 2000, 'gift_card_short' => 0);
	$transfer = array('payment_method' => 'Offline Payment') + $card;

	pg_assert_same(3000, erp_auto_receipt_amount($card, 2000), 'the card\'s part alone');
	pg_assert_same(3000, erp_auto_receipt_amount($card, 1500), 'what the cards left unpaid was not taken by the provider');
	pg_assert_same(3000, erp_auto_receipt_amount($transfer, 2000), 'a transfer beside a gift card');
	pg_assert_same(3500, erp_auto_receipt_amount($transfer, 1500), 'what the cards left came with the transfer');
	pg_assert_same(3000, erp_auto_receipt_amount(array('gift_card_short' => 500) + $transfer, 1500), 'not while it is still awaited');
	pg_assert_same(2600, erp_auto_receipt_amount($transfer, 2000, 400), 'goods that went back before were not paid for');
	pg_assert_same(0, erp_auto_receipt_amount($transfer, 2000, 9000), 'never below nothing');
}

// A paid download goes into the bank transfer's till, not the door's.
function test_erp_auto_receipt_asks_whether_goods_are_handed_over()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');

	pg_assert_contains('pg_cod_event_on(), pg_order_hands_over($order_id), ', $source);
}

function test_erp_auto_receipt_words_how_the_money_came()
{
	pg_assert_same('cash', erp_auto_receipt_cash_method('#cod', 'cash'));
	pg_assert_same('transfer', erp_auto_receipt_cash_method('#cod', 'bank'), 'a carrier pays it out');
	pg_assert_same('cash', erp_auto_receipt_cash_method('#arrival', 'cash'));
	pg_assert_same('card', erp_auto_receipt_cash_method('#arrival', 'pos'), 'the counter\'s card terminal');
	pg_assert_same('transfer', erp_auto_receipt_cash_method('Offline Payment', 'bank'));
	pg_assert_same('card', erp_auto_receipt_cash_method('Credit/Debit Card', 'pos'));
	pg_assert_same('other', erp_auto_receipt_cash_method('A provider added later', 'bank'));

	foreach (array('cash', 'transfer', 'card', 'other') as $method) {
		pg_assert_true(in_array($method, erp_cash_payment_methods(), true), $method . ' can be stored');
	}
}

function test_erp_auto_receipt_rate_of_the_order_or_of_the_day_it_was_paid()
{
	$euro = array('currency' => 'EUR', 'rate' => 1.1, 'rate_date' => '2026-12-01', 'source' => 'order', 'error' => '');
	$home = array('currency' => 'GBP', 'rate' => 1.0, 'rate_date' => '', 'source' => 'base', 'error' => '');
	$known = array('rate' => '1.2', 'rate_date' => '2026-12-05', 'source' => 'ecb');

	pg_assert_same(array('exchange_rate' => 1.1, 'exchange_rate_date' => '2026-12-01', 'exchange_rate_source' => 'order'), erp_auto_receipt_rate($euro, '2026-12-01', '2026-12-01', $known), 'paid with the order');
	pg_assert_same(array('exchange_rate' => 1.2, 'exchange_rate_date' => '2026-12-05', 'exchange_rate_source' => 'ecb'), erp_auto_receipt_rate($euro, '2026-12-01', '2026-12-05', $known), 'a transfer that came later');
	pg_assert_same(1.1, erp_auto_receipt_rate($euro, '2026-12-01', '2026-12-05', false)['exchange_rate'], 'no rate recorded for that day');
	pg_assert_same(array('exchange_rate' => 1.0, 'exchange_rate_date' => '2026-12-05', 'exchange_rate_source' => 'base'), erp_auto_receipt_rate($home, '2026-12-01', '2026-12-05', false), 'the shop\'s own currency');
}

function test_erp_auto_receipt_card_words_each_reason()
{
	$texts = array();

	foreach (array('none', 'deleted', 'closed', 'currency', 'foreign') as $reason) {
		$texts[] = erp_auto_receipt_till_text($reason, 'PayTR', 'EUR');
		pg_assert_contains('EUR', end($texts), $reason . ' names the currency');
	}

	pg_assert_same(5, count(array_unique($texts)), 'each its own sentence');
	$html = erp_auto_receipt_note_html('<b>', array(array('label' => 'Go', 'url' => 'a.php?x=1&y=2')));
	pg_assert_contains('&lt;b&gt;', $html, 'escaped');
	pg_assert_contains('href="a.php?x=1&amp;y=2"', $html, 'the link too');
}

// Order 9: a transfer of 5000 pounds, paid. Tills: 1 pound, 2 euro, 3 taken
// off. erp_post_receipt() writes the till row, its ledger row and, with an
// invoice, the allocation.
function erp_auto_receipt_writer_test_run($steps)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number TEXT, status TEXT, type TEXT, payment_method TEXT, transaction_id TEXT, paid_at INTEGER, order_date INTEGER, total INTEGER, gift_card_discount INTEGER DEFAULT 0, gift_card_short INTEGER DEFAULT 0, return_paid INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '', contact_id INTEGER, erp_invoice_id INTEGER DEFAULT 0, erp_account_id INTEGER DEFAULT 0, erp_on_account INTEGER DEFAULT 0, charged_currency TEXT DEFAULT '', charged_rate TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE applied_gift_cards (order_id INTEGER, amount INTEGER)");
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER, contact_id INTEGER)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, order_id INTEGER, account_id INTEGER, direction TEXT DEFAULT 'sales', doc_type TEXT DEFAULT 'invoice', full_number TEXT DEFAULT '', status TEXT DEFAULT 'issued', grand_total INTEGER, parent_invoice_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER, invoice_id INTEGER, order_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_cash_accounts (id INTEGER, name TEXT, kind TEXT, currency TEXT, is_active INTEGER, sort_order INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, cash_account_id INTEGER, account_id INTEGER, order_id INTEGER DEFAULT 0, direction TEXT, doc_type TEXT, doc_id INTEGER DEFAULT 0, amount INTEGER, amount_base INTEGER, currency TEXT, exchange_rate TEXT DEFAULT '1', exchange_rate_date TEXT DEFAULT '', exchange_rate_source TEXT DEFAULT 'base', payment_method TEXT, description TEXT, created_by INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, doc_type TEXT, doc_id INTEGER, amount INTEGER)");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INTEGER, account_txn_id INTEGER, amount INTEGER, amount_base INTEGER, doc_date TEXT, created_at INTEGER)");
$pdo->exec("INSERT INTO orders (id, order_number, status, type, payment_method, transaction_id, paid_at, order_date, total, contact_id) VALUES (9, '1009', 'complete', 'online', 'Offline Payment', '', 1766000000, 1766000000, 5000, 4)");
$pdo->exec("INSERT INTO erp_accounts VALUES (40, 4)");
$pdo->exec("INSERT INTO erp_cash_accounts (id, name, kind, currency, is_active) VALUES (1, 'Bank', 'bank', '', 1), (2, 'Euro bank', 'bank', 'EUR', 1), (3, 'Old', 'bank', 'GBP', 0)");
$tills = array('Offline Payment' => array('GBP' => 1, 'EUR' => 2), 'Credit/Debit Card' => array('GBP' => 3));
$logs = array(); $locks = array(); $busy = false; $synced = array(); $cod = false;
function lang($text) { return is_array($text) ? strtr($text['string'], array_combine(array_map(function ($i) { return '{var:' . ($i + 1) . '}'; }, array_keys((array) $text['vars'])), array_values((array) $text['vars']))) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { $GLOBALS['logs'][] = $text; }
function h($text) { return $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function pg_config_text($name) { return ($name === 'erp_auto_receipts') ? '1' : json_encode($GLOBALS['tills']); }
function pg_schema_has() { return true; }
function pg_cod_event_on() { return $GLOBALS['cod']; }
function pg_order_hands_over($order_id) { return true; }
function pg_order_paid_on_arrival($order) { return !empty($order['booking_deposit']); }
function pg_order_is_cod($method, $on_account, $on) { return $on && ($method === 'Offline Payment'); }
function pg_order_gift_card_redeemed_sql($id) { return "(SELECT COALESCE(SUM(amount), 0) FROM applied_gift_cards WHERE order_id = " . $id . ")"; }
function pg_order_erp_returned($id) { return 0; }
function pg_accounting_sync_erp_event($event, $payload) { $GLOBALS['synced'][] = $payload['id'] . ':' . $payload['invoice_id']; }
function erp_base_currency() { return 'GBP'; }
function erp_fx_enabled() { return true; }
function erp_fx_rate_for($code, $date) { return false; }
function erp_transfer_till_currency($stored, $base) { return ($stored === '') ? $base : $stored; }
function erp_books_start_date() { return ''; }
function erp_books_start_time($date) { return 0; }
function erp_order_kept_out($order, $start) { return ''; }
function erp_overdue_column_exists() { return true; }
function erp_notice_key($key, $vars = array()) { return $key; }
function erp_notice_text($key) { return $key; }
function erp_account_for_contact($contact_id, $by, $order, &$long) { return 0; }
function erp_order_invoice_lock($id, $take = true) { if ($take && $GLOBALS['busy']) { return 0; } $GLOBALS['locks'][] = $take ? 'take' : 'give'; return 1; }
function erp_receipt_invoice_row($id) { return db_item("SELECT * FROM erp_invoices WHERE id = " . (int) $id); }
function erp_invoice_open_amount($id) { return max(0, (int) db_value("SELECT i.grand_total - COALESCE((SELECT SUM(amount) FROM erp_settlements s WHERE s.invoice_id = i.id), 0) FROM erp_invoices i WHERE i.id = " . (int) (is_array($id) ? $id['id'] : $id))); }
function erp_receipt_invoice_refusal($invoice) { return (erp_invoice_open_amount($invoice) > 0) ? '' : 'closed'; }
function erp_txn_unallocated($id) { return (int) db_value("SELECT t.amount - COALESCE((SELECT SUM(amount) FROM erp_settlements s WHERE s.account_txn_id = t.id), 0) FROM erp_account_transactions t WHERE t.id = " . (int) $id); }
function erp_settlement_allocate($d) { $GLOBALS['pdo']->exec("INSERT INTO erp_settlements (invoice_id, account_txn_id, amount, amount_base) VALUES ({$d['invoice_id']}, {$d['account_txn_id']}, {$d['amount']}, {$d['amount']})"); return array('success' => true); }
function erp_post_receipt($d) {
	global $pdo;
	$q = $pdo->prepare("INSERT INTO erp_cash_transactions (cash_account_id, account_id, order_id, direction, doc_type, amount, amount_base, currency, payment_method, description, created_by) VALUES (?, ?, ?, 'in', 'collection', ?, ?, ?, ?, ?, ?)");
	$q->execute(array($d['cash_account_id'], $d['account_id'], $d['order_id'], $d['amount'], $d['amount'], $d['currency'], $d['payment_method'], $d['description'], $d['created_by']));
	$id = (int) $pdo->lastInsertId();
	$pdo->exec("UPDATE erp_cash_transactions SET doc_id = $id WHERE id = $id");
	$pdo->exec("INSERT INTO erp_account_transactions (doc_type, doc_id, amount) VALUES ('collection', $id, {$d['amount']})");
	if ($d['invoice_id'] > 0) { erp_settlement_allocate(array('invoice_id' => $d['invoice_id'], 'account_txn_id' => (int) $pdo->lastInsertId(), 'amount' => min($d['amount'], erp_invoice_open_amount($d['invoice_id'])))); }
	return array('success' => true, 'cash_id' => $id, 'error' => '');
}
$GLOBALS['contact_accounts'] = array(4 => array(40));
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require $pg_dir . '/includes/fn/order_return_paid.php';
require $pg_dir . '/includes/erp/invoice_orders.php';
$bridge = file_get_contents($pg_dir . '/includes/erp/order_bridge.php');
foreach (array('erp_order_billable_statuses', 'erp_invoice_for_order', 'erp_order_invoice_currency', 'erp_order_invoice_account_id') as $name) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', $bridge, $m);
	eval($m[0]);
}
preg_match('/^function erp_order_no_account_key\(.*?^\}/ms', file_get_contents($pg_dir . '/includes/erp/accounts.php'), $m);
eval($m[0]);
require_once $pg_dir . '/includes/fn/erp_settled.php';
// The module's own files are read without what they load at their head.
foreach (array('auto_receipts.php', 'auto_receipt_writer.php', 'auto_receipt_back.php') as $file) {
	eval('?>' . preg_replace('/^\s*require_once\(.*?\);$/m', '', file_get_contents($pg_dir . '/includes/erp/' . $file)));
}
$rows = function () { return array_map(function ($r) { return implode('|', $r); }, db_items("SELECT cash_account_id, account_id, order_id, amount, currency, payment_method, description, created_by FROM erp_cash_transactions ORDER BY id")); };
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function erp_auto_receipt_writer_test_check($steps, $expected, $label)
{
	$run = erp_auto_receipt_writer_test_run($steps);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_erp_auto_receipt_is_written_once_for_a_payment()
{
	erp_auto_receipt_writer_test_check('
		$pdo->exec("UPDATE orders SET transaction_id = \'pi_1\'");
		$first = erp_auto_receipt_for_order(9);
		$second = erp_auto_receipt_for_order(9);
		$out = array($first["done"], $second["done"], $second["skipped"], $rows(), $locks, count($logs));',
		array(true, false, 'receipted', array('1|40|9|5000|GBP|transfer|Order #1009 · pi_1|0'), array('take', 'give', 'take', 'give'), 1),
		'the account the invoice would find, the order and nobody as its writer; asked under the order\'s lock');
}

function test_erp_auto_receipt_stands_back_for_a_receipt_somebody_wrote()
{
	erp_auto_receipt_writer_test_check('
		$out = array();
		$pdo->exec("INSERT INTO erp_invoices (id, order_id, account_id, grand_total) VALUES (5, 9, 40, 5000)");
		$post = array("account_id" => 40, "cash_account_id" => 2, "amount" => 2000, "currency" => "GBP", "payment_method" => "cash", "description" => "", "created_by" => 7);
		erp_post_receipt($post + array("order_id" => 0, "invoice_id" => 5));
		$out[] = erp_auto_receipt_for_order(9)["skipped"];
		$pdo->exec("INSERT INTO erp_cash_transactions (direction, doc_type, doc_id, amount, amount_base) VALUES (\'out\', \'cancel\', 1, 2000, 2000)");
		$pdo->exec("DELETE FROM erp_settlements");
		$out[] = erp_order_payment_has_receipt(9);
		erp_post_receipt($post + array("order_id" => 9, "invoice_id" => 0));
		$out[] = erp_auto_receipt_for_order(9)["skipped"];
		$pdo->exec("INSERT INTO erp_cash_transactions (order_id, direction, doc_type, amount, amount_base) VALUES (9, \'out\', \'payment\', 2000, 2000)");
		$out[] = erp_order_payment_has_receipt(9);',
		array('receipted', false, 'receipted', false),
		'tied to the invoice, or recorded for the order; a cancelled one and money that all went back do not stand');
}

function test_erp_auto_receipt_gift_card_and_closed_remainder_are_no_receipt()
{
	erp_auto_receipt_writer_test_check('
		$pdo->exec("INSERT INTO erp_invoices (id, order_id, account_id, grand_total) VALUES (5, 9, 40, 7100)");
		$pdo->exec("UPDATE orders SET gift_card_discount = 2000");
		$pdo->exec("INSERT INTO applied_gift_cards VALUES (9, 2000)");
		$pdo->exec("INSERT INTO erp_account_transactions (id, doc_type, doc_id, amount) VALUES (90, \'gift_card\', 5, 2000), (91, \'remainder\', 5, 100)");
		$pdo->exec("INSERT INTO erp_settlements (invoice_id, account_txn_id, amount, amount_base) VALUES (5, 90, 2000, 2000), (5, 91, 100, 100)");
		$out = array(erp_auto_receipt_for_order(9)["done"], $rows(), erp_invoice_open_amount(5));',
		array(true, array('1|40|9|5000|GBP|transfer|Order #1009|0'), 0),
		'the receipt is for the rest and closes the invoice');
}

function test_erp_auto_receipt_is_tied_to_the_invoice_issued_later()
{
	erp_auto_receipt_writer_test_check('
		erp_auto_receipt_for_order(9);
		$pdo->exec("INSERT INTO erp_invoices (id, order_id, account_id, grand_total) VALUES (5, 9, 40, 4990)");
		$tied = erp_auto_receipt_tie(9, 5, 7);
		$out = array($tied, erp_invoice_open_amount(5), erp_txn_unallocated(1), erp_auto_receipt_tie(9, 5, 7), $synced, erp_auto_receipt_for_order(9)["skipped"]);',
		array(4990, 0, 10, 0, array('1:5'), 'receipted'),
		'no more than the invoice asks for, once, and the accounting service hears of the payment');
}

function test_erp_auto_receipt_never_in_the_wrong_currency_or_till()
{
	erp_auto_receipt_writer_test_check('
		$out = array();
		foreach (array("charged_currency = \'EUR\', charged_rate = \'0.85\'", "charged_currency = \'USD\', charged_rate = \'0.75\'", "charged_currency = \'\', payment_method = \'Credit/Debit Card\'", "payment_method = \'Later Pay\'") as $set) {
			$pdo->exec("DELETE FROM erp_cash_transactions");
			$pdo->exec("UPDATE orders SET " . $set);
			$out[] = array(erp_auto_receipt_for_order(9)["skipped"], $rows());
		}
		$tills["Later Pay"] = array("GBP" => 1);
		$out[] = erp_auto_receipt_for_order(9)["done"];
		$pdo->exec("DELETE FROM erp_cash_transactions");
		$pdo->exec("UPDATE orders SET payment_method = \'Offline Payment\'");
		$cod = true;
		$out[] = erp_auto_receipt_for_order(9)["skipped"];
		$out[] = $logs === array_filter($logs, function ($line) { return strpos($line, "could not") === false; });',
		array(
			array('', array('2|40|9|5000|EUR|transfer|Order #1009|0')),
			array('till_none', array()),
			array('till_closed', array()),
			array('till_none', array()),
			true,
			'till_none',
			true,
		), 'a euro order into the euro till; no till, one taken off, a provider added later; the door is not the bank');
}

function test_erp_auto_receipt_refusal_is_said_and_gives_the_lock_back()
{
	erp_auto_receipt_writer_test_check('
		$pdo->exec("UPDATE orders SET contact_id = 0");
		$none = erp_auto_receipt_for_order(9);
		$busy = true;
		$wait = erp_auto_receipt_for_order(9);
		$out = array($none["error"], $wait["error"], $rows(), $locks, count($logs));',
		array('no_contact', 'order_busy', array(), array('take', 'give'), 2),
		'nobody to credit, another request on the order');
}

// The door: nothing is loaded while the ERP or the switch is off, or while a
// person's run records; inside a transaction and at a checkout it waits.
function test_order_auto_receipt_door()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', sys_get_temp_dir() . '/pg_no_such_folder');
define('ERP_ENABLED', 1);
$switch = ''; $depth = 0; $out = array();
function pg_config_text($name) { return $GLOBALS['switch']; }
function erp_tx_depth() { return $GLOBALS['depth']; }
function pg_ignore_user_abort($on = true) { return true; }
function pg_staff_lang($build) { return $build(); }
function erp_auto_receipt_for_order($id) { $GLOBALS['out'][] = $id; return array('done' => true); }
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');", '', file_get_contents($pg_dir . '/includes/fn/order_auto_receipt.php')));
pg_order_auto_receipt(1);
$switch = '1';
pg_order_auto_receipt(2);
$was = pg_order_auto_receipt_held(true);
pg_order_auto_receipt(3);
pg_order_auto_receipt_held($was);
pg_order_auto_receipt(4, true);
$depth = 1;
pg_order_auto_receipt(5);
pg_order_auto_receipt(5);
$depth = 0;
$out[] = 'answered';
register_shutdown_function(function () { $GLOBALS['out'][] = 'invoice'; });
register_shutdown_function(function () { register_shutdown_function(function () { register_shutdown_function(function () { echo json_encode($GLOBALS['out']); }); }); });
PHP
	);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(2, 'answered', 'invoice', 4, 5), $run, 'after the answer, after the automatic invoice, once an order');
}

function test_order_auto_receipt_is_asked_for_where_an_order_is_paid()
{
	$steps = pg_test_function_source('pg_order_paid_steps');
	$invoice = strpos($steps, 'pg_erp_auto_invoice(');
	pg_assert_true(($invoice !== false) && ($invoice < strpos($steps, 'pg_order_auto_receipt($order_id)')), 'after the invoice the payment issues');
	pg_assert_contains('pg_order_auto_receipt($order_id, true);', pg_test_function_source('pg_order_complete'), 'the end of every checkout');
	pg_assert_contains('erp_auto_receipt_tie($order_id, $invoice_id', pg_test_function_source('erp_invoice_from_order_locked'), 'every way to an invoice');
	pg_assert_contains('erp_order_payment_has_receipt($order_id)', pg_test_function_source('pg_local_order_complete'), 'a counter sale asks the same reader');
}
