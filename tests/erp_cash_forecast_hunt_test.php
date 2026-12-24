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
function erp_cash_forecast_hunt_test_run()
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
function erp_aging_invoices($direction, $today) { return array(); }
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
