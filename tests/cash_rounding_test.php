<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests cash rounding: every currency of the list up and down
 * (includes/fn/cash_rounding.php) and in the till's script, and the entries a
 * rounded receipt, split payment and refund leave (includes/erp/cash_rounding.php),
 * written by the ERP's own receipt, settlement and cancel on an SQLite copy of
 * its tables in a PHP process of its own.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');

// currency, country, amount => cash
function cash_rounding_test_cases()
{
	$five = array(25780 => 25780, 25781 => 25780, 25782 => 25780, 25783 => 25785, 25784 => 25785, 25785 => 25785, 25786 => 25785, 25787 => 25785, 25788 => 25790, 25789 => 25790, 2 => 2, 3 => 5);
	$cases = array(
		array('CHF', 'CH', array(25780 => 25780, 25784 => 25780, 25785 => 25785, 25789 => 25785, 2599 => 2595, 4 => 4)),
		array('CHF', 'TR', array(25784 => 25780)),
		array('CAD', 'CA', $five),
		array('AUD', 'AU', $five),
		array('NZD', 'NZ', array(25784 => 25780, 25785 => 25780, 25786 => 25790, 25790 => 25790)),
		array('DKK', 'DK', array(25724 => 25700, 25725 => 25750, 25774 => 25750, 25775 => 25800)),
		array('SEK', 'SE', array(25749 => 25700, 25750 => 25800, 49 => 49, 50 => 100)),
		array('NOK', 'NO', array(25749 => 25700, 25750 => 25800)),
		array('CZK', 'CZ', array(25749 => 25700, 25750 => 25800)),
		array('HUF', 'HU', array(100249 => 100000, 100250 => 100500, 100749 => 100500, 100750 => 101000)),
		array('ILS', 'IL', array(25784 => 25780, 25785 => 25790)),
		array('TRY', 'TR', array(25784 => 25784, 1 => 1)),
		array('USD', 'US', array(25784 => 25784)),
		array('JPY', 'JP', array(25700 => 25700)),
	);

	foreach (array('BE', 'EE', 'FI', 'IE', 'IT', 'LT', 'NL', 'SK') as $country) {
		$cases[] = array('EUR', $country, $five);
	}

	foreach (array('DE', 'FR', 'AT', 'ES', '') as $country) {
		$cases[] = array('EUR', $country, array(25784 => 25784));
	}

	return $cases;
}

function test_cash_rounding_every_currency_up_and_down()
{
	foreach (cash_rounding_test_cases() as $case) {
		foreach ($case[2] as $amount => $cash) {
			pg_assert_same($cash, pg_cash_rounding_apply($amount, pg_cash_rounding_rule($case[0], $case[1])), $case[0] . ' ' . $case[1] . ' ' . $amount);
		}
	}

	foreach (array(array('CHF', 25784, 25785), array('CHF', 25780, 25780), array('NZD', 25785, 25790), array('NZD', 25784, 25780), array('SEK', 25749, 25700)) as $refund) {
		pg_assert_same($refund[2], pg_cash_rounding_apply($refund[1], pg_cash_rounding_rule($refund[0]), true), 'given back, ' . $refund[0] . ' ' . $refund[1]);
	}

	pg_assert_same(-5, pg_cash_rounding_apply(-5, pg_cash_rounding_rule('CHF')), 'only money that is asked is rounded');
}

// Each line of the list names where it was read and the day.
function test_cash_rounding_every_rule_has_its_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');

	foreach (array_merge(array_diff(array_keys(pg_cash_rounding_rules()), array('EUR')), array_keys(pg_cash_rounding_rules()['EUR'])) as $code) {
		pg_assert_same(1, preg_match("~//[^\n]*(?:\n\s*//[^\n]*)?20\d\d-\d\d-\d\d[^\n]*\n(?:\s*//[^\n]*\n)*\s*'" . $code . "' => array\(\d~", $source), $code);
	}
}

function test_cash_rounding_the_tills_script_agrees()
{
	$node = function_exists('exec') ? trim((string) @exec('command -v node 2>/dev/null')) : '';

	if ($node === '') {
		return;
	}

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');
	pg_assert_same(1, preg_match('/    function cashOf\(cents\) \{.*?\n    \}\n/s', $script, $found), 'the script has cashOf()');
	$asked = array();

	foreach (cash_rounding_test_cases() as $case) {
		foreach ($case[2] as $amount => $cash) {
			$asked[] = array(pg_cash_rounding_rule($case[0], $case[1]), $amount, $cash);
		}
	}

	$file = tempnam(sys_get_temp_dir(), 'pgcash');
	file_put_contents($file, 'var cfg = {};' . $found[0] . 'console.log(JSON.stringify(' . json_encode($asked) . '.filter(function (c) { cfg.rounding = c[0]; return cashOf(c[1]) !== c[2]; })));');
	pg_assert_same('[]', trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file))), 'every case as the server has it');
	unlink($file);
}

// Runs $steps against invoice 5 of account 3 and hands back the books.
function cash_rounding_test_run($currency, $total, $steps, $country = '', $extra = array())
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$currency = ' . var_export($currency, true) . '; $total = ' . (int) $total . '; $country = ' . var_export($country, true)
		. '; $extra = ' . var_export($extra + array('base' => $currency, 'rate' => 1, 'switch' => ''), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', $extra['base']);
define('BASE_CURRENCY_SYMBOL', '¤');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_CURRENCIES', 'CHF');
// PHP 8.4 gives SQLite a class of its own, and 8.5 warns of the old method.
$driver = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$add_function = ($driver === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo = new $driver('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
foreach (array('IF' => function ($a, $b, $c) { return $a ? $b : $c; }, 'GREATEST' => function ($a, $b) { return max($a, $b); }) as $name => $does) { $pdo->$add_function($name, $does); }
$pdo->$add_function('DATE_FORMAT', function ($day, $format) { return substr((string) $day, 0, 7); });
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title, tax_number DEFAULT '', balance INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_cash_accounts (id INTEGER PRIMARY KEY, name, currency, is_active DEFAULT 1, kind DEFAULT 'cash', balance INTEGER DEFAULT 0, opening_balance INTEGER DEFAULT 0, updated_at)");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, cash_account_id INTEGER, doc_date, direction, amount INTEGER, currency, exchange_rate, exchange_rate_date, exchange_rate_source, amount_base INTEGER, account_id INTEGER, doc_type, doc_id INTEGER, payment_method, transfer_pair_id, description, created_by, created_at, order_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, doc_date, kind, direction, amount INTEGER, currency, exchange_rate, exchange_rate_date, exchange_rate_source, amount_base INTEGER, doc_type, doc_id INTEGER, description, created_by, created_at, held_deposit INTEGER NOT NULL DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INTEGER, opening_txn_id INTEGER NOT NULL DEFAULT 0, account_txn_id INTEGER, account_id INTEGER, doc_date, amount INTEGER, amount_base INTEGER, created_by, created_at, UNIQUE (invoice_id, account_txn_id))");
$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER, line_no INTEGER)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, direction DEFAULT 'sales', doc_type DEFAULT 'invoice', full_number, currency, exchange_rate, exchange_rate_date DEFAULT '', exchange_rate_source DEFAULT '', issue_date, payment_date DEFAULT '', grand_total INTEGER, grand_total_base INTEGER, paid_total INTEGER DEFAULT 0, status DEFAULT 'issued', order_id INTEGER DEFAULT 0, parent_invoice_id INTEGER DEFAULT 0, is_internet_sale DEFAULT 0, updated_at)");
$pdo->exec("CREATE TABLE currencies (id INTEGER PRIMARY KEY, name, code, symbol, base DEFAULT 0, exchange_rate)");
$pdo->exec("INSERT INTO currencies (name, code) VALUES ('Franc', 'CHF'), ('Lira', 'TRY')");
$pdo->exec("INSERT INTO erp_accounts (id, title) VALUES (3, 'Buyer')");
$pdo->exec("INSERT INTO erp_cash_accounts (id, name, currency) VALUES (1, 'Till', '" . $currency . "'), (2, 'Card', '" . $currency . "')");
$booked = (int) round($total * $extra['rate']);
$pdo->exec("INSERT INTO erp_invoices (id, account_id, full_number, currency, exchange_rate, issue_date, grand_total, grand_total_base) VALUES (5, 3, 'INV-5', '" . $currency . "', '" . $extra['rate'] . "', '2026-01-05', $total, $booked)");
$pdo->exec("INSERT INTO erp_account_transactions (account_id, doc_date, kind, direction, amount, currency, exchange_rate, amount_base, doc_type, doc_id) VALUES (3, '2026-01-05', 'invoice', 'debit', $total, '$currency', '" . $extra['rate'] . "', $booked, 'invoice', 5)");
function sql($sql) { return preg_replace('/ FOR UPDATE| (FORCE|USE) INDEX ?\([^)]*\)/', '', $sql); }
function db_items($sql) { return $GLOBALS['pdo']->query(sql($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $row = db_items($sql); return $row ? $row[0] : null; }
function db_value($sql) { $value = $GLOBALS['pdo']->query(sql($sql))->fetchColumn(); return ($value === false) ? '' : $value; }
function erp_query($sql)
{
	if (preg_match('/^INSERT INTO (\w+) SET(.*?)$/s', $sql, $m)) {
		preg_match_all("/(\w+) = '((?:[^']|'')*)'/", $m[2], $set);
		$sql = 'INSERT INTO ' . $m[1] . ' (' . implode(',', $set[1]) . ") VALUES ('" . implode("','", $set[2]) . "')";
	}
	return $GLOBALS['pdo']->exec(sql($sql));
}
function mysqli_last() { return (int) $GLOBALS['pdo']->lastInsertId(); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { if (!is_array($text)) { return (string) $text; } $out = $text['string']; foreach ((array) ($text['vars'] ?? array()) as $i => $v) { $out = str_replace('{var:' . ($i + 1) . '}', $v, $out); } return $out; }
function pg_log_lang($text) { return lang($text); }
function pg_staff_lang(callable $build) { return $build(); }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function prepare_form_data_for_output($value, $type = '') { return (string) $value; }
function pg_schema_has($table, $column = '') { return true; }
function pg_config_text($name) { return ($name === 'cash_rounding') ? $GLOBALS['extra']['switch'] : ''; }
function pg_erp_store_country() { return $GLOBALS['country']; }
function pg_base_move_erp_carried($code) { return false; }
function erp_lock_refusal($date) { return ''; }
function erp_locked($date) { return false; }
function erp_db_error() { return ''; }
function erp_tx_begin() { return $GLOBALS['pdo']->beginTransaction(); }
function erp_tx_commit() { return $GLOBALS['pdo']->commit(); }
function erp_tx_rollback() { return $GLOBALS['pdo']->rollBack(); }
function erp_lock_rows($table, array $ids) { return true; }
function erp_overdue_column_exists($table, $column) { return true; }
function erp_event_receipt($id, $event, $invoice = 0) {}
function erp_event_invoice($id, $event) {}
function erp_store_credit_ready() { return false; }
function erp_account_refresh_balance($id) { return erp_query("UPDATE erp_accounts SET balance = (SELECT COALESCE(SUM(IF(direction = 'debit', amount_base, -amount_base)), 0) FROM erp_account_transactions WHERE account_id = " . (int) $id . ") WHERE id = " . (int) $id) !== false; }
function erp_account_post($m)
{
	$base = $m['amount_base'] ?? (($m['currency'] === BASE_CURRENCY_CODE) ? $m['amount'] : erp_to_base($m['amount'], $m['exchange_rate']));
	erp_query("INSERT INTO erp_account_transactions (account_id, doc_date, kind, direction, amount, currency, exchange_rate, exchange_rate_date, exchange_rate_source, amount_base, doc_type, doc_id, description) VALUES ('" . implode("','", array($m['account_id'], $m['doc_date'], $m['kind'], $m['direction'], $m['amount'], $m['currency'], $m['exchange_rate'], $m['exchange_rate_date'] ?? '', $m['exchange_rate_source'] ?? '', $base, $m['doc_type'], $m['doc_id'], escape($m['description'] ?? ''))) . "')");
	return mysqli_last();
}
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';
require $pg_dir . '/includes/erp/remainder.php';
require $pg_dir . '/includes/erp/cash_rounding.php';
require_once $pg_dir . '/includes/erp/held_deposit.php';
// The two readers of the returns need more of the shop than this has.
function erp_invoice_returned_total($id) { return 0; }
foreach (array('settlement', 'cash') as $file) {
	$code = preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/' . $file . '.php'));
	eval(str_replace(array('mysqli_insert_id(db::$con)', 'function erp_store_credit_catch_up(', 'function erp_store_credit_withdraw_difference('),
		array('mysqli_last()', 'function erp_store_credit_catch_up_not_here(', 'function erp_store_credit_withdraw_difference_not_here('), $code));
}
function erp_store_credit_catch_up($order, $invoice, $by = 0) { return true; }
function erp_store_credit_withdraw_difference($ledger, $by, $left) { return true; }
function receipt($amount, $more = array())
{
	return erp_post_receipt($more + array('account_id' => 3, 'cash_account_id' => 1, 'amount' => $amount, 'currency' => $GLOBALS['currency'], 'exchange_rate' => $GLOBALS['extra']['rate'], 'payment_method' => 'cash', 'invoice_id' => 5));
}
function books()
{
	$invoice = db_item("SELECT paid_total, status FROM erp_invoices WHERE id = 5");
	return array(
		'till' => (int) db_value("SELECT COALESCE(SUM(IF(direction = 'in', amount, -amount)), 0) FROM erp_cash_transactions WHERE cash_account_id = 1"),
		'account' => (int) db_value("SELECT COALESCE(SUM(IF(direction = 'debit', amount, -amount)), 0) FROM erp_account_transactions"),
		'account_base' => (int) db_value("SELECT COALESCE(SUM(IF(direction = 'debit', amount_base, -amount_base)), 0) FROM erp_account_transactions"),
		'paid' => (int) $invoice['paid_total'], 'status' => $invoice['status'],
		'profit' => (int) array_sum(array_column(erp_cash_rounding_by_month('2026-01-01', '2999-12-31'), 'amount')),
		'waiting' => array_sum(array_map(function ($row) { return erp_txn_unallocated((int) $row['id']); }, db_items("SELECT id FROM erp_account_transactions WHERE doc_type IN ('collection', 'payment')"))),
	);
}
$answers = array();

PHP
		. $steps . "\n\$answers['books'] = books();\necho json_encode(\$answers);\n");
}

// The till holds what was handed over, the invoice is paid in full and the
// account owes nothing, whichever way the cash was rounded.
function test_cash_rounding_settles_the_invoice_to_zero()
{
	foreach (array(array('CHF', 'CH', 25784, 25780), array('SEK', 'SE', 25749, 25700), array('SEK', 'SE', 25750, 25800), array('EUR', 'BE', 25784, 25785),
		array('EUR', 'BE', 25786, 25785), array('NZD', 'NZ', 25786, 25790), array('HUF', 'HU', 100250, 100500), array('EUR', 'DE', 25784, 25784), array('TRY', 'TR', 25784, 25784)) as $case) {
		list($currency, $country, $total, $cash) = $case;
		$run = cash_rounding_test_run($currency, $total, '$answers["ok"] = receipt(pg_cash_rounding($total, $currency));', $country);

		if ($run === null) {
			return;
		}

		pg_assert_true(!empty($run['ok']['success']), $currency . ' recorded ' . json_encode($run));
		pg_assert_same(array('till' => $cash, 'account' => 0, 'account_base' => 0, 'paid' => $total, 'status' => 'paid', 'profit' => $cash - $total, 'waiting' => 0),
			$run['books'] ?? null, $currency . ' ' . $country . ' ' . $total);
	}
}

// Card and transfer stay exact, a figure the rule does not give is a part
// payment, and the switch puts the shop back to exact cash.
function test_cash_rounding_only_cash_and_only_the_rules_figure()
{
	foreach (array(array('receipt(25780, array("payment_method" => "card"));', ''), array('receipt(25775);', ''), array('receipt(25780);', 'off')) as $case) {
		$run = cash_rounding_test_run('CHF', 25784, $case[0], 'CH', array('switch' => $case[1]));

		if ($run === null) {
			return;
		}

		pg_assert_same('partially_paid', $run['books']['status'] ?? $run, $case[0] . $case[1]);
		pg_assert_same(0, $run['books']['profit'] ?? null, $case[0] . $case[1]);
	}
}

// Of a split payment only the cash part is rounded, whichever comes first.
function test_cash_rounding_split_payment()
{
	$cash = 'receipt(pg_cash_rounding(15784, $currency), array("rounded_from" => 15784));';
	$card = 'receipt(10000, array("payment_method" => "card", "cash_account_id" => 2));';

	foreach (array(array('CHF', 'CH', 15780), array('EUR', 'BE', 15785)) as $case) {
		foreach (array($cash . $card, $card . $cash) as $steps) {
			$run = cash_rounding_test_run($case[0], 25784, $steps, $case[1]);

			if ($run === null) {
				return;
			}

			pg_assert_same(array('till' => $case[2], 'account' => 0, 'account_base' => 0, 'paid' => 25784, 'status' => 'paid', 'profit' => $case[2] - 15784, 'waiting' => 0),
				$run['books'] ?? $run, $case[0] . ' ' . $steps);
		}
	}
}

// A refund in cash is rounded by itself, and what the order has had back is
// the whole amount.
function test_cash_rounding_refund()
{
	foreach (array(array('CHF', 'CH', 25785, -5, 5), array('EUR', 'BE', 25785, 0, 0), array('EUR', 'DE', 25784, 0, 0)) as $case) {
		$run = cash_rounding_test_run($case[0], 25784, 'receipt(pg_cash_rounding($total, $currency));
			erp_account_post(array("account_id" => 3, "doc_date" => "2026-01-06", "kind" => "return", "direction" => "credit", "amount" => $total, "currency" => $currency, "exchange_rate" => 1, "doc_type" => "return", "doc_id" => 6));
			$answers["ok"] = receipt(pg_cash_rounding($total, $currency, true), array("direction" => "payment", "allow_below_zero" => true, "invoice_id" => 0, "order_id" => 9, "rounded_from" => $total));
			$rows = erp_cash_rounding_exact_rows(db_items("SELECT id, amount, amount_base FROM erp_cash_transactions WHERE direction = \'out\'"));
			$answers["back"] = array($rows[0]["amount"], $rows[0]["cash"]);', $case[1]);

		if ($run === null) {
			return;
		}

		pg_assert_same(array(25784, $case[2]), $run['back'] ?? $run, $case[0]);
		pg_assert_same(array($case[3], 0, -$case[4], 0), array($run['books']['till'], $run['books']['account'], $run['books']['profit'], $run['books']['account_base']), $case[0] . ' ' . $case[1] . ' both ways');
	}
}

// A cancelled receipt takes its rounding with it, and so does its allocation
// taken off the invoice.
function test_cash_rounding_goes_with_its_receipt()
{
	foreach (array(array('CHF', 'CH'), array('EUR', 'BE')) as $case) {
		$run = cash_rounding_test_run($case[0], 25784, '$r = receipt(pg_cash_rounding($total, $currency)); $answers["ok"] = erp_receipt_cancel($r["cash_id"], "typed twice");', $case[1]);

		if ($run === null) {
			return;
		}

		pg_assert_same(array('till' => 0, 'account' => 25784, 'account_base' => 25784, 'paid' => 0, 'status' => 'issued', 'profit' => 0),
			array_diff_key($run['books'] ?? $run, array('waiting' => 1)), $case[0] . ' cancelled ' . json_encode($run['ok'] ?? null));
	}

	$run = cash_rounding_test_run('CHF', 25784, 'receipt(25780); $answers["ok"] = erp_settlement_remove((int) db_value("SELECT MIN(id) FROM erp_settlements"));', 'CH');
	pg_assert_same(array('till' => 25780, 'account' => 4, 'account_base' => 4, 'paid' => 0, 'status' => 'issued', 'profit' => 0, 'waiting' => 25780), $run['books'] ?? $run, 'the allocation taken off');
}

// An invoice in another currency than the books': the rule is the money's
// own, and both sides of the account come to nothing.
function test_cash_rounding_foreign_invoice()
{
	$run = cash_rounding_test_run('CHF', 25784, 'receipt(25780);', 'TR', array('base' => 'TRY', 'rate' => 52.3761));

	if ($run === null) {
		return;
	}

	pg_assert_true(isset($run['books']), json_encode($run));
	pg_assert_same(array(0, 0, 'paid', 25780), array($run['books']['account'], $run['books']['account_base'], $run['books']['status'], $run['books']['till']));
	pg_assert_true($run['books']['profit'] < 0, 'booked in the base currency');
}

// Two parts typed as the coins and the card make up the total; nothing is
// left owed for the cents no coin pays.
function test_cash_rounding_split_parts_typed_in_coins()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
	pg_assert_same(1, preg_match('/function local_sale_split_parts\(.*?\n\}\n/s', $source, $found));

	foreach (array(array('CHF', 'CH', 15780), array('CHF', 'CH', 15784), array('EUR', 'BE', 15785)) as $case) {
		$run = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("BASE_CURRENCY_CODE", "' . $case[0] . '");
			function pg_erp_store_country() { return "' . $case[1] . '"; } function pg_config_text($name) { return ""; }
			function db_value($sql) { return 1; } function lang($text) { return $text; } function pg_local_order_round($minor) { return (int) $minor; }
			require $pg_dir . "/includes/fn/cash_rounding.php";' . $found[0] . '
			echo json_encode(local_sale_split_parts(array(array("method" => "card", "till" => 2, "amount" => 10000), array("method" => "cash", "till" => 1, "amount" => ' . $case[2] . ')), 25784));');

		if ($run === null) {
			return;
		}

		pg_assert_same(array('', array(10000, 15784)), array($run['error'] ?? $run, array_column($run['parts'] ?? array(), 'amount')), $case[0] . ' ' . $case[2]);
	}
}

// Profit and loss has a line of its own for it, a gain or a loss, apart from
// the small remainders given up, on the screen's figures and the API's.
function test_cash_rounding_line_of_profit_and_loss()
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return;
	}

	$row = array('kind' => 'writeoff', 'doc_type' => 'cash_rounding');
	$shop = array('base' => 'CHF', 'from' => '2026-03-01', 'to' => '2026-04-30',
		'erp_invoices' => array(array('id' => 1, 'issue_date' => '2026-03-05', 'currency' => 'CHF', 'account_id' => 1)),
		'erp_invoice_items' => array(array('id' => 1, 'invoice_id' => 1, 'line_total' => 10000)),
		'erp_account_transactions' => array(
			$row + array('id' => 1, 'doc_date' => '2026-03-05', 'direction' => 'credit', 'amount_base' => 4, 'doc_id' => 11),
			$row + array('id' => 2, 'doc_date' => '2026-04-01', 'direction' => 'debit', 'amount_base' => 1, 'doc_id' => 12),
			$row + array('id' => 3, 'doc_date' => '2026-05-01', 'direction' => 'debit', 'amount_base' => 50, 'doc_id' => 13),
			array('id' => 4, 'kind' => 'writeoff', 'doc_type' => 'remainder', 'doc_date' => '2026-03-06', 'direction' => 'credit', 'amount_base' => 30, 'doc_id' => 1),
		));
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true)['exchange'] ?? null;
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));
	pg_assert_same(array(-3, -4, 1, 9997, -3), array($figures['totals']['cash_rounding'], $figures['months']['2026-03']['cash_rounding'], $figures['months']['2026-04']['cash_rounding'],
		$figures['totals']['net'], $figures['api']['cash_rounding']));

	$remainder = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/remainder.php');
	pg_assert_same(2, substr_count($remainder, "doc_type IN ('remainder', 'cancel')"), 'the small remainders name their own entries');
}
