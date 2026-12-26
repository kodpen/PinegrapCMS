<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the run of repeating invoices (erp_invoice_recurring_run(),
 * includes/erp/invoice_recurring.php) against a database kept in memory: a
 * run that ends half way, a repeat changed while the run is under way, dates
 * skipped in a locked period, and what may only follow the commit. Each run
 * is a PHP process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the repeats due on $today over one recurrence row. $setup is PHP put
// before the run: it may set $GLOBALS['on_save'], called with the data of
// each invoice and answering '' (saved), an error, or exiting. Returns the
// row and the invoices as the database keeps them, the run's answer and what
// happened in which transaction depth; null when PHP cannot be started.
function erp_invoice_repeats_run($recurrence, $today, $setup = '')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pginvrep');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

$GLOBALS['row'] = $row;
$GLOBALS['invoices'] = array();
$GLOBALS['kept'] = null;
$GLOBALS['depth'] = 0;
$GLOBALS['result'] = null;
$GLOBALS['lock'] = '';
$GLOBALS['source_status'] = 'issued';
$GLOBALS['row_free'] = true;
$GLOBALS['stock'] = array();
$GLOBALS['log'] = array();
$GLOBALS['mailed'] = array();
$GLOBALS['told'] = array();
$GLOBALS['on_save'] = function ($data) { return ''; };
$GLOBALS['on_list'] = function () { };
$GLOBALS['on_written'] = function () { };

function lang($text)
{
	if (!is_array($text)) { return (string) $text; }
	$out = (string) $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function escape($value) { return (string) $value; }
function prepare_form_data_for_output($value, $type) { return (string) $value; }
function waf_table_has_column($table, $column) { return true; }
function erp_base_currency() { return 'TRY'; }
function erp_money_out_currency($kurus, $code) { return number_format($kurus / 100, 2) . ' ' . $code; }
function erp_fx_rate_for($currency, $date) { return null; }
function erp_lock_date() { return $GLOBALS['lock']; }
function erp_lock_refusal($date) { return (($GLOBALS['lock'] !== '') && ($date <= $GLOBALS['lock'])) ? 'locked' : ''; }
function erp_db_error() { return 'busy'; }
function erp_price_exact($row, $column) { return ((float) ($row[$column] ?? 0) == 0) ? '0' : (string) $row[$column]; }
function erp_account_due_date($account_id, $issue_date) { return date('Y-m-d', strtotime($issue_date . ' +30 days')); }
function erp_lock_rows($table, array $ids) { return $GLOBALS['row_free']; }
function erp_alert_invoice_repeat($id, $kind, $date) { $GLOBALS['told'][] = $GLOBALS['depth'] . ' #' . $id . ' ' . $kind . ' ' . $date; return 1; }
function erp_stock_apply_pending() { $GLOBALS['stock'][] = $GLOBALS['depth']; return 0; }
function erp_stock_ready() { return !empty($GLOBALS['moves']); }
function erp_waybill_measure_units() { return array('MTK'); }
function erp_waybill_unit_label($code) { return 'square metre'; }
function erp_quantity_text($quantity) { return (string) (float) $quantity; }
function log_activity($text, $user = '') { $GLOBALS['log'][] = $GLOBALS['depth'] . ' ' . $text; }

function erp_tx_begin()
{
	if ($GLOBALS['depth'] === 0) { $GLOBALS['kept'] = array($GLOBALS['row'], $GLOBALS['invoices']); }
	$GLOBALS['depth']++;
	return true;
}
function erp_tx_depth() { return $GLOBALS['depth']; }
function erp_tx_commit() { $GLOBALS['depth'] = max(0, $GLOBALS['depth'] - 1); return true; }
function erp_tx_rollback()
{
	if ($GLOBALS['depth'] > 0) { list($GLOBALS['row'], $GLOBALS['invoices']) = $GLOBALS['kept']; }
	$GLOBALS['depth'] = 0;
	return true;
}

function invoice_write($data, $issue)
{
	erp_tx_begin();
	$id = 100 + count($GLOBALS['invoices']) + 1;
	$GLOBALS['invoices'][$id] = array('date' => $data['issue_date'], 'due' => $data['due_date'], 'price' => $data['lines'][0]['unit_price'], 'issued' => $issue);

	// The invoice's e-mail is put off to the end of the request, as
	// erp_mail_defer() does: it goes when the invoice can be read then.
	if ($issue) {
		register_shutdown_function(function () use ($id) {
			if (isset($GLOBALS['invoices'][$id])) { $GLOBALS['mailed'][] = $GLOBALS['invoices'][$id]['date']; }
		});
	}

	$GLOBALS['written'] = $data['lines'];
	$error = call_user_func($GLOBALS['on_save'], $data);
	if ($error !== '') {
		// Its own transaction undone, as the real ones do.
		erp_tx_rollback();
		return array('success' => false, 'invoice_id' => 0, 'full_number' => '', 'error' => $error);
	}
	erp_tx_commit();
	return array('success' => true, 'invoice_id' => $id, 'full_number' => 'PGF' . $id, 'error' => '');
}
function erp_invoice_draft_save($data, $invoice_id = 0) { return invoice_write($data, false); }
function erp_invoice_create_manual($data) { return invoice_write($data, true); }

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
	if (strpos($sql, 'UPDATE erp_invoice_recurrences') === false) { return true; }
	if (strpos($sql, 'last_invoice_id') !== false) { call_user_func($GLOBALS['on_written']); }
	if (!repeats_where($sql)) { return true; }
	$sets = substr($sql, 0, (int) strpos($sql, 'WHERE'));
	preg_match_all("/(\\w+) = (?:'([^']*)'|(\\w+ \\+ 1)|(\\d+))/", $sets, $all, PREG_SET_ORDER);
	foreach ($all as $one) {
		$GLOBALS['row'][$one[1]] = !empty($one[3]) ? ((int) $GLOBALS['row'][$one[1]] + 1) : (isset($one[4]) ? $one[4] : $one[2]);
	}
	return true;
}
function erp_query($sql) { return db($sql); }
function db_value($sql) { return $GLOBALS['source_status']; }
function db_item($sql) { return repeats_where($sql) ? $GLOBALS['row'] : null; }
function db_items($sql)
{
	if (strpos($sql, 'FROM erp_stock_moves') !== false) { return $GLOBALS['moves']; }
	// One of each line, so its total is its price.
	if (strpos($sql, 'FROM erp_invoice_items') !== false) {
		return array_map(function ($line) { return $line + array('line_total' => $line['unit_price']); }, $GLOBALS['written']);
	}
	$rows = (($GLOBALS['row']['status'] === 'active') && ($GLOBALS['row']['next_date'] <= $GLOBALS['today']))
		? array($GLOBALS['row'] + array('source_status' => $GLOBALS['source_status'])) : array();
	call_user_func($GLOBALS['on_list']);
	return $rows;
}

$GLOBALS['today'] = $today;
/* setup */
require PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php';
require PG_FUNCTIONS_DIR . '/includes/erp/invoice_recurring.php';
require PG_FUNCTIONS_DIR . '/includes/erp/zero_price.php';

// Registered in a shutdown function, so it runs after every one the run
// registered. What a connection closed inside a transaction leaves behind.
register_shutdown_function(function () {
	register_shutdown_function(function () {
		if ($GLOBALS['depth'] > 0) { erp_tx_rollback(); }
		print json_encode(array('row' => $GLOBALS['row'], 'invoices' => array_values($GLOBALS['invoices']), 'result' => $GLOBALS['result'],
			'stock' => $GLOBALS['stock'], 'log' => $GLOBALS['log'], 'mailed' => $GLOBALS['mailed'], 'told' => $GLOBALS['told']));
	});
});
$GLOBALS['result'] = erp_invoice_recurring_run($today);
PHP;

	$row = $recurrence + array('id' => 5, 'source_invoice_id' => 1, 'account_id' => 3, 'every_months' => 1, 'day_of_month' => 5,
		'next_date' => '2026-12-05', 'end_date' => '0000-00-00', 'mode' => 'draft', 'form_data' => json_encode(array('direction' => 'sales',
			'account_id' => 3, 'currency' => 'TRY', 'series' => 'PGF', 'notes' => '', 'lines' => array(array('unit_price' => 10000)))),
		'occurrences' => 0, 'last_invoice_id' => 0, 'last_error' => '', 'status' => 'active', 'stopped_at' => 0, 'stopped_by' => 0,
		'created_by' => 1, 'updated_at' => 0);

	$head = "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$today = " . var_export($today, true) . ";\n\$row = " . var_export($row, true) . ";\n";
	file_put_contents($file, $head . str_replace('/* setup */', $setup, $script));

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d date.timezone=UTC ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);
	pg_assert_true(is_array($answer), 'the run answered: ' . implode("\n", $output));

	return $answer;
}

function test_erp_invoice_repeats_run_writes_and_moves_on()
{
	if (($run = erp_invoice_repeats_run(array('next_date' => '2026-10-31', 'day_of_month' => 31), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same(array('2026-10-31', '2026-11-30'), array_column($run['invoices'], 'date'), 'both months are written');
	pg_assert_same('2026-12-31', $run['row']['next_date'], 'the last day of the month is kept');
	pg_assert_same(2, (int) $run['row']['occurrences'], 'and counted');
	pg_assert_same(102, (int) $run['row']['last_invoice_id'], 'the last one is kept');
	pg_assert_same(2, $run['result']['written'], 'and said');
}

// The date was moved on in a statement of its own before the invoice was
// written: a run that ended between the two left the month out for good.
function test_erp_invoice_repeats_run_that_dies_loses_no_month()
{
	if (($run = erp_invoice_repeats_run(array('next_date' => '2026-11-05'), '2026-12-22',
		'$GLOBALS["on_save"] = function ($data) { if ($data["issue_date"] === "2026-12-05") { exit; } return ""; };')) === null) {
		return;
	}

	pg_assert_same(array('2026-11-05'), array_column($run['invoices'], 'date'), 'the month before stays written');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'the date waits for the next run');
	pg_assert_same(1, (int) $run['row']['occurrences'], 'one is counted');
}

function test_erp_invoice_repeats_run_that_dies_on_the_last_date_does_not_stop()
{
	if (($run = erp_invoice_repeats_run(array('end_date' => '2026-12-31'), '2026-12-22', '$GLOBALS["on_save"] = function ($data) { exit; };')) === null) {
		return;
	}

	pg_assert_same('active', $run['row']['status'], 'its last invoice is still to come');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'on its date');
}

// An invoice written and not yet committed is undone with the date, and the
// e-mail put off to the end of the request finds no invoice to send: the
// next run writes and sends it once.
function test_erp_invoice_repeats_run_that_dies_after_the_invoice_sends_nothing()
{
	if (($run = erp_invoice_repeats_run(array('mode' => 'issue'), '2026-12-22', '$GLOBALS["on_written"] = function () { exit; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['invoices'], 'the invoice is undone');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'its date waits');
	pg_assert_same(array(), $run['mailed'], 'nobody is mailed an invoice that is gone');
	pg_assert_same(array(), $run['log'], 'nor is it logged');
}

// The stock counts move on a table that may know no transactions, and the
// log line says the invoice was written: both come after the commit.
function test_erp_invoice_repeats_run_follows_the_commit()
{
	if (($run = erp_invoice_repeats_run(array('mode' => 'issue', 'next_date' => '2026-11-05'), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same(array(0, 0), $run['stock'], 'the stock of each invoice, outside any transaction');
	pg_assert_same(array('0 erp invoice (PGF101) was created', '0 erp invoice (PGF102) was created'), $run['log'], 'a line each, once written');
	pg_assert_same(array('2026-11-05', '2026-12-05'), $run['mailed'], 'each mailed once');
}

function test_erp_invoice_repeats_run_refused_date_waits_with_the_reason()
{
	if (($run = erp_invoice_repeats_run(array('end_date' => '2026-12-31'), '2026-12-22', '$GLOBALS["on_save"] = function ($data) { return "passive account"; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['invoices'], 'nothing was written');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'the date waits');
	pg_assert_same('active', $run['row']['status'], 'the repeat goes on');
	pg_assert_same('passive account', $run['row']['last_error'], 'the reason is kept');
	pg_assert_same(array('#5 2026-12-05: passive account'), $run['result']['errors'], 'and said');
}

// A run beside this one has written the date since the list was read.
function test_erp_invoice_repeats_run_leaves_a_date_written_meanwhile()
{
	if (($run = erp_invoice_repeats_run(array(), '2026-12-22', '$GLOBALS["on_list"] = function () { $GLOBALS["row"]["next_date"] = "2027-01-05"; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['invoices'], 'not written twice');
	pg_assert_same('2027-01-05', $run['row']['next_date'], 'its date stays');
}

function test_erp_invoice_repeats_run_leaves_a_repeat_another_run_holds()
{
	if (($run = erp_invoice_repeats_run(array(), '2026-12-22', '$GLOBALS["row_free"] = false;')) === null) {
		return;
	}

	pg_assert_same(array(), $run['invoices'], 'nothing is written past the lock');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'its date stays');
	pg_assert_same('', $run['row']['last_error'], 'the row held elsewhere is not touched');
	pg_assert_same(array('#5 2026-12-05: busy'), $run['result']['errors'], 'the run says so');
}

function test_erp_invoice_repeats_run_stops_with_its_cancelled_source()
{
	if (($run = erp_invoice_repeats_run(array(), '2026-12-22', '$GLOBALS["on_list"] = function () { $GLOBALS["source_status"] = "cancelled"; };')) === null) {
		return;
	}

	pg_assert_same(array(), $run['invoices'], 'cancelled since the list was read: not copied on');
	pg_assert_same('stopped', $run['row']['status'], 'the repeat stops');
	pg_assert_same('2026-12-05', $run['row']['next_date'], 'on the date it was due');
	pg_assert_same('Stopped: the invoice it repeats was cancelled.', $run['row']['last_error'], 'and says why');
	pg_assert_same(1, $run['result']['skipped'], 'counted as skipped');
}

// A date skipped in a locked period was said on the repeat and wiped by the
// next month written in the same run, so nobody saw that it is missing.
function test_erp_invoice_repeats_run_skipped_dates_stay_said()
{
	if (($run = erp_invoice_repeats_run(array('next_date' => '2026-10-05'), '2026-12-22', '$GLOBALS["lock"] = "2026-11-30";')) === null) {
		return;
	}

	pg_assert_same(array('2026-12-05'), array_column($run['invoices'], 'date'), 'only the open month is written');
	pg_assert_same(2, $run['result']['skipped'], 'two are skipped');
	pg_assert_same('2026-10-05, 2026-11-05 were not written: the books are locked up to 2026-11-30.', $run['row']['last_error'], 'both are named');
}

function test_erp_invoice_repeats_run_one_skipped_date_stays_said()
{
	if (($run = erp_invoice_repeats_run(array('next_date' => '2026-11-05'), '2026-12-22', '$GLOBALS["lock"] = "2026-11-30";')) === null) {
		return;
	}

	pg_assert_same('2026-11-05 was not written: the books are locked up to 2026-11-30.', $run['row']['last_error'], 'it is named');
}

function test_erp_invoice_repeats_run_failure_keeps_the_skipped_dates()
{
	if (($run = erp_invoice_repeats_run(array('next_date' => '2026-11-05'), '2026-12-22',
		'$GLOBALS["lock"] = "2026-11-30"; $GLOBALS["on_save"] = function ($data) { return "Passive account."; };')) === null) {
		return;
	}

	pg_assert_same('2026-12-05', $run['row']['next_date'], 'December waits');
	pg_assert_same('Passive account. 2026-11-05 was not written: the books are locked up to 2026-11-30.', $run['row']['last_error'], 'both are said');
}

function test_erp_invoice_repeats_run_next_run_clears_the_notice()
{
	if (($run = erp_invoice_repeats_run(array('last_error' => 'an old notice'), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same('', $run['row']['last_error'], 'a later run that writes clears it');
}

// A repeat of three lines: one following product 4, one of product 4 at a
// rate typed by hand, one without a product; $rate is product 4's rate on
// the day, null when it is gone.
function erp_invoice_repeats_tax_run($rate, $mode)
{
	$line = array('product_id' => 4, 'description' => 'Hosting', 'quantity' => 1, 'unit_price' => 10000, 'tax_rate' => 18, 'withholding_code' => '601', 'withholding_rate' => 40);

	return erp_invoice_repeats_run(array('next_date' => '2026-12-05', 'mode' => $mode, 'form_data' => json_encode(array('direction' => 'sales',
		'account_id' => 3, 'currency' => 'TRY', 'series' => 'PGF', 'notes' => '', 'lines' => array(
			array('tax_rate_follows' => true) + $line,
			array('tax_rate' => 1) + $line,
			array('product_id' => 0, 'description' => 'Visit') + $line,
		)))), '2026-12-22', 'function erp_product_rate_rows(array $ids) { return ' . var_export(($rate === null) ? array() : array(4 => array('id' => 4, 'tax_rate' => $rate)), true) . '; }
		function erp_product_line_rate($row, $account_id = 0) { return array("rate" => (float) $row["tax_rate"], "source" => "product"); }
		$GLOBALS["on_save"] = function ($data) { $GLOBALS["log"][] = json_encode($data["lines"]); return ""; };');
}

// A following line takes the product's rate of the day at the same net
// price; the others are copied.
function test_erp_invoice_repeats_run_takes_the_products_rate_of_the_day()
{
	if (($run = erp_invoice_repeats_tax_run('20.000', 'draft')) === null) {
		return;
	}

	$lines = json_decode($run['log'][0], true);
	pg_assert_same(array(20, 1, 18), array_map('intval', array_column($lines, 'tax_rate')), 'the rates written');
	pg_assert_same(array(10000, 10000, 10000), array_column($lines, 'unit_price'), 'net prices stay');
	pg_assert_same(array('601', '601', '601'), array_column($lines, 'withholding_code'), 'withholding stays');
	pg_assert_same(array(), array_column($lines, 'tax_rate_follows'), 'the mark stays on the repeat');
	pg_assert_same('', $run['row']['last_error'], 'nothing to say');
}

// The product is gone: the stored rate, one sentence, and the invoice is
// issued all the same.
function test_erp_invoice_repeats_run_issues_without_the_product()
{
	if (($run = erp_invoice_repeats_tax_run(null, 'issue')) === null) {
		return;
	}

	pg_assert_same(array(18, 1, 18), array_map('intval', array_column(json_decode($run['log'][0], true), 'tax_rate')), 'the stored rates');
	pg_assert_same(true, $run['invoices'][0]['issued'], 'issued');
	pg_assert_same('active', $run['row']['status'], 'goes on');
	pg_assert_same('2027-01-05', $run['row']['next_date'], 'moved on');
	pg_assert_contains('Hosting', $run['row']['last_error'], 'the line is named');
	pg_assert_contains('stored rate', $run['row']['last_error'], 'what was done');
}

// A contract's invoice of the 5th, due on the 15th: each repeat came out due
// by the account's term, or on its own day, and was chased the day after.
function test_erp_invoice_repeats_run_keeps_the_days_to_pay()
{
	$data = array('direction' => 'sales', 'account_id' => 3, 'currency' => 'TRY', 'series' => 'PGF', 'notes' => '', 'lines' => array(array('unit_price' => 10000)));

	if (($run = erp_invoice_repeats_run(array('next_date' => '2026-11-25', 'day_of_month' => 25, 'mode' => 'issue', 'form_data' => json_encode($data + array('due_days' => 10))), '2026-12-26')) === null) {
		return;
	}

	pg_assert_same(array('2026-12-05', '2027-01-04'), array_column($run['invoices'], 'due'), 'ten days after each');

	$run = erp_invoice_repeats_run(array('form_data' => json_encode($data + array('due_days' => 0))), '2026-12-22');
	pg_assert_same(array('2026-12-05'), array_column($run['invoices'], 'due'), 'due on the day');

	$run = erp_invoice_repeats_run(array('form_data' => json_encode($data)), '2026-12-22');
	pg_assert_same(array('2027-01-04'), array_column($run['invoices'], 'due'), 'the account\'s term when the invoice followed it');
}

// A repeat that wrote its last invoice, or could not write one, said so only
// on the list and on its invoice, which nobody opens by chance.
function test_erp_invoice_repeats_run_tells_the_end_after_the_commit()
{
	if (($run = erp_invoice_repeats_run(array('end_date' => '2026-12-31'), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same('stopped', $run['row']['status'], 'it ended');
	pg_assert_same(array('0 #5 ended 2026-12-05'), $run['told'], 'told with the last invoice, once it is kept');
}

function test_erp_invoice_repeats_run_that_goes_on_tells_nothing()
{
	if (($run = erp_invoice_repeats_run(array('end_date' => '2027-01-31'), '2026-12-22')) === null) {
		return;
	}

	pg_assert_same(array(), $run['told'], 'written and going on');
}

function test_erp_invoice_repeats_run_tells_what_was_not_written()
{
	if (($run = erp_invoice_repeats_run(array(), '2026-12-22', '$GLOBALS["on_save"] = function ($data) { return "passive account"; };')) === null) {
		return;
	}

	pg_assert_same(array('0 #5 failed 2026-12-05'), $run['told'], 'refused');

	$run = erp_invoice_repeats_run(array('next_date' => '2026-10-05'), '2026-12-22', '$GLOBALS["lock"] = "2026-11-30";');
	pg_assert_same(array('0 #5 skipped 2026-10-05', '0 #5 skipped 2026-11-05'), $run['told'], 'left out for good in the locked period');

	$run = erp_invoice_repeats_run(array('end_date' => '2026-12-31'), '2026-12-22', '$GLOBALS["lock"] = "2026-12-31";');
	pg_assert_same(array('0 #5 skipped 2026-12-05', '0 #5 ended 2026-12-05'), $run['told'], 'the last one left out');

	$run = erp_invoice_repeats_run(array(), '2026-12-22', '$GLOBALS["on_list"] = function () { $GLOBALS["source_status"] = "cancelled"; };');
	pg_assert_same(array('0 #5 stopped 2026-12-05'), $run['told'], 'stopped with its invoice');
}

// Another run holding the row is no fault: it writes the date itself.
function test_erp_invoice_repeats_run_held_elsewhere_tells_nothing()
{
	if (($run = erp_invoice_repeats_run(array(), '2026-12-22', '$GLOBALS["row_free"] = false;')) === null) {
		return;
	}

	pg_assert_same(array(), $run['told'], 'nobody is told');
}

// Nobody is at the screen when a repeat is issued: what its lines in a unit
// of measure took from the stock is kept on the repeat, after the commit.
function test_erp_invoice_repeats_run_names_a_line_in_square_metres()
{
	$moves = '$GLOBALS["moves"] = array(array("kind" => "sale", "direction" => "out", "product_id" => 4, "line_product_id" => 4, "product_name" => "Tile",
		"product_sku" => "T", "line_description" => "Tile", "quantity" => "240.0000", "line_quantity" => "240.0000", "unit_code" => "MTK",
		"stock_changed" => "-240", "inventory_quantity" => "60"));';

	if (($run = erp_invoice_repeats_run(array('mode' => 'issue'), '2026-12-22', $moves)) === null) {
		return;
	}

	pg_assert_same('Tile: 240 square metre on the document, −240 in the stock, which now holds 60.', $run['row']['last_error']);
	pg_assert_same('2027-01-05', $run['row']['next_date'], 'the date moved on once');

	$draft = erp_invoice_repeats_run(array('mode' => 'draft'), '2026-12-22', $moves);
	pg_assert_same('', $draft['row']['last_error'], 'a draft took nothing from the stock');
}

// A repeat started before lines at 0 were asked about goes on issuing, and
// says so where it is read; one somebody said yes to, and a draft, do not.
function test_erp_invoice_repeats_run_names_the_lines_at_zero()
{
	$data = array('direction' => 'sales', 'account_id' => 3, 'currency' => 'TRY', 'series' => 'PGF', 'notes' => '',
		'lines' => array(array('description' => 'Hosting', 'unit_price' => 10000), array('description' => 'Oak plank', 'unit_price' => 0)));

	foreach (array(
		array('issue', array(), 'Issued with lines at 0.00 TRY: "Oak plank".'),
		array('issue', array('zero_price_ok' => true), ''),
		array('draft', array(), ''),
	) as $case) {
		if (($run = erp_invoice_repeats_run(array('mode' => $case[0], 'form_data' => json_encode($data + $case[1])), '2026-12-22')) === null) {
			return;
		}

		pg_assert_same(1, $run['result']['written'], $case[0] . ': written');
		pg_assert_same($case[2], $run['row']['last_error'], $case[0] . ': what the repeat says');
	}
}
