<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The way back of an automatic receipt (includes/erp/auto_receipt_back.php):
 * what an order's records say went back to the buyer leaves the till the
 * receipt came into, once, never more than it holds, and what was not written
 * is said. The writer runs on SQLite in a PHP process of its own.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_back.php');
require_once(__DIR__ . '/helpers/php_run.php');

function erp_auto_receipt_back_test_gone($order, $credit = 0, $by_hand = 0, $unclear = 0, $provider_refunds = true)
{
	return array_values(erp_auto_receipt_gone_parts($order + array('status' => 'complete', 'total' => 10000, 'paid_at' => 5, 'refunded_amount' => 0, 'refund_status' => '', 'refund_reference' => ''), $credit, $by_hand, $unclear, $provider_refunds));
}

function test_erp_auto_receipt_back_counts_only_money_that_went_back()
{
	$cancelled = array('status' => 'cancelled');

	pg_assert_same(array(0, 0, 0), erp_auto_receipt_back_test_gone(array()), 'nothing refunded');
	pg_assert_same(array(3000, 0, 0), erp_auto_receipt_back_test_gone(array('refunded_amount' => 3000)), 'a part refund');
	pg_assert_same(array(1000, 0, 0), erp_auto_receipt_back_test_gone(array('refunded_amount' => 3000), 2000), 'less what became store credit');
	pg_assert_same(array(0, 0, 0), erp_auto_receipt_back_test_gone($cancelled), 'a cancel that gave nothing back');
	pg_assert_same(array(0, 0, 0), erp_auto_receipt_back_test_gone($cancelled + array('refund_status' => 'manual_required')), 'a refund still to be made');
	pg_assert_same(array(0, 0, 0), erp_auto_receipt_back_test_gone($cancelled + array('refund_status' => 'failed')), 'one the provider refused');
	pg_assert_same(array(10000, 0, 0), erp_auto_receipt_back_test_gone($cancelled + array('refund_status' => 'refunded', 'refund_reference' => 're_1')), 'the payment voided');
	pg_assert_same(array(10000, 0, 0), erp_auto_receipt_back_test_gone($cancelled + array('refund_status' => 'refunded', 'refunded_amount' => 3000)), 'the rest marked as processed, without a reference');
	pg_assert_same(array(3000, 0, 0), erp_auto_receipt_back_test_gone($cancelled + array('refund_status' => 'refunded', 'refund_reference' => 'store_credit:7', 'refunded_amount' => 10000), 7000), 'the rest as store credit');
	pg_assert_same(array(0, 0, 0), erp_auto_receipt_back_test_gone($cancelled + array('refund_status' => 'refunded', 'paid_at' => 0)), 'only its gift card was given back: the payment never came');
}

function test_erp_auto_receipt_back_leaves_a_refund_whose_till_is_not_known()
{
	pg_assert_same(array(1000, 2000, 0), erp_auto_receipt_back_test_gone(array('refunded_amount' => 3000), 0, 2000), 'given back another way although the provider could');
	pg_assert_same(array(3000, 0, 0), erp_auto_receipt_back_test_gone(array('refunded_amount' => 3000), 0, 2000, 0, false), 'no provider to send it through: the way it came');
	pg_assert_same(array(1000, 0, 2000), erp_auto_receipt_back_test_gone(array('refunded_amount' => 3000), 0, 0, 2000), 'the provider gave no clear answer');
}

function test_erp_auto_receipt_back_is_due_once()
{
	$gone = function ($till, $elsewhere = 0, $unclear = 0) { return array('till' => $till, 'elsewhere' => $elsewhere, 'unclear' => $unclear); };

	pg_assert_same(3000, erp_auto_receipt_back_due($gone(3000), 0, 0));
	pg_assert_same(0, erp_auto_receipt_back_due($gone(3000), 3000, 0), 'written already');
	pg_assert_same(7000, erp_auto_receipt_back_due($gone(10000), 3000, 0), 'the rest');
	pg_assert_same(0, erp_auto_receipt_back_due($gone(3000), 0, 3000), 'a person recorded it');
	pg_assert_same(1000, erp_auto_receipt_back_due($gone(3000, 5000), 2000, 0), 'the other part not recorded yet');
	pg_assert_same(1000, erp_auto_receipt_back_due($gone(3000, 5000), 2000, 5000), 'the other part recorded by a person');
	pg_assert_same(3000, erp_auto_receipt_back_due($gone(0), 0, 0, 3000), 'the provider says so and the order does not know');
	pg_assert_same(0, erp_auto_receipt_back_due($gone(3000), 3000, 0, 3000), 'said again');
	pg_assert_same(2000, erp_auto_receipt_back_due($gone(2000), 3000, 0, 5000), 'the message counts everything refunded so far');
	pg_assert_same(0, erp_auto_receipt_back_due($gone(0, 0, 3000), 0, 3000, 3000), 'an unclear refund a person recorded, confirmed later');
}

function test_erp_auto_receipt_back_never_takes_more_than_the_receipt_holds()
{
	$receipts = array(array('id' => 1, 'cash_account_id' => 5, 'amount' => 6000), array('id' => 2, 'cash_account_id' => 6, 'amount' => 4000));

	pg_assert_same(array(1 => 6000, 2 => 1000), erp_auto_receipt_back_split($receipts, array(), 7000));
	pg_assert_same(array(1 => 1000, 2 => 4000), erp_auto_receipt_back_split($receipts, array(array('cash_account_id' => 5, 'amount' => 5000)), 9000), 'less what left its till');
	pg_assert_same(array(1 => 5000), erp_auto_receipt_back_split($receipts, array(array('cash_account_id' => 6, 'amount' => 4000), array('cash_account_id' => 9, 'amount' => 1000)), 9000), 'and what a person paid from another');
	pg_assert_same(array(), erp_auto_receipt_back_split($receipts, array(array('cash_account_id' => 9, 'amount' => 10000)), 100), 'nothing left');
}

// Order 9: 10000 pounds by card, its receipt 1 in till 1 written by itself.
function erp_auto_receipt_back_test_run($steps)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number TEXT, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INTEGER, total INTEGER, refunded_amount INTEGER DEFAULT 0, refund_status TEXT DEFAULT '', refund_reference TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INTEGER, amount_cents INTEGER, refund_type TEXT, notes TEXT DEFAULT '', created_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_cash_accounts (id INTEGER, name TEXT)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, cash_account_id INTEGER, account_id INTEGER, order_id INTEGER DEFAULT 0, direction TEXT, doc_type TEXT, doc_id INTEGER DEFAULT 0, doc_date TEXT, amount INTEGER, amount_base INTEGER, currency TEXT, exchange_rate TEXT DEFAULT '1', exchange_rate_date TEXT DEFAULT '', exchange_rate_source TEXT DEFAULT 'base', payment_method TEXT, description TEXT DEFAULT '', created_by INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_refund_attempts (id INTEGER PRIMARY KEY, order_id INTEGER, order_refund_id INTEGER, created_at INTEGER, amount INTEGER, status TEXT, details TEXT)");
$clock = 1;
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, doc_type TEXT, doc_id INTEGER, amount INTEGER)");
$pdo->exec("INSERT INTO orders (id, order_number, status, payment_method, transaction_id, paid_at, total) VALUES (9, '1009', 'complete', 'Credit/Debit Card', 'pi_1', 5, 10000)");
$pdo->exec("INSERT INTO erp_cash_accounts VALUES (1, 'POS')");
$pdo->exec("INSERT INTO erp_cash_transactions (id, cash_account_id, account_id, order_id, direction, doc_type, doc_id, amount, amount_base, currency, payment_method) VALUES (1, 1, 40, 9, 'in', 'collection', 1, 10000, 10000, 'GBP', 'card')");
$pdo->exec("INSERT INTO erp_account_transactions VALUES (1, 'collection', 1, 10000)");
$logs = array(); $locks = array(); $busy = false; $refusal = ''; $driver = 'stripe'; $rate = false;
function lang($text) { return is_array($text) ? strtr($text['string'], array_combine(array_map(function ($i) { return '{var:' . ($i + 1) . '}'; }, array_keys((array) $text['vars'])), array_values((array) $text['vars']))) : $text; }
function pg_log_lang($text) { return lang($text); }
function pg_staff_lang(callable $build) { return $build(); }
function log_activity($text) { $GLOBALS['logs'][] = $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function pg_schema_has() { return true; }
function pg_order_log_number($order) { return $order['order_number']; }
function pg_payment_refund_driver($order) { return $GLOBALS['driver']; }
function erp_overdue_column_exists() { return true; }
function pg_site_unixtime_sql($column) { return $column; }
function erp_store_credit_refunded($id) { return (int) db_value("SELECT COALESCE(SUM(amount_cents), 0) FROM order_refunds WHERE refund_type IN ('credit', 'return_credit')"); }
function erp_base_currency() { return 'GBP'; }
function erp_rate_same($a, $b) { return abs((float) $a - (float) $b) < 0.000001; }
function erp_fx_enabled() { return true; }
function erp_fx_rate_for($code, $date) { return $GLOBALS['rate']; }
function erp_fx_open_day($date) { return $date; }
function erp_order_invoice_currency($order, $base) { return array('currency' => $GLOBALS['charged'] ?? $base); }
function erp_money_out_currency($amount, $currency) { return $amount . ' ' . $currency; }
function erp_notice_key($key, $vars = array()) { return $key; }
function erp_notice_text($key) { return $key; }
function erp_order_invoice_lock($id, $take = true) { if ($take && $GLOBALS['busy']) { return 0; } $GLOBALS['locks'][] = $take ? 'take' : 'give'; return 1; }
function erp_post_receipt($d) {
	if ($GLOBALS['refusal'] !== '') { return array('success' => false, 'cash_id' => 0, 'error' => $GLOBALS['refusal']); }
	$q = $GLOBALS['pdo']->prepare("INSERT INTO erp_cash_transactions (cash_account_id, account_id, order_id, direction, doc_type, doc_date, amount, amount_base, currency, exchange_rate, payment_method, description, created_by, created_at) VALUES (?, ?, ?, 'out', 'payment', ?, ?, ?, ?, ?, ?, ?, ?, " . $GLOBALS['clock']++ . ")");
	$q->execute(array($d['cash_account_id'], $d['account_id'], $d['order_id'], $d['doc_date'], $d['amount'], (int) round($d['amount'] * ($d['exchange_rate'] ?? 1)), $d['currency'], $d['exchange_rate'] ?? 1, $d['payment_method'], $d['description'], $d['created_by']));
	return array('success' => true, 'cash_id' => (int) $GLOBALS['pdo']->lastInsertId(), 'error' => '');
}
require $pg_dir . '/includes/fn/order_currency.php';
$fx = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/erp/fx.php'));
$texts = '';
foreach (array('erp_fx_units_of_home', 'erp_fx_day_rate', 'erp_fx_money_sum') as $name) {
	$from = strpos($fx, "\nfunction " . $name . '(');
	$texts .= substr($fx, $from, strpos($fx, "\n}\n", $from) + 3 - $from);
}
eval($texts);
foreach (array('auto_receipt_writer.php', 'auto_receipt_back.php', 'paid_back_apart.php') as $file) {
	eval('?>' . preg_replace('/^\s*require_once\(.*?\);$/m', '', file_get_contents($pg_dir . '/includes/erp/' . $file)));
}
$refund = function ($amount, $type = 'refund', $notes = '') { $GLOBALS['pdo']->exec("UPDATE orders SET refunded_amount = refunded_amount + $amount"); $GLOBALS['pdo']->exec("INSERT INTO order_refunds (order_id, amount_cents, refund_type, notes, created_at) VALUES (9, $amount, '$type', '$notes', " . $GLOBALS['clock']++ . ")"); };
// What a person pays back on the order's ERP card.
$person = function ($amount) { $GLOBALS['pdo']->exec("INSERT INTO erp_cash_transactions (cash_account_id, account_id, order_id, direction, doc_type, doc_date, amount, amount_base, currency, created_by, created_at) VALUES (1, 40, 9, 'out', 'payment', '', $amount, $amount, 'GBP', 3, " . $GLOBALS['clock']++ . ")"); };
$out_rows = function () { return array_map(function ($r) { return implode('|', $r); }, db_items("SELECT cash_account_id, account_id, order_id, amount, currency, payment_method, created_by FROM erp_cash_transactions WHERE direction = 'out' AND doc_type = 'payment' ORDER BY id")); };
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function erp_auto_receipt_back_test_check($steps, $expected, $label)
{
	$run = erp_auto_receipt_back_test_run($steps);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_erp_auto_receipt_back_part_then_the_rest_by_a_cancel()
{
	erp_auto_receipt_back_test_check('
		$refund(3000);
		$first = erp_auto_receipt_back_for_order(9);
		$again = erp_auto_receipt_back_for_order(9, 3000);
		$pdo->exec("UPDATE orders SET status = \'cancelled\', refund_status = \'manual_required\'");
		$waits = erp_auto_receipt_back_for_order(9);
		$pdo->exec("UPDATE orders SET refund_status = \'refunded\'");
		$rest = erp_auto_receipt_back_for_order(9);
		$out = array($first["done"], $again["skipped"], $waits["skipped"], $rest["done"], $out_rows(), count($logs), (int) db_value("SELECT amount FROM erp_cash_transactions WHERE id = 1"), $locks);',
		array(true, 'nothing', 'nothing', true, array('1|40|9|3000|GBP|card|0', '1|40|9|7000|GBP|card|0'), 2, 10000, array('take', 'give', 'take', 'give', 'take', 'give', 'take', 'give')),
		'the receipt itself stays as it was');
}

function test_erp_auto_receipt_back_not_for_store_credit_nor_without_a_receipt()
{
	erp_auto_receipt_back_test_check('
		$refund(2000, "return_credit");
		$pdo->exec("INSERT INTO order_refunds (order_id, amount_cents, refund_type) VALUES (9, 900, \'return_gift_card\')");
		$out = array(erp_auto_receipt_back_for_order(9)["skipped"]);
		$refund(1000, "return_manual");
		$out[] = erp_auto_receipt_back_for_order(9)["skipped"];
		$driver = "";
		$out[] = erp_auto_receipt_back_for_order(9)["done"];
		$pdo->exec("DELETE FROM erp_cash_transactions WHERE direction = \'out\'");
		$pdo->exec("UPDATE erp_cash_transactions SET created_by = 3");
		$out[] = erp_auto_receipt_back_for_order(9)["skipped"];
		$out[] = $out_rows();',
		array('nothing', 'nothing', true, 'no_receipt', array()),
		'store credit; another way though the provider could; the way it came; a receipt a person wrote');
}

function test_erp_auto_receipt_back_refusal_is_said_once_and_kept_for_the_next()
{
	erp_auto_receipt_back_test_check('
		$refund(3000);
		$refusal = "Not enough balance in the till.";
		$no = erp_auto_receipt_back_for_order(9);
		erp_auto_receipt_back_for_order(9);
		$missing = erp_auto_receipt_back_missing(db_item("SELECT * FROM orders"));
		$refusal = "";
		$refund(1000);
		erp_auto_receipt_back_for_order(9);
		$busy = true;
		$out = array($no["error"], $missing["amount"], $out_rows(), erp_auto_receipt_back_missing(db_item("SELECT * FROM orders")), count($logs), erp_auto_receipt_back_for_order(9)["error"]);',
		array('Not enough balance in the till.', 3000, array('1|40|9|4000|GBP|card|0'), null, 2, 'order_busy'),
		'the next refund takes the earlier one with it');
}

function test_erp_auto_receipt_back_in_the_receipts_currency()
{
	erp_auto_receipt_back_test_check('
		$charged = "EUR";
		$pdo->exec("UPDATE erp_cash_transactions SET currency = \'EUR\', amount_base = 8500, exchange_rate = \'0.85\', exchange_rate_source = \'order\'");
		$refund(3000);
		erp_auto_receipt_back_for_order(9);
		$rate = array("rate" => "0.9", "rate_date" => "2026-12-20", "source" => "ecb");
		$refund(1000);
		erp_auto_receipt_back_for_order(9);
		$out = array_map(function ($r) { return implode("|", $r); }, db_items("SELECT amount, currency, amount_base FROM erp_cash_transactions WHERE direction = \'out\'"));',
		array('3000|EUR|2550', '1000|EUR|900'),
		'the receipt\'s rate, or the one recorded for the day');
}

// Money a person paid back before the refund is no record of it; money
// recorded after it is.
function test_erp_auto_receipt_back_beside_a_payment_by_hand()
{
	erp_auto_receipt_back_test_check('
		$person(6000);
		$refund(2000);
		$own = erp_auto_receipt_back_for_order(9);
		$again = erp_auto_receipt_back_for_order(9, 2000);
		$state = erp_auto_receipt_back_missing(db_item("SELECT * FROM orders"));
		$pdo->exec("UPDATE orders SET status = \'cancelled\', refund_status = \'refunded\'");
		$rest = erp_auto_receipt_back_for_order(9);
		$out = array($own["done"], $again["skipped"], $state, $rest["done"], $out_rows());',
		array(true, 'nothing', null, true, array('1|40|9|6000|GBP||3', '1|40|9|2000|GBP|card|0', '1|40|9|2000|GBP|card|0')),
		'its own payment, once; a cancel takes the rest of the whole');
	erp_auto_receipt_back_test_check('
		$refusal = "Not enough balance in the till.";
		$refund(2000);
		erp_auto_receipt_back_for_order(9);
		$refusal = "";
		$person(2000);
		$out = array(erp_auto_receipt_back_for_order(9)["skipped"]);
		$refund(1000);
		erp_auto_receipt_back_for_order(9);
		$out[] = $out_rows();',
		array('nothing', array('1|40|9|2000|GBP||3', '1|40|9|1000|GBP|card|0')),
		'a person recorded what the till could not: not a second time');
	erp_auto_receipt_back_test_check('
		$person(2000);
		$refund(2000, "return", "Return request #4");
		$out = array(erp_auto_receipt_back_for_order(9)["skipped"]);
		$refund(1000, "return", "Return request #4");
		erp_auto_receipt_back_for_order(9);
		$out[] = $out_rows();',
		array('nothing', array('1|40|9|2000|GBP||3', '1|40|9|1000|GBP|card|0')),
		'the first refund of a return that asked no ceiling, sent before it kept that it did: the payment is its record');
	erp_auto_receipt_back_test_check('
		$person(2000);
		$refund(2000, "return", "Return request #4");
		$pdo->exec("INSERT INTO order_refund_attempts (order_id, order_refund_id, created_at, amount, status, details) SELECT 9, id, created_at, 2000, \'paid\', \'{\"ceiling\":true}\' FROM order_refunds");
		$out = array(erp_auto_receipt_back_for_order(9)["done"], erp_auto_receipt_back_for_order(9)["skipped"], $out_rows());',
		array(true, 'nothing', array('1|40|9|2000|GBP||3', '1|40|9|2000|GBP|card|0')),
		'one that asked it gave other money than the payment before it');
	erp_auto_receipt_back_test_check('
		$person(2000);
		$out = array(erp_auto_receipt_back_for_order(9, 2000)["skipped"], count($out_rows()));',
		array('nothing', 1),
		'a refund only the service tells of, recorded by a person before its message');
}

// Staff gave the whole order back from a till in the home currency, on a day
// with another rate than the receipt's: nothing is left to take out.
function test_erp_auto_receipt_back_counts_another_till_at_its_days_rate()
{
	$case = function ($code, $base, $was, $now, $paid) {
		return '
			$charged = "' . $code . '";
			$pdo->exec("UPDATE orders SET status = \'cancelled\', refund_status = \'refunded\', total = 330000");
			$pdo->exec("UPDATE erp_cash_transactions SET currency = \'' . $code . '\', amount = 330000, amount_base = ' . $base . ', exchange_rate = \'' . $was . '\', exchange_rate_source = \'order\'");
			$pdo->exec("UPDATE erp_account_transactions SET amount = 330000");
			$pdo->exec("INSERT INTO erp_cash_transactions (cash_account_id, account_id, order_id, direction, doc_type, doc_date, amount, amount_base, currency, created_by) VALUES (2, 40, 9, \'out\', \'payment\', \'2026-12-20\', ' . $paid . ', ' . $paid . ', \'GBP\', 3)");
			$rate = array("rate" => "' . $now . '", "rate_date" => "2026-12-20", "source" => "ecb");
			$out = array(erp_auto_receipt_back_missing(db_item("SELECT * FROM orders"))["amount"] ?? 0, erp_auto_receipt_back_for_order(9)["skipped"] ?? "", count($out_rows()));';
	};

	erp_auto_receipt_back_test_check($case('EUR', 280500, '0.85', '0.80', 264000), array(0, 'nothing', 1), 'the euro fell');
	erp_auto_receipt_back_test_check($case('EUR', 280500, '0.85', '0.90', 297000), array(0, 'nothing', 1), 'the euro rose');
	erp_auto_receipt_back_test_check($case('JPY', 1749, '0.0053', '0.0051', 1683), array(0, 'nothing', 1), 'yen');
	erp_auto_receipt_back_test_check($case('JPY', 1749, '0.0053', '0.005123', 1690), array(0, 'nothing', 1), 'a penny cannot name the last yen');
	erp_auto_receipt_back_test_check($case('EUR', 280500, '0.85', '0.80', 132000), array(165000, '', 2), 'half of it leaves half');
}

function test_erp_auto_receipt_back_card_words_each_reason()
{
	$texts = array();

	foreach (array('elsewhere', 'unclear', 'till') as $reason) {
		$texts[] = erp_auto_receipt_back_text($reason, '30.00 EUR', 'POS', 'That till or bank account is not active.');
		pg_assert_contains('30.00 EUR', end($texts), $reason . ' names the amount');
	}

	pg_assert_contains('is not active.', $texts[2], 'why the till was not used');
	pg_assert_same(3, count(array_unique($texts)), 'each its own sentence');
}

// Whoever writes that an order's money went back asks for the till's side:
// a new writer without the call would leave the money in the till.
function test_order_auto_receipt_back_is_asked_for_at_every_door()
{
	$call = 'pg_order_auto_receipt_back(';

	foreach (array('process_order_cancellation_locked', 'pg_return_refund_book', 'pg_refund_attempt_settle', 'pg_refund_attempt_send_again', 'pg_order_refund_mark_processed_locked', 'pg_payment_callback_receive') as $door) {
		pg_assert_contains($call, pg_test_function_source($door), $door);
	}

	$writers = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('#^(data|includes/(local|migrations|design_templates))/#', $path)) {
			continue;
		}

		$source = (string) file_get_contents((string) $file);

		if (preg_match("/UPDATE orders SET\s+refunded_amount\s*=|^\s*refund_status\s*=\s*'refunded',\s*$/m", $source)) {
			$writers[$path] = (strpos($source, $call) !== false);
		}
	}

	ksort($writers);
	pg_assert_same(array(
		// Called inside two of the doors above, which ask once it has written.
		'includes/fn/order_cancel_settled.php' => false,
		'includes/fn/order_refund.php' => true,
		'includes/fn/order_refund_attempts.php' => true,
		'includes/fn/order_refund_processed.php' => true,
		'includes/fn/returns.php' => true,
		// Store credit: no money leaves a till.
		'includes/fn/store_credit_refunds.php' => false,
	), $writers, 'every writer of a refund is known here');
}
