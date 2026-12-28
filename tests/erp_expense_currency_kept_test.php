<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency of an expense while foreign currencies are switched
 * off (includes/erp/expenses.php, erp_expense_save_check(), and the change
 * form add_erp_expense.php). The save put the home currency in place of the
 * one it was given, so a 100 USD expense left to pay, changed after the switch
 * was turned off (a new description, through the panel or the API), was kept
 * as 100 TRY at rate 1, and a repeat in USD wrote its next expense the same
 * way. A currency the ERP no longer works in is refused now, as an invoice
 * draft's is. Run in a PHP process of its own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Checks a save of expense $id (0 for a new one) in $currency with foreign
// currencies off. The stored expense 7 is 100 USD at rate 35. Returns
// erp_expense_save_check()'s answer, or null when PHP cannot be started.
function erp_expense_currency_kept_test_run($id, $currency)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgexpcur');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return addslashes((string) $value); }
function prepare_form_data_for_output($value, $type) { return (string) $value; }
function waf_table_has_column($table, $column) { return true; }
function erp_lock_refusal($date) { return ''; }
function erp_base_currency() { return 'TRY'; }
function erp_fx_enabled() { return false; }
// As includes/erp/fx.php answers with foreign currencies off: the home one.
function erp_fx_currency_allowed($currency) { return strtoupper(trim((string) $currency)) === 'TRY'; }
function erp_tax_number_check($value) { return array('error' => '', 'value' => (string) $value); }

function db_item($sql)
{
	if (strpos($sql, 'FROM erp_expense_categories') !== false) {
		return array('id' => 2, 'is_active' => 1);
	}
	if (strpos($sql, 'FROM erp_expenses') !== false) {
		return array('id' => 7, 'status' => 'unpaid', 'expense_date' => '2026-11-02', 'category_id' => 2, 'currency' => 'USD',
			'exchange_rate' => 35, 'exchange_rate_date' => '2026-11-02', 'exchange_rate_source' => 'manual',
			'supplier' => 'Hosting', 'description' => 'Server', 'net_amount' => 10000, 'tax_amount' => 0, 'total_amount' => 10000,
			'tax_rate' => 0, 'tax_deductible' => 1, 'due_date' => '0000-00-00');
	}
	throw new Exception('unexpected db_item: ' . $sql);
}

// No category is paid on the customer's behalf.
function db_value($sql)
{
	if (strpos($sql, 'SELECT on_behalf FROM erp_expense_categories') !== false) { return 0; }
	throw new Exception('unexpected db_value: ' . $sql);
}
function db_items($sql) { throw new Exception('unexpected db_items: ' . $sql); }

require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/expenses.php';

$checked = erp_expense_save_check(array(
	'expense_date' => '2026-11-02',
	'category_id' => 2,
	'supplier' => 'Hosting',
	'description' => 'Server, renewed',
	'currency' => $currency,
	'exchange_rate' => ($currency === 'TRY') ? 1 : 35,
	'amount' => 10000,
	'includes_tax' => true,
	'tax_rate' => 0,
), $id);

echo json_encode(array('error' => $checked['error'], 'field' => $checked['field'], 'columns' => $checked['columns']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$id = ' . var_export((int) $id, true) . ";\n"
		. '$currency = ' . var_export((string) $currency, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !array_key_exists('error', $result)) {
		return array('run_error' => implode("\n", $lines));
	}

	return $result;
}

// A USD expense changed with foreign currencies off is refused, not kept as
// the same figure in the home currency.
function test_erp_expense_currency_kept_foreign_change_is_refused_when_off()
{
	$run = erp_expense_currency_kept_test_run(7, 'USD');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['run_error']), isset($run['run_error']) ? $run['run_error'] : '');
	pg_assert_same('That currency is not enabled for the ERP.', $run['error']);
	pg_assert_same('currency', $run['field']);
}

// A new expense in USD (a repeat's next one) is refused the same way.
function test_erp_expense_currency_kept_new_foreign_is_refused_when_off()
{
	$run = erp_expense_currency_kept_test_run(0, 'USD');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['run_error']), isset($run['run_error']) ? $run['run_error'] : '');
	pg_assert_same('currency', $run['field']);
}

// One in the home currency is still taken.
function test_erp_expense_currency_kept_home_currency_still_saves()
{
	$run = erp_expense_currency_kept_test_run(0, 'TRY');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['run_error']), isset($run['run_error']) ? $run['run_error'] : '');
	pg_assert_same('', $run['error']);
	pg_assert_same('TRY', $run['columns']['currency']);
	pg_assert_same(10000, (int) $run['columns']['total_base']);
}

// The change form sends the stored currency and rate with foreign currencies
// off, so the save above can refuse it; it used to send the home currency.
function test_erp_expense_currency_kept_change_form_sends_the_stored_currency()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_expense.php');
	$start = strpos($source, '$rate_source = \'base\';');
	$block = substr($source, $start, (int) strpos($source, '$typed_tax = ', $start) - $start);

	pg_assert_true($start !== false, 'the currency block is found');
	pg_assert_true(strpos($block, '$currency = strtoupper((string) $existing[\'currency\']);') !== false, 'a stored expense keeps its currency');
	pg_assert_true(strpos($block, '$exchange_rate = (float) $existing[\'exchange_rate\'];') !== false, 'and its rate');
}
