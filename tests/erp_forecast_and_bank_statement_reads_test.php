<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cash forecast reads the payment terms of the repeating invoices'
 * accounts together, and a bank statement the open invoices of its lines and
 * the accounts of one name: the number of queries does not grow with the
 * repeats or the lines, and every date and suggestion is the one each repeat
 * or line gets when it is asked alone. Runs on SQLite in a PHP process of
 * its own.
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

/**
 * Runs a script over a small set of books: accounts of one name, a passive
 * one, terms and none; part payments, returns, a cancelled return, invoices
 * in another currency.
 *
 * @param string $script  echoes JSON; db_items() and db_value() add to $asked
 * @param bool   $fx_on
 * @return mixed null when PHP cannot be started again or has no SQLite
 */
function erp_reads_test_run($script, $fx_on = true)
{
	if (!class_exists('SQLite3')) {
		return null;
	}

	return pg_test_php_run('$fx_on = ' . var_export($fx_on, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('ERP_DEFAULT_DUE_DAYS', 14);
define('ORGANIZATION_NAME', 'Own Company Ltd');
define('ERP_SELLER_VKN', '5550001112');
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return SQLite3::escapeString((string) $value); }
function h($text) { return htmlspecialchars((string) $text); }
function erp_fx_enabled() { return $GLOBALS['fx_on']; }
function erp_base_currency() { return 'EUR'; }
function pg_currency_minor_step($code) { return 1; }
function pg_list_search_fold($text) { return mb_strtolower((string) $text); }
function pg_transliterate_to_ascii($text) { return (string) $text; }
function erp_overdue_orders($rows) { return array(); }
function erp_aging_invoices($direction, $today) { return array(); }
function erp_aging_unallocated($open, $direction, $as_of) { return array(); }
function erp_home_unit() { return 1; }
function erp_expenses_ready() { return false; }
function erp_expense_recurrences($active_only) { return array(); }
function erp_cheques_ready() { return false; }
function erp_fx_rate_for($currency, $date) { return array('rate' => 0.9); }
function erp_home_value($amount, $rate) { return (int) round($amount * $rate); }
function erp_invoice_recurrences($active_only) { return $GLOBALS['repeats']; }

$asked = array();
$db = new SQLite3(':memory:');
$db->enableExceptions(true);
// MySQL compares a number with a quoted number as numbers, SQLite does not.
function db_items($sql) {
	$GLOBALS['asked'][] = $sql;
	$result = $GLOBALS['db']->query(preg_replace("/= '(\d+)'/", '= $1', $sql));
	$rows = array();
	while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; }
	return $rows;
}
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }

// Names are one whatever their case, as the site's collation holds them.
$db->exec("CREATE TABLE erp_accounts (id INTEGER, title TEXT COLLATE NOCASE, tax_number TEXT, city TEXT, status TEXT, payment_days INTEGER)");
$db->exec("INSERT INTO erp_accounts VALUES
	(1, 'Johann Huber', 'ATU11111111', 'Graz', 'active', 30), (2, 'JOHANN HUBER', '', 'Wien', 'active', 0),
	(3, 'Hof Winkler', 'ATU87654321', '', 'active', 7), (4, 'Maria Gruber', '', '', 'passive', 45),
	(5, 'Bergmann Obst', '1234567890', '', 'active', 0), (6, 'Own Company Ltd', '5550001112', '', 'active', 10),
	(7, 'Maria Gruber', '', 'Linz', 'active', 0)");
$db->exec("CREATE TABLE erp_cash_accounts (id INTEGER, currency TEXT)");
$db->exec("INSERT INTO erp_cash_accounts VALUES (1, 'EUR'), (2, 'USD')");
$db->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, account_id INTEGER, direction TEXT, doc_type TEXT, status TEXT, currency TEXT, exchange_rate REAL, grand_total INTEGER, paid_total INTEGER, parent_invoice_id INTEGER)");
$db->exec("INSERT INTO erp_invoices VALUES
	(1, 3, 'sales', 'invoice', 'issued', 'EUR', 1, 10000, 0, 0),
	(2, 5, 'sales', 'invoice', 'partially_paid', 'EUR', 1, 30000, 5000, 0),
	(3, 5, 'sales', 'invoice', 'issued', 'EUR', 1, 40000, 0, 0),
	(4, 5, 'sales', 'return', 'issued', 'EUR', 1, 6000, 0, 3),
	(5, 5, 'sales', 'return', 'issued', 'EUR', 1, 1000, 0, 3),
	(6, 3, 'sales', 'invoice', 'issued', 'EUR', 1, 50000, 0, 0),
	(7, 3, 'sales', 'return', 'cancelled', 'EUR', 1, 9000, 0, 6),
	(8, 1, 'sales', 'invoice', 'issued', 'USD', 0.9, 60000, 0, 0),
	(9, 5, 'sales', 'invoice', 'issued', '', 1, 61000, 0, 0),
	(10, 3, 'purchase', 'invoice', 'issued', 'EUR', 1, 10000, 0, 0),
	(11, 1, 'sales', 'invoice', 'issued', 'EUR', 1, 70000, 0, 0),
	(12, 3, 'sales', 'invoice', 'issued', 'EUR', 1, 70000, 0, 0),
	(13, 4, 'sales', 'invoice', 'issued', 'EUR', 1, 80000, 0, 0),
	(14, 3, 'sales', 'invoice', 'paid', 'EUR', 1, 90000, 90000, 0),
	(15, 3, 'sales', 'invoice', 'issued', 'EUR', 1, 91000, 0, 0),
	(16, 5, 'sales', 'invoice', 'issued', 'EUR', 1, 91000, 0, 0)");

PHP
		. $script);
}

/**
 * The statement both suggestion tests read: each amount named by nobody, by
 * one account, by two of one name and by a passive one and its namesake.
 */
function erp_reads_test_lines()
{
	return <<<'PHP'
$lines = array();
foreach (array(10000, 25000, 30000, 33000, 40000, 50000, 41000, 60000, 61000, -10000, -25000, 70000, 80000, 90000, 91000, 6000) as $amount) {
	foreach (array('SEPA 4711', '', 'BERGMANN OBST', 'JOHANN HUBER', 'MARIA GRUBER', 'ALICI OWN COMPANY LTD VKN 5550001112 HOF WINKLER', 'VKN 1234567890 JOHANN HUBER') as $words) {
		$lines[] = array('id' => count($lines) + 1, 'cash_account_id' => $till, 'status' => 'new', 'doc_date' => '2026-12-01', 'description' => $words, 'amount' => $amount);
	}
}
if (!function_exists('pg_schema_has')) { function pg_schema_has($table, $column = '') { return false; } }
require $pg_dir . '/includes/erp/bank_import.php';
$open = function () { return ''; };
$none = function () { return array(); };

PHP;
}

// Every line's suggestion over the statement is the one of the query it had
// for itself, and the reads stay a handful: accounts, till, one a direction.
function test_erp_bank_statement_reads_its_open_invoices_once()
{
	foreach (array(array(true, 1), array(true, 2), array(false, 1), array(false, 2)) as $case) {
		$run = erp_reads_test_run('$till = ' . $case[1] . ";\n" . erp_reads_test_lines() . <<<'PHP'
// One line of the statement at a time, by a query of its own.
$alone = array();
foreach ($lines as $line) {
	$currency = $fx_on ? (($till === 2) ? 'USD' : 'EUR') : 'EUR';
	$rows = db_items("SELECT i.id, i.account_id FROM erp_invoices i WHERE i.doc_type = 'invoice' AND i.status IN ('issued', 'partially_paid')
		AND i.direction = '" . (($line['amount'] > 0) ? 'sales' : 'purchase') . "'
		AND " . ($fx_on ? "i.currency = '" . $currency . "'" : "(i.currency IN ('', 'EUR') OR i.exchange_rate = 1)") . "
		AND i.grand_total - i.paid_total - COALESCE((SELECT SUM(r.grand_total) FROM erp_invoices r WHERE r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled'), 0) = " . abs($line['amount']));
	// What the words say: an account of its own, or the ids they may mean.
	$words = array('SEPA 4711' => null, '' => null, 'BERGMANN OBST' => 5, 'JOHANN HUBER' => array(1 => true, 2 => true), 'MARIA GRUBER' => array(4 => false, 7 => true),
		'ALICI OWN COMPANY LTD VKN 5550001112 HOF WINKLER' => 3, 'VKN 1234567890 JOHANN HUBER' => 5);
	$who = $words[$line['description']];
	if (is_int($who)) {
		$rows = array_values(array_filter($rows, function ($row) use ($who) { return (int) $row['account_id'] === $who; }));
		$alone[$line['id']] = $who . '/' . ((count($rows) === 1) ? $rows[0]['id'] : '0');
		continue;
	}
	if ($who !== null) { $rows = array_values(array_filter($rows, function ($row) use ($who) { return isset($who[$row['account_id']]); })); }
	if ((count($rows) === 1) && (($who === null) || $who[$rows[0]['account_id']])) { $alone[$line['id']] = $rows[0]['account_id'] . '/' . $rows[0]['id']; }
}
// The first line that names the invoice's account takes it, before any that
// names nobody; a later one keeps the account it names.
$taken = array();
$claimed = array();
$names_one = function ($id) use ($lines, $words) { return is_int($words[$lines[$id - 1]['description']]); };
foreach ($alone as $id => $pick) { if ($names_one($id)) { $claimed[explode('/', $pick)[1]] = true; } }
foreach ($alone as $id => $pick) {
	$invoice = explode('/', $pick)[1];
	if (($invoice !== '0') && !$names_one($id) && isset($claimed[$invoice])) { unset($alone[$id]); continue; }
	if (($invoice !== '0') && isset($taken[$invoice])) {
		if ($names_one($id)) { $alone[$id] = explode('/', $pick)[0] . '/0'; } else { unset($alone[$id]); }
	}
	$taken[$invoice] = true;
}
$asked = array();
$together = array();
foreach (erp_bank_statement_suggestions($lines, 'erp_bank_line_suggestion', $open, $none, $none) as $id => $row) { $together[$id] = $row['account_id'] . '/' . $row['invoice_id']; }
echo json_encode(array('alone' => $alone, 'together' => $together, 'queries' => count($asked)));
PHP
		, $case[0]);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here, or it has no SQLite');
			return;
		}

		$label = 'foreign currencies ' . ($case[0] ? 'on' : 'off') . ', till ' . $case[1];
		pg_assert_true(!empty($run['alone']), $label . ': ' . json_encode($run));
		pg_assert_same($run['alone'], $run['together'], $label . ': the same suggestions');
		pg_assert_true($run['queries'] <= 4, $label . ': ' . $run['queries'] . ' queries for 112 lines');
	}
}

// An invoice paid since is not offered: what was read serves one working out.
function test_erp_bank_statement_open_invoices_are_read_again_next_time()
{
	$run = erp_reads_test_run("\$till = 1;\n" . erp_reads_test_lines() . <<<'PHP'
$line = array($lines[0]);
$before = erp_bank_statement_suggestions($line, 'erp_bank_line_suggestion', $open, $none, $none);
$db->exec("UPDATE erp_invoices SET status = 'paid', paid_total = grand_total WHERE id = 1");
echo json_encode(array($before[1]['invoice_id'], count(erp_bank_statement_suggestions($line, 'erp_bank_line_suggestion', $open, $none, $none))));
PHP
	);

	pg_assert_same(($run === null) ? null : array(1, 0), $run, 'offered while open, not once paid');
}

// The names on the buttons are read once, and written as when each account's
// namesakes were read for its own button.
function test_erp_bank_statement_reads_the_accounts_of_one_name_once()
{
	$run = erp_reads_test_run(<<<'PHP'
require $pg_dir . '/includes/erp/accounts.php';
require $pg_dir . '/includes/erp/bank_import.php';
$suggestions = array();
$alone = array();
foreach (array(1, 2, 3, 5, 7, 1, 3) as $line => $id) {
	$suggestions[$line] = array('account_id' => $id, 'invoice_id' => 0, 'why' => '');
	$alone[$id] = erp_account_list_labels(db_items("SELECT id, title, tax_number, city FROM erp_accounts WHERE title = (SELECT title FROM erp_accounts WHERE id = '" . $id . "')"))[$id];
}
$asked = array();
$labels = array_intersect_key(erp_bank_suggestion_labels($suggestions), $alone);
$queries = count($asked);
ksort($labels);
ksort($alone);
echo json_encode(array('alone' => $alone, 'labels' => $labels, 'queries' => $queries, 'none' => erp_bank_suggestion_labels(array()), 'after' => count($asked)));
PHP
	);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here, or it has no SQLite');
		return;
	}

	pg_assert_same($run['alone'] ?? null, $run['labels'] ?? json_encode($run), 'the same names');
	pg_assert_same('Johann Huber (ATU11111111 · Graz · #1)', $run['labels'][1], 'a name two accounts carry says which one');
	pg_assert_same('Hof Winkler', $run['labels'][3], 'a name of its own');
	pg_assert_same(array(1, array(), 1), array($run['queries'], $run['none'], $run['after']), 'one query, none without a suggestion');
	pg_assert_contains('erp_bank_suggestion_labels($suggestions)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_bank_statement.php'), 'the screen reads them together');
}

// A coming repeat falls due as its account's term, the store's default or its
// own days say, and all the accounts are read in one query.
function test_erp_cash_forecast_reads_the_terms_once()
{
	$run = erp_reads_test_run(<<<'PHP'
require $pg_dir . '/includes/erp/accounts.php';
preg_match_all('/^function (?:erp_invoice_recurring_(?:due_date|source_stops)|erp_expense_recurring_step|pg_repeat_date)\(.*?^}/ms',
	file_get_contents($pg_dir . '/includes/erp/invoice_recurring.php') . file_get_contents($pg_dir . '/includes/erp/expense_recurring.php') . file_get_contents($pg_dir . '/includes/fn/repeat_date.php'), $rules);
eval(implode("\n", $rules[0]));
require $pg_dir . '/includes/erp/cash_forecast.php';
$repeats = array();
// Every account, one that is gone and none; without days of its own, with some, with none to pay.
foreach (array(1, 2, 3, 4, 5, 6, 7, 99, 0) as $account_id) {
	foreach (array(null, '', '{"lines":[]}', '{"due_days":10}', '{"due_days":0}') as $form_data) {
		$repeats[] = array('id' => count($repeats) + 1, 'account_id' => $account_id, 'next_date' => '2026-12-31', 'every_months' => 1, 'day_of_month' => 31,
			'end_date' => '0000-00-00', 'currency' => ($account_id === 3) ? 'USD' : 'EUR', 'next_total' => 1000, 'form_data' => $form_data, 'source_status' => null);
	}
}
$alone = array();
foreach ($repeats as $repeat) {
	foreach (array('2026-12-31', '2027-01-31', '2027-02-28') as $date) {
		$alone[] = array($repeat['id'], erp_invoice_recurring_due_date(json_decode((string) $repeat['form_data'], true), $repeat['account_id'], $date));
	}
}
$asked = array();
$items = erp_cash_forecast_items('2026-12-15', 90)['items'];
$together = array();
foreach ($items as $item) { $together[] = array($item['source_id'], $item['date']); }
echo json_encode(array('alone' => $alone, 'together' => $together, 'queries' => count($asked)));
PHP
	);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here, or it has no SQLite');
		return;
	}

	pg_assert_same(135, count($run['alone'] ?? array()), json_encode($run));
	pg_assert_same($run['alone'], $run['together'], 'the same days');
	pg_assert_same(array('2027-01-30', '2027-01-14', '2027-01-10'), array($run['together'][0][1], $run['together'][15][1], $run['together'][9][1]), 'the own term, the default, the own days');
	pg_assert_same(1, $run['queries'], 'one query for 45 repeats');
}
