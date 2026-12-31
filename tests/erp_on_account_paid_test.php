<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a paid order on account that has no invoice yet
 * (erp_storefront_on_account_waiting(), includes/erp/storefront.php): it went
 * on using the credit limit, so the checkout refused the customer's next
 * order. Its payment frees the limit once: a receipt of the same money has
 * lowered the balance already. The books are read by the module's own queries
 * over SQLite, in a PHP process of its own.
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
require_once(__DIR__ . '/helpers/function_text.php');

// What $steps answers on account 7 of a store in pounds: limit 1,000.00,
// nothing owed. order(), invoice(), receipt(), deposit() write; owes() is what
// the checkout weighs, balance and waiting orders together; left() is what the
// limit leaves.
function erp_on_account_paid_test_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('DB_DATABASE', 'shop');
define('DB_HOST', 'localhost');
define('BASE_CURRENCY_CODE', 'GBP');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_CURRENCIES', 'EUR,USD');
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite(array(
	'IF' => function ($a, $b, $c) { return $a ? $b : $c; },
	'GREATEST' => function (...$all) { return max($all); },
));
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title DEFAULT '', credit_limit INTEGER, balance INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INTEGER, total INTEGER, status, paid_at INTEGER, erp_on_account INTEGER DEFAULT 1, erp_account_id INTEGER DEFAULT 7, erp_invoice_id INTEGER DEFAULT 0, charged_currency DEFAULT '', charged_rate REAL DEFAULT 0, erp_invoiced_outside INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER DEFAULT 7, doc_date, kind, direction, amount INTEGER, currency, exchange_rate REAL, exchange_rate_date DEFAULT '', exchange_rate_source DEFAULT '', amount_base INTEGER, doc_type DEFAULT '', doc_id INTEGER DEFAULT 0, held_deposit INTEGER DEFAULT 0, opening_number DEFAULT '', opening_date DEFAULT '0000-00-00', opening_due_date DEFAULT '0000-00-00')");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, doc_date, direction, amount INTEGER, currency, amount_base INTEGER, account_id INTEGER, doc_type, doc_id INTEGER, transfer_pair_id INTEGER, order_id INTEGER)");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INTEGER, opening_txn_id INTEGER DEFAULT 0, account_txn_id INTEGER, doc_date, amount INTEGER, amount_base INTEGER, created_at DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER DEFAULT 0, line_no INTEGER DEFAULT 1)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER DEFAULT 7, account_title DEFAULT '', direction, doc_type DEFAULT 'invoice', full_number DEFAULT '', currency DEFAULT 'GBP', exchange_rate REAL DEFAULT 1, issue_date, due_date, grand_total INTEGER, grand_total_base INTEGER, status DEFAULT 'issued', order_id INTEGER DEFAULT 0, parent_invoice_id INTEGER DEFAULT 0)");
$pdo->exec("INSERT INTO erp_accounts (id, credit_limit) VALUES (7, 100000)");

function sql($sql) { return preg_replace('/\bIF\(/', '"IF"(', $sql); }
function db_items($sql) { return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { if (strpos($sql, '_LOCK(') !== false) { return 1; } $value = $GLOBALS['pdo']->query(sql($sql))->fetchColumn(); return ($value === false) ? '' : $value; }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] . '|' . implode('|', $text['vars']) : (string) $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function erp_money_out($kurus) { return (string) $kurus; }
function pg_config_text($name) { return ''; }
function pg_schema_has($table, $column = '') { return ($table !== 'config_text') && !in_array($column, array('type', 'gift_card_short', 'follows_kind'), true); }
function waf_table_has_column($table, $column) { return true; }
function erp_overdue_column_exists($table, $column) { return true; }
function pg_order_cod_on_road_sql($alias, $day) { return ''; }
function pg_erp_returns_join_sql($day) { return "LEFT JOIN (SELECT 0 AS id, 0 AS returned, 0 AS returned_base, '' AS last_return) ret ON ret.id = i.id"; }
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/fn/erp_settled.php';
require $pg_dir . '/includes/erp/invoice_orders.php';
foreach (array('money', 'fx', 'held_deposit', 'open_deposits', 'aging', 'credit', 'books_start', 'storefront') as $file) {
	$code = preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/' . $file . '.php'));
	eval(preg_replace_callback('/^function (\w+)\(/m', function ($m) { return 'function ' . (function_exists($m[1]) ? 'real_' : '') . $m[1] . '('; }, str_replace('__DIR__', var_export($pg_dir . '/includes/erp', true), $code)));
}

function order($number, $total, $paid, $currency = '', $rate = 0, $status = 'complete')
{
	$GLOBALS['pdo']->exec("INSERT INTO orders (id, order_number, total, status, paid_at, charged_currency, charged_rate) VALUES ($number, $number, $total, '$status', " . ($paid ? 1700000000 : 0) . ", '$currency', $rate)");
}
function entry($kind, $direction, $amount, $currency = 'GBP', $rate = 1, $doc = 0, $deposit = 0, $day = '')
{
	$base = (int) round($amount * $rate);
	$GLOBALS['pdo']->exec("INSERT INTO erp_account_transactions (doc_date, kind, direction, amount, currency, exchange_rate, amount_base, doc_type, doc_id, held_deposit) VALUES ('" . ($day ?: date('Y-m-d')) . "', '$kind', '$direction', $amount, '$currency', $rate, $base, '$kind', $doc, $deposit)");
	$GLOBALS['pdo']->exec("UPDATE erp_accounts SET balance = balance " . (($direction === 'debit') ? '+' : '-') . " $base WHERE id = 7");
	return (int) $GLOBALS['pdo']->lastInsertId();
}
function invoice($id, $total, $order = 0)
{
	$GLOBALS['pdo']->exec("INSERT INTO erp_invoices (id, direction, issue_date, due_date, grand_total, grand_total_base, order_id) VALUES ($id, 'sales', '" . date('Y-m-d') . "', '" . date('Y-m-d') . "', $total, $total, $order)");
	if ($order) { $GLOBALS['pdo']->exec("UPDATE orders SET erp_invoice_id = $id WHERE id = $order"); }
	entry('invoice', 'debit', $total, 'GBP', 1, $id);
}
function receipt($amount, $currency = 'GBP', $rate = 1, $invoice = 0, $day = '')
{
	$id = entry('collection', 'credit', $amount, $currency, $rate, 0, 0, $day);
	if ($invoice) { $GLOBALS['pdo']->exec("INSERT INTO erp_settlements (invoice_id, account_txn_id, doc_date, amount, amount_base) VALUES ($invoice, $id, '" . date('Y-m-d') . "', $amount, $amount)"); }
}
function deposit($amount) { entry('collection', 'credit', $amount, 'GBP', 1, 0, 1); }
function owes() { return erp_credit_owed(erp_account(7))['owed'] + erp_storefront_on_account_pending(7); }
function erp_account($id) { return db_item("SELECT id, credit_limit, balance FROM erp_accounts WHERE id = $id"); }
function listed() { return (int) db_value('SELECT ' . erp_credit_owed_sql() . ' FROM erp_accounts WHERE id = 7'); }
function left() { return erp_storefront_on_account_hold(7, 1)['available']; }
PHP
	. "\n" . implode("\n", array_map(function ($name) {
		return pg_test_function_text('includes/erp/notify.php', $name);
	}, array('erp_overdue_orders', 'erp_overdue_orders_read', 'erp_overdue_shared_orders', 'erp_overdue_shared_order_owes', 'erp_overdue_row_key', 'erp_overdue_document_at_most', 'erp_overdue_unpaid_documents'))) . "\n" . $steps);
}

function erp_on_account_paid_test_is($expected, $steps, $message)
{
	$run = erp_on_account_paid_test_run($steps);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $message);
}

// 970.00 of 1,000.00 on the account and paid: the next order fits.
function test_erp_on_account_paid_order_frees_the_limit()
{
	erp_on_account_paid_test_is(array(3000, 100000), 'order(1, 97000, false); $before = left(); $pdo->exec("UPDATE orders SET paid_at = 1700000000"); echo json_encode(array($before, left()));', 'before and after it is paid');
}

// The same money entered as a receipt lowers the balance: once in all.
function test_erp_on_account_paid_order_with_its_receipt_frees_the_limit_once()
{
	erp_on_account_paid_test_is(array(0, 40000, 40000, 0), 'order(1, 97000, true); receipt(97000); $one = owes(); order(2, 40000, false); $two = owes(); order(3, 20000, true); $three = owes(); receipt(60000); echo json_encode(array($one, $two, $three, owes()));',
		'the receipt; another order not paid; a second one paid without a receipt; and all of it received');
	erp_on_account_paid_test_is(0, 'order(1, 97000, true); receipt(97000, "GBP", 1, 0, date("Y-m-d", strtotime("+40 days"))); echo json_encode(owes());', 'a cheque that carries a later day is in the balance already');
}

// The balance alone does not say it: an open invoice hides the receipt in it.
function test_erp_on_account_paid_order_beside_an_open_invoice()
{
	erp_on_account_paid_test_is(array(50000, 50000, 40000), 'invoice(5, 50000); order(1, 40000, true); $one = owes(); receipt(40000); $two = owes(); receipt(10000, "GBP", 1, 5); echo json_encode(array($one, $two, owes()));',
		'500.00 is owed: without the receipt, with it, and once 100.00 of the invoice is paid');
}

function test_erp_on_account_order_paid_in_part()
{
	erp_on_account_paid_test_is(array(60000, 57000), 'order(1, 97000, false); receipt(37000); $one = owes(); $pdo->exec("UPDATE orders SET paid_at = 1700000000"); $pdo->exec("DELETE FROM erp_account_transactions"); $pdo->exec("UPDATE erp_accounts SET balance = 0"); order(2, 57000, false); echo json_encode(array($one, owes()));',
		'the rest of it; then paid whole beside one that is not');
}

// A cancelled order holds nothing; its receipt is the customer's credit.
function test_erp_on_account_paid_order_cancelled_or_given_back()
{
	erp_on_account_paid_test_is(array(-97000, 0, 0), 'order(1, 97000, true, "", 0, "cancelled"); receipt(97000); $one = owes(); entry("payment", "debit", 97000); $two = owes(); $pdo->exec("UPDATE orders SET status = \'complete\'"); echo json_encode(array($one, $two, owes()));',
		'cancelled; its money given back; an order that stays with its money given back');
}

// A deposit that is to be given back pays for no order.
function test_erp_on_account_paid_order_beside_a_deposit()
{
	erp_on_account_paid_test_is(array(0, 0), 'deposit(30000); order(1, 40000, true); $one = owes(); receipt(40000); echo json_encode(array($one, owes()));', 'without the receipt and with it');
}

// 500.00 EUR at 0.8 is 400.00: received in euros at another rate, or in pounds.
function test_erp_on_account_paid_order_in_another_currency()
{
	erp_on_account_paid_test_is(array(0, 0, 40000), 'order(1, 50000, true, "EUR", 0.8); $one = owes(); receipt(50000, "EUR", 0.86); $two = owes(); $pdo->exec("UPDATE orders SET paid_at = 0"); $pdo->exec("DELETE FROM erp_account_transactions"); $pdo->exec("UPDATE erp_accounts SET balance = 0"); echo json_encode(array($one, $two, owes()));', 'paid, received at 0.86, and not paid at all');
	erp_on_account_paid_test_is(0, 'order(1, 50000, true, "EUR", 0.8); receipt(39000); echo json_encode(owes());', 'received in pounds');
	erp_on_account_paid_test_is(array(0, -4000), 'order(1, 40000, true); receipt(50000, "EUR", 0.8); $one = owes(); receipt(4000); echo json_encode(array($one, owes()));', 'an order in pounds received in euros, and 40.00 more than it asked');
}

// Limit 1,000.00: a typed invoice of 600.00.
function test_erp_on_account_paid_order_in_the_typed_invoices_warning()
{
	$warn = 'function warn($total, $order = 0) { return erp_credit_invoice_warning(erp_account(7), $total, $order); } ';

	erp_on_account_paid_test_is(array('', array('count' => 0, 'total' => 0, 'paid' => 0)), $warn . 'order(1, 50000, true); echo json_encode(array(warn(60000), erp_storefront_on_account_waiting(7)));', 'a paid order is not named');

	$run = erp_on_account_paid_test_run($warn . 'order(1, 50000, true); order(2, 45000, false); echo json_encode(array(warn(60000), warn(60000, 2)));');

	if ($run === null) {
		return;
	}

	pg_assert_contains('|2|45000|105000|5000|100000', $run[0] ?? '', 'the unpaid one alone is named');
	pg_assert_same('', $run[1] ?? null, 'and not when the invoice is made from it');

	$run = erp_on_account_paid_test_run($warn . 'order(1, 50000, true); order(2, 45000, false); receipt(50000); echo json_encode(array(warn(60000), erp_storefront_on_account_waiting(7), erp_storefront_on_account_waiting(7, 1)));');
	pg_assert_contains('|1, 2|95000|105000|5000|100000', $run[0] ?? '', 'with its receipt in the balance the paid one is named, and the sum is the same');
	pg_assert_same(array('count' => 2, 'total' => 95000, 'paid' => 50000), $run[1] ?? null, 'what is waiting');
	pg_assert_same(array('count' => 1, 'total' => 45000, 'paid' => 0), $run[2] ?? null, 'the receipt goes with the order the invoice is made from');
}

// The invoice of a paid order asks for a receipt, not for money: it does not
// weigh, in the one figure nor in the lists' twin of it (#23287).
function test_erp_on_account_paid_orders_invoice_does_not_weigh()
{
	$both = 'function both() { return array(erp_credit_owed(erp_account(7))["owed"], listed()); } ';

	erp_on_account_paid_test_is(array(array(97000, 97000), array(0, 0), array(0, 0), array(0, 0), 97000), $both . 'order(1, 97000, false); invoice(5, 97000, 1); $a = both(); $pdo->exec("UPDATE orders SET paid_at = 1700000000"); $b = both(); $paid = erp_credit_owed(erp_account(7))["paid"]; receipt(97000); $c = both(); $pdo->exec("INSERT INTO erp_settlements (invoice_id, account_txn_id, doc_date, amount, amount_base) SELECT 5, id, doc_date, amount, amount_base FROM erp_account_transactions WHERE kind = \'collection\'"); $d = both(); echo json_encode(array($a, $b, $c, $d, $paid));',
		'not paid; paid; its receipt on the account; the receipt on the invoice; what was left out');
	erp_on_account_paid_test_is(array(array(50000, 50000), array(20000, 20000), 80000), $both . 'invoice(4, 50000); order(1, 97000, true); invoice(5, 97000, 1); $a = both(); receipt(30000, "GBP", 1, 4); echo json_encode(array($a, both(), erp_storefront_on_account_hold(7, 1)["available"]));',
		'beside an invoice that is owed; 300.00 of that one paid');
	erp_on_account_paid_test_is(array(-30000, 30000), 'deposit(30000); order(1, 40000, true); invoice(5, 40000, 1); $account = erp_account(7); echo json_encode(array((int) $account["balance"] - 40000, erp_credit_owed($account)["deposit"] + erp_credit_owed($account)["owed"]));', 'a deposit stays named and pays nothing');
}

// Money on the account frees the limit once: for the invoice, or for the paid
// order that has none yet, never for both.
function test_erp_on_account_paid_invoice_and_paid_order_share_the_money()
{
	erp_on_account_paid_test_is(array(0, 0, 0), 'order(1, 40000, true); order(2, 40000, true); invoice(5, 40000, 1); $one = owes(); receipt(40000); $two = owes(); receipt(40000); echo json_encode(array($one, $two, owes()));', 'no receipt, one, both');
}

// Limit 1,000.00, 900.00 owed: the invoice typed for a paid order.
function test_erp_on_account_paid_orders_draft_adds_nothing()
{
	erp_on_account_paid_test_is(array(60000, 0, 40000, 60000), 'order(1, 60000, false); $draft = array("account_id" => 7, "order_id" => 1, "currency" => "GBP"); $add = function () use ($draft) { return erp_credit_adding($draft, 60000, 60000); }; $a = $add(); $pdo->exec("UPDATE orders SET paid_at = 1700000000"); $b = $add(); receipt(40000); $c = $add(); receipt(40000); echo json_encode(array($a, $b, $c, $add()));',
		'not paid; paid; 400.00 of its receipt on the account; more than it asks');
}
