<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for money held as a deposit that is to be given back
 * (includes/erp/held_deposit.php): what it covers, how it leaves, and when a
 * mark is refused. The books are kept by the module's own functions in SQLite.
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

// Runs $steps on two accounts that owe the same two rents, 3 (the tenant) and
// 4 (without a deposit), and a supplier, 5, who is owed 700. The store's
// currency is $base. state(n) is what every reader makes of an account.
function erp_held_deposit_test_run($steps, $base = 'GBP')
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$base = ' . var_export($base, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', $base);
define('BASE_CURRENCY_SYMBOL', '£');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_CURRENCIES', 'EUR,USD');
class db { public static $con = null; }
// The books are read on one fixed day, whatever day the test runs on.
define('TODAY', '2026-06-15');
require $pg_dir . '/../tests/helpers/sqlite.php';
$asked = array();
$pdo = pg_test_sqlite(array(
	'IF' => function ($a, $b, $c) { return $a ? $b : $c; },
	'GREATEST' => function (...$all) { return max($all); },
));
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title, currency DEFAULT 'GBP', status DEFAULT 'active', credit_limit INTEGER DEFAULT 0, balance INTEGER DEFAULT 0, balance_fc INTEGER DEFAULT 0, balance_updated_at, updated_at, tax_number DEFAULT '', kind DEFAULT 'customer')");
$pdo->exec("CREATE TABLE erp_cash_accounts (id INTEGER PRIMARY KEY, name, currency, is_active DEFAULT 1, kind DEFAULT 'bank', balance INTEGER DEFAULT 0, opening_balance INTEGER DEFAULT 0, updated_at)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, cash_account_id INTEGER, doc_date, direction, amount INTEGER, currency, exchange_rate, exchange_rate_date, exchange_rate_source, amount_base INTEGER, account_id INTEGER, doc_type, doc_id INTEGER, payment_method, transfer_pair_id INTEGER, description, created_by, created_at, order_id INTEGER DEFAULT 0, account_title DEFAULT '', account_tax_number DEFAULT '')");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, doc_date, kind, direction, amount INTEGER, currency, exchange_rate REAL, exchange_rate_date, exchange_rate_source, amount_base INTEGER, doc_type, doc_id INTEGER, description, created_by, created_at, held_deposit INTEGER NOT NULL DEFAULT 0, opening_number DEFAULT '', opening_date DEFAULT '0000-00-00', opening_due_date DEFAULT '0000-00-00')");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INTEGER, opening_txn_id INTEGER NOT NULL DEFAULT 0, account_txn_id INTEGER, account_id INTEGER, doc_date, changed_on DEFAULT '0000-00-00', amount INTEGER, amount_base INTEGER, created_by, created_at, UNIQUE (invoice_id, opening_txn_id, account_txn_id, changed_on))");
$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER DEFAULT 0, line_no INTEGER DEFAULT 1)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, account_title DEFAULT '', direction, doc_type DEFAULT 'invoice', full_number, currency, exchange_rate REAL, exchange_rate_date DEFAULT '', exchange_rate_source DEFAULT '', issue_date, due_date, payment_date DEFAULT '', grand_total INTEGER, grand_total_base INTEGER, paid_total INTEGER DEFAULT 0, status DEFAULT 'issued', order_id INTEGER DEFAULT 0, parent_invoice_id INTEGER DEFAULT 0, is_internet_sale DEFAULT 0, supplier_invoice_no DEFAULT '', updated_at)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number)");
$pdo->exec("CREATE TABLE currencies (id INTEGER PRIMARY KEY, name, code, symbol, base DEFAULT 0, exchange_rate)");
$pdo->exec("INSERT INTO currencies (name, code) VALUES ('Euro', 'EUR'), ('US Dollar', 'USD')");
$pdo->exec("INSERT INTO erp_accounts (id, title) VALUES (3, 'Tenant'), (4, 'Without'), (5, 'Supplier')");
$pdo->exec("INSERT INTO erp_cash_accounts (id, name, currency) VALUES (1, 'Bank', 'GBP'), (2, 'Euros', 'EUR')");
function sql($sql) { return preg_replace(array('/ FOR UPDATE| (FORCE|USE) INDEX ?\([^)]*\)/', '/\bIF\(/', '/HAVING (?=held_left|left_amount)/'), array('', '"IF"(', 'GROUP BY t.id HAVING '), $sql); }
function db_items($sql) { $GLOBALS['asked'][] = $sql; return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $row = db_items($sql); return $row ? $row[0] : null; }
function db_value($sql) { $GLOBALS['asked'][] = $sql; $value = $GLOBALS['pdo']->query(sql($sql))->fetchColumn(); return ($value === false) ? '' : $value; }
function erp_query($sql)
{
	if (preg_match('/^INSERT INTO (\w+) SET(.*?)(ON DUPLICATE KEY UPDATE(.*))?$/s', $sql, $m)) {
		preg_match_all("/(\w+) = '((?:[^']|'')*)'/", $m[2], $set);
		$sql = 'INSERT INTO ' . $m[1] . ' (' . implode(',', $set[1]) . ") VALUES ('" . implode("','", $set[2]) . "')" . (isset($m[4]) ? ' ON CONFLICT DO UPDATE SET ' . $m[4] : '');
	}
	return $GLOBALS['pdo']->exec(sql($sql));
}
// Each row a second after the one before it.
function tick() { static $at = 1700000000; return $at++; }
function mysqli_last() { return (int) $GLOBALS['pdo']->lastInsertId(); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) ($text['vars'] ?? array()) as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function pg_log_lang($text) { return lang($text); }
function pg_staff_lang(callable $build) { return $build(); }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function prepare_form_data_for_output($value, $type = '') { return (string) $value; }
function pg_schema_has($table, $column = '') { return true; }
// The receipts stay unnumbered: their numbers have a test of their own.
function waf_table_has_column($table, $column) { return !in_array($column, array('series', 'issue_year'), true); }
function pg_config_text($name) { return ''; }
function pg_erp_store_country() { return 'GB'; }
$road = '';
function pg_order_cod_on_road_sql($alias, $day) { return $GLOBALS['road']; }
function pg_erp_returns_join_sql($day) { return "LEFT JOIN (SELECT 0 AS id, 0 AS returned, 0 AS returned_base, '' AS last_return) ret ON ret.id = i.id"; }
$locked = '';
function erp_lock_refusal($date) { return (($GLOBALS['locked'] !== '') && ($date <= $GLOBALS['locked'])) ? 'locked' : ''; }
function erp_lock_date() { return $GLOBALS['locked']; }
function erp_locked($date) { return erp_lock_refusal($date) !== ''; }
function erp_lock_refused($refusal) {}
function erp_db_error() { return ''; }
// A step inside another's transaction joins it, as the module's do.
$depth = 0;
function erp_tx_begin() { if ($GLOBALS['depth']++ === 0) { $GLOBALS['pdo']->beginTransaction(); } return true; }
// The exchange difference of a currency that came to zero, where a test asks for it.
$settles = false;
function erp_tx_commit()
{
	if ($GLOBALS['depth'] === 1) {
		if ($GLOBALS['settles'] && (!empty($GLOBALS['_erp_tx_moves']) || !empty($GLOBALS['_erp_tx_taken'])) && !erp_fx_square_settle()) { return false; }
		$GLOBALS['_erp_tx_moves'] = $GLOBALS['_erp_tx_withdrawn'] = $GLOBALS['_erp_tx_taken'] = array();
		$GLOBALS['pdo']->commit();
	}
	$GLOBALS['depth']--;
	return true;
}
function erp_tx_rollback() { if ($GLOBALS['depth'] > 0) { $GLOBALS['depth'] = 0; $GLOBALS['pdo']->rollBack(); } return true; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_overdue_column_exists($table, $column) { return true; }
function erp_overdue_orders($rows) { return array(); }
function erp_overdue_shared_orders($orders) { return array(); }
function erp_overdue_unpaid_documents($rows, $orders) { return $rows; }
function erp_event_receipt($id, $event, $invoice = 0) {}
function erp_event_receipt_allocated($id) {}
function erp_event_invoice($id, $event) {}
function erp_store_credit_ready() { return false; }
function erp_cheques_ready() { return false; }
function erp_cheque_for_cash($id) { return $GLOBALS['cheques'][$id] ?? null; }
function erp_cheque_allocation_refusal($cheque) { return (is_array($cheque) && ($cheque['status'] === 'bounced')) ? 'bounced' : ''; }
function erp_invoice_returned_total($id) { return 0; }
$rate = 0;
function erp_auto_receipt_rate($money, $placed, $paid, $known) { return array('exchange_rate' => $GLOBALS['rate'] ?: $money['rate'], 'exchange_rate_date' => $paid, 'exchange_rate_source' => $money['source']); }
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/fn/cash_rounding.php';
foreach (array('held_deposit', 'money', 'fx', 'fx_positions', 'remainder', 'cash_rounding', 'home_figures', 'open_deposits', 'aging', 'held_money', 'late_fee', 'ledger', 'settlement', 'cash', 'credit') as $file) {
	$code = preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/' . $file . '.php'));
	$code = preg_replace_callback('/^function (\w+)\(/m', function ($m) { return 'function ' . (function_exists($m[1]) ? 'real_' : '') . $m[1] . '('; }, $code);
	eval(str_replace(array('mysqli_insert_id(db::$con)', 'function erp_store_credit_catch_up(', 'function erp_store_credit_withdraw_difference(', "require_once(__DIR__ . '/held_deposit.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx_positions.php');", "time()", "date('Y-m-d')", '__DIR__'),
		array('mysqli_last()', 'function not_here_a(', 'function not_here_b(', '', '', 'tick()', 'TODAY', var_export($pg_dir . '/includes/erp', true)), $code));
}
function erp_store_credit_catch_up($order, $invoice, $by = 0) { return true; }
function erp_store_credit_withdraw_difference($ledger, $by, $left) { return true; }

function day($ago) { return date('Y-m-d', strtotime(TODAY . sprintf(' %+d days', -$ago))); }
function invoice($id, $account, $issued, $total, $currency = 'GBP', $direction = 'sales')
{
	erp_query("INSERT INTO erp_invoices (id, account_id, direction, full_number, currency, exchange_rate, issue_date, due_date, grand_total, grand_total_base) VALUES ($id, $account, '$direction', 'INV-$id', '$currency', 1, '" . day($issued) . "', '" . day($issued - 10) . "', $total, $total)");
	erp_account_post(array('account_id' => $account, 'doc_date' => day($issued), 'kind' => 'invoice', 'direction' => ($direction === 'sales') ? 'debit' : 'credit', 'amount' => $total, 'currency' => $currency, 'exchange_rate' => ($currency === 'GBP') ? 1 : 0.86, 'doc_type' => 'invoice', 'doc_id' => $id));
}
foreach (array(3, 4) as $account) { invoice($account * 10, $account, 70, 100000); invoice($account * 10 + 1, $account, 40, 100000); }
invoice(50, 5, 30, 70000, 'GBP', 'purchase');

function money($account, $amount, $ago, $more = array())
{
	return erp_post_receipt($more + array('account_id' => $account, 'cash_account_id' => 1, 'amount' => $amount, 'doc_date' => day($ago), 'payment_method' => 'transfer', 'currency' => 'GBP', 'exchange_rate' => 1));
}
function deposit($account, $amount, $ago, $more = array()) { return (int) money($account, $amount, $ago, $more + array('held_deposit' => true))['cash_id']; }
function back($id, $amount, $more = array()) { return erp_held_deposit_give_back($id, $more + array('amount' => $amount, 'cash_account_id' => 1, 'payment_method' => 'transfer')); }

// The money the reminder and Aging weigh, the invoice screen's figure of the
// same money, and the late fee at 3% a month with the held money taken off.
function state($account, $side = 'sales')
{
	$rows = erp_aging_invoices('', day(0), array('account_id' => $account));
	$aging = array_map(function ($money) { return $money['amount']; }, erp_aging_unallocated($rows, $side, day(0))[$account] ?? array());
	$screen = array();
	foreach (array('EUR', 'GBP') as $code) {
		$screen[$code] = erp_account_open_deposits($account, $code, $side === 'sales')['total'];
	}
	$invoices = array();
	foreach (db_items("SELECT *, due_date AS effective_due FROM erp_invoices WHERE account_id = $account AND direction = 'sales' ORDER BY due_date") as $invoice) {
		$invoice['reductions'] = array_map(function ($row) { return array('date' => $row['doc_date'], 'amount' => (int) $row['amount']); }, db_items("SELECT doc_date, amount FROM erp_settlements WHERE invoice_id = " . $invoice['id']));
		$invoices[] = $invoice;
	}
	$covered = erp_held_money_cover($invoices, erp_held_money_history($account, day(0)), 'GBP', true);
	ksort($aging);
	return array('aging' => $aging, 'screen' => array_filter($screen), 'fee' => erp_late_fee_lines($covered, '', day(0), 3)['total']);
}
$answers = array();

PHP
		. $steps . "\necho json_encode(\$answers);\n");
}

function erp_held_deposit_test_answers($steps, $base = 'GBP')
{
	$run = erp_held_deposit_test_run($steps, $base);

	if (($run !== null) && isset($run['error'])) {
		pg_assert_true(false, $run['error']);
	}

	return $run;
}

// A tenant behind with two rents reads exactly as one who left no deposit;
// the same money unmarked covers both.
function test_erp_held_deposit_covers_no_rent()
{
	$run = erp_held_deposit_test_answers('$answers["without"] = state(4);
		$id = deposit(3, 200000, 75); $answers["with"] = state(3); $answers["held"] = erp_held_deposit_amounts(3); $answers["before"] = erp_held_deposit_amounts(3, "sales", day(80));
		$answers["off"] = erp_held_deposit_mark($id, false)["success"]; $answers["ordinary"] = state(3);
		$answers["on"] = erp_held_deposit_mark($id, true)["success"]; $answers["again"] = state(3); $answers["log"] = count($log);');

	if ($run === null) {
		return;
	}

	pg_assert_true($run['without']['fee'] > 0, 'the rents earn a fee');
	pg_assert_same($run['without'], $run['with'], 'reminder, Aging, invoice screen and fee as without the deposit');
	pg_assert_same(array(array('GBP' => 200000), array()), array($run['held'], $run['before']), 'held from its own day');
	pg_assert_same(array(true, array('aging' => array('GBP' => 200000), 'screen' => array('GBP' => 200000), 'fee' => 0)), array($run['off'], $run['ordinary']), 'unmarked money covers both rents');
	pg_assert_same(array(true, $run['without'], 2), array($run['on'], $run['again'], $run['log']), 'marked later it covers nothing, and both changes are logged');
}

// A balance printed alone says "you owe" to a customer who owes the rent and
// left a deposit: what it is without the deposit stands beside it.
function test_erp_held_deposit_stands_beside_a_bare_balance()
{
	$run = erp_held_deposit_test_run('
		$beside = function () { $GLOBALS["asked"] = array(); $texts = erp_held_deposit_beside(array_column(db_items("SELECT id, balance FROM erp_accounts"), "balance", "id")); return array($texts, count($GLOBALS["asked"])); };
		list($none, $reads) = $beside();
		$one = deposit(3, 250000, 5); list($held) = $beside();
		back($one, 250000); list($gone) = $beside();
		$answers = array($none, $reads, array_keys($held), $held[3], $gone);');

	if ($run === null) {
		return;
	}

	list($none, $reads, $who, $text, $gone) = $run;

	pg_assert_same(array(), $none, 'no deposit, no sentence');
	pg_assert_same(2, $reads, 'one question beside the balances themselves');
	pg_assert_same(array(3), $who, 'the account with the deposit alone');
	pg_assert_contains('Deposit held, to be given back: £2,500.00.', $text);
	pg_assert_contains('Without it: £2,000.00 owes you.', $text);
	pg_assert_same(array(), $gone, 'none once it went back');
}

// The accountant's sheet of balances read "we owe" for a customer whose deposit
// is larger than the debt, and left out one whose deposit equals it.
function test_erp_held_deposit_is_named_in_the_accountants_balances()
{
	$run = erp_held_deposit_test_run('
		$pdo->exec("ALTER TABLE erp_accounts ADD COLUMN tax_office DEFAULT \'\'");
		$pdo->exec("INSERT INTO erp_accounts (id, title) VALUES (6, \'Even\')");
		function erp_tax_id_label() { return "Tax number"; }
		$source = file_get_contents($pg_dir . "/includes/erp/accountant.php");
		$start = strpos($source, "function erp_accountant_balances(");
		eval(substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start));
		$sheet = function ($day) {
			$read = erp_accountant_balances($day, "GBP");
			$rows = array();
			foreach ($read["sheet"]["rows"] as $row) { $rows[$row[0]] = array_slice($row, 3); }
			return array($rows, $read["receivable"], $read["payable"], $read["deposits"], count($read["sheet"]["columns"]));
		};
		$none = $sheet(day(0));
		invoice(60, 6, 40, 30000);
		deposit(3, 250000, 5); deposit(6, 30000, 5);
		$answers = array($none, $sheet(day(0)), $sheet(day(6)));');

	if ($run === null) {
		return;
	}

	list($none, $held, $before) = $run;
	$plain = array('Supplier' => array('', 70000), 'Tenant' => array(200000, ''), 'Without' => array(200000, ''));

	pg_assert_same(array($plain, 400000, 70000, array(), 5), $none, 'no deposit: the sheet as it was');
	pg_assert_same(array(
		'Even'     => array('', '', 30000, '', 30000, ''),
		'Supplier' => array('', 70000, '', '', '', 70000),
		'Tenant'   => array('', 50000, 250000, '', 200000, ''),
		'Without'  => array(200000, '', '', '', 200000, ''),
	), $held[0], 'the deposit and what is owed without it');
	pg_assert_same(array(200000, 120000), array($held[1], $held[2]), 'the balances stay the ledger\'s');
	pg_assert_same(array(
		'Deposits held, to be given back'   => 280000,
		'Receivables without the deposits'  => 430000,
		'Payables without the deposits'     => 70000,
	), $held[3]);
	pg_assert_same(array($plain + array(), 430000, array(), 5), array(array_diff_key($before[0], array('Even' => 1)), $before[1], $before[3], $before[4]), 'a deposit taken after the period is not in it');
}

// A tagged account and a channel's customer card read "you owe" of a customer
// who owes, when the deposit held is larger than the debt.
function test_erp_held_deposit_stands_beside_the_workspace_balances()
{
	$run = erp_held_deposit_test_run('
		define("ERP_ENABLED", true);
		$refs = file_get_contents($pg_dir . "/includes/workspace/refs.php");
		$customer = file_get_contents($pg_dir . "/includes/workspace/customer.php");
		$cut = function ($source, $from, $to) { $start = strpos($source, $from); return substr($source, $start, strpos($source, $to, $start) + strlen($to) - $start); };
		function ws_customer_ids($ids) { return $ids; }
		function ws_erp_deposits_beside($balances) { return erp_held_deposit_beside($balances); }
		function pg_trim_letters($text, $letters) { return trim($text, $letters); }
		function ws_money_out($minor) { return (string) $minor; }
		eval($cut($refs, "function ws_erp_balance_out(", "\n}\n"));
		eval($cut($customer, "function ws_customer_erp_account_rows(", "\n}\n"));
		$block = $cut($refs, "    if (!empty(\$ids[\'erp_account\'])) {", "\n    }\n");
		$tag = function ($erp) use ($block) {
			$metas = array();
			$ids = array("erp_account" => array(3, 4));
			$viewer = array("erp" => $erp);
			$base = "/pg/";
			$in = function ($type) use ($ids) { return implode(",", $ids[$type]); };
			$put = function ($type, $id, $label, $url = "", $meta = "") use (&$metas) { $metas[$id] = $meta; };
			$finish = function () {};
			eval($block);
			return $metas;
		};
		$card = function () { return array_column(ws_customer_erp_account_rows(array("erp_account_ids" => array(3, 4))), "deposit_text", "id"); };
		$pdo->exec("UPDATE erp_accounts SET balance = 200000 WHERE id IN (3, 4)");
		$none = array($tag(true), $card());
		deposit(3, 250000, 5);
		$pdo->exec("UPDATE erp_accounts SET balance = -50000 WHERE id = 3");
		$answers = array($none, $tag(true), $card(), $tag(false));');

	if ($run === null) {
		return;
	}

	list($none, $tags, $card, $shut) = $run;

	pg_assert_same(array(3 => 'Customer · 200000 owes you', 4 => 'Customer · 200000 owes you'), $none[0], 'no deposit: the tag as it was');
	pg_assert_same(array(3 => '', 4 => ''), $none[1]);
	pg_assert_true(strpos($tags[3], 'Customer · 50000 you owe · ') === 0, 'the balance stays the ledger\'s');
	pg_assert_contains('Deposit held, to be given back: ', $tags[3]);
	pg_assert_contains('2,000.00 owes you', $tags[3], 'what is owed without the deposit');
	pg_assert_same('Customer · 200000 owes you', $tags[4], 'an account without a deposit says no more');
	pg_assert_same($card[3], substr($tags[3], strlen('Customer · 50000 you owe · ')), 'the customer card says the same');
	pg_assert_same('', $card[4]);
	pg_assert_same(array(3 => '', 4 => ''), $shut, 'no amount for a reader without the ERP right');
}

// Given back in part and then whole; a wrong movement is cancelled first.
function test_erp_held_deposit_goes_back_in_parts()
{
	$run = erp_held_deposit_test_answers('$id = deposit(3, 200000, 75);
		$answers["much"] = back($id, 200001)["success"]; $answers["early"] = back($id, 1, array("doc_date" => day(76)))["success"];
		$part = back($id, 50000); $answers["part"] = array($part["error"], erp_held_deposit_amounts(3), state(3) === state(4));
		$answers["refused"] = array(erp_receipt_cancel($id, "wrong", 1)["success"], erp_held_deposit_mark($id, false)["success"]);
		$answers["undone"] = array(erp_receipt_cancel($part["cash_id"], "wrong", 1)["success"], erp_held_deposit_amounts(3), state(3) === state(4));
		back($id, 200000); $answers["whole"] = array(erp_held_deposit_amounts(3), state(3) === state(4), back($id, 1)["success"], (int) db_value("SELECT SUM(\"IF\"(direction = \'in\', amount, -amount)) FROM erp_cash_transactions"));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, false), array($run['much'], $run['early']), 'never more than is held, never before it came');
	pg_assert_same(array('', array('GBP' => 150000), true), $run['part'], 'a part went back');
	pg_assert_same(array(false, false), $run['refused'], 'neither cancelled nor unmarked while a part is given back');
	pg_assert_same(array(true, array('GBP' => 200000), true), $run['undone'], 'held whole again');
	pg_assert_same(array(array(), true, false, 0), $run['whole'], 'all of it out of the till, nothing left');
}

// Only a person's own step puts it on a document, from that day on.
function test_erp_held_deposit_is_set_against_a_document_by_hand()
{
	$run = erp_held_deposit_test_answers('$id = deposit(3, 200000, 75); $ledger = (int) erp_receipt($id)["ledger_id"]; $before = state(3)["fee"];
		$answers["alone"] = erp_settlement_allocate(array("invoice_id" => 30, "account_txn_id" => $ledger, "amount" => 100))["success"];
		$answers["set"] = array(erp_held_deposit_set_against($id, 30, 60000)["error"], erp_held_deposit_set_against($id, 30, 10000)["error"], erp_held_deposit_amounts(3), erp_invoice_open_amount(30));
		$answers["day"] = db_value("SELECT doc_date FROM erp_settlements") === day(0); $answers["fee"] = state(3)["fee"] === $before; $answers["state"] = state(3)["aging"] === state(3)["screen"];
		$answers["mark"] = erp_held_deposit_mark($id, false)["success"];
		$answers["taken"] = array(erp_settlement_remove((int) db_value("SELECT id FROM erp_settlements"))["success"], erp_held_deposit_amounts(3), state(3) === state(4));
		$back = back($id, 5); $answers["closing"] = erp_settlement_allocate(array("invoice_id" => 50, "account_txn_id" => (int) erp_receipt($back["cash_id"])["ledger_id"], "amount" => 5, "from_deposit" => true))["success"];
		$locked = day(0); $answers["locked"] = back($id, 5)["error"];');

	if ($run === null) {
		return;
	}

	pg_assert_same(false, $run['alone'], 'an allocation without the step is refused');
	pg_assert_same(array('', '', array('GBP' => 130000), 30000), $run['set'], 'two parts on one invoice add up');
	pg_assert_same(array(true, true, true), array($run['day'], $run['fee'], $run['state']), 'it counts from today and changes no past day of the fee');
	pg_assert_same(false, $run['mark'], 'the mark stays once a document took money');
	pg_assert_same(array(true, array('GBP' => 200000), true), $run['taken'], 'taken off the invoice it is held again');
	pg_assert_same(false, $run['closing'], 'money that gives a deposit back pays no invoice');
	pg_assert_same('locked', $run['locked'], 'the period lock holds for the money that leaves the till');
}

// An allocation of a closed period changes on a later row: taken back whole,
// put back in part and raised once more after the next period was closed.
// closed(n) is a deposit whose 600.00 went on invoice 30 in a period closed
// since, n the days between its lock and today.
const ERP_HELD_DEPOSIT_TEST_CLOSED = '$closed = function ($more = array()) use (&$locked) {
		$id = deposit(3, 200000, 75, $more); erp_held_deposit_set_against($id, 30, 60000);
		erp_query("UPDATE erp_settlements SET doc_date = \'" . day(40) . "\'"); $locked = day(30);
		return $id;
	};
	$rows = function () { return array_map(function ($row) { return array((int) round((strtotime(TODAY) - strtotime($row["doc_date"])) / 86400), (int) $row["amount"]); }, db_items("SELECT doc_date, amount FROM erp_settlements ORDER BY id")); };
	$words = function ($from = "") { $statement = erp_held_deposit_statement(erp_account_statement(3, $from), 3, $from); $lines = array();
		foreach ($statement["rows"] as $row) { if (($row["doc_type"] === "deposit_set") || !empty($row["heading"])) { $lines[] = array($row["doc_date"], $row["description"], $row["direction"], (int) $row["amount_base"], $row["running_balance"]); } }
		return array($lines, $statement["closing"], end($statement["rows"])["running_balance"]); };
	';

function test_erp_held_deposit_is_set_against_an_invoice_whose_part_is_of_a_closed_period()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_CLOSED . '$id = $closed(); $filed = state(3);
		$answers["more"] = array(erp_held_deposit_set_against($id, 30, 10000)["error"], $rows(), erp_invoice_open_amount(30));
		$answers["off"] = array(erp_settlement_remove((int) db_value("SELECT MIN(id) FROM erp_settlements"))["error"], $rows(), erp_held_deposit_amounts(3), erp_invoice_open_amount(30));
		$locked = day(20); $answers["again"] = array(erp_held_deposit_set_against($id, 30, 25000)["error"], $rows(), erp_held_deposit_amounts(3), erp_invoice_open_amount(30));
		$answers["new"] = array(erp_held_deposit_set_against($id, 31, 5000)["error"], $rows()[3] ?? null);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', array(array(40, 60000), array(29, 10000)), 30000), $run['more'], 'a second part is written on the first open day');
	pg_assert_same(array('', array(array(40, 60000), array(29, -60000)), array('GBP' => 200000), 100000), $run['off'], 'taken back whole');
	pg_assert_same(array('', array(array(40, 60000), array(29, -60000), array(19, 25000)), array('GBP' => 175000), 75000), $run['again'], 'put back after the next close');
	pg_assert_same(array('', array(0, 5000)), $run['new'], 'on another invoice it counts from today');
}

// The statement is a paper for the customer: each day says in words what was
// done on it, and no amount stands below 0.
function test_erp_held_deposit_statement_names_what_was_taken_back()
{
	$steps = '$answers["filed"] = $words(); erp_settlement_remove((int) db_value("SELECT MIN(id) FROM erp_settlements")); $answers["whole"] = $words();
		erp_held_deposit_set_against($id, 30, 20000); $answers["part"] = $words(); $answers["late"] = $words(day(35));
		$locked = day(20); erp_held_deposit_set_against($id, 30, 10000); $answers["back"] = $words();';
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_CLOSED . '$id = $closed(); ' . $steps . ' $answers["days"] = array(day(40), day(29), day(19));');

	if ($run === null) {
		return;
	}

	list($set, $off, $more) = $run['days'];
	$on = 'Deposit of receipt #1 set against invoice INV-30';
	$back = 'Deposit of receipt #1 taken back from invoice INV-30';
	$owed = 'Total owed, without the deposits';

	pg_assert_same(array(array(array($set, $on, 'credit', 60000, 140000), array('', $owed, '', 0, 140000), array($set, $on, 'debit', 60000, 0)), 0, 0), $run['filed'], 'as it was filed');
	pg_assert_same(array(array(array($set, $on, 'credit', 60000, 140000), array($off, $back, 'debit', 60000, 200000), array('', $owed, '', 0, 200000),
		array($set, $on, 'debit', 60000, 60000), array($off, $back, 'credit', 60000, 0)), 0, 0), $run['whole'], 'taken back whole');
	pg_assert_same(array(array(array($set, $on, 'credit', 60000, 140000), array($off, $back, 'debit', 40000, 180000), array('', $owed, '', 0, 180000),
		array($set, $on, 'debit', 60000, 40000), array($off, $back, 'credit', 40000, 0)), 0, 0), $run['part'], 'taken back in part');
	pg_assert_same(array(array(array($off, $back, 'debit', 40000, 180000), array('', $owed, '', 0, 180000), array('', 'Deposits held before this period', '', 0, 40000),
		array($off, $back, 'credit', 40000, 0)), 0, 0), $run['late'], 'a statement that begins after it was set');
	pg_assert_same(array(array($off, $back, 'debit', 40000, 180000), array($more, $on, 'credit', 10000, 170000)), array_slice($run['back'][0], 1, 2), 'and put back');
}

// Pure: a supplier's deposit, and one in another currency.
function test_erp_held_deposit_statement_words_of_a_supplier_and_a_currency()
{
	$run = erp_held_deposit_test_answers('$row = array("id" => 1, "doc_date" => day(5), "amount" => -40000, "amount_base" => -34400, "currency" => "EUR", "direction" => "debit", "doc_type" => "payment", "doc_id" => 7, "full_number" => "INV-50");
		$answers = array_map(function ($row) { return array($row["description"], $row["direction"], $row["amount"], $row["amount_base"], $row["running_balance"]); },
			erp_held_deposit_statement_split(array("opening" => 0, "rows" => array(), "closing" => 0), 34400, array($row))["rows"]);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Deposit of payment #7 taken back from invoice INV-50', 'credit', 40000, 34400, -68800), $run[0]);
	pg_assert_same(array('debit', 40000, 34400, 0), array_slice($run[3], 1));
}

// A deposit in euros beside rents in pounds and ordinary money.
function test_erp_held_deposit_in_another_currency()
{
	$run = erp_held_deposit_test_answers('$euros = array("currency" => "EUR", "exchange_rate" => 0.86, "cash_account_id" => 2); invoice(60, 3, 20, 50000, "EUR"); money(3, 30000, 50); $before = state(3);
		$id = deposit(3, 40000, 60, $euros); $answers["same"] = array($before === state(3), $before["aging"], erp_held_deposit_amounts(3), erp_held_deposit_position(3, "EUR"));
		$answers["pounds"] = erp_held_deposit_set_against($id, 30, 100)["success"]; $answers["back"] = array(back($id, 40000, array("cash_account_id" => 2))["error"], $before === state(3), erp_held_deposit_amounts(3));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, array('GBP' => 30000), array('EUR' => 40000), -40000), $run['same'], 'kept apart in its own currency');
	pg_assert_same(false, $run['pounds'], 'euros pay no rent in pounds');
	pg_assert_same(array('', true, array()), $run['back'], 'given back in euros');
}

// Money the firm left with a supplier.
function test_erp_held_deposit_left_with_a_supplier()
{
	$run = erp_held_deposit_test_answers('money(4, 500000, 80); $id = deposit(5, 25000, 20, array("direction" => "payment"));
		$answers["held"] = array(state(5, "purchase")["aging"], state(5, "purchase")["screen"], erp_held_deposit_amounts(5, "purchase"), erp_held_deposit_amounts(5));
		$back = back($id, 5000); $answers["back"] = array($back["error"], erp_receipt($back["cash_id"])["doc_type"], erp_held_deposit_amounts(5, "purchase"), state(5, "purchase")["aging"]);
		$answers["text"] = erp_held_deposit_texts(erp_held_deposit_amounts(5, "purchase"), "purchase");');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(), array(), array('GBP' => 25000), array()), $run['held'], 'no advance on the open invoice');
	pg_assert_same(array('', 'collection', array('GBP' => 20000), array()), $run['back'], 'it comes back into the till');
	pg_assert_contains('200', $run['text'][0], 'the supplier reads what is left');
}

// The mark is refused where the money is a document's, an order's or a cheque's.
function test_erp_held_deposit_mark_refusals()
{
	$run = erp_held_deposit_test_answers('$paid = money(3, 10000, 5, array("invoice_id" => 30))["cash_id"]; $order = money(3, 100, 5, array("order_id" => 9))["cash_id"]; $id = deposit(3, 5000, 5);
		$answers["mark"] = array(erp_held_deposit_mark($paid, true)["success"], erp_held_deposit_mark($order, true)["success"], money(3, 100, 5, array("invoice_id" => 30, "held_deposit" => true))["success"]);
		$cheques[$id] = array("status" => "portfolio"); $answers["unpaid"] = back($id, 100)["success"]; $cheques[$id] = array("status" => "collected"); $answers["collected"] = back($id, 100)["success"];
		$cancelled = deposit(3, 700, 5); erp_receipt_cancel($cancelled, "wrong", 1); $answers["cancelled"] = array(erp_held_deposit_amounts(3), erp_held_deposit_mark($cancelled, false)["success"]);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, false, false), $run['mark'], 'a document\'s money, an order\'s, and money that names an invoice');
	pg_assert_same(array(false, true), array($run['unpaid'], $run['collected']), 'a cheque is given back once the bank paid it');
	pg_assert_same(array(array('GBP' => 4900), false), $run['cancelled'], 'a cancelled receipt holds nothing');
}

// The credit limit weighs the debt without the deposit: held it leaves no more
// room, given back it leaves no less, and kept it is a payment from then on.
function test_erp_held_deposit_leaves_no_credit()
{
	$run = erp_held_deposit_test_answers('erp_query("UPDATE erp_accounts SET credit_limit = 250000"); erp_account_refresh_balance(3);
		$weighed = function () { $account = db_item("SELECT * FROM erp_accounts WHERE id = 3"); $state = erp_credit_state($account);
			return array($state["owed"], $state["deposit"], $state["available"], (int) $account["balance"], (int) db_value("SELECT " . erp_credit_owed_sql() . " FROM erp_accounts WHERE id = 3")); };
		$answers["none"] = $weighed(); $id = deposit(3, 50000, 75); $answers["held"] = $weighed();
		erp_query("UPDATE erp_accounts SET credit_limit = 180000 WHERE id = 3"); $answers["over"] = array(erp_credit_over_summary(), erp_credit_warning(db_item("SELECT * FROM erp_accounts WHERE id = 3")));
		erp_query("UPDATE erp_accounts SET credit_limit = 250000 WHERE id = 3");
		back($id, 20000); $answers["back"] = $weighed(); erp_held_deposit_set_against($id, 30, 30000); $answers["kept"] = $weighed();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(200000, 0, 50000, 200000, 200000), $run['none'], 'two rents owed');
	pg_assert_same(array(200000, 50000, 50000, 150000, 200000), $run['held'], 'held: the same room, though the balance fell');
	pg_assert_same(array('count' => 1, 'total' => 20000), $run['over'][0], 'the over-limit figures weigh it alike');
	pg_assert_contains('deposit of', $run['over'][1], 'the message names the deposit');
	pg_assert_same(array(200000, 30000, 50000, 170000, 200000), $run['back'], 'given back in part: no less room');
	pg_assert_same(array(170000, 0, 80000, 170000, 170000), $run['kept'], 'kept against a rent it is a payment');
}

// The printed and mailed statement: payments, one total owed, then the
// deposits, ending on the ledger's balance, whatever day it begins.
function test_erp_held_deposit_stands_apart_on_the_statement()
{
	$run = erp_held_deposit_test_answers('money(3, 10000, 50); $answers["plain"] = erp_held_deposit_statement(erp_account_statement(3), 3) === erp_account_statement(3);
		$id = deposit(3, 50000, 65); back($id, 20000); erp_held_deposit_set_against($id, 30, 25000);
		$short = function ($from) { $statement = erp_held_deposit_statement(erp_account_statement(3, $from), 3, $from);
			return array($statement["opening"], array_map(function ($row) { return array($row["direction"], (int) $row["amount_base"], $row["running_balance"]); }, $statement["rows"]), $statement["owed"], $statement["closing"]); };
		$answers["all"] = $short(""); $answers["late"] = $short(day(60));');

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['plain'], 'unchanged without a deposit');
	pg_assert_same(array(0, array(array('debit', 100000, 100000), array('credit', 10000, 90000), array('debit', 100000, 190000), array('credit', 25000, 165000), array('', 0, 165000),
		array('credit', 50000, 115000), array('debit', 20000, 135000), array('debit', 25000, 160000)), 165000, 160000), $run['all'], 'the whole account');
	pg_assert_same(array(100000, array(array('credit', 10000, 90000), array('debit', 100000, 190000), array('credit', 25000, 165000), array('', 0, 165000),
		array('', 0, 115000), array('debit', 20000, 135000), array('debit', 25000, 160000)), 165000, 160000), $run['late'], 'from a day after the deposit came in');
}

// The end of a statement an account's card shows (statement_card.php): the
// rows, deposits too, have the balance the whole statement gives them, with
// several movements on one day and whatever number is asked for.
function test_erp_held_deposit_end_of_the_statement_on_the_card()
{
	$run = erp_held_deposit_test_answers('require_once(PG_FUNCTIONS_DIR . "/includes/erp/statement_card.php");
		foreach (array(3, 4) as $account) { foreach (array(90, 70, 70, 70, 40, 40, 12) as $index => $days) { money($account, 1000 + $index, $days); } }
		$first = deposit(3, 50000, 80); deposit(3, 7000, 40); back($first, 20000); erp_held_deposit_set_against($first, 30, 25000);
		$key = function ($row) { return array((int) ($row["id"] ?? 0), $row["doc_type"], $row["direction"], (int) $row["amount_base"], $row["running_balance"]); };
		foreach (array(3, 4) as $account) {
			$whole = erp_held_deposit_statement(erp_account_statement($account), $account);
			$answers["whole"][$account] = erp_statement_card($account, 0) === ($whole + array("carried" => null));
			$all = array_map($key, $whole["rows"]); $count = (int) db_value("SELECT COUNT(*) FROM erp_account_transactions WHERE account_id = " . $account);
			for ($shown = 1; $shown < $count; $shown++) {
				$card = erp_statement_card($account, $shown); $wrong = array(); $places = array();
				foreach ($card["rows"] as $row) { if (!empty($row["heading"])) { continue; } $place = array_search($key($row), $all, true); if ($place === false) { $wrong[] = $key($row); } else { $places[] = $place; } }
				$sorted = $places; sort($sorted);
				$answers["rows"][] = array($wrong, $places === $sorted, $card["closing"] === $whole["closing"], $places && ($card["carried"] === (($places[0] > 0) ? $whole["rows"][$places[0] - 1]["running_balance"] : 0)));
				$answers["counts"][$account][] = count($card["rows"]);
			}
		}');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(3 => true, 4 => true), $run['whole'], 'all of them: the statement itself');
	pg_assert_true(count($run['rows']) > 12);

	foreach ($run['rows'] as $row) {
		pg_assert_same(array(array(), true, true, true), $row, 'every row, its order, the closing and the carried balance');
	}

	pg_assert_same(range(1, count($run['counts'][4])), $run['counts'][4], 'exactly the number asked for, a day in part too');
}

// A list weighs many accounts: what they hold is read with their rows, never
// with a query an account.
function test_erp_held_deposit_is_read_with_the_rows_of_a_list()
{
	$run = erp_held_deposit_test_answers('erp_query("UPDATE erp_accounts SET credit_limit = 180000"); erp_account_refresh_balance(4); deposit(3, 50000, 75);
		$one = erp_credit_warning(db_item("SELECT * FROM erp_accounts WHERE id = 3"));
		$rows = db_items("SELECT erp_accounts.*" . erp_credit_held_select() . " FROM erp_accounts ORDER BY id"); $asked = array();
		$listed = array_map("erp_credit_warning", $rows); $answers = array($listed[0] === $one, $one !== "", $listed[1] !== "", count($asked), array_map("intval", array_column($rows, "held_position")));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, true, true, 0, array(-50000, 0, 0)), $run);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_attention.php');

	pg_assert_contains('erp_credit_held_select(', pg_test_function_source('pg_orders_account_attention'), 'the orders of a pick wave');
	pg_assert_contains('erp_credit_held_select(', pg_test_function_source('pg_erp_account_list_source'), 'the Accounts list');
	pg_assert_contains("erp_credit_held_select('a')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php'), 'the accounts of the API');
}

// The receipt's open invoices with their returns summed in one read say what
// one read an invoice said, a cancelled return and euros among them, and the
// suggestion is the same with the list handed over.
function test_erp_held_deposit_open_invoices_with_their_returns()
{
	$run = erp_held_deposit_test_answers('invoice(60, 3, 20, 90000); invoice(61, 3, 15, 40000, "EUR"); invoice(62, 3, 12, 5000);
		foreach (array(array(70, 30, 25000, "issued"), array(71, 30, 1000, "issued"), array(72, 31, 60000, "cancelled"), array(73, 61, 15000, "issued"), array(74, 62, 5000, "issued")) as $r) {
			$pdo->exec("INSERT INTO erp_invoices (id, account_id, direction, doc_type, currency, exchange_rate, grand_total, status, parent_invoice_id) SELECT $r[0], account_id, direction, \"return\", currency, exchange_rate, $r[2], \"$r[3]\", id FROM erp_invoices WHERE id = $r[1]");
		}
		$one = array();
		foreach (db_items("SELECT * FROM erp_invoices WHERE account_id = 3 AND doc_type = \"invoice\" ORDER BY due_date, id") as $row) {
			$left = $row["grand_total"] - $row["paid_total"] - (int) db_value("SELECT SUM(grand_total) FROM erp_invoices WHERE parent_invoice_id = $row[id] AND doc_type = \"return\" AND status <> \"cancelled\"");
			if ($left > 0) { $one[$row["id"]] = $left; }
		}
		$asked = array(); $open = erp_open_invoices(3); $answers["reads"] = count($asked);
		$answers["open"] = array_column($open, "open_amount", "id"); $answers["one"] = $one;
		foreach (array("GBP", "EUR") as $code) {
			$ledger = (int) erp_receipt((int) money(3, 120000, 1, array("currency" => $code, "cash_account_id" => ($code === "EUR") ? 2 : 1, "exchange_rate" => ($code === "EUR") ? 0.86 : 1))["cash_id"])["ledger_id"];
			$answers[$code] = array(erp_settlement_suggest($ledger), erp_settlement_suggest($ledger, erp_open_invoices(3)));
		}');

	if ($run === null) {
		return;
	}

	ksort($run['open']);
	ksort($run['one']);
	pg_assert_same(array(30 => 74000, 31 => 100000, 60 => 90000, 61 => 25000), $run['open'], 'an invoice given back whole is not open');
	pg_assert_same($run['one'], $run['open']);
	pg_assert_same(2, $run['reads'], 'the invoices, and all their returns');
	pg_assert_same($run['GBP'][0], $run['GBP'][1]);
	pg_assert_same($run['EUR'][0], $run['EUR'][1]);
	pg_assert_same(120000, array_sum($run['GBP'][0]));
	pg_assert_same(array(61 => 25000), $run['EUR'][0], 'euros close the euro invoice alone');
}

// One reading of the open documents serves both sides of the ERP home, and
// the overdue list with the invoices it names as still on the road.
function test_erp_held_deposit_one_reading_of_the_open_documents()
{
	$run = erp_held_deposit_test_answers('invoice(60, 3, 20, 90000, "EUR"); invoice(61, 4, 3, 5000); invoice(62, 4, 45, 8000);
		$pdo->exec("UPDATE erp_invoices SET status = \"cancelled\" WHERE id = 62"); money(3, 10000, 50); deposit(3, 50000, 75);
		$road = "(i.id IN (31, 61))"; $all = erp_aging_invoices("", day(0));
		foreach (array("sales", "purchase") as $side) { $answers[$side] = array(erp_aging_summary($side, day(0), 5), erp_aging_summary($side, day(0), 5, $all)); }
		$ids = function ($filter) { return array_map("intval", array_column(erp_aging_invoices("sales", day(0), $filter), "id")); };
		$both = erp_aging_invoices("sales", day(0), array("overdue_or_on_road" => true));
		$part = function ($on) use ($both) { return array_map("intval", array_column(array_filter($both, function ($row) use ($on) { return $row["on_road"] === $on; }), "id")); };
		$answers["overdue"] = array($ids(array("overdue" => true)), $part(0)); $answers["road"] = array($ids(array("on_road" => true)), $part(1));');

	if ($run === null) {
		return;
	}

	foreach (array('sales', 'purchase') as $side) {
		pg_assert_true(!empty($run[$side][0]['top']), $side . ' has an overdue account');
		pg_assert_same($run[$side][0], $run[$side][1], $side);
	}

	pg_assert_same($run['overdue'][0], $run['overdue'][1], 'the same invoices in the same order');
	pg_assert_same(array(31), $run['road'][1], 'an invoice on the road and not yet due is on neither list');
	pg_assert_same($run['road'][0], $run['road'][1]);
	pg_assert_true(!in_array(62, $run['overdue'][1], true), 'the cancelled one is on neither');
}

// A line of the opening balance is an open document: money on the account waits
// beside it and holds the late fee off, until it is put on the line.
function test_erp_held_money_beside_a_line_of_the_opening_balance()
{
	$run = erp_held_deposit_test_answers('$answers["without"] = state(3);
		erp_query("INSERT INTO erp_account_transactions (id, account_id, doc_date, kind, direction, amount, currency, exchange_rate, amount_base, doc_type, doc_id, opening_number, opening_date, opening_due_date)
			VALUES (900, 3, \'" . day(80) . "\', \'opening\', \'debit\', 40000, \'GBP\', 1, 40000, \'\', 0, \'OLD-7\', \'" . day(100) . "\', \'" . day(75) . "\')");
		erp_account_refresh_balance(3); $answers["opened"] = state(3);
		money(3, 40000, 55); $answers["waiting"] = state(3);
		$sum = erp_aging_summary("sales", day(0), 5); $answers["owed"] = array($sum["total_base"], $sum["count"]);
		$answers["put"] = erp_opening_line_allocate(array("opening_txn_id" => 900, "account_txn_id" => (int) db_value("SELECT MAX(id) FROM erp_account_transactions WHERE doc_type = \'collection\'"), "amount" => 40000, "created_by" => 1))["success"];
		$answers["paid"] = state(3); $sum = erp_aging_summary("sales", day(0), 5); $answers["left"] = array($sum["total_base"], $sum["count"]);');

	if ($run === null) {
		return;
	}

	pg_assert_same($run['without'], $run['opened'], 'a line no money covers changes nothing for the invoices');
	pg_assert_same(array(array('GBP' => 40000), array('GBP' => 40000)), array($run['waiting']['aging'], $run['waiting']['screen']), 'the money waits, in Aging and on the invoice screen');
	pg_assert_true($run['waiting']['fee'] < $run['without']['fee'], 'and holds the fee off');
	pg_assert_same(array(true, $run['without']), array($run['put'], $run['paid']), 'put on the line it covers no invoice');
	pg_assert_same(array(40000, 1), array($run['owed'][0] - $run['left'][0], $run['owed'][1] - $run['left'][1]), 'and the summary counts the line until it is paid');
}

// The dashboard's overdue list names the deposit apart from the money that is
// waiting for a document, and so does the API's answer of it.
function test_erp_held_deposit_on_the_dashboard_overdue_list()
{
	$run = erp_held_deposit_test_answers('money(3, 10000, 50); deposit(3, 50000, 75);
		$top = erp_aging_summary("sales", day(0))["top"]; foreach (array(3, 4) as $id) { $answers[$id] = array($top[$id]["total"], $top[$id]["unallocated"], $top[$id]["held_deposit"]); }');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(200000, 10000, 50000), $run[3], 'overdue whole, the deposit in a figure of its own');
	pg_assert_same(array(200000, 0, 0), $run[4], 'an account without one');

	pg_assert_contains("\$account['held_deposit']", pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_dashboard.php'), 'the screen names it');
}

// A part of a deposit set against an order's invoice is that order's money;
// what stays held is not, when a return of the order asks what came in.
function test_erp_held_deposit_is_not_the_money_of_a_return()
{
	$run = erp_held_deposit_test_answers('$moved = function () { return (int) db_value(pg_return_moved_money_sql(9, 30, true)); };
		erp_query("ALTER TABLE erp_invoices ADD COLUMN created_at INTEGER DEFAULT 0");
		eval(' . var_export(pg_test_function_source('pg_return_moved_money_sql'), true) . ');
		$plain = money(3, 40000, 50, array("invoice_id" => 30))["cash_id"]; $id = deposit(3, 50000, 65); erp_held_deposit_set_against($id, 30, 20000);
		erp_query("INSERT INTO erp_invoices (id, account_id, direction, doc_type, parent_invoice_id, currency, grand_total, status, created_at) VALUES (39, 3, \'sales\', \'return\', 30, \'GBP\', 30000, \'issued\', 9999999999)");
		$answers["none"] = $moved(); erp_query("UPDATE erp_settlements SET amount = 25000 WHERE amount = 40000"); $answers["freed"] = $moved();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('none' => 0, 'freed' => 15000), $run, 'only what a return freed of ordinary money');
	pg_assert_contains("pg_schema_has('erp_account_transactions', 'held_deposit')", pg_test_function_source('pg_return_received'));
}

// The dialog that gives a deposit back offers the tills its save takes the
// money from, says so when there is none, and says who reads the description.
function test_erp_held_deposit_dialog_offers_what_the_save_takes()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_receipt.php');
	$dialog = substr($screen, $from = strpos($screen, '<dialog class="dialog" id="deposit_back_modal"'), strpos($screen, '</dialog>', $from) - $from);

	pg_assert_contains('erp_receipt_tills_offered(', $screen);
	pg_assert_contains('erp_receipt_no_till_hint(', $screen);
	pg_assert_contains("lang('The customer or supplier reads this on their statement.')", $dialog);
	pg_assert_contains('aria-describedby="back_description_help"', $dialog);
}

// Every reader of one account's money: its balance, what it owes without the
// deposits, the deposits' part, the same from the list's SQL, and the statement
// of the whole account and of its last days. The two parts are the balance.
const ERP_HELD_DEPOSIT_TEST_RATES = '$settles = true; $euros = array("currency" => "EUR", "cash_account_id" => 2);
	$took = function ($amount, $at, $ago) use ($euros) { return deposit(3, $amount, $ago, array("exchange_rate" => $at) + $euros); };
	$gave = function ($id, $amount, $at, $ago) { $GLOBALS["rate"] = $at; $back = back($id, $amount, array("cash_account_id" => 2, "doc_date" => day($ago))); if ($back["error"] !== "") { throw new Exception($back["error"]); } return $back["cash_id"]; };
	$read = function () { erp_account_refresh_balance(3); $account = db_item("SELECT * FROM erp_accounts WHERE id = 3"); $balance = (int) $account["balance"];
		$owed = erp_credit_owed($account)["owed"]; $answer = array($balance - 200000, $owed - 200000, $balance - $owed);
		$answer[] = ((int) db_value("SELECT " . erp_credit_owed_sql() . " FROM erp_accounts WHERE id = 3") === $owed) ? "" : "the list differs";
		foreach (array("", day(25), day(12), day(3)) as $from) { $statement = erp_held_deposit_statement(erp_account_statement(3, $from), 3, $from); $last = end($statement["rows"]) ?: array("running_balance" => $statement["opening"]);
			if ((($statement["owed"] ?? $statement["closing"]) !== $owed) || ($last["running_balance"] !== $balance) || ($statement["closing"] !== $balance)) { $answer[3] .= " statement from " . $from . ": " . json_encode($statement); } }
		return $answer; };
	';

// A deposit in euros given back at another rate: the difference the ledger
// writes when the euros come to zero is the deposit's own, so nothing of it is
// left once nothing is held (#21504).
function test_erp_held_deposit_given_back_at_another_rate_leaves_nothing()
{
	$nothing = array(0, 0, 0, '');
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_RATES . '
		$id = $took(10000, 45, 30); $answers["held"] = $read(); $gave($id, 10000, 50, 10); $answers["higher"] = $read(); $answers["amounts"] = erp_held_deposit_amounts(3);
		$aging = state(3) === state(4);
		$id = $took(10000, 45, 9); $gave($id, 10000, 41.3377, 8); $answers["lower"] = $read();
		$id = $took(10000, 45.12345, 7); $gave($id, 3333, 50.6789, 6); $answers["part"] = $read(); $gave($id, 6667, 44.4321, 5); $answers["parts"] = $read();
		$answers["aging"] = $aging && (state(3) === state(4)); $answers["squares"] = (int) db_value("SELECT COUNT(*) FROM erp_account_transactions WHERE doc_type LIKE \'fx_square%\'");');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(-450000, 0, -450000, ''), $run['held'], 'held');
	pg_assert_same($nothing, $run['higher'], 'at a higher rate');
	pg_assert_same($nothing, $run['lower'], 'at a lower one');
	pg_assert_same(0, $run['part'][1], 'a part given back changes nothing that is owed');
	pg_assert_same('', $run['part'][3], 'and every reader agrees');
	pg_assert_same($nothing, $run['parts'], 'in two parts at two rates');
	pg_assert_same(array(array(), true, 3), array($run['amounts'], $run['aging'], $run['squares']), 'Aging has none of it');
}

// Deposits beside an invoice of the same amount: each of the two positions has
// its difference when it comes to zero by itself.
function test_erp_held_deposit_shares_an_exchange_difference()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_RATES . '
		$euro = function ($id, $ago, $at) { erp_tx_begin(); erp_query("INSERT INTO erp_invoices (id, account_id, direction, full_number, currency, exchange_rate, issue_date, due_date, grand_total, grand_total_base) VALUES ($id, 3, \'sales\', \'INV-$id\', \'EUR\', $at, \'" . day($ago) . "\', \'" . day($ago) . "\', 10000, " . (10000 * $at) . ")");
			erp_account_post(array("account_id" => 3, "doc_date" => day($ago), "kind" => "invoice", "direction" => "debit", "amount" => 10000, "currency" => "EUR", "exchange_rate" => $at, "amount_base" => 10000 * $at, "doc_type" => "invoice", "doc_id" => $id)); erp_tx_commit(); };
		$one = $took(10000, 45, 30); $two = $took(10000, 40, 29); $gave($one, 10000, 50, 20); $answers["one"] = $read();
		$euro(60, 15, 50); $answers["beside"] = $read(); $answers["amounts"] = erp_held_deposit_amounts(3);
		$gave($two, 10000, 52, 10); $answers["back"] = $read();
		$paid = money(3, 10000, 5, array("exchange_rate" => 53) + $euros); $answers["paid"] = $read();
		$undone = erp_receipt_cancel($paid["cash_id"], "wrong", 1); $answers["undone"] = array($undone["error"], $read());');

	if ($run === null) {
		return;
	}

	// Held 100.00 at 40; the 5.00 a euro of the first one waits for a difference.
	pg_assert_same(array(-350000, 0, -350000, ''), $run['one'], 'one held, one given back');
	// The euros are at zero and both are open: 5000.00 owed, 4000.00 held, and
	// the 500.00 of the first deposit still waits.
	pg_assert_same(array(150000, 500000, -350000, ''), $run['beside'], 'beside an open invoice');
	pg_assert_same(array('EUR' => 10000), $run['amounts']);
	pg_assert_same(array(500000, 500000, 0, ''), $run['back'], 'given back: the rent is owed as it was');
	pg_assert_same(array(0, 0, 0, ''), $run['paid'], 'nothing held, nothing left');
	pg_assert_same(array('', array(500000, 500000, 0, '')), $run['undone'], 'the difference taken back');
}

// A difference that goes when the movement it counted is cancelled.
function test_erp_held_deposit_exchange_difference_undone()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_RATES . '$id = $took(10000, 45, 30); $back = $gave($id, 10000, 50, 10);
		$answers["cancel"] = array(erp_receipt_cancel($back, "wrong", 1)["error"], $read()); $gave($id, 10000, 47, 4); $answers["again"] = $read();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', array(-450000, 0, -450000, '')), $run['cancel'], 'held again at its own rate');
	pg_assert_same(array(0, 0, 0, ''), $run['again'], 'given back once more');
}

// A home currency without decimals: a part left is a whole number of units.
function test_erp_held_deposit_given_back_at_another_rate_in_whole_units()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_RATES . 'erp_query("UPDATE erp_accounts SET currency = \'JPY\'"); $answers["before"] = $read()[1];
		$id = $took(10000, 163.417, 30); $gave($id, 3333, 171.093, 10); $gave($id, 6667, 158.309, 5); $answers["whole"] = $read();', 'JPY');

	if ($run === null) {
		return;
	}

	pg_assert_same(0, $run['whole'][2], 'no yen is left as a deposit');
	pg_assert_same(array($run['before'], ''), array($run['whole'][1], $run['whole'][3]));
}

// The steps of the two positions, on ERP_HELD_DEPOSIT_TEST_RATES. $rent(id,
// amount, rate, ago) is an invoice in euros, $pay money on one of them or on
// none, $written the differences as "doc_type amount day", $old the difference
// as it was written before the two positions were told apart.
const ERP_HELD_DEPOSIT_TEST_POSITIONS = ERP_HELD_DEPOSIT_TEST_RATES . '
	$rent = function ($id, $amount, $at, $ago) { $base = (int) round($amount * $at); erp_tx_begin(); erp_query("INSERT INTO erp_invoices (id, account_id, direction, full_number, currency, exchange_rate, issue_date, due_date, grand_total, grand_total_base) VALUES ($id, 3, \'sales\', \'INV-$id\', \'EUR\', $at, \'" . day($ago) . "\', \'" . day($ago) . "\', $amount, $base)");
		erp_account_post(array("account_id" => 3, "doc_date" => day($ago), "kind" => "invoice", "direction" => "debit", "amount" => $amount, "currency" => "EUR", "exchange_rate" => $at, "amount_base" => $base, "doc_type" => "invoice", "doc_id" => $id)); erp_tx_commit(); };
	$pay = function ($amount, $at, $ago, $invoice = 0) use ($euros) { $paid = money(3, $amount, $ago, array("exchange_rate" => $at, "invoice_id" => $invoice) + $euros); if (empty($paid["success"])) { throw new Exception($paid["error"]); } return $paid["cash_id"]; };
	$must = function ($result) { if (($result["error"] ?? "") !== "") { throw new Exception($result["error"]); } return $result; };
	$free = function ($cash, $invoice) use ($must) { $row = db_item("SELECT s.id FROM erp_settlements s INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id WHERE t.doc_id = $cash AND t.doc_type = \'collection\' AND s.invoice_id = $invoice ORDER BY s.id LIMIT 1"); $must(erp_settlement_remove((int) $row["id"], 1)); };
	$written = function () { return array_map(function ($row) { return $row["doc_type"] . " " . (($row["direction"] === "debit") ? "" : "-") . $row["amount_base"] . " " . $row["doc_date"]; }, db_items("SELECT doc_type, direction, amount_base, doc_date FROM erp_account_transactions WHERE kind = \'fx_diff\' ORDER BY id")); };
	$lines = function () { return erp_fx_square_lines(erp_account_row()); };
	function erp_account_row() { return db_item("SELECT * FROM erp_accounts WHERE id = 3"); }
	$old = function () { $all = erp_fx_square_position(3, "EUR", array(), true); if ($all["amount"] !== 0) { throw new Exception("not at zero"); } erp_tx_begin(); erp_fx_square_write(3, "EUR", $all, $all["last_date"], 1); $GLOBALS["_erp_tx_moves"] = array(); erp_tx_commit(); };
	';

// A deposit and a rent of one amount: 5000.00 is owed for the rent all the
// time, and each writes its own difference on the day it is closed.
function test_erp_held_deposit_beside_an_invoice_of_the_same_amount()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
		$id = $took(10000, 40, 30); $rent(60, 10000, 50, 20); $answers["both"] = array($read(), $written(), $lines());
		$pay(10000, 53, 10, 60); $answers["paid"] = array($read(), $written());
		$gave($id, 10000, 52, 5); $answers["back"] = array($read(), $written(), $lines());
		$id = $took(10000, 40, 4); $rent(61, 10000, 50, 4); $gave($id, 10000, 52, 3); $answers["first"] = $read(); $pay(10000, 53, 2, 61); $answers["last"] = $read();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(100000, 500000, -400000, ''), array(), array('lines' => array(), 'open' => array('EUR'))), $run['both'], 'both open: nothing is written, nothing offered');
	pg_assert_same(array(array(-400000, 0, -400000, ''), array('fx_diff 30000 2026-06-05')), $run['paid'], 'the rent is closed by its own difference');
	pg_assert_same(array(array(0, 0, 0, ''), array('fx_diff 30000 2026-06-05', 'fx_square_held -120000 2026-06-10'), array('lines' => array(), 'open' => array())), $run['back'], 'and the deposit by its own');
	pg_assert_same(array(500000, 500000, 0, ''), $run['first'], 'the deposit back first: the rent is owed as invoiced');
	pg_assert_same(array(0, 0, 0, ''), $run['last']);
}

// Money no invoice is given closes the ordinary position by its own row.
function test_erp_held_deposit_ordinary_position_closes_beside_a_deposit()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
		$took(30000, 40, 30); $took(2500, 44, 29); $rent(60, 10000, 50, 20); $paid = $pay(10000, 53, 10); $answers["paid"] = array($read(), $written(), $lines());
		$must(erp_settlement_allocate(array("invoice_id" => 60, "account_txn_id" => (int) db_value("SELECT id FROM erp_account_transactions WHERE doc_type = \'collection\' AND doc_id = $paid"), "amount" => 10000))); $answers["allocated"] = array($read(), $written());
		$must(erp_receipt_cancel($paid, "wrong", 1)); $answers["cancelled"] = array($read(), $written());');

	if ($run === null) {
		return;
	}

	$held = -1310000;
	pg_assert_same(array(array($held, 0, $held, ''), array('fx_square_own 30000 2026-06-05'), array('lines' => array(), 'open' => array('EUR'))), $run['paid']);
	pg_assert_same(array(array($held, 0, $held, ''), array('fx_square_own 30000 2026-06-05')), $run['allocated'], 'not written a second time for the invoice');
	pg_assert_same(array(array($held + 500000, 500000, $held, ''), array('fx_square_own 30000 2026-06-05', 'cancel -30000 2026-06-15')), $run['cancelled'], 'gone with the money');
}

// A part a document took stands with the ordinary money at the rate the
// deposit was taken at, larger or smaller than the invoice; taken off again it
// is held as before.
function test_erp_held_deposit_part_taken_moves_at_the_deposits_rate()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
		$id = $took(10000, 40, 30); $rent(60, 7000, 50, 20); $gave($id, 3000, 45, 12); $answers["given"] = $read();
		$must(erp_held_deposit_set_against($id, 60, 7000)); $answers["set"] = array($read(), $written());
		$free($id, 60); $answers["freed"] = $read();
		$gave($id, 7000, 50, 0); $answers["back"] = $read();
		$small = $took(2000, 40, 0); $must(erp_held_deposit_set_against($small, 60, 2000)); $answers["small"] = $read(); $pay(5000, 53, 0, 60); $answers["closed"] = $read();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(85000, 350000, -265000, ''), $run['given'], '70.00 at 40 and the 5.00 a euro of the part back');
	pg_assert_same(array(0, 0, 0, ''), $run['set'][0], 'the invoice has its difference, the deposit its own');
	pg_assert_same(array('fx_diff -70000 2026-06-15', 'fx_square_held -15000 2026-06-15'), $run['set'][1]);
	pg_assert_same(array(70000, 350000, -280000, ''), $run['freed'], '70.00 held again at 40');
	pg_assert_same(array(350000, 350000, 0, ''), $run['back']);
	pg_assert_same(array(270000, 270000, 0, ''), $run['small'], '20.00 of it at 40');
	pg_assert_same(array(0, 0, 0, ''), $run['closed']);
}

// The ordinary position closed by a part a document took loses its difference
// when that part is taken off, in an open period and in a closed one.
function test_erp_held_deposit_part_taken_off_opens_the_ordinary_position()
{
	foreach (array('', '2026-06-15') as $locked) {
		$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
			$id = $took(10000, 40, 30); $rent(60, 10000, 50, 20); $pay(3000, 45, 12); $must(erp_held_deposit_set_against($id, 60, 7000));
			$answers["zero"] = array($read(), $written()); $GLOBALS["locked"] = "' . $locked . '"; $free($id, 60); $answers["freed"] = array($read()[1], $read()[2], $written()); $GLOBALS["locked"] = "";
			$must(erp_held_deposit_set_against($id, 60, 7000)); $answers["again"] = $read();');

		if ($run === null) {
			return;
		}

		$day = ($locked === '') ? '2026-06-15' : '2026-06-16';
		pg_assert_same(array(array(-120000, 0, -120000, ''), array('fx_square_own -85000 2026-06-15')), $run['zero'], 'at zero with money no invoice has');
		pg_assert_same(array(365000, -400000, array('fx_square_own -85000 2026-06-15', 'cancel 85000 ' . $day)), $run['freed'], 'open again');
		pg_assert_same(array(-120000, 0, -120000), array_slice($run['again'], 0, 3));
	}
}

// Taken in two parts, given back in two, a rent open beside them.
function test_erp_held_deposit_taken_and_given_back_in_two_parts()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
		$rent(60, 10000, 50, 31); $one = $took(4000, 40, 30); $two = $took(6000, 42, 28); $answers["held"] = $read();
		$gave($one, 4000, 51, 20); $answers["one"] = array($read(), $written()); $gave($two, 6000, 39, 10); $answers["two"] = array($read(), $written());
		$id = $took(10000, 40, 9); $rent(61, 5000, 50, 9); $must(erp_held_deposit_set_against($id, 61, 5000)); $gave($id, 2000, 44, 8); $answers["part"] = $read();
		$must(erp_receipt_cancel($gave($id, 3000, 46, 7), "wrong", 1)); $answers["undone"] = $read(); $gave($id, 3000, 47, 6); $answers["all"] = $read();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(88000, 500000, -412000, ''), $run['held']);
	pg_assert_same(array(array(292000, 500000, -208000, ''), array()), $run['one'], 'one part still held: the deposits are not at zero');
	pg_assert_same(array(array(500000, 500000, 0, ''), array('fx_square_held -26000 2026-06-05')), $run['two'], 'both back: 440.00 of the first, 180.00 the other way of the second');
	pg_assert_same(array(500000 - 112000, 500000, -112000, ''), $run['part'], '30.00 at 40 and 4.00 a euro of the 20.00 back');
	pg_assert_same(array($run['part'], array(500000, 500000, 0, '')), array($run['undone'], $run['all']));
}

// One movement cannot stand in both: marked, it leaves the difference that
// counted it, and the rent it had closed is owed again.
function test_erp_held_deposit_mark_moves_a_movement_to_the_other_position()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
		$rent(60, 10000, 50, 30); $id = $pay(10000, 40, 20); $answers["paid"] = array($read(), $written());
		$must(erp_held_deposit_mark($id, true)); $answers["marked"] = array($read(), $written());
		$must(erp_held_deposit_mark($id, false)); $answers["unmarked"] = array($read(), $written());');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(0, 0, 0, ''), array('fx_square -100000 2026-05-26')), $run['paid']);
	pg_assert_same(array(array(100000, 500000, -400000, ''), array('fx_square -100000 2026-05-26', 'cancel 100000 2026-05-26')), $run['marked']);
	pg_assert_same(array(array(0, 0, 0, ''), array('fx_square -100000 2026-05-26', 'cancel 100000 2026-05-26', 'fx_square -100000 2026-05-26')), $run['unmarked']);
}

// A difference from before: never by itself. The card names it, and the next
// movement of the account or the card's button takes it back by a row of its
// own; the old row stays as it is.
function test_erp_held_deposit_old_difference_is_taken_back()
{
	$start = ERP_HELD_DEPOSIT_TEST_POSITIONS . '$settles = false; $id = $took(10000, 40, 30); $rent(60, 10000, 50, 20); $old(); $settles = true;';
	$run = erp_held_deposit_test_answers($start . '
		$answers["old"] = array($read(), $written(), $lines()); $answers["text"] = erp_fx_square_line_text($lines()["lines"][0]) . " " . erp_fx_square_line_day($lines()["lines"][0]);
		$row = db_item("SELECT * FROM erp_account_transactions WHERE doc_type = \'fx_square\'");
		$post = erp_fx_square_post(3, 1, "EUR"); $answers["post"] = array($post["success"], $post["amount"], $post["taken_back"], $read(), $written(), $lines()["lines"]);
		$answers["same"] = ($row === db_item("SELECT * FROM erp_account_transactions WHERE doc_type = \'fx_square\'")); $answers["twice"] = erp_fx_square_post(3, 1, "EUR")["success"];');

	if ($run === null) {
		return;
	}

	$line = array('currency' => 'EUR', 'type' => 'mixed', 'base' => -100000, 'last_date' => '2026-05-26', 'date' => '2026-05-26');
	pg_assert_same(array(array(0, 400000, -400000, ''), array('fx_square -100000 2026-05-26'), array('lines' => array($line), 'open' => array())), $run['old'], 'read as it stands');
	pg_assert_contains('2026-05-26', $run['text']);
	pg_assert_same(array(true, 0, 100000, array(100000, 500000, -400000, ''), array('fx_square -100000 2026-05-26', 'cancel 100000 2026-05-26'), array()), $run['post']);
	pg_assert_same(array(true, false), array($run['same'], $run['twice']));

	foreach (array(
		'home money' => array('money(3, 5000, 5);', array(95000, 495000, -400000, ''), ''),
		'a closed period' => array('$GLOBALS["locked"] = "2026-06-01"; money(3, 5000, 5);', array(95000, 495000, -400000, ''), '2026-06-02'),
		'the rent paid' => array('$pay(10000, 53, 5, 60);', array(-400000, 0, -400000, ''), ''),
		'the deposit given back' => array('$gave($id, 10000, 52, 5);', array(500000, 500000, 0, ''), ''),
		'the deposit set against the rent' => array('$must(erp_held_deposit_set_against($id, 60, 10000));', array(0, 0, 0, ''), null),
		'the rent cancelled' => array('erp_tx_begin(); erp_account_post(array("account_id" => 3, "doc_date" => day(5), "kind" => "adjustment", "direction" => "credit", "amount" => 10000, "currency" => "EUR", "exchange_rate" => 50, "amount_base" => 500000, "doc_type" => "cancel", "doc_id" => 60)); $must(erp_tx_commit() ? array() : array("error" => "commit"));', array(-400000, 0, -400000, ''), '2026-06-10'),
	) as $what => $case) {
		$run = erp_held_deposit_test_answers($start . $case[0] . ' $answers = array($read(), $written(), $lines()["lines"]);');
		pg_assert_same($case[1], $run[0], $what);
		pg_assert_same(array(), $run[2], $what . ': nothing is left to take back');

		if ($case[2] === null) {
			pg_assert_same(array('fx_square -100000 2026-05-26'), $run[1], 'both closed together: the old row says all of it');
		} else {
			pg_assert_same(array('fx_square -100000 2026-05-26', true), array($run[1][0], in_array('cancel 100000 ' . ($case[2] ?: '2026-05-26'), $run[1], true)), $what . ': a row of its own');
		}
	}
}

// Whatever the order of the steps, a position at zero carries nothing at home,
// every reader agrees, and in a home currency account without a foreign
// movement nothing is asked for a currency.
function test_erp_held_deposit_positions_in_any_order()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
		$next = 7; $draw = function ($under) use (&$next) { $next = ($next * 1103 + 12345) % 65537; return $next % $under; }; $wrong = array(); $steps = array(); $ended = 0; $refused = 0;
		$deposits = $rents = $gives = $pays = array(); $number = 100;
		for ($step = 0; $step < 160; $step++) {
			$at = 40 + $draw(1500) / 100; $amount = 1000 * (1 + $draw(4)); $kind = $draw(9); $ago = max(0, 60 - (int) ($step / 3));
			try {
				if ($kind === 0) { $deposits[] = $took($amount, $at, $ago); }
				elseif ($kind === 1) { $rent(++$number, $amount, $at, $ago); $rents[] = $number; }
				elseif (($kind === 2) && $deposits) { $gives[] = $gave($deposits[$draw(count($deposits))], $amount, $at, $ago); }
				elseif (($kind === 3) && $deposits && $rents) { $must(erp_held_deposit_set_against($deposits[$draw(count($deposits))], $rents[$draw(count($rents))], $amount)); }
				elseif (($kind === 4) && $rents) { $pays[] = $pay($amount, $at, $ago, $rents[$draw(count($rents))]); }
				elseif (($kind === 5) && $gives) { $must(erp_receipt_cancel(array_splice($gives, $draw(count($gives)), 1)[0], "wrong", 1)); }
				elseif (($kind === 6) && $pays) { $must(erp_receipt_cancel(array_splice($pays, $draw(count($pays)), 1)[0], "wrong", 1)); }
				elseif ($kind === 7) { $sum = erp_fx_positions(3, "EUR", true)["own"]["amount"]; if ($sum > 0) { $pays[] = $pay($sum, $at, $ago); } }
				elseif ($kind === 8) { foreach (erp_held_deposit_rows(array(3)) as $row) { $gives[] = $gave($row["cash_id"], $row["left"], $at, $ago); } }
			} catch (Exception $e) { $refused++; $depth = 0; if ($pdo->inTransaction()) { $pdo->rollBack(); } $GLOBALS["_erp_tx_moves"] = $GLOBALS["_erp_tx_withdrawn"] = $GLOBALS["_erp_tx_taken"] = array(); }
			$is = $read(); $two = erp_fx_positions(3, "EUR", true); $found = "";
			foreach (array("own" => 1, "held" => 2) as $which => $part) { if (($two[$which] !== null) && ($two[$which]["amount"] === 0)) { $ended++; if (($two[$which]["base"] !== 0) || ($is[$part] !== 0)) { $found .= " " . $which . " " . $two[$which]["base"]; } } }
			if (($found !== "") || ($is[3] !== "") || $lines()["lines"]) { $wrong[] = "step $step, kind $kind:" . $found . substr($is[3], 0, 200); break; }
		}
		$answers = array($wrong, $ended > 40, $refused < 120);
		$asked = array(); money(4, 1000, 3); $answers[] = count(array_filter($asked, function ($sql) { return strpos($sql, "LEFT JOIN erp_account_transactions d ON") !== false; }));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(), true, true, 0), $run);
}

// The deposits read once give the figures of the SQL that asked for each of
// them, on every day: deposits in two currencies and in home money, given back
// in parts at other rates, set against an invoice with tax withheld, beside a
// return and a cancelled give-back, for one account, for a list and for the
// statement's days.
function test_erp_held_deposit_read_once_gives_the_same_figures()
{
	foreach (array('GBP', 'JPY') as $base) {
		$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . 'require $pg_dir . "/../tests/helpers/held_deposit_old_sql.php";
			$pdo->exec("INSERT INTO erp_cash_accounts (id, name, currency) VALUES (3, \'Dollars\', \'USD\')"); $pdo->exec("UPDATE erp_cash_accounts SET currency = \'" . BASE_CURRENCY_CODE . "\' WHERE id = 1"); $pdo->exec("UPDATE erp_accounts SET currency = \'" . BASE_CURRENCY_CODE . "\'");
			$wrong = array(); $seen = 0; $parts = 0;
			$same = function ($step) use (&$wrong, &$seen, &$parts) {
				foreach (array(3, 4) as $account) { foreach (array("", day(55), day(33), day(27), day(19), day(14), day(9), day(4), day(0)) as $day) {
					foreach (array("", "EUR", "USD", BASE_CURRENCY_CODE) as $currency) {
						$old = (int) db_value("SELECT " . old_held_position_sql((string) $account, $currency, $day)); $new = erp_held_deposit_position($account, $currency, $day); $seen += ($old !== 0) ? 1 : 0;
						if ($old !== $new) { $wrong[] = "$step, account $account, $currency on $day: $old, now $new"; } }
					foreach (array("sales", "purchase") as $side) { $old = array_map("intval", array_column(db_items("SELECT t.amount - " . erp_held_deposit_free_sql("t", $day) . " - " . old_held_given_sql("t", $day) . " AS left_now FROM erp_account_transactions t WHERE t.account_id = $account AND t.held_deposit = 1
							AND t.doc_type = \'" . (($side === "sales") ? "collection" : "payment") . "\'" . (($day !== "") ? " AND t.doc_date <= \'$day\'" : "") . " AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions c WHERE c.doc_type = \'cancel\' AND c.doc_id = t.doc_id" . (($day !== "") ? " AND c.doc_date <= \'$day\'" : "") . ") ORDER BY t.doc_date, t.id"), "left_now"));
						$old = array_values(array_filter($old, function ($left) { return $left > 0; })); $new = array(); foreach (erp_held_deposit_rows(array(3, 4), $side, $day) as $row) { if ($row["account_id"] === $account) { $new[] = $row["left"]; } }
						if ($old !== $new) { $wrong[] = "$step, held on $day: " . json_encode(array($old, $new)); } } } }
				$list = db_items("SELECT id, " . erp_held_deposit_position_sql("erp_accounts.id") . " AS now, " . old_held_position_sql("erp_accounts.id") . " AS old FROM erp_accounts ORDER BY id");
				foreach ($list as $row) { if ((int) $row["now"] !== (int) $row["old"]) { $wrong[] = "$step, list: " . json_encode($row); } }
				$parts += count(erp_held_deposit_differences_by_account());
			};
			$dollars = array("currency" => "USD", "cash_account_id" => 3); $home = array("currency" => BASE_CURRENCY_CODE, "exchange_rate" => 1);
			$one = $took(10000, 163.417, 58); $two = $took(7000, 41.33337, 50); $three = deposit(3, 9000, 45, array("exchange_rate" => 31.7717) + $dollars); $four = deposit(3, 25000, 44, $home); $same("taken");
			$gave($one, 3333, 171.093, 36); $same("a part"); $gave($two, 7000, 39.1, 35); $same("a whole one");
			// 100.00 less 20.00 of tax withheld, and 15.00 of it returned.
			$rent(60, 8000, 160.2, 34); erp_tx_begin(); erp_account_post(array("account_id" => 3, "doc_date" => day(30), "kind" => "return", "direction" => "credit", "amount" => 1500, "currency" => "EUR", "exchange_rate" => 160.2, "amount_base" => 240300, "doc_type" => "return", "doc_id" => 61)); erp_tx_commit(); $same("a return");
			$must(erp_held_deposit_set_against($one, 60, 2000)); $same("set against"); $gave($one, 4667, 158.309, 20); $same("all of it"); 
			$GLOBALS["rate"] = 29.123; $back = back($three, 4000, array("cash_account_id" => 3, "doc_date" => day(18))); $rest = back($three, 5000, array("cash_account_id" => 3, "doc_date" => day(15))); $same("dollars");
			$must(erp_receipt_cancel($rest["cash_id"], "wrong", 1)); $same("one cancelled"); $free($one, 60); $same("taken off again"); $GLOBALS["rate"] = 0; back($four, 10000, array("doc_date" => day(8))); $same("home money");
			$settles = false; $pay(4500, 162, 2); $old(); $same("an old difference");
			$answers = array($wrong, $seen > 100, $parts > 5);', $base);

		if ($run === null) {
			return;
		}

		pg_assert_same(array(array(), true, true), $run, $base);
	}
}

// Whatever the number of deposits, their figure asks the same few questions.
function test_erp_held_deposit_read_once_however_many()
{
	$run = erp_held_deposit_test_answers(ERP_HELD_DEPOSIT_TEST_POSITIONS . '
		$count = function ($what) { $GLOBALS["asked"] = array(); $what(); return count($GLOBALS["asked"]); };
		$readings = function () use ($count) { return array($count(function () { erp_held_deposit_position(3); }), $count(function () { erp_held_deposit_position_sql("erp_accounts.id"); }), $count(function () { erp_held_deposit_statement(erp_account_statement(3), 3); })); };
		$gave($took(1000, 40, 50), 1000, 41, 49); $answers[] = $readings();
		for ($n = 0; $n < 12; $n++) { $gave($took(1000, 40, 40 - $n), 1000, 42 + $n, 40 - $n); } $answers[] = $readings();');

	if ($run === null) {
		return;
	}

	pg_assert_same($run[0], $run[1]);
}
