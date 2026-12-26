<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the typed next number of a document series
 * (includes/erp/numbering_start.php): a firm that moves in goes on with its
 * own numbers until the series has issued its first document.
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

foreach (array('numbering', 'numbering_start', 'invoice_manual', 'returns', 'waybills', 'quotes', 'purchase_orders', 'receipt_numbers') as $erp_next_number_test_file) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_next_number_test_file . '.php')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_next_number_test_file . '.php');
	}
}

/**
 * A counter as erp_next_number_state() reads it, with nothing issued yet.
 */
function erp_next_number_test_state(array $over = array())
{
	return $over + array(
		'series' => 'PGF', 'style' => 'gib', 'year' => 2026, 'row' => 2026,
		'last' => 0, 'used' => array('number' => 0, 'full' => ''), 'error' => '',
	);
}

function erp_next_number_test_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function test_erp_next_number_typed_new_series_starts_at_148()
{
	pg_assert_same(array('number' => 148, 'error' => ''), erp_next_number_change('148', 'PGF|2026|1', erp_next_number_test_state()), 'the number after the last invoice of the other program');
	pg_assert_same(array('number' => 148, 'error' => ''), erp_next_number_change(' 000000148 ', 'PGF|2026|1', erp_next_number_test_state()), 'copied with its zeros');
	pg_assert_same(array('number' => 90, 'error' => ''), erp_next_number_change('90', 'PGF|2026|148', erp_next_number_test_state(array('last' => 147))), 'a slip is corrected while nothing is issued');
	pg_assert_same(array('number' => 1, 'error' => ''), erp_next_number_change('', 'PGF|2026|148', erp_next_number_test_state(array('last' => 147))), 'emptied goes back to 1');
	pg_assert_same(array('number' => null, 'error' => ''), erp_next_number_change('', 'PGF|2026|1', erp_next_number_test_state()), 'emptied where it is 1 changes nothing');
}

function test_erp_next_number_typed_locks_after_the_first_invoice()
{
	$issued = erp_next_number_test_state(array('last' => 148, 'used' => array('number' => 148, 'full' => 'PGF2026000000148')));

	foreach (array('149', '200', '1', '') as $typed) {
		$change = erp_next_number_change($typed, 'PGF|2026|148', $issued);
		pg_assert_same(null, $change['number'], '"' . $typed . '" is not written');
		pg_assert_contains('PGF2026000000148', $change['error'], '"' . $typed . '" names the last used number');
	}

	pg_assert_same(array('number' => null, 'error' => ''), erp_next_number_change('148', 'PGF|2026|148', $issued), 'a screen left open saves its other settings after the first invoice');
}

function test_erp_next_number_typed_refuses_a_number_an_e_document_carries()
{
	$official = function () {
		return array('number' => 147, 'full' => 'PGF2026000000147');
	};

	foreach (array('147', '12') as $typed) {
		$change = erp_next_number_change($typed, 'PGF|2026|1', erp_next_number_test_state(), $official);
		pg_assert_same(null, $change['number'], $typed . ' is not written');
		pg_assert_contains('PGF2026000000147', $change['error'], $typed . ' names the used number');
		pg_assert_contains('148', $change['error'], $typed . ' names the first free one');
	}

	pg_assert_same(array('number' => 148, 'error' => ''), erp_next_number_change('148', 'PGF|2026|1', erp_next_number_test_state(), $official), 'the next one is taken');
}

function test_erp_next_number_typed_refuses_what_is_no_number()
{
	foreach (array('0', '000', '-5', '1.480', '1,480', '14 8', 'PGF2026000000148', '12e3', "148\nx") as $typed) {
		$change = erp_next_number_change($typed, 'PGF|2026|1', erp_next_number_test_state());
		pg_assert_same(null, $change['number'], $typed . ' is not written');
		pg_assert_true($change['error'] !== '', $typed . ' is refused');
	}

	pg_assert_same(999999999, erp_next_number_change('999999999', 'PGF|2026|1', erp_next_number_test_state())['number'], 'nine digits fit');

	foreach (array('1000000000', '99999999999999999999') as $typed) {
		$change = erp_next_number_change($typed, 'PGF|2026|1', erp_next_number_test_state());
		pg_assert_same(null, $change['number'], $typed . ' is too long');
		pg_assert_contains('PGF', $change['error'], 'and the series is named');
	}
}

function test_erp_next_number_typed_follows_a_series_or_style_changed_in_the_same_save()
{
	$abc = erp_next_number_test_state(array('series' => 'ABC'));
	$continuous = erp_next_number_test_state(array('style' => 'continuous', 'row' => 0));

	pg_assert_same(148, erp_next_number_change('148', 'PGF|2026|1', $abc)['number'], 'series and number typed together');
	pg_assert_same(148, erp_next_number_change('148', 'PGF|2026|148', $abc)['number'], 'a number typed before goes with the new series');
	pg_assert_same(148, erp_next_number_change('148', 'PGF|2026|148', $continuous)['number'], 'and with the continuous counter');
	pg_assert_same(null, erp_next_number_change('1', 'PGF|2026|1', $abc)['number'], 'a 1 nobody typed writes nothing');
	pg_assert_same(array('number' => null, 'error' => ''), erp_next_number_change('148', 'PGF|2026|148', erp_next_number_test_state(array('series' => 'ABC', 'last' => 50, 'used' => array('number' => 50, 'full' => 'ABC2026000000050')))), 'a series in use keeps its own count');
	pg_assert_same(array('number' => null, 'error' => ''), erp_next_number_change('148', 'PGF|2026|148', erp_next_number_test_state(array('year' => 2027, 'row' => 2027))), 'a new year starts at 1, not at last year\'s number');
	pg_assert_true(erp_next_number_change('149', 'PGF|2026|148', erp_next_number_test_state(array('year' => 2027, 'row' => 2027)))['error'] !== '', 'typed for a year that has ended');
	pg_assert_true(erp_next_number_change('148', '||', erp_next_number_test_state(array('series' => '')))['error'] !== '', 'a number without a series is said, not dropped');
}

function test_erp_number_years_are_one_rule_for_the_count_and_the_setting()
{
	pg_assert_same(array('shown' => 2025, 'row' => 2025), erp_number_years('gib', '2025-06-30', 101), 'yearly');
	pg_assert_same(array('shown' => 2025, 'row' => 2025), erp_number_years('year', '2025-06-30', 101), 'yearly, short form');
	pg_assert_same(array('shown' => 2025, 'row' => 0), erp_number_years('continuous', '2025-06-30', 101), 'one counter for all years');

	$numbering = erp_next_number_test_source('includes/erp/numbering.php');
	$start = erp_next_number_test_source('includes/erp/numbering_start.php');
	$body = substr($numbering, (int) strpos($numbering, 'function erp_next_number('));

	pg_assert_contains('erp_number_years($style, $issue_date)', $body, 'the count asks it');
	pg_assert_contains('erp_number_years($style, \'\', $start)', $start, 'the setting asks it');
	pg_assert_same(0, preg_match('/date\(|01-01/', $start), 'the setting works out no year of its own');
}

function test_erp_number_text_keeps_both_styles_and_the_continuous_one()
{
	pg_assert_same('PGF2026000000148', erp_number_text('gib', 'PGF', 2026, 148), 'nine digits');
	pg_assert_same('PGF-2026-0148', erp_number_text('year', 'PGF', 2026, 148), 'four digits or more');
	pg_assert_same('PGF-2026-12345', erp_number_text('year', 'PGF', 2026, 12345), 'more');
	pg_assert_same('PGF-000148', erp_number_text('continuous', 'PGF', 2026, 148), 'no year');
	pg_assert_same('OLD2026000148', erp_number_text('gib', 'PGF', 2026, 148, 'OLD', 6), 'a row opened with its own prefix and padding');
}

// The counter is read before the documents, outside the transaction, and
// compared under the lock: a first invoice saved in between has moved it.
function test_erp_next_number_typed_is_written_under_the_count_s_own_lock()
{
	$start = erp_next_number_test_source('includes/erp/numbering_start.php');
	$state = substr($start, (int) strpos($start, 'function erp_next_number_state('));
	$write = substr($start, (int) strpos($start, 'function erp_next_numbers_write('));

	pg_assert_true(strpos($state, 'FROM erp_document_series') < strpos($state, 'erp_next_number_used('), 'the counter first, then the documents');
	pg_assert_true(strpos($write, 'erp_tx_begin()') < strpos($write, 'erp_series_row_lock('), 'inside a transaction');
	pg_assert_true(strpos($write, 'erp_series_row_lock(') < strpos($write, 'UPDATE erp_document_series'), 'locked, then written');
	pg_assert_contains("(int) \$locked['row']['last_number'] !== (int) \$change['state']['last']", $write, 'a counter that moved is refused');
	pg_assert_same(0, preg_match('/INSERT INTO erp_document_series|FOR UPDATE/', $start), 'no second copy of the lock');
}

function test_erp_next_number_typed_serves_the_other_kinds_with_their_own_series()
{
	$series = array();

	foreach (erp_next_number_kinds() as $key => $kind) {
		$series[$key] = $kind['doc_kind'] . ' ' . erp_next_number_series($key, 'ABC');
	}

	pg_assert_same(array(
		'invoice' => 'sales_invoice ABC',
		'return' => 'sales_return ABCI',
		'purchase_return' => 'sales_return ABCAI',
		'waybill' => 'waybill ABCS',
		'quote' => 'proforma ABCT',
		'purchase_order' => 'purchase_order ABCP',
		'receipt' => 'collection ABCR',
		'payment' => 'payment ABCG',
	), $series, 'the series asked for, not the one stored');
	pg_assert_same('', erp_next_number_series('waybill', ''), 'no invoice series, no other');
	pg_assert_false(in_array('purchase_invoice', array_column(erp_next_number_kinds(), 'doc_kind'), true), 'purchase invoices carry the supplier\'s number');
}

function test_erp_next_number_field_open_and_locked()
{
	$open = erp_next_number_input('invoice', erp_next_number_test_state(array('last' => 147)), 'Help <b>');
	pg_assert_contains('name="erp_next_number_invoice" value="148"', $open, 'the next number');
	pg_assert_contains('name="erp_next_number_was_invoice" value="PGF|2026|148"', $open, 'and what was drawn');
	pg_assert_contains('Help &lt;b&gt;', $open, 'escaped');
	pg_assert_contains('inputmode="numeric"', $open, 'the number keyboard');

	$locked = erp_next_number_input('invoice', erp_next_number_test_state(array('last' => 313, 'used' => array('number' => 313, 'full' => 'PGF2026000000313'))), '');
	pg_assert_contains('value="314" disabled', $locked, 'greyed, not a box that looks open');
	pg_assert_same(false, strpos($locked, 'name="'), 'posts nothing');
	pg_assert_contains('PGF2026000000313', $locked, 'and says why');
}

function test_erp_next_number_is_drawn_and_saved_by_the_accounting_pane()
{
	$pane = erp_next_number_test_source('includes/settings/accounting.php');
	$save = erp_next_number_test_source('includes/settings/accounting.save.php');

	pg_assert_true(strpos($pane, 'name="erp_default_series"') < strpos($pane, 'erp_next_number_field('), 'beside the series');
	pg_assert_true(strpos($pane, 'erp_next_number_field(') < strpos($pane, 'name="erp_number_style"'), 'before the shape');
	pg_assert_contains('erp_next_number_other_fields(', $pane, 'the other documents');

	$asked = strpos($save, 'erp_next_numbers_save(');
	pg_assert_true(($asked !== false) && ($asked < strpos($save, "if (\$liveform->check_form_errors()) {\n    return;")), 'a refusal stops the save before anything is written');
}
