<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund given as store credit when the order's money came in another
 * currency than its invoice's (includes/erp/settlement.php): the money counts
 * at the rate of its own day, what the rate did goes with the last piece, and
 * the account ends at zero.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

function erp_store_credit_other_row($currency, $amount, $base, $date = '2026-12-10')
{
	return array('currency' => $currency, 'amount' => $amount, 'amount_base' => $base, 'doc_date' => $date);
}

// A shop in dollars: the euro's rate by day.
function erp_store_credit_other_rate($code, $date)
{
	$euro = array('2026-12-10' => 1.12, '2026-12-11' => 1.16, '2026-12-20' => 1.20);

	return ($code === 'USD') ? 1.0 : (($code === 'JPY') ? 0.0067 : ($euro[$date] ?? 1.14));
}

// An invoice of 100.00 EUR at 1.14, given back in the pieces named. Returns
// the entries and what the account is left with in the home currency.
function erp_store_credit_other_run($receipts, $pieces, $refunds = array(), $total = 10000, $currency = 'EUR', $rate = 1.14)
{
	$money = erp_store_credit_money_count($receipts, $refunds, $currency, $rate, $total, 'erp_store_credit_other_rate');
	$posted = array('amount' => 0, 'base' => 0, 'difference' => 0);
	$entries = array();

	foreach ($pieces as $piece) {
		$entry = erp_store_credit_entry($posted['amount'] + $piece, $posted, $money, $rate);
		$entries[] = $entry;
		$posted['amount'] += $entry['amount'];
		$posted['base'] += $entry['base'] + $entry['difference'];
		$posted['difference'] += $entry['difference'];
	}

	return array('entries' => $entries, 'left' => $posted['base'] + array_sum(array_column($refunds, 'amount_base')) - array_sum(array_column($receipts, 'amount_base')));
}

function erp_store_credit_other_entry($amount, $base, $difference = 0)
{
	return array('amount' => $amount, 'base' => $base, 'difference' => $difference);
}

function test_erp_store_credit_other_currency_counts_at_its_own_day()
{
	$entry = 'erp_store_credit_other_entry';

	pg_assert_same(array('entries' => array($entry(10000, 11400, -200)), 'left' => 0),
		erp_store_credit_other_run(array(erp_store_credit_other_row('USD', 11200, 11200)), array(10000)), '112.00 USD on a day at 1.12');
	pg_assert_same(array('entries' => array($entry(10000, 11400, 200)), 'left' => 0),
		erp_store_credit_other_run(array(erp_store_credit_other_row('USD', 11600, 11600, '2026-12-11')), array(10000)), '116.00 USD on a day at 1.16');
	pg_assert_same(array('entries' => array($entry(9825, 11200, 0)), 'left' => 0),
		erp_store_credit_other_run(array(erp_store_credit_other_row('USD', 11200, 11200, '2026-01-01')), array(10000)), 'no rate recorded: the invoice\'s, and no cent of a difference');
}

function test_erp_store_credit_other_currency_part_returns_add_up()
{
	$entry = 'erp_store_credit_other_entry';
	$receipts = array(erp_store_credit_other_row('USD', 11200, 11200));

	pg_assert_same(array('entries' => array($entry(3333, 3800), $entry(6667, 7600, -200)), 'left' => 0),
		erp_store_credit_other_run($receipts, array(3333, 6667)), 'two pieces');
	pg_assert_same(array('entries' => array($entry(3000, 3420)), 'left' => 3420 - 11200),
		erp_store_credit_other_run($receipts, array(3000)), 'a part alone: nothing has closed');
	pg_assert_same(array('entries' => array($entry(10000, 11400, -200), $entry(0, 0)), 'left' => 0),
		erp_store_credit_other_run($receipts, array(10000, 500)), 'nothing twice');
}

function test_erp_store_credit_other_currency_overpaid_money_stays()
{
	// 115.00 USD at 1.12 is 102.68 EUR: 3.00 USD more than the invoice's 112.00.
	$run = erp_store_credit_other_run(array(erp_store_credit_other_row('USD', 11500, 11500)), array(10000));
	pg_assert_same(array(array(10000, 11400, -200), -300), array(array_values($run['entries'][0]), $run['left']), 'in the buyer\'s favour, at what it came in at');
}

function test_erp_store_credit_other_currency_beside_the_invoices_own()
{
	// 50.00 EUR allocated to the invoice, whose closing writes their own
	// difference, and 56.00 USD: only the dollars' part is counted here.
	$receipts = array(erp_store_credit_other_row('EUR', 5000, 5800, '2026-12-11'), erp_store_credit_other_row('USD', 5600, 5600));
	pg_assert_same(array(erp_store_credit_other_entry(10000, 11400, -100)), erp_store_credit_other_run($receipts, array(10000))['entries']);

	// The invoice's own currency alone: the rules of a closing invoice hold.
	pg_assert_same(array(erp_store_credit_other_entry(10000, 11400)),
		erp_store_credit_other_run(array(erp_store_credit_other_row('EUR', 10000, 11600)), array(10000))['entries']);

	// 60.00 USD of it had gone back on a day at 1.20: 50.00 EUR.
	pg_assert_same(array('entries' => array(erp_store_credit_other_entry(5000, 5700, -500)), 'left' => 0),
		erp_store_credit_other_run(array(erp_store_credit_other_row('USD', 11200, 11200)), array(5000), array(erp_store_credit_other_row('USD', 6000, 6000, '2026-12-20'))));

	// 3,333 yen paid with 22.33 dollars: the cent's rounding hides a yen.
	pg_assert_same(array('entries' => array(erp_store_credit_other_entry(333300, 2233, 0)), 'left' => 0),
		erp_store_credit_other_run(array(erp_store_credit_other_row('USD', 2233, 2233)), array(333300), array(), 333300, 'JPY', 0.0067));
}

// The receipt was cancelled, which took the difference back; the one recorded
// in its place on another day brings its own, and only then.
function test_erp_store_credit_other_currency_written_again_after_a_cancel()
{
	$money = erp_store_credit_money_count(array(erp_store_credit_other_row('USD', 11600, 11600, '2026-12-11')), array(), 'EUR', 1.14, 10000, 'erp_store_credit_other_rate');
	$posted = array('amount' => 10000, 'base' => 11400, 'difference' => 0);

	pg_assert_same(erp_store_credit_other_entry(0, 0, 200), erp_store_credit_entry(10000, $posted + array('withdrawn' => true), $money, 1.14));
	pg_assert_same(erp_store_credit_other_entry(0, 0), erp_store_credit_entry(10000, $posted + array('withdrawn' => false), $money, 1.14), 'an old record is not repaired');

	$none = erp_store_credit_money_count(array(), array(), 'EUR', 1.14, 10000, 'erp_store_credit_other_rate');
	pg_assert_same(erp_store_credit_other_entry(0, 0), erp_store_credit_entry(10000, $posted + array('withdrawn' => true), $none, 1.14), 'no receipt yet');
}

// A cancelled receipt, a cancelled payment back and a bounced cheque all take
// their allocations off here, and the order's difference goes on their day.
function test_erp_store_credit_other_currency_difference_goes_with_the_receipt()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('ERP_FX_ENABLED', 1);
function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return (string) $value; }
function erp_lock_date() { return ''; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_overdue_column_exists($table, $column) { return true; }
function db_value($sql) { return (strpos($sql, 'SELECT c.order_id') === 0) ? 9 : 0; }
function db_item($sql) { return array(); }
function db_items($sql)
{
	return ((strpos($sql, "d.doc_type = 'store_credit_order'") !== false) && (strpos($sql, "d.doc_id = '9'") !== false))
		? array(array('id' => 7, 'account_id' => 2, 'doc_date' => '2026-12-12', 'direction' => 'credit', 'amount' => 200, 'amount_base' => 200, 'currency' => 'USD', 'description' => '')) : array();
}
$GLOBALS['posted'] = array();
function erp_account_post($m) { $GLOBALS['posted'][] = $m['kind'] . ' ' . $m['doc_type'] . ' ' . $m['doc_id'] . ' ' . $m['direction'] . ' ' . $m['amount'] . ' ' . $m['doc_date']; return 8; }
function erp_account_refresh_balance($id) { return true; }
foreach (array('money', 'fx', 'settlement', 'cash') as $file) { require $pg_dir . '/includes/erp/' . $file . '.php'; }
echo json_encode(array('ok' => erp_txn_unsettle_all(71, 1, '2026-12-20'), 'posted' => $GLOBALS['posted']));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('ok' => array(), 'posted' => array('fx_diff cancel 7 debit 200 2026-12-20')), $run);
	}
}

// Money allocated in another currency leaves the invoice without a difference
// of its own (erp_fx_post_difference()), so the same money is never in two.
function test_erp_store_credit_other_currency_is_not_beside_the_invoices_difference()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'USD');
define('ERP_FX_ENABLED', 1);
function escape($value) { return (string) $value; }
function db_value($sql) { return (strpos($sql, 'SELECT exchange_rate') === 0) ? '1.14' : ((strpos($sql, "t.currency <> 'EUR'") !== false) ? 1 : 0); }
$GLOBALS['posted'] = 0;
function erp_account_post($m) { $GLOBALS['posted']++; return 8; }
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/fx.php';
echo json_encode(array('ok' => erp_fx_post_difference(array('id' => 4, 'account_id' => 2, 'direction' => 'sales', 'currency' => 'EUR')), 'posted' => $GLOBALS['posted']));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('ok' => true, 'posted' => 0), $run);
	}
}

// The Refund step of the order card and the store credit read the order's
// money through the same functions.
function test_erp_store_credit_other_currency_has_one_reader()
{
	$flow = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
	$settlement = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

	foreach (array('erp_order_money_rows(', 'erp_fx_money_sum(', 'erp_fx_day_rate(') as $reader) {
		pg_assert_contains($reader, $flow);
		pg_assert_contains($reader, $settlement);
	}

	pg_assert_contains("(\$entry['difference'] !== 0) && erp_fx_auto_diff()", $settlement, 'no row while the differences are kept by hand');
}
