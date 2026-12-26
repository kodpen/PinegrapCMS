<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the run of repeating expenses (erp_expense_recurring_run(),
 * includes/erp/expense_recurring.php) against a database kept in memory: a
 * run that stops half way, a repeat changed while the run is under way, a
 * date skipped in a locked period, and the words a repeat is written and
 * refused with. Each run is a PHP process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php');

// Runs the repeats due on $today over one recurrence row. $setup is PHP put
// before the run: it may set $GLOBALS['on_save'], called with the data of
// each expense and answering '' (saved), an error, or exiting. Returns the
// row as the database keeps it, the expenses kept and the run's answer; null
// when PHP cannot be started.
function erp_expense_repeats_hunt_run($recurrence, $today, $setup = '')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgexprep');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

class db { public static $con = null; }

$GLOBALS['row'] = $row;
$GLOBALS['expenses'] = array();
$GLOBALS['kept'] = null;
$GLOBALS['depth'] = 0;
$GLOBALS['affected'] = 0;
$GLOBALS['result'] = null;
$GLOBALS['lock'] = '';
$GLOBALS['rate'] = array('rate' => 40.0, 'rate_date' => '2026-01-01', 'source' => 'tcmb');
$GLOBALS['category'] = array('id' => 2, 'name' => 'Rent', 'is_active' => 1);
$GLOBALS['on_save'] = function ($data) { return ''; };
$GLOBALS['on_list'] = function () { };
$GLOBALS['told'] = array();

// What a connection that closes inside a transaction leaves behind.
register_shutdown_function(function () {
	if ($GLOBALS['depth'] > 0) {
		erp_tx_rollback();
	}
	print json_encode(array('row' => $GLOBALS['row'], 'expenses' => $GLOBALS['expenses'], 'result' => $GLOBALS['result'], 'told' => $GLOBALS['told']));
});

function lang($text)
{
	if (!is_array($text)) { return (string) $text; }
	$out = (string) $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function escape($value) { return (string) $value; }
function erp_alert_expense_repeat($id, $kind, $date) { $GLOBALS['told'][] = $GLOBALS['depth'] . ' #' . $id . ' ' . $kind . ' ' . $date; return 1; }
function prepare_form_data_for_output($value, $type) { return (string) $value; }
function get_month_name_from_number($number) { return date('F', mktime(0, 0, 0, (int) $number, 1, 2026)); }
function waf_table_has_column($table, $column) { return true; }
function erp_expenses_ready() { return true; }
function erp_base_currency() { return 'TRY'; }
function erp_fx_rate_for($currency, $date) { return $GLOBALS['rate']; }
function erp_lock_date() { return $GLOBALS['lock']; }
function erp_lock_refusal($date) { return (($GLOBALS['lock'] !== '') && ($date <= $GLOBALS['lock'])) ? 'locked' : ''; }
function erp_db_error() { return ''; }

function erp_tx_begin()
{
	if ($GLOBALS['depth'] === 0) { $GLOBALS['kept'] = array($GLOBALS['row'], $GLOBALS['expenses']); }
	$GLOBALS['depth']++;
	return true;
}
function erp_tx_depth() { return $GLOBALS['depth']; }
function erp_tx_commit() { $GLOBALS['depth'] = max(0, $GLOBALS['depth'] - 1); return true; }
function erp_tx_rollback()
{
	if ($GLOBALS['depth'] > 0) { list($GLOBALS['row'], $GLOBALS['expenses']) = $GLOBALS['kept']; }
	$GLOBALS['depth'] = 0;
	return true;
}

function erp_expense_save($data, $user_id = 0, $id = 0)
{
	erp_tx_begin();
	$GLOBALS['expenses'][] = array('date' => $data['expense_date'], 'amount' => $data['amount'], 'description' => $data['description']);
	$error = call_user_func($GLOBALS['on_save'], $data);
	if ($error !== '') {
		// Its own transaction undone, as the real one does.
		if ($GLOBALS['depth'] > 0) { erp_tx_rollback(); }
		return array('success' => false, 'id' => 0, 'error' => $error, 'field' => '');
	}
	erp_tx_commit();
	return array('success' => true, 'id' => 100 + count($GLOBALS['expenses']), 'error' => '', 'field' => '');
}

function repeats_where($sql)
{
	$where = substr($sql, (int) strpos($sql, 'WHERE'));
	preg_match_all("/(\\w+) = '([^']*)'/", $where, $all, PREG_SET_ORDER);
	foreach ($all as $one) {
		if ((string) $GLOBALS['row'][$one[1]] !== $one[2]) { return false; }
	}
	return true;
}
function db($sql)
{
	$GLOBALS['affected'] = 0;
	if (strpos($sql, 'UPDATE erp_expense_recurrences') === false) { return true; }
	if (!repeats_where($sql)) { return true; }
	$sets = substr($sql, 0, (int) strpos($sql, 'WHERE'));
	preg_match_all("/(\\w+) = (?:'([^']*)'|(\\w+ \\+ 1)|(\\d+))/", $sets, $all, PREG_SET_ORDER);
	foreach ($all as $one) {
		$GLOBALS['row'][$one[1]] = !empty($one[3]) ? ((int) $GLOBALS['row'][$one[1]] + 1) : (isset($one[4]) ? $one[4] : $one[2]);
	}
	$GLOBALS['affected'] = 1;
	return true;
}
function erp_query($sql) { return db($sql); }
function erp_affected() { return $GLOBALS['affected']; }
function db_item($sql)
{
	if (strpos($sql, 'erp_expense_categories') !== false) { return $GLOBALS['category']; }
	if (strpos($sql, 'SELECT on_behalf FROM erp_expenses') !== false) { return array('on_behalf' => 0); }
	return repeats_where($sql) ? $GLOBALS['row'] : null;
}
function db_value($sql) { return 0; }
function db_items($sql)
{
	$rows = (($GLOBALS['row']['status'] === 'active') && ($GLOBALS['row']['next_date'] <= $today = $GLOBALS['today'])) ? array($GLOBALS['row']) : array();
	call_user_func($GLOBALS['on_list']);
	return $rows;
}

$GLOBALS['today'] = $today;
/* setup */
// The count of changed rows is the memory's, not a connection's.
$source = str_replace('mysqli_affected_rows(db::$con)', 'erp_affected()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php'));
eval('?>' . $source);
$GLOBALS['result'] = erp_expense_recurring_run($today);
PHP;

	$row = $recurrence + array('id' => 5, 'source_expense_id' => 1, 'category_id' => 2, 'supplier' => 'Landlord', 'supplier_tax_number' => '',
		'description' => 'Shop rent', 'currency' => 'TRY', 'amount' => 100000, 'includes_tax' => 1, 'tax_rate' => '20.000', 'tax_deductible' => 1,
		'every_months' => 1, 'day_of_month' => 5, 'due_days' => 0, 'pay_mode' => 'unpaid', 'cash_account_id' => 0, 'payment_method' => '',
		'next_date' => '2026-12-05', 'end_date' => '0000-00-00', 'occurrences' => 0, 'last_expense_id' => 0, 'last_error' => '',
		'status' => 'active', 'stopped_at' => 0, 'stopped_by' => 0, 'created_by' => 1, 'updated_at' => 0);

	$head = "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$today = " . var_export($today, true) . ";\n\$row = " . var_export($row, true) . ";\n";
	file_put_contents($file, $head . str_replace('/* setup */', $setup, $script));

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d date.timezone=UTC ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);
	pg_assert_true(is_array($answer), 'the run answered: ' . implode("\n", $output));

	return $answer;
}

function test_erp_expense_repeats_hunt_run_writes_and_moves_on()
{
	if (($run = erp_expense_repeats_hunt_run(array('next_date' => '2026-10-31', 'day_of_month' => 31), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same(array('2026-10-31', '2026-11-30'), array_column($run['expenses'], 'date'), 'both months are written');
	pg_assert_same('2026-12-31', $run['row']['next_date'], 'the last day of the month is kept');
	pg_assert_same(2, (int) $run['row']['occurrences'], 'and counted');
	pg_assert_same(2, $run['result']['written'], 'and said');
}

// The date was moved on in a statement of its own before the expense was
// written: a run that ended between the two left the month out for good.
function test_erp_expense_repeats_hunt_run_that_dies_loses_no_month()
{
	if (($run = erp_expense_repeats_hunt_run(array(), '2026-12-22', '$GLOBALS["on_save"] = function ($data) { exit; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['expenses'], 'nothing was written');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'the date waits for the next run');
	pg_assert_same('active', $run['row']['status'], 'the repeat goes on');
}

function test_erp_expense_repeats_hunt_last_date_that_dies_does_not_stop_the_repeat()
{
	if (($run = erp_expense_repeats_hunt_run(array('end_date' => '2026-12-31'), '2026-12-22', '$GLOBALS["on_save"] = function ($data) { exit; };')) === null) {
		return;
	}

	pg_assert_same('active', $run['row']['status'], 'its last expense is still to come');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'on its date');
}

function test_erp_expense_repeats_hunt_refused_date_waits_with_the_reason()
{
	if (($run = erp_expense_repeats_hunt_run(array('end_date' => '2026-12-31'), '2026-12-22', '$GLOBALS["on_save"] = function ($data) { return "no money"; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['expenses'], 'nothing was written');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'the date waits');
	pg_assert_same('active', $run['row']['status'], 'the repeat goes on');
	pg_assert_same('no money', $run['row']['last_error'], 'the reason is kept');
}

// The run read its repeats once at the start: an amount corrected while the
// ones before it were written went out with the old figure.
function test_erp_expense_repeats_hunt_run_writes_the_row_as_it_is_now()
{
	if (($run = erp_expense_repeats_hunt_run(array(), '2026-12-22', '$GLOBALS["on_list"] = function () { $GLOBALS["row"]["amount"] = 150000; };')) === null) {
		return;
	}

	pg_assert_same(array(150000), array_map('intval', array_column($run['expenses'], 'amount')), 'the corrected amount');
}

function test_erp_expense_repeats_hunt_run_leaves_a_repeat_stopped_meanwhile()
{
	if (($run = erp_expense_repeats_hunt_run(array(), '2026-12-22', '$GLOBALS["on_list"] = function () { $GLOBALS["row"]["status"] = "stopped"; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['expenses'], 'stopped since the list was read');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'its date stays');
}

// A date skipped in a locked period was said on the repeat and wiped by the
// next month written in the same run, so nobody saw that it is missing.
function test_erp_expense_repeats_hunt_skipped_dates_stay_said()
{
	if (($run = erp_expense_repeats_hunt_run(array('next_date' => '2026-10-05'), '2026-12-22', '$GLOBALS["lock"] = "2026-11-30";')) === null) {
		return;
	}

	pg_assert_same(array('2026-12-05'), array_column($run['expenses'], 'date'), 'only the open month is written');
	pg_assert_same(2, $run['result']['skipped'], 'two are skipped');
	pg_assert_same('2026-10-05, 2026-11-05 were not written: the books are locked up to 2026-11-30.', $run['row']['last_error'], 'both are named');
}

// The skipped dates stood on the repeat's card alone: the bell says each of
// them once, after its commit, and the next run has nothing left to say.
function test_erp_expense_repeats_hunt_skipped_dates_ring_once()
{
	if (($run = erp_expense_repeats_hunt_run(array('next_date' => '2026-10-05'), '2026-12-22', '$GLOBALS["lock"] = "2026-11-30";')) === null) {
		return;
	}

	pg_assert_same(array('0 #5 skipped 2026-10-05', '0 #5 skipped 2026-11-05'), $run['told'], 'each date, outside the transaction');

	$again = erp_expense_repeats_hunt_run(array('next_date' => $run['row']['next_date'], 'last_error' => $run['row']['last_error']), '2026-12-22', '$GLOBALS["lock"] = "2026-11-30";');
	pg_assert_same(array(), $again['told'], 'a second run says nothing again');

	$last = erp_expense_repeats_hunt_run(array('next_date' => '2026-11-05', 'end_date' => '2026-11-30'), '2026-12-22', '$GLOBALS["lock"] = "2026-11-30";');
	pg_assert_same(array('0 #5 skipped 2026-11-05', '0 #5 ended 2026-11-05'), $last['told'], 'the last date of a repeat, and its end');
	pg_assert_same('stopped', $last['row']['status'], 'which ends with it');
}

function test_erp_expense_repeats_hunt_written_date_does_not_ring()
{
	if (($run = erp_expense_repeats_hunt_run(array('end_date' => '2027-01-31'), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same('2027-01-05', $run['row']['next_date'], 'the repeat goes on');
	pg_assert_same(array(), $run['told'], 'and there is nothing to say');
}

// A date that waits stood on the repeat's card alone: a rent missing from the
// books was seen by nobody who did not open that expense.
function test_erp_expense_repeats_hunt_refused_dates_ring()
{
	foreach (array(
		'the save refuses it' => array(array(), '$GLOBALS["on_save"] = function ($data) { return "no money"; };'),
		'its category is off' => array(array(), '$GLOBALS["category"]["is_active"] = 0;'),
		'no rate is recorded' => array(array('currency' => 'USD'), '$GLOBALS["rate"] = false;'),
	) as $why => $case) {
		if (($run = erp_expense_repeats_hunt_run($case[0] + array('end_date' => '2026-12-31'), '2026-12-22', $case[1])) === null) {
			return;
		}

		pg_assert_same(array('0 #5 failed 2026-12-05'), $run['told'], $why . ': said after the rollback, and not as an end');
	}
}

function test_erp_expense_repeats_hunt_end_rings_after_the_commit()
{
	if (($run = erp_expense_repeats_hunt_run(array('next_date' => '2026-11-05', 'end_date' => '2026-12-31'), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same(array('2026-11-05', '2026-12-05'), array_column($run['expenses'], 'date'), 'both are written');
	pg_assert_same(array('0 #5 ended 2026-12-05'), $run['told'], 'the end is said once, at the last date');
	pg_assert_same('stopped', $run['row']['status'], 'the repeat is over');
}

// A repeat stopped by hand, and a date another run took meanwhile.
function test_erp_expense_repeats_hunt_gone_dates_do_not_ring()
{
	if (($run = erp_expense_repeats_hunt_run(array(), '2026-12-22', '$GLOBALS["on_list"] = function () { $GLOBALS["row"]["status"] = "stopped"; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['told'], 'stopped by somebody');

	$run = erp_expense_repeats_hunt_run(array('end_date' => '2026-12-31'), '2026-12-22', '$GLOBALS["on_list"] = function () { $GLOBALS["row"]["next_date"] = "2027-01-05"; };');
	pg_assert_same(array(), $run['told'], 'written by another run');
}

function test_erp_expense_repeats_hunt_next_run_clears_the_notice()
{
	if (($run = erp_expense_repeats_hunt_run(array('last_error' => 'an old notice'), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same('', $run['row']['last_error'], 'a later month written clears it');
}

// Any bracket that ended in four digits was taken for the month and cut off:
// the phone line lost its number, a policy its year.
function test_erp_expense_repeats_hunt_description_keeps_its_brackets()
{
	$words = function ($description) {
		return erp_expense_recurring_description(array('description' => $description), '2026-12-05');
	};
	$month = get_month_name_from_number('12') . ' 2026';

	pg_assert_same('Phone line (0532 111 2233) (' . $month . ')', $words('Phone line (0532 111 2233)'), 'a phone number');
	pg_assert_same('Internet (subscriber 44501234) (' . $month . ')', $words('Internet (subscriber 44501234)'), 'a subscriber number');
	pg_assert_same('Lease (Model 2024) (' . $month . ')', $words('Lease (Model 2024)'), 'a year that is no month');
	pg_assert_same('Shop rent (' . $month . ')', $words('Shop rent (' . get_month_name_from_number('11') . ' 2026)'), 'the month of the one before is replaced');
	pg_assert_same('Shop rent (' . $month . ')', $words('Shop rent (November 2026)'), 'in English too');
	pg_assert_same('(' . $month . ')', $words(''), 'no words');
}

// The month came last and was cut off with the words past the column's 255.
function test_erp_expense_repeats_hunt_long_description_keeps_its_month()
{
	$text = erp_expense_recurring_description(array('description' => str_repeat('ş', 255)), '2026-12-05');
	$month = ' (' . get_month_name_from_number('12') . ' 2026)';

	pg_assert_same(255, mb_strlen($text), 'as long as the column takes');
	pg_assert_same($month, mb_substr($text, -mb_strlen($month)), 'with its month');
}

// "Choose a category." on a repeat nobody chooses a category for, and "Enter
// an exchange rate greater than zero." where there is no box to enter one:
// the refusal says what is wrong and what puts it right.
function test_erp_expense_repeats_hunt_switched_off_category_is_said()
{
	if (($run = erp_expense_repeats_hunt_run(array(), '2026-12-22', '$GLOBALS["category"]["is_active"] = 0;')) === null) {
		return;
	}

	pg_assert_same(array(), $run['expenses'], 'nothing is written');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'the date waits');
	pg_assert_same('The category Rent is switched off, so the expense was not written. Switch it on again, or change the category of the expense.',
		$run['row']['last_error'], 'the category is named');
}

function test_erp_expense_repeats_hunt_missing_rate_is_said()
{
	if (($run = erp_expense_repeats_hunt_run(array('currency' => 'USD'), '2026-12-22', '$GLOBALS["rate"] = false;')) === null) {
		return;
	}

	pg_assert_same(array(), $run['expenses'], 'nothing is written');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'the date waits');
	pg_assert_same('No exchange rate is recorded for USD on 2026-12-05. Run Update Exchange Rates; the expense is written on the next run.',
		$run['row']['last_error'], 'the currency and the day are named');
}

// Neither supplier nor description is required of an expense: a repeat with
// neither was a row without words on the expenses list, and its link, the
// only way to stop it, could not be seen or pressed.
function test_erp_expense_repeats_hunt_every_repeat_has_a_name()
{
	$repeat = array('supplier' => 'Landlord', 'description' => 'Shop rent', 'category_name' => 'Rent');

	pg_assert_same('Landlord', erp_expense_recurring_label($repeat), 'the supplier first');
	pg_assert_same('Shop rent', erp_expense_recurring_label(array('supplier' => '') + $repeat), 'then the words');
	pg_assert_same('Rent', erp_expense_recurring_label(array('supplier' => '', 'description' => ' ') + $repeat), 'then the category');
	pg_assert_same(lang('Expense'), erp_expense_recurring_label(array('supplier' => '', 'description' => '', 'category_name' => null)), 'never nothing');
	pg_assert_contains('erp_expense_recurring_label($recurrence)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_expenses.php'), 'the list asks it');
}
