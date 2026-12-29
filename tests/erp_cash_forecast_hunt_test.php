<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the repeating invoices the cash forecast counts
 * (includes/erp/cash_forecast.php). A repeat whose invoice was cancelled is
 * stopped by its next run and writes nothing, but the forecast went on
 * counting every one of its coming invoices as money in until that run, a
 * month or more away. Run in a PHP process of its own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Collects the forecast's items over 90 days from 2026-12-15 with two
// running repeats: one whose invoice still stands, one whose invoice was
// cancelled. Null when PHP cannot be started.
function erp_cash_forecast_hunt_test_run($open_invoices = array(), $money_held = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpforecast');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return addslashes((string) $value); }
function waf_table_has_column($table, $column) { return true; }
function erp_base_currency() { return 'TRY'; }
function pg_currency_minor_step($code) { return 1; }
function erp_fx_enabled() { return false; }
function erp_fx_money_currency($row, $fx_on = null) { return (string) $row['currency']; }
function erp_home_unit() { return 1; }
function erp_aging_open_base($open, $total, $total_base, $step = 1) { return (int) round($total_base * $open / $total); }
function erp_overdue_orders($rows) { return array(); }
function erp_aging_invoices($direction, $today)
{
	global $open_invoices;

	return array_values(array_filter($open_invoices, function ($row) use ($direction) {
		return ($direction === '') || ($row['direction'] === $direction);
	}));
}
function erp_aging_unallocated($open_rows, $direction, $as_of)
{
	global $money_held;

	return $money_held[$direction] ?? array();
}
function erp_expenses_ready() { return false; }
function erp_cheques_ready() { return false; }
function erp_account_due_date($account_id, $issue_date) { return (string) $issue_date; }

function db_items($sql)
{
	if (strpos($sql, 'FROM erp_invoice_recurrences') !== false) {
		// What the database hands back: the source invoice's status only
		// when the query asks for it.
		$rows = array(
			array('id' => 1, 'account_id' => 7, 'account_title' => 'Standing', 'status' => 'active', 'next_date' => '2027-01-10',
				'every_months' => 1, 'day_of_month' => 10, 'end_date' => '0000-00-00', 'currency' => 'TRY', 'grand_total' => 120000,
				'source_status' => 'issued', 'form_data' => '{"due_days":10,"lines":[]}'),
			array('id' => 2, 'account_id' => 8, 'account_title' => 'Cancelled', 'status' => 'active', 'next_date' => '2027-01-20',
				'every_months' => 1, 'day_of_month' => 20, 'end_date' => '0000-00-00', 'currency' => 'TRY', 'grand_total' => 50000,
				'source_status' => 'cancelled'),
		);

		if (strpos($sql, 'AS source_status') === false) {
			foreach ($rows as $index => $row) {
				unset($rows[$index]['source_status']);
			}
		}

		return $rows;
	}

	if (strpos($sql, 'SELECT id, payment_days FROM erp_accounts') === 0) {
		return array();
	}

	if (strpos($sql, 'FROM erp_expense_recurrences') !== false) {
		return array();
	}

	throw new Exception('unexpected db_items: ' . $sql);
}

require $pg_dir . '/includes/erp/expense_recurring.php';
require $pg_dir . '/includes/erp/invoice_recurring.php';
require $pg_dir . '/includes/erp/cash_forecast.php';

echo json_encode(erp_cash_forecast_items('2026-12-15', 90));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$open_invoices = ' . var_export($open_invoices, true) . ";\n"
		. '$money_held = ' . var_export($money_held, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['items'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// Only the repeat whose invoice still stands brings money in; the one whose
// invoice was cancelled counts nothing.
function test_erp_cash_forecast_hunt_cancelled_source_repeats_count_nothing()
{
	$run = erp_cash_forecast_hunt_test_run();

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');

	$sources = array();
	$total = 0;

	foreach ($run['items'] as $item) {
		$sources[] = (int) $item['source_id'];
		$total += (int) $item['amount'];
	}

	pg_assert_same(array(1, 1, 1), $sources, 'the standing repeat on 2027-01-10, 02-10 and 03-10 only');
	pg_assert_same(360000, $total, 'three times 1,200.00');
	pg_assert_same(array('2027-01-20', '2027-02-20', '2027-03-20'), array_column($run['items'], 'date'), 'due the ten days after each that its invoices get');
}

// Money an account holds unmatched came through a till already: it is taken
// off the account's oldest open documents in its own currency, and what is
// left of them is all that is still expected.
function test_erp_cash_forecast_hunt_money_on_account_is_not_expected_again()
{
	$invoice = function ($id, $direction, $account_id, $due, $currency, $open, $open_base) {
		return array('id' => $id, 'direction' => $direction, 'account_id' => $account_id, 'effective_due' => $due, 'currency' => $currency,
			'exchange_rate' => ($open === $open_base) ? 1 : 2, 'open' => $open, 'open_base' => $open_base, 'full_number' => 'INV' . $id, 'title' => 'T', 'on_road' => 0);
	};

	$run = erp_cash_forecast_hunt_test_run(array(
		$invoice(1, 'sales', 3, '2026-10-07', 'TRY', 18000, 18000),
		$invoice(2, 'sales', 3, '2026-11-07', 'TRY', 18000, 18000),
		$invoice(3, 'sales', 6, '2026-11-07', 'EUR', 12000, 24000),
		$invoice(4, 'sales', 6, '2026-11-08', 'TRY', 5000, 5000),
		$invoice(5, 'purchase', 3, '2026-11-09', 'TRY', 7000, 7000),
	), array(
		'sales' => array(3 => array('TRY' => array('amount' => 20000, 'amount_base' => 20000)), 6 => array('EUR' => array('amount' => 6000, 'amount_base' => 12000))),
	));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');

	$left = array();

	foreach ($run['items'] as $item) {
		if ($item['source'] === 'invoice') {
			$left[(int) $item['source_id']] = (int) $item['amount'];
		}
	}

	pg_assert_same(array(2 => 16000, 3 => 12000, 4 => 5000, 5 => 7000), $left, 'the oldest is covered, the next in part, another currency and side stay');
	pg_assert_same(32000, (int) ($run['held'] ?? 0), 'what was taken off');
}
