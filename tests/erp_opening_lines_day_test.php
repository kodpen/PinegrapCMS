<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day an opening balance in lines is booked on, changed for all lines
 * together (includes/fn/erp_opening_lines_day.php): what refuses it, which
 * rate each line takes, and what the ledger holds after it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_numbers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_change.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/erp_opening_lines_world.php');

function erp_opening_lines_day_test_line($number, $date, $more = array())
{
	return $more + array('id' => 1, 'opening_number' => $number, 'opening_date' => $date, 'doc_date' => '2025-12-31', 'currency' => 'TRY',
		'exchange_rate' => '1.00000000', 'exchange_rate_date' => '2025-12-31', 'exchange_rate_source' => 'base');
}

function test_erp_opening_lines_day_refusal_names_the_lines_and_the_receipts()
{
	$lines = array(erp_opening_lines_day_test_line('A-1', '2026-11-03'), erp_opening_lines_day_test_line('A-2', '2026-12-30'));
	$money = array(array('id' => 4, 'full_number' => 'PGFR4', 'doc_date' => '2027-01-05'), array('id' => 5, 'full_number' => 'PGFR5', 'doc_date' => '2027-01-08'));
	$open = function () { return ''; };
	$refusal = function ($day, $foreign = '', $locked = null) use ($lines, $money, $open) {
		return erp_opening_lines_day_refusal($lines, $money, $day, $foreign, $locked ?: $open);
	};

	pg_assert_same('', $refusal('2026-12-31'), 'nothing in the way');
	pg_assert_same('', $refusal('2026-12-30'), 'a line of that very day');
	pg_assert_contains('A-2', $refusal('2026-12-29'), 'the line dated after it');
	pg_assert_true(strpos($refusal('2026-12-29'), 'A-1') === false, 'and no other');
	pg_assert_same('', $refusal('2027-01-05'), 'money of that very day');
	pg_assert_contains('PGFR4', $refusal('2027-01-06'), 'the receipt dated before it');
	pg_assert_true(strpos($refusal('2027-01-06'), 'PGFR5') === false, 'and no other');
	pg_assert_contains('PGFR4, PGFR5', $refusal('2026-12-31', 'EUR'), 'in another currency any money');

	$locked = function ($last) {
		return function ($day) use ($last) { return ($day <= $last) ? 'locked ' . $day : ''; };
	};

	pg_assert_same('locked 2025-12-31', $refusal('2026-12-31', '', $locked('2025-12-31')), 'the old day is locked');
	pg_assert_same('', $refusal('2026-12-31', '', $locked('2025-12-30')), 'the lock ends the day before');
	pg_assert_same('locked 2025-12-01', erp_opening_lines_day_refusal(array(erp_opening_lines_day_test_line('A', '2025-01-01', array('doc_date' => '2026-01-01'))), array(), '2025-12-01', '', $locked('2025-12-31')), 'the new day is locked');
}

function test_erp_opening_lines_day_rate_follows_the_day_unless_typed()
{
	$recorded = array('rate' => 51.5, 'rate_date' => '2026-12-30', 'source' => 'frankfurter');
	$rate = function ($source, $recorded) {
		$line = erp_opening_lines_day_test_line('A', '2026-11-03', array('currency' => 'EUR', 'exchange_rate' => '50.10000000', 'exchange_rate_source' => $source));

		return erp_opening_lines_day_rate($line, '2026-12-31', $recorded);
	};

	pg_assert_same(array('51.50000000', '2026-12-30', 'frankfurter'), array_values($rate('store', $recorded)), 'a recorded one');
	pg_assert_same(array('50.10000000', '2026-12-31', 'manual'), array_values($rate('manual', $recorded)), 'one typed by hand');
	pg_assert_same(array('50.10000000', '2026-12-31', 'manual'), array_values($rate('manual', array('rate' => 50.1) + $recorded)), 'typed stays typed where the day has the same rate');
	pg_assert_same(array(), $rate('store', false), 'none is recorded for the day');
	pg_assert_same(array('50.10000000', '2026-12-31', 'manual'), array_values($rate('manual', false)), 'and none is needed for a typed one');
}

function test_erp_opening_lines_day_log_line_is_known_to_the_audit_trail()
{
	$key = 'erp opening balance of account #{var:1} ({var:2}) in {var:3} line(s) was moved from {var:4} to {var:5}';
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit_reader.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
	pg_assert_true(array_key_exists($key, erp_audit_open_sentence_keys()), 'open to its readers');
	pg_assert_same(array('id' => 1, 'title' => 2), erp_audit_numbered_account_sentence_keys()[$key] ?? null, 'and names the account');
	pg_assert_contains($key, (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_change.php'), 'written by the one writer');
}

// Compares $out after $steps, on the books of the world's accounts: the real
// writer over SQLite.
function erp_opening_lines_day_test_check($expected, $steps, $message)
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'PHP has no SQLite');
		return;
	}

	$run = pg_test_php_run(erp_opening_lines_world_code() . <<<'PHP'
$locked = '';
$tx = array();
$logged = array();
$GLOBALS['rates'] = array('2026-12-31' => 52.0);
function erp_tx_begin() { $GLOBALS['pdo']->beginTransaction(); return true; }
function erp_tx_commit() { $GLOBALS['tx'][] = 'commit'; return $GLOBALS['pdo']->commit(); }
function erp_tx_rollback() { $GLOBALS['tx'][] = 'rollback'; return $GLOBALS['pdo']->rollBack(); }
function erp_tx_error() { return 'tx'; }
function erp_db_error() { return 'db'; }
function erp_lock_rows($table, $ids) { return true; }
function erp_account_refresh_balance($id) { return true; }
function erp_query($sql) { return $GLOBALS['pdo']->exec(sql($sql)); }
function erp_lock_refusal($day) { return ($day <= $GLOBALS['locked']) ? 'locked' : ''; }
function pg_currency_rate($currency, $day, $base) { return isset($GLOBALS['rates'][$day]) ? array('rate' => $GLOBALS['rates'][$day], 'rate_date' => $day, 'source' => 'frankfurter') : false; }
function log_activity($text, $user = '') { $GLOBALS['logged'][] = $text; }
function prepare_form_data_for_output($value) { return $value; }
$_SESSION = array('sessionusername' => 'ayse');
function erp_account_opening_refusal($amount, $rate) { return ''; }
require_once $pg_dir . '/includes/erp/receipt_numbers.php';
// The world has its functions from these already.
require $pg_dir . '/../tests/helpers/stand_in_files.php';
pg_test_stand_in_files(array('/includes/erp/open_deposits.php', '/includes/erp/account_form.php'));
require $pg_dir . '/includes/fn/erp_opening_change.php';
$old = array('doc_date' => '2025-12-31', 'exchange_rate_date' => '2025-12-31', 'exchange_rate_source' => 'base');
$opened = function ($account, $number, $date, $amount, $more = array()) use ($old) {
	return entry($account, 'opening', 'debit', $amount, $more + $old + array('opening_number' => $number, 'opening_date' => $date, 'opening_due_date' => $date));
};
$paid = function ($account, $line, $amount, $day) {
	$id = entry($account, 'collection', 'credit', $amount, array('doc_date' => $day, 'doc_type' => 'collection', 'doc_id' => 1));
	insert('erp_settlements', array('opening_txn_id' => $line, 'account_txn_id' => $id, 'doc_date' => $day, 'amount' => $amount, 'amount_base' => $amount));
};
$move = function ($account, $day, $dry = false) { return erp_opening_change($account, array('all_lines' => true, 'doc_date' => $day), 1, $dry); };
$days = function ($account) { return implode(',', array_column(db_items("SELECT doc_date FROM erp_account_transactions WHERE kind = 'opening' AND account_id = " . $account . " ORDER BY id"), 'doc_date')); };
$pdo->exec('ALTER TABLE erp_account_transactions ADD COLUMN description');
$pdo->exec('ALTER TABLE erp_account_transactions ADD COLUMN created_by');
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, full_number)");
$pdo->exec("INSERT INTO erp_cash_transactions VALUES (1, 'PGFR1')");
$out = array();
PHP
	. $steps . "\necho json_encode(\$out);");

	pg_assert_same($expected, $run, $message);
}

function test_erp_opening_lines_day_moves_every_line_and_nothing_else()
{
	erp_opening_lines_day_test_check(array(
		'dry' => array('', true, '2025-12-31,2025-12-31'),
		'done' => array('', true, '2026-12-31,2026-12-31'),
		'same but the day' => true,
		'log' => 1,
		'again' => array('', false),
		'log after' => 1,
	), <<<'PHP'
$opened(7, 'A-1', '2025-11-03', 100005, array('overdue_notified_at' => 77, 'customer_notified_at' => 78));
$second = $opened(7, 'A-2', '2025-12-20', 33333);
$paid(7, $second, 10000, '2026-12-31');
$rest = function () { return array_map(function ($row) { unset($row['doc_date'], $row['exchange_rate_date']); return $row; }, db_items("SELECT * FROM erp_account_transactions WHERE kind = 'opening'")); };
$all = function () { return (int) db_value('SELECT COUNT(*) FROM erp_account_transactions'); };
$before = array($rest(), $all());
$done = $move(7, '2026-12-31', true);
$out['dry'] = array($done['error'], $done['changed'], $days(7));
$done = $move(7, '2026-12-31');
$out['done'] = array($done['error'], $done['changed'], $days(7));
$out['same but the day'] = ($before === array($rest(), $all()));
$out['log'] = count($logged);
$done = $move(7, '2026-12-31');
$out['again'] = array($done['error'], $done['changed']);
$out['log after'] = count($logged);
PHP
	, 'the day alone');
}

function test_erp_opening_lines_day_stays_where_it_is_refused()
{
	erp_opening_lines_day_test_check(array(
		'line' => array(true, 'date', '2025-12-31'),
		'money' => array(true, 'date', '2025-12-31'),
		'lock' => array(true, 'date', '2025-12-31'),
		'none' => array(true, ''),
		'log' => 0,
		'left open' => false,
	), <<<'PHP'
$id = $opened(7, 'A-1', '2025-11-03', 100000);
$paid(7, $id, 10000, '2026-01-05');
$say = function ($done) use ($days) { return array($done['error'] !== '', $done['field'], $days(7)); };
$out['line'] = $say($move(7, '2025-11-02'));
$out['money'] = $say($move(7, '2026-01-06'));
$locked = '2025-12-31';
$out['lock'] = $say($move(7, '2026-01-02'));
$locked = '';
$done = $move(8, '2026-01-02');
$out['none'] = array($done['error'] !== '', $done['field']);
$out['log'] = count($logged);
$out['left open'] = $pdo->inTransaction();
PHP
	, 'refused');
}

function test_erp_opening_lines_day_in_another_currency()
{
	erp_opening_lines_day_test_check(array(
		'moved' => array('', '2026-12-31,2026-12-31'),
		'rates' => array(array(52, 'frankfurter', 10000, 520000), array(49.5, 'manual', 20000, 990000)),
		'no rate' => array(true, '2026-12-31,2026-12-31'),
		'paid' => array(true, '2026-12-31,2026-12-31'),
	), <<<'PHP'
$euro = array('currency' => 'EUR', 'exchange_rate' => 50.1, 'exchange_rate_source' => 'store', 'amount_base' => 501000);
$id = $opened(9, 'E-1', '2025-11-03', 10000, $euro);
$opened(9, 'E-2', '2025-11-03', 20000, array('exchange_rate' => 49.5, 'exchange_rate_source' => 'manual', 'amount_base' => 990000) + $euro);
$out['moved'] = array($move(9, '2026-12-31')['error'], $days(9));
$out['rates'] = array_map(function ($row) { return array((float) $row['exchange_rate'], $row['exchange_rate_source'], (int) $row['amount'], (int) $row['amount_base']); }, db_items("SELECT * FROM erp_account_transactions WHERE kind = 'opening' ORDER BY id"));
$out['no rate'] = array($move(9, '2026-12-30')['error'] !== '', $days(9));
$GLOBALS['rates']['2026-12-29'] = 51;
$paid(9, $id, 5000, '2027-01-04');
$out['paid'] = array($move(9, '2026-12-29')['error'] !== '', $days(9));
PHP
	, 'the rate of each line');
}

// Money beside the lines closed the account in euro: the exchange difference
// was written at the rates they have.
function test_erp_opening_lines_day_keeps_the_rate_of_an_account_at_zero()
{
	erp_opening_lines_day_test_check(array('zero' => array(true, '2025-12-31'), 'typed' => array('', '2026-12-31'), 'open' => array('', '2026-12-31')), <<<'PHP'
$id = $opened(9, 'E-1', '2025-11-03', 10000, array('currency' => 'EUR', 'exchange_rate' => 50.1, 'exchange_rate_source' => 'store', 'amount_base' => 501000));
entry(9, 'collection', 'credit', 10000, array('id' => 900, 'currency' => 'EUR', 'doc_date' => '2026-12-31', 'doc_type' => 'collection', 'doc_id' => 1));
$out['zero'] = array($move(9, '2026-12-31')['error'] !== '', $days(9));
$pdo->exec("UPDATE erp_account_transactions SET exchange_rate_source = 'manual' WHERE id = " . $id);
$out['typed'] = array($move(9, '2026-12-31')['error'], $days(9));
$pdo->exec("UPDATE erp_account_transactions SET doc_date = '2025-12-31', exchange_rate_source = 'store' WHERE id = " . $id);
$pdo->exec('UPDATE erp_account_transactions SET amount = 9500 WHERE id = 900');
$out['open'] = array($move(9, '2026-12-31')['error'], $days(9));
PHP
	, 'a closed account');
}

// The line's form was opened before somebody else moved the day.
function test_erp_opening_line_correction_keeps_the_day_the_lines_stand_on()
{
	erp_opening_lines_day_test_check(array(
		'day' => array('', '2026-12-31,2026-12-31', 120000),
		'dated after' => array(true, '2025-12-10,2025-12-10'),
	), <<<'PHP'
$id = $opened(7, 'A-1', '2025-11-03', 100000);
$opened(7, 'A-2', '2025-11-04', 5000);
$stale = erp_opening_entry(7, false, $id);
$change = function ($more) use ($id, $stale) {
	return erp_opening_change(7, $more + array('line_id' => $id, 'amount' => 120000, 'number' => 'A-1', 'date' => '2025-11-03', 'due_date' => '2025-12-03') + $stale, 1);
};
$move(7, '2026-12-31');
$out['day'] = array($change(array())['error'], $days(7), (int) db_value('SELECT amount FROM erp_account_transactions WHERE id = ' . $id));
$move(7, '2025-12-10');
$out['dated after'] = array($change(array('date' => '2025-12-20', 'due_date' => '2025-12-20'))['error'] !== '', $days(7));
PHP
	, 'a stale form');
}

// New lines read on the day the account had when the form was sent.
function test_erp_opening_lines_added_while_the_day_moves_are_refused()
{
	erp_opening_lines_day_test_check(array('stale' => array(true, 1), 'fresh' => ''), <<<'PHP'
$opened(7, 'A-1', '2025-11-03', 100000);
function erp_account_post($data) { return insert('erp_account_transactions', $data); }
$add = function ($day) { return erp_opening_lines_post(7, array(array('number' => 'A-2', 'date' => '2025-12-01', 'due_date' => '2025-12-01', 'direction' => 'debit', 'amount' => 500)), $day, array('exchange_rate' => 1), 1); };
$out['stale'] = array($add('2025-12-30') !== '', (int) db_value('SELECT COUNT(*) FROM erp_account_transactions'));
$out['fresh'] = $add('2025-12-31');
PHP
	, 'the day moved meanwhile');
}

function test_erp_accounts_update_moves_the_day_of_lines()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	pg_assert_true(strpos($source, "return array('all_lines' => true, 'doc_date' =>") !== false, 'opening_date alone goes to the same writer');
}
