<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the question an ERP invoice with a line at 0.00 is issued with
 * (includes/erp/zero_price.php): which lines it names and what it says about
 * them, and that every way to issue asks it before a number is taken. An
 * empty price box of a picked product used to be issued at 0.00 unasked.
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

// The refusal for a document, asked in a process of its own: product 5 has a
// list price, product 6 has none, product 7 has a last cost.
function erp_zero_price_asked_test_refusal(array $lines, $currency, $direction)
{
	return pg_test_php_run('$ask = ' . var_export(array($lines, $currency, $direction), true) . ";\n" . <<<'PHP'
define('PG_ERP_ENTRY', true);
$GLOBALS['reads'] = 0;
function lang($text) {
	if (!is_array($text)) { return (string) $text; }
	$out = (string) $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function erp_base_currency() { return 'USD'; }
function erp_money_out_currency($kurus, $code) { return number_format($kurus / 100, 2) . ' ' . $code; }
function erp_stock_cost($id) { return ($id === 7) ? array('last_cost' => 900) : null; }
function erp_price_exact($row, $column) { return ((float) ($row[$column] ?? 0) == 0) ? '0' : (string) $row[$column]; }
function db_items($sql) {
	$GLOBALS['reads']++;
	preg_match('/IN \(([0-9,]+)\)/', $sql, $ids);
	return in_array('5', explode(',', $ids[1]), true) ? array(array('id' => '5')) : array();
}
require $pg_dir . '/includes/erp/zero_price.php';
echo json_encode(array('text' => erp_zero_price_refusal($ask[0], $ask[1], $ask[2]), 'reads' => $GLOBALS['reads']));
PHP
	);
}

// $line_total: what the line is stored with, for a quantity other than one.
function erp_zero_price_asked_test_line($description, $unit_price, $product_id = 0, $line_total = null)
{
	return array('description' => $description, 'unit_price' => $unit_price, 'line_total' => ($line_total === null) ? $unit_price : $line_total, 'product_id' => $product_id, 'quantity' => 1, 'discount_rate' => 0);
}

function test_erp_zero_price_asked_names_the_lines()
{
	$run = erp_zero_price_asked_test_refusal(array(
		erp_zero_price_asked_test_line('Membership', 0, 5),
		erp_zero_price_asked_test_line('Service', 5000),
		erp_zero_price_asked_test_line('Gift', '0', 6),
	), 'EUR', 'sales');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('These lines come to 0.00 EUR: "Membership" (its product is priced in USD), "Gift".', $run['text'] ?? json_encode($run));
}

// In the home currency nothing is priced elsewhere, and no product is read.
function test_erp_zero_price_asked_home_currency()
{
	$run = erp_zero_price_asked_test_refusal(array(erp_zero_price_asked_test_line('Membership', 0, 5)), 'usd', 'sales');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('text' => 'These lines come to 0.00 USD: "Membership".', 'reads' => 0), $run);
}

// A purchase line's own price is the last cost, not the list price.
function test_erp_zero_price_asked_purchase_goes_by_the_cost()
{
	$run = erp_zero_price_asked_test_refusal(array(
		erp_zero_price_asked_test_line('Listed', 0, 5),
		erp_zero_price_asked_test_line('Bought', 0, 7),
	), 'EUR', 'purchase');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('These lines come to 0.00 EUR: "Listed", "Bought" (its product is priced in USD).', $run['text'] ?? json_encode($run));
}

// A typed price a discount takes whole was given on purpose.
function test_erp_zero_price_asked_not_for_a_full_discount()
{
	$line = erp_zero_price_asked_test_line('Service', 5000);
	$line['discount_rate'] = 100;
	$run = erp_zero_price_asked_test_refusal(array($line), 'EUR', 'sales');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('text' => '', 'reads' => 0), $run);
}

// The stored total decides: 0.01 x 0.1 bills nothing though it has a price,
// and a price under a hundredth is asked about only when its total is 0.
function test_erp_zero_price_asked_by_the_line_total()
{
	$run = erp_zero_price_asked_test_refusal(array(
		erp_zero_price_asked_test_line('Screw', 1, 5, 0),
		erp_zero_price_asked_test_line('Drop', 0.4, 5, 400),
	), 'EUR', 'sales');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	// Its price was typed, so the product's currency is not the reason.
	pg_assert_same(array('text' => 'These lines come to 0.00 EUR: "Screw".', 'reads' => 0), $run);
}

function test_erp_zero_price_asked_counts_a_long_list()
{
	$lines = array();
	for ($i = 1; $i <= 8; $i++) {
		$lines[] = erp_zero_price_asked_test_line(($i === 1) ? str_repeat('ğ', 80) : 'Part ' . $i, 0);
	}
	$run = erp_zero_price_asked_test_refusal($lines, 'USD', 'sales');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$text = (string) ($run['text'] ?? json_encode($run));
	pg_assert_contains(': "' . str_repeat('ğ', 59) . '…"', $text);
	pg_assert_contains('"Part 5", and 3 more.', $text);
	pg_assert_true(strpos($text, 'Part 6') === false, 'the sixth is counted, not named');
}

// The body of a function in a product file.
function erp_zero_price_asked_test_body($file, $function)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$from = strpos($source, "\nfunction " . $function . '(');
	pg_assert_true($from !== false, $function . '() is there');

	return substr($source, (int) $from, (int) strpos($source, "\n}\n", (int) $from) - (int) $from);
}

// Refused by the server before a number is taken, whatever the page did.
function test_erp_zero_price_asked_before_the_number()
{
	$body = erp_zero_price_asked_test_body('includes/erp/invoice_manual.php', 'erp_invoice_issue');
	$asked = strpos($body, 'if (!$zero_price_ok && (($refusal = erp_zero_price_refusal(');

	pg_assert_true($asked !== false, 'the issue asks');
	pg_assert_true($asked < strpos($body, 'erp_next_number('), 'before a number is taken');
	pg_assert_contains('$zero_price_ok = false,', $body);
}

// A rehearsal answers what the real call would.
function test_erp_zero_price_asked_by_the_api_before_a_dry_run_ends()
{
	foreach (array('erp_api_invoices_issue', 'erp_api_invoices_recurrence') as $function) {
		$body = erp_zero_price_asked_test_body('includes/erp/api_documents.php', $function);
		$asked = strpos($body, 'erp_zero_price_refusal(');
		pg_assert_true(($asked !== false) && ($asked < strpos($body, 'api_dry_run_stop(')), $function . '() asks before the dry run ends');
		pg_assert_contains("!empty(\$params['confirm_zero_price'])", $body);
	}
}

// A repeat started through the API: the refusal names the price typed on the
// line, 0.004, so the product's currency is not the reason. The database
// answers with the columns the query names, as the real one does.
function test_erp_zero_price_asked_by_the_api_reads_a_fine_price()
{
	$run = pg_test_php_run('$body = ' . var_export(erp_zero_price_asked_test_body('includes/erp/api_documents.php', 'erp_api_invoices_recurrence') . "\n}\n", true) . ";\n" . <<<'PHP'
define('PG_ERP_ENTRY', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) {
	if (!is_array($text)) { return (string) $text; }
	$out = (string) $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function erp_base_currency() { return 'USD'; }
function erp_api_invoice_recurrences_ready() {}
function erp_api_invoice_for_write($id) { return array('id' => $id, 'currency' => 'EUR'); }
function erp_invoice_recurring_refusal($invoice) { return ''; }
function erp_invoice_recurrence_of($id) { return null; }
function erp_invoice_recurring_written_refusal($id) { return ''; }
function erp_expense_recurring_periods() { return array(1 => 'Every month'); }
function erp_api_day($day) { return $day; }
function erp_invoice_recurring_first_refusal($invoice, $first) { return ''; }
function api_fail($status, $code, $message, $field = null) { echo json_encode(array($code, $message)); exit; }
function db_items($sql) {
	if (strpos($sql, 'FROM products') !== false) { return array(array('id' => '5')); }
	if (strpos($sql, 'FROM currencies') !== false) { return array(); }
	$row = array('product_id' => '5', 'description' => 'Drop', 'unit_price' => '0', 'unit_price_fine' => '4000', 'line_total' => '0');
	preg_match('/SELECT (.*?) FROM/s', $sql, $named);
	return array(($named[1] === '*') ? $row : array_intersect_key($row, array_flip(array_map('trim', explode(',', $named[1])))));
}
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/zero_price.php';
eval($body);
erp_api_invoices_recurrence(array('id' => 3, 'every_months' => 1, 'first_date' => '2027-01-31', 'mode' => 'issue'));
PHP
	);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('zero_price', 'These lines come to 0.00 EUR: "Drop".'), $run);
}

// A repeat is asked about when it is started; its runs never are, and one
// nobody was asked about says what it issued.
function test_erp_zero_price_asked_when_a_repeat_starts()
{
	$start = erp_zero_price_asked_test_body('includes/erp/invoice_recurring.php', 'erp_invoice_recurrence_create_locked');
	pg_assert_contains("(\$mode === 'issue') && empty(\$options['zero_price_ok'])", $start);
	pg_assert_contains("\$data['zero_price_ok'] = true;", $start, 'the yes is kept on the repeat');

	$run = erp_zero_price_asked_test_body('includes/erp/invoice_recurring.php', 'erp_invoice_recurring_make');
	$seen = strpos($run, "\$zero_price_seen = !empty(\$data['zero_price_ok']);");
	$mark = strpos($run, "\$data['zero_price_ok'] = true;");
	pg_assert_true(($seen !== false) && ($seen < $mark) && ($mark < strpos($run, 'erp_invoice_create_manual(')), 'a run passes the answer');
	pg_assert_contains("if (!\$zero_price_seen && !empty(\$saved['success']))", $run);
}

// The answer is a field of the form itself, so it can be given without the
// script.
function test_erp_zero_price_asked_box_is_in_the_form()
{
	pg_assert_contains('type="checkbox" class="check" name="zero_price_ok" value="1"', erp_zero_price_asked_test_body('includes/erp/zero_price.php', 'erp_zero_price_ask'));

	foreach (array('add_erp_manual_invoice.php' => '<form name="form"', 'edit_erp_invoice_draft.php' => '<form name="form"', 'edit_erp_invoice.php' => 'name="erp_action" value="recur_start"') as $file => $form) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$from = (int) strpos($source, $form);
		$box = strpos($source, 'erp_zero_price_ask(', $from);
		pg_assert_true(($box !== false) && ($box < strpos($source, '</form>', $from)), $file . ' prints it inside the form');
	}
}
