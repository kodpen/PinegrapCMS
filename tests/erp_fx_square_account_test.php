<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An ERP account kept in a foreign currency that comes to zero in it: what is
 * left in the home currency is written as an exchange difference when the
 * posting commits, once, and goes with the movement it was written for. The
 * same for each foreign currency on an account kept in the home one
 * (includes/erp/fx.php, includes/erp/ledger.php). The commit runs in a PHP
 * process of its own with a fake db layer.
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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

// One posting on a euro account of a dollar store, run to the settling step
// of its commit. Returns what it wrote.
function erp_fx_square_account_run($case)
{
	return pg_test_php_run('$case = ' . var_export($case + array(
		'auto' => 1, 'currency' => 'EUR', 'balance_fc' => 0, 'base' => 20, 'before' => 0, 'moved' => true, 'date' => '2026-12-10', 'lock' => '',
	), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('ERP_FX_ENABLED', 1);
define('ERP_FX_AUTO_DIFF', $case['auto']);
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return (string) $value; }
function erp_lock_date() { return $GLOBALS['case']['lock']; }
function db_value($sql) { return 0; }
function db_items($sql) { return array(); }
function db_item($sql)
{
	global $case;

	if (strpos($sql, 'FROM erp_accounts') !== false) {
		return array('id' => 2, 'currency' => $case['currency'], 'balance_fc' => $case['balance_fc']);
	}

	return array('amount' => $case['balance_fc'], 'last_id' => 7, 'last_date' => $case['date'],
		'base' => (strpos($sql, 't.id NOT IN (7)') !== false) ? $case['before'] : $case['base']);
}
$GLOBALS['posted'] = array();
function erp_account_post($movement)
{
	$GLOBALS['posted'][] = $movement['kind'] . ' ' . $movement['doc_type'] . ' ' . $movement['doc_id'] . ' ' . $movement['direction'] . ' ' . $movement['amount_base']
		. ' ' . (($movement['doc_date'] === date('Y-m-d')) ? 'today' : $movement['doc_date']);
	return 8;
}
function erp_account_refresh_balance($id) { return true; }

require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';

$GLOBALS['_erp_tx_withdrawn'] = array();
$GLOBALS['_erp_tx_moves'] = array(2 => array(7 => array('currency' => $case['moved'] ? 'EUR' : 'USD', 'kind' => 'collection',
	'doc_type' => 'collection', 'doc_id' => 5, 'reverses' => 0, 'created_by' => 1, 'doc_date' => $case['date'])));

echo json_encode(array('ok' => erp_fx_square_settle(), 'posted' => $GLOBALS['posted']));
PHP
	);
}

function test_erp_fx_square_account_writes_what_is_left_on_the_day_of_the_move()
{
	$run = erp_fx_square_account_run(array('base' => 20));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('ok' => true, 'posted' => array('fx_diff fx_square 7 credit 20 2026-12-10')), $run, 'they owe: a credit clears it');
	pg_assert_same(array('ok' => true, 'posted' => array('fx_diff fx_square 7 debit 20 2026-12-10')), erp_fx_square_account_run(array('base' => -20)), 'we owe: a debit');
}

function test_erp_fx_square_account_leaves_the_others_alone()
{
	$none = array('ok' => true, 'posted' => array());

	foreach (array(
		'still open in its own currency' => array('balance_fc' => 500),
		'nothing left' => array('base' => 0),
		'home money on an account kept in it' => array('currency' => 'USD', 'moved' => false),
		'differences kept by hand' => array('auto' => 0),
		'an old one the posting did not move' => array('moved' => false, 'before' => 20),
	) as $why => $case) {
		$run = erp_fx_square_account_run($case);

		if ($run !== null) {
			pg_assert_same($none, $run, $why);
		}
	}

	$run = erp_fx_square_account_run(array('moved' => false, 'before' => 0, 'lock' => '2026-12-15'));

	if ($run !== null) {
		pg_assert_same(array('ok' => true, 'posted' => array('fx_diff fx_square 7 credit 20 2026-12-16')), $run, 'that day is locked: the first open one');
	}

	$run = erp_fx_square_account_run(array('moved' => false, 'before' => 0));

	if ($run !== null) {
		pg_assert_same(array('ok' => true, 'posted' => array('fx_diff fx_square 7 credit 20 2026-12-10')), $run, 'an allocation removed from a square account, on the day of its last movement');
	}
}

// Postings on an account kept in the home currency, each run to the settling
// step of its commit over a ledger held in an array. A posting is a list of
// rows: currency, amount (above 0 for a debit), rate, date, and for a cancel
// the row it turns round. Returns the exchange differences and the balance.
function erp_fx_square_home_run($postings, $case = array())
{
	return pg_test_php_run('$postings = ' . var_export($postings, true) . ";\n" . '$case = ' . var_export($case + array('home' => 'USD', 'fx' => 1, 'auto' => 1), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', $case['home']);
define('ERP_FX_ENABLED', $case['fx']);
define('ERP_FX_AUTO_DIFF', $case['auto']);
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return (string) $value; }
$GLOBALS['ledger'] = array();
function erp_account_refresh_balance($id) { return true; }
function signed($row, $key) { return ($row['direction'] === 'debit') ? $row[$key] : -$row[$key]; }
// The rows a query counts as movements in its currency, by its conditions.
function counted($sql)
{
	preg_match("/\(t\.currency = '(\w+)'/", $sql, $code);
	return array_filter($GLOBALS['ledger'], function ($row) use ($sql, $code) {
		return ($row['currency'] === ($code[1] ?? ''))
			&& ((strpos($sql, "t.kind <> 'fx_diff'") === false) || ($row['kind'] !== 'fx_diff'))
			&& ((strpos($sql, 't.exchange_rate <> 1') === false) || ((float) $row['exchange_rate'] !== 1.0));
	});
}
// The differences standing, with the row each is keyed on in the currency asked for.
function squares($sql)
{
	$reversed = array_column(array_filter($GLOBALS['ledger'], function ($row) { return ($row['kind'] === 'fx_diff') && ($row['doc_type'] === 'cancel'); }), 'doc_id');
	return array_filter($GLOBALS['ledger'], function ($row) use ($sql, $reversed) {
		return ($row['doc_type'] === 'fx_square') && !in_array($row['id'], $reversed, true)
			&& (!preg_match("/k\.currency = '(\w+)'/", $sql, $code) || ($GLOBALS['ledger'][$row['doc_id']]['currency'] === $code[1]));
	});
}
function db_value($sql)
{
	preg_match("/t\.id = '(\d+)'/", $sql, $id);
	return isset(counted($sql)[(int) ($id[1] ?? 0)]) ? 2 : 0;
}
function db_items($sql)
{
	if (strpos($sql, 'SELECT DISTINCT currency') === 0) {
		preg_match("/NOT IN \('(\w+)'/", $sql, $base);
		$codes = array_diff(array_unique(array_column($GLOBALS['ledger'], 'currency')), array($base[1], ''));
		sort($codes);
		return array_map(function ($code) { return array('currency' => $code); }, $codes);
	}
	if (strpos($sql, 'SELECT DISTINCT s.doc_id') === 0) {
		preg_match("/s\.doc_id >= '(\d+)'/", $sql, $from);
		return array_values(array_filter(array_map(function ($row) { return array('doc_id' => $row['doc_id']); }, squares($sql)), function ($row) use ($from) { return $row['doc_id'] >= (int) $from[1]; }));
	}
	if (strpos($sql, 'SELECT t.id, IF(') === 0) {
		preg_match("/t\.id <= '(\d+)'/", $sql, $to);
		return array_values(array_filter(array_map(function ($row) { return array('id' => $row['id'], 'amount' => signed($row, 'amount')); }, counted($sql)), function ($row) use ($to) { return $row['id'] <= (int) $to[1]; }));
	}
	if (strpos($sql, 'SELECT d.*') === 0) {
		preg_match("/d\.doc_id = '(\d+)'/", $sql, $key);
		return array_values(array_filter(squares($sql), function ($row) use ($key) { return $row['doc_id'] === (int) $key[1]; }));
	}
	return array();
}
function db_item($sql)
{
	if (strpos($sql, 'FROM erp_accounts') !== false) {
		return array('id' => 2, 'currency' => BASE_CURRENCY_CODE, 'balance_fc' => 777);
	}

	preg_match('/t\.id NOT IN \(([\d, ]+)\)/', $sql, $without);
	$without = array_map('intval', explode(',', $without[1] ?? ''));
	$rows = array_diff_key(counted($sql), array_flip($without));
	$base = array_sum(array_map(function ($row) { return signed($row, 'amount_base'); }, $rows));

	foreach (array_diff_key(squares($sql), array_flip($without)) as $square) {
		$base += signed($square, 'amount_base');
	}

	return array('amount' => array_sum(array_map(function ($row) { return signed($row, 'amount'); }, $rows)), 'base' => $base,
		'last_id' => $rows ? max(array_keys($rows)) : 0, 'last_date' => $rows ? max(array_column($rows, 'doc_date')) : '');
}
function erp_account_post($movement)
{
	$id = count($GLOBALS['ledger']) + 1;
	$GLOBALS['ledger'][$id] = $movement + array('id' => $id, 'exchange_rate' => 1);
	$GLOBALS['_erp_tx_moves'][2][$id] = array('currency' => $movement['currency'], 'kind' => $movement['kind'], 'doc_type' => $movement['doc_type'],
		'doc_id' => $movement['doc_id'], 'reverses' => $movement['reverses'] ?? 0, 'created_by' => 1, 'doc_date' => $movement['doc_date']);
	return $id;
}

require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';

$ok = true;

foreach ($postings as $rows) {
	$GLOBALS['_erp_tx_moves'] = array();
	$GLOBALS['_erp_tx_withdrawn'] = array();

	foreach ($rows as $row) {
		list($currency, $amount, $rate, $date) = $row;
		$reverses = $row[4] ?? 0;
		erp_account_post(array('account_id' => 2, 'doc_date' => $date, 'kind' => 'collection', 'direction' => ($amount > 0) ? 'debit' : 'credit',
			'amount' => abs($amount), 'currency' => $currency, 'exchange_rate' => $rate, 'amount_base' => (int) round(abs($amount) * $rate),
			'doc_type' => $reverses ? 'cancel' : 'collection', 'doc_id' => 90, 'reverses' => $reverses));
	}

	$ok = erp_fx_square_settle() && $ok;
}

// "Write the exchange difference" on the account's screen.
function erp_lock_date() { return $GLOBALS['case']['lock'] ?? ''; }
function erp_db_error() { return 'db'; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_tx_begin() { $GLOBALS['_erp_tx_moves'] = array(); $GLOBALS['_erp_tx_withdrawn'] = array(); return true; }
function erp_tx_commit() { return erp_fx_square_settle(); }
function erp_tx_rollback() { return true; }
$lines = empty($case['press']) ? array() : erp_fx_square_lines(array('id' => 2, 'currency' => BASE_CURRENCY_CODE, 'balance_fc' => 777));
$answers = array();

foreach ($case['press'] ?? array() as $currency) {
	$pressed = erp_fx_square_post(2, 1, $currency);
	$answers[] = $pressed['success'] ? $pressed['amount'] : 'refused';
}

$written = array();
$balance = 0;

foreach ($GLOBALS['ledger'] as $row) {
	$balance += signed($row, 'amount_base');

	if ($row['kind'] === 'fx_diff') {
		$written[] = $row['doc_type'] . ' ' . $row['doc_id'] . ' ' . signed($row, 'amount_base') . ' ' . $row['currency'] . ' ' . (($row['doc_date'] === date('Y-m-d')) ? 'today' : $row['doc_date']);
	}
}

$answer = array('ok' => $ok, 'written' => $written, 'balance' => $balance);

echo json_encode(empty($case['press']) ? $answer : $answer + array('lines' => $lines, 'answers' => $answers));
PHP
	);
}

// 30.00 EUR given back at the invoice's 1.14 and paid back at 1.20.
function test_erp_fx_square_home_account_writes_what_a_refund_at_another_rate_left()
{
	$refund = array(array(array('EUR', -3000, 1.14, '2026-12-01')), array(array('EUR', 3000, 1.20, '2026-12-10')));
	$run = erp_fx_square_home_run($refund);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('ok' => true, 'written' => array('fx_square 2 -180 USD 2026-12-10'), 'balance' => 0), $run, 'a buyer, on the day of the refund');

	$supplier = array(array(array('EUR', 3000, 1.14, '2026-12-01')), array(array('EUR', -3000, 1.20, '2026-12-10')));
	pg_assert_same(array('ok' => true, 'written' => array('fx_square 2 180 USD 2026-12-10'), 'balance' => 0), erp_fx_square_home_run($supplier), 'a supplier, the other way round');

	$lira = array(array(array('EUR', -3000, 45.6, '2026-12-01')), array(array('EUR', 3000, 48, '2026-12-10')));
	pg_assert_same(array('ok' => true, 'written' => array('fx_square 2 -7200 TRY 2026-12-10'), 'balance' => 0), erp_fx_square_home_run($lira, array('home' => 'TRY')), 'a shop in lira');

	pg_assert_same(array('ok' => true, 'written' => array('fx_square 2 -180 USD 2026-12-10'), 'balance' => 0), erp_fx_square_home_run($refund, array('fx' => 0)),
		'an order\'s currency with foreign currencies off');
	pg_assert_same(array('ok' => true, 'written' => array(), 'balance' => 180), erp_fx_square_home_run($refund, array('auto' => 0)), 'differences kept by hand');

	// 100.00 EUR in at 1.12 on an invoice at 1.10, cancelled, paid back at 1.20.
	$cancelled = array(array(array('EUR', 10000, 1.10, '2026-12-01')), array(array('EUR', -10000, 1.12, '2026-12-02')),
		array(array('EUR', -10000, 1.10, '2026-12-03')), array(array('EUR', 10000, 1.20, '2026-12-10')));
	pg_assert_same(array('ok' => true, 'written' => array('fx_square 2 200 USD 2026-12-02', 'fx_square 5 -1000 USD 2026-12-10'), 'balance' => 0),
		erp_fx_square_home_run($cancelled), 'a whole order paid back');
}

function test_erp_fx_square_home_account_keeps_each_currency_and_home_money_apart()
{
	$run = erp_fx_square_home_run(array(
		array(array('EUR', 10000, 1.14, '2026-12-01'), array('GBP', 10000, 1.30, '2026-12-01'), array('USD', 5000, 1, '2026-12-01')),
		array(array('EUR', -10000, 1.16, '2026-12-05')),
	));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('ok' => true, 'written' => array('fx_square 4 200 USD 2026-12-05'), 'balance' => 18000), $run, 'the GBP and the home debt stay owed');

	pg_assert_same(array('ok' => true, 'written' => array('fx_square 3 200 USD 2026-12-05', 'fx_square 5 300 USD 2026-12-07'), 'balance' => 0), erp_fx_square_home_run(array(
		array(array('EUR', 10000, 1.14, '2026-12-01'), array('GBP', 10000, 1.30, '2026-12-01')),
		array(array('EUR', -10000, 1.16, '2026-12-05')),
		array(array('GBP', -10000, 1.33, '2026-12-07')),
	)), 'then the GBP on its own day');

	pg_assert_same(array('ok' => true, 'written' => array(), 'balance' => 200), erp_fx_square_home_run(array(
		array(array('EUR', 10000, 1.14, '2026-12-01')), array(array('USD', -11200, 1, '2026-12-05')),
	)), 'a foreign invoice paid in home money');

	pg_assert_same(array('ok' => true, 'written' => array(), 'balance' => -9234), erp_fx_square_home_run(array(
		array(array('TRY', 9520, 0.03, '2026-12-01')), array(array('TRY', -9520, 1, '2026-12-05')),
	), array('fx' => 0)), 'home money an old version wrote under another code');
}

function test_erp_fx_square_home_account_takes_it_back_with_the_movement()
{
	$run = erp_fx_square_home_run(array(
		array(array('EUR', -3000, 1.14, '2026-12-01')),
		array(array('EUR', 3000, 1.20, '2026-12-10')),
		array(array('EUR', -3000, 1.20, date('Y-m-d'), 2)),
		array(array('EUR', 3000, 1.25, date('Y-m-d'))),
		array(array('USD', 5000, 1, date('Y-m-d'))),
	));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('ok' => true, 'written' => array('fx_square 2 -180 USD 2026-12-10', 'cancel 3 180 USD today', 'fx_square 6 -330 USD today'), 'balance' => 5000), $run,
		'written once, reversed with the refund, written again with the next one, untouched by home money');

	pg_assert_same(array('ok' => true, 'written' => array('fx_square 3 200 USD 2026-12-05', 'fx_square 5 300 USD 2026-12-06', 'cancel 4 -200 USD today'), 'balance' => 11400), erp_fx_square_home_run(array(
		array(array('EUR', 10000, 1.14, '2026-12-01'), array('GBP', 10000, 1.30, '2026-12-01')),
		array(array('EUR', -10000, 1.16, '2026-12-05')),
		array(array('GBP', -10000, 1.33, '2026-12-06')),
		array(array('EUR', 10000, 1.16, date('Y-m-d'), 3)),
	)), 'a cancelled EUR receipt leaves the GBP difference');
}

// Balances left while the differences were kept by hand: a line for each
// currency at zero, none for one that is not, and one press for each.
function test_erp_fx_square_home_account_is_written_on_request()
{
	$ledger = array(
		array(array('EUR', -3000, 1.14, '2026-11-01'), array('GBP', 10000, 1.30, '2026-11-02'), array('CHF', 5000, 1.10, '2026-11-03')),
		array(array('EUR', 3000, 1.20, '2026-11-10')),
		array(array('GBP', -10000, 1.33, '2026-11-20'), array('USD', 700, 1, '2026-11-25')),
	);
	$run = erp_fx_square_home_run($ledger, array('auto' => 0, 'lock' => '2026-11-15', 'press' => array('EUR', 'EUR', 'CHF', 'USD', 'GBP', '')));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('lines' => array(
		array('currency' => 'EUR', 'base' => 180, 'last_date' => '2026-11-10', 'date' => '2026-11-16'),
		array('currency' => 'GBP', 'base' => -300, 'last_date' => '2026-11-20', 'date' => '2026-11-20'),
	), 'open' => array('CHF')), $run['lines'], 'the EUR day is locked, so its line names the first open one');
	pg_assert_same(array(180, 'refused', 'refused', 'refused', 300, 'refused'), $run['answers'], 'a second press, an open currency and home money write nothing');
	pg_assert_same(array('fx_square 4 -180 USD 2026-11-16', 'fx_square 5 300 USD 2026-11-20'), $run['written']);
	pg_assert_same(5500 + 700, $run['balance'], 'what is still owed stays');
}

function test_erp_fx_square_line_says_side_and_day()
{
	if (!defined('DATE_FORMAT')) {
		define('DATE_FORMAT', 'day_month');
	}

	$line = array('currency' => 'EUR', 'base' => 180, 'last_date' => '2026-11-10', 'date' => '2026-11-10');

	pg_assert_contains('exchange loss', erp_fx_square_line_day($line), 'they owe it and never will');
	pg_assert_contains('the day of the last movement in EUR', erp_fx_square_line_day($line));
	pg_assert_contains('exchange gain', erp_fx_square_line_day(array('base' => -180) + $line));
	pg_assert_contains('the first open day', erp_fx_square_line_day(array('date' => '2026-12-01') + $line));
}

function test_erp_fx_square_holds_an_invoice_only_while_nothing_it_counted_changed()
{
	$square = function ($id, $reversal_id = 0) { return array('id' => $id, 'reversal_id' => $reversal_id, 'doc_type' => 'fx_square'); };
	$own = function ($id, $reversal_id) { return array('id' => $id, 'reversal_id' => $reversal_id, 'doc_type' => 'fx_diff'); };

	pg_assert_true(erp_fx_square_holds(array($square(10)), 9), 'all of it was on the account');
	pg_assert_true(!erp_fx_square_holds(array($square(10)), 11), 'money that came later');
	pg_assert_true(!erp_fx_square_holds(array($square(10)), 0), 'an invoice with no movement');
	pg_assert_true(!erp_fx_square_holds(array($square(10, 12)), 9), 'reversed');
	pg_assert_true(!erp_fx_square_holds(array($square(10, 30), $square(20)), 9), 'the later one was worked out with the first in place');
	pg_assert_true(erp_fx_square_holds(array($square(10, 15), $square(20)), 9), 'the later one counted it after the first had gone');
	pg_assert_true(erp_fx_square_holds(array($square(10), $square(20, 30)), 9), 'a later one going changes nothing for the first');
	pg_assert_true(!erp_fx_square_holds(array($own(8, 30), $square(20)), 7), 'its own difference was counted, then reversed');
	pg_assert_true(erp_fx_square_holds(array($own(8, 15), $square(20)), 7), 'reversed before the account was square');
}

function test_erp_fx_square_of_finds_the_difference_a_movement_was_counted_in()
{
	// Two runs to zero: 1..2 and 4..6; the differences are keyed on 2 and 6.
	$moves = array(
		array('id' => 1, 'amount' => 100), array('id' => 2, 'amount' => -100),
		array('id' => 4, 'amount' => 50), array('id' => 5, 'amount' => 50), array('id' => 6, 'amount' => -100),
	);

	pg_assert_same(2, erp_fx_square_of($moves, array(2, 6), 1));
	pg_assert_same(2, erp_fx_square_of($moves, array(2, 6), 2));
	pg_assert_same(6, erp_fx_square_of($moves, array(6), 4));
	pg_assert_same(6, erp_fx_square_of($moves, array(6), 6));
	pg_assert_same(0, erp_fx_square_of($moves, array(6), 1), 'the account was square before that run began');
	pg_assert_same(0, erp_fx_square_of($moves, array(2), 5), 'a movement after it');
}

function test_erp_fx_square_settles_inside_the_commit()
{
	$ledger = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');
	$commit = substr($ledger, strpos($ledger, 'function erp_tx_commit('), 700);

	pg_assert_true(strpos($commit, 'erp_fx_square_settle()') < strpos($commit, 'mysqli_commit('), 'before the commit, so a refusal rolls all of it back');
	pg_assert_contains("\$GLOBALS['_erp_tx_withdrawn'][] = (int) \$ledger_id;", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/cash.php'),
		'a cancelled receipt and a bounced cheque name the movement they withdraw');
}

// A form inside a form is dropped: both buttons of the Balance card stand in
// the account form and name a form printed after it.
function test_erp_account_balance_card_buttons_send_their_own_forms()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_account.php');
	$form = substr($screen, strpos($screen, '<form name="form" id="erp_account_form"'));
	$inside = substr($form, 10, strpos($form, '</form>') - 10);

	pg_assert_true(strpos($inside, '<form') === false, 'no form inside the account form');
	pg_assert_contains('$output_fx_square_form . $output_late_fee_form', substr($form, strpos($form, '</form>'), 80));
	pg_assert_contains('form="erp_fx_square_form"', $screen);
	pg_assert_contains("erp_late_fee_panel(\$account, '', '', 'account', 'erp_late_fee_form', \$late_fee_from)", $screen);
}
