<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the switch "Paid on the customer's behalf" on the entry screens:
 * what a document line shows and sends, what the editor does with its tax
 * boxes (assets/js/erp_invoice_editor.js, run here under Node), and the
 * switch of an expense (includes/erp/on_behalf_form.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

// What a script prints as JSON; null where the program cannot be started.
function erp_on_behalf_screens_test_run($command)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec($command . ' 2>&1', $out, $code);

	return ($code === 127) ? null : json_decode(implode("\n", $out), true);
}

function erp_on_behalf_screens_test_node($script)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$file = (string) @tempnam(sys_get_temp_dir(), 'pgbehalf');
	file_put_contents($file, $script);
	$read = erp_on_behalf_screens_test_run('node ' . escapeshellarg($file));
	@unlink($file);
	pg_assert_true(is_array($read), 'the script ran to its end');

	return $read;
}

function test_erp_on_behalf_screens_a_line_that_says_nothing_takes_the_default()
{
	$lines = array(
		array('product_id' => 5, 'on_behalf' => ''),
		array('product_id' => 5, 'on_behalf' => '0'),
		array('product_id' => 6, 'on_behalf' => '1'),
		array('product_id' => 6),
		array('product_id' => 0, 'on_behalf' => ''),
	);

	pg_assert_same(array('1', '0', '1', '0', '0'), array_column(erp_invoice_form_on_behalf($lines, array(5 => true)), 'on_behalf'), 'a new document');
	pg_assert_same(array('0', '0', '1', '0', '0'), array_column(erp_invoice_form_on_behalf($lines, array()), 'on_behalf'), 'a stored one: no line is marked by its product');
}

function test_erp_on_behalf_screens_the_row_says_unmarked_too()
{
	foreach (array('1', '0') as $ready) {
		$read = erp_on_behalf_screens_test_run(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/on_behalf_row_run.php') . ' ' . $ready);

		if ($read === null && !function_exists('exec')) {
			return;
		}

		pg_assert_true(is_array($read), 'the row is drawn');

		if ($ready === '0') {
			pg_assert_same('', $read['marked'], 'no switch before the update ran');
			pg_assert_true(strpos($read['columns'], 'on_behalf') === false, 'and the column is not read');
			continue;
		}

		$hidden = strpos($read['plain'], '<input type="hidden" name="lines[3][on_behalf]" value="0"');
		$switch = strpos($read['plain'], '<input type="checkbox"');
		pg_assert_true($hidden !== false && $switch !== false && $hidden < $switch, 'the hidden 0 comes before the switch, whose 1 wins');
		pg_assert_true(strpos($read['plain'], ' checked') === false);
		pg_assert_contains(' checked', $read['marked']);
		pg_assert_contains('id="line_on_behalf_2"', $read['marked']);
		pg_assert_contains('for="line_on_behalf_2"', $read['marked']);
		pg_assert_contains('p.on_behalf', $read['columns']);
	}
}

function test_erp_on_behalf_screens_the_editor_takes_the_tax_off_and_gives_it_back()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	pg_assert_same(1, preg_match('/\n    function applyOnBehalf\(row\) \{.*?\n    }\n/s', $source, $match));

	$read = erp_on_behalf_screens_test_node('
var purchase = false, withheld = true;
function isPurchase() { return purchase; }
function withholdingOn() { return withheld; }
function field(row, name) { return row.boxes[name] || null; }
' . $match[0] . '
function line() {
	var mark = { checked: false }, hidden = true;
	var note = { classList: { toggle: function (name, on) { hidden = on; } } };
	return { mark: mark, noteHidden: function () { return hidden; },
		boxes: { tax_rate: { value: "20" }, tax2_rate: { value: "2" }, withholding_code: { value: "601" }, withholding_rate: { value: "40" } },
		querySelector: function (s) { return s === "[data-erp-on-behalf]" ? mark : note; } };
}
function state(row) {
	return [row.boxes.tax_rate.value, row.boxes.tax2_rate.value, row.boxes.withholding_code.value, row.boxes.withholding_rate.value, !!row.boxes.tax_rate.disabled, row.noteHidden()];
}
var out = {}, row = line();
applyOnBehalf(row); out.plain = state(row);
row.mark.checked = true; applyOnBehalf(row); out.marked = state(row);
applyOnBehalf(row);
row.mark.checked = false; applyOnBehalf(row); out.unmarked = state(row);
row.mark.checked = true; applyOnBehalf(row); purchase = true; applyOnBehalf(row); out.purchase = state(row);
purchase = false; applyOnBehalf(row); withheld = false; row.mark.checked = false; applyOnBehalf(row); out.noWithholding = state(row);
console.log(JSON.stringify(out));
');

	if ($read === null) {
		return;
	}

	$whole = array('20', '2', '601', '40', false, true);
	pg_assert_same($whole, $read['plain']);
	pg_assert_same(array('', '', '', '', true, false), $read['marked'], 'a marked sale has no tax and says why');
	pg_assert_same($whole, $read['unmarked'], 'taken off again, also after a second pass, the boxes hold what they held');
	pg_assert_same($whole, $read['purchase'], 'a marked purchase keeps its tax');
	pg_assert_same(array('20', '2', '', '', false, true), $read['noWithholding'], 'withholding switched off meanwhile does not come back');
}

function test_erp_on_behalf_screens_an_expense_holds_tax_taken_back_off()
{
	pg_assert_same(1, preg_match('/<script>(.*)<\/script>/s', erp_on_behalf_pair_script(), $match));

	$read = erp_on_behalf_screens_test_node('
var tax = { checked: true, disabled: false, at: {}, setAttribute: function (n, v) { this.at[n] = v; }, getAttribute: function (n) { return this.at[n]; } };
var turn, mark = { checked: false, getAttribute: function () { return "tax"; }, addEventListener: function (n, f) { turn = f; } };
var document = { getElementById: function () { return tax; }, querySelectorAll: function () { return [mark]; } };
' . $match[1] . '
var out = [[tax.checked, tax.disabled]];
mark.checked = true; turn(); out.push([tax.checked, tax.disabled]);
mark.checked = false; turn(); out.push([tax.checked, tax.disabled]);
mark.checked = true; turn(); tax.setAttribute("data-was-on", "0"); mark.checked = false; turn(); out.push([tax.checked, tax.disabled]);
console.log(JSON.stringify(out));
');

	if ($read === null) {
		return;
	}

	pg_assert_same(array(array(true, false), array(false, true), array(true, false), array(false, false)), $read);
}

function test_erp_on_behalf_screens_the_expense_screen_draws_the_switch()
{
	if (!function_exists('exec')) {
		return;
	}

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/expense_form_run.php') . ' TRY 2>&1', $lines);
	$html = implode("\n", $lines);

	pg_assert_contains('data-pg-on-behalf-for="tax_deductible"', $html);
	pg_assert_contains('id="on_behalf_help"', $html);
	pg_assert_same(1, substr_count($html, 'for="on_behalf"'));
}

function test_erp_on_behalf_screens_the_help_is_one_sentence_everywhere()
{
	$sentence = erp_on_behalf_help();
	$builder = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	pg_assert_contains("lang('" . $sentence . "')", $builder, 'the product screen says it in the same words');
}
