<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a document line priced finer than a hundredth: what the form
 * reads and fills, the line's total, the write of its row and every copy of
 * the line (a template, a purchase order's invoice, a return, a repeat), and
 * what a service that multiplies price and quantity is sent for it.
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

foreach (array('invoice_manual', 'invoice_form', 'quote_templates', 'purchase_orders', 'returns', 'order_bridge', 'zero_price') as $erp_fine_price_lines_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_fine_price_lines_file . '.php');
}

// 8,430 words at 0.085.
function erp_fine_price_lines_words($more = array())
{
	return $more + array('product_id' => 0, 'description' => 'Translation', 'quantity' => 8430, 'unit_code' => 'C62', 'unit_price' => 9, 'unit_price_fine' => 85000, 'tax_rate' => 20);
}

function test_erp_fine_price_lines_total()
{
	$built = erp_manual_lines_build(array(erp_fine_price_lines_words()));

	pg_assert_same('', $built['error']);
	pg_assert_same(array(9, 85000, 71655), array($built['lines'][0]['unit_price'], $built['lines'][0]['unit_price_fine'], $built['lines'][0]['line_total']));
	pg_assert_same(85986, $built['totals']['grand_total']);

	// Built again from its own line, as an issue does.
	pg_assert_same($built, erp_manual_lines_build($built['lines']));

	// In whole yen, and from the text a PHP 7.1 row has.
	pg_assert_same(71700, erp_manual_lines_build(array(erp_fine_price_lines_words(array('unit_price' => '9', 'unit_price_fine' => '85000'))), 100)['lines'][0]['line_total']);
}

// A line kept as JSON stays as it was written before the column existed.
function test_erp_fine_price_lines_other_lines_have_no_new_key()
{
	foreach (array(array('unit_price' => 850, 'unit_price_fine' => 0), array('unit_price' => 850, 'unit_price_fine' => 85000)) as $prices) {
		$line = erp_manual_lines_build(array(erp_fine_price_lines_words($prices)))['lines'][0];
		pg_assert_false(array_key_exists('unit_price_fine', $line));
		pg_assert_same(7165500, $line['line_total'], 'the old column wins');
	}
}

function test_erp_fine_price_lines_refusals()
{
	$refused = function ($more) {
		return erp_manual_lines_build(array(erp_fine_price_lines_words($more)))['field'];
	};

	pg_assert_same('lines[0][unit_price]', $refused(array('unit_price' => 0, 'unit_price_fine' => -4000)), 'below zero, rounded to 0');
	pg_assert_same('', $refused(array('unit_price' => 0, 'unit_price_fine' => 4000)));
	pg_assert_same(3372, erp_manual_lines_build(array(erp_fine_price_lines_words(array('unit_price' => 0, 'unit_price_fine' => 4000))))['lines'][0]['line_total']);

	// A price alone is no empty row.
	pg_assert_same('lines[0][description]', $refused(array('description' => '', 'quantity' => 0, 'unit_price' => 0, 'unit_price_fine' => 4000)));
}

// The form reads its boxes in a process of its own: a site that writes a
// comma or a point, whose line table has the fine column or not yet.
function erp_fine_price_lines_form($sample, $prices, $currency = 'EUR', $column = true)
{
	return pg_test_php_run('$ask = ' . var_export(array($sample, $prices, $currency, $column), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('ERP_MANUAL_MAX_LINES', 200);
define('BASE_CURRENCY_CODE', $ask[2]);
function lang($text) {
	if ($text === '1,234.56') { return $GLOBALS['ask'][0]; }
	if (!is_array($text)) { return (string) $text; }
	$out = (string) ($text['string'] ?? '');
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function pg_schema_has($table, $column = null) { return $GLOBALS['ask'][3]; }
function erp_base_currency() { return BASE_CURRENCY_CODE; }
function erp_fx_enabled() { return false; }
function erp_fx_rate_in($typed) { return (float) $typed; }
function erp_account_due_date($id, $date) { return $date; }
function pg_request_row_values($row) { return array_filter((array) $row, 'is_scalar'); }
function prepare_form_data_for_input($value, $type) { return $value; }
function validate_date($value) { return true; }
class form_stub {
	public $lines;
	function get_field_value($name) { return ($name === 'lines') ? $this->lines : (($name === 'issue_date') ? '2026-12-26' : ''); }
	function field_in_session($name) { return false; }
	function assign_field_value($name, $value) {}
}
foreach (array('fn/order_currency', 'fn/ecommerce', 'erp/money', 'erp/source_line', 'erp/invoice_form') as $file) { require_once $pg_dir . '/includes/' . $file . '.php'; }
function erp_source_line_key($value) { return ''; }
function erp_invoice_lines_have_fine_price() { return pg_schema_has('erp_invoice_items', 'unit_price_fine'); }
$out = array();
foreach ($ask[1] as $price) {
	$form = new form_stub;
	$form->lines = array(array('description' => 'x', 'quantity' => '1', 'unit_price' => $price, 'tax_rate' => '20'));
	$read = erp_invoice_form_read($form, array('id' => 1));
	$line = $read['success'] ? $read['data']['lines'][0] : null;
	$out[] = ($line === null) ? $read['error'] : array($line['unit_price'], $line['unit_price_fine'] ?? null, erp_invoice_form_line($line, true)['unit_price']);
}
echo json_encode($out);
PHP
	);
}

function test_erp_fine_price_lines_form_takes_the_price()
{
	$comma = erp_fine_price_lines_form('1.234,56', array('0,085', '0.085', '0,0085', '1,085', '1.085', '8,50', '1.250,00', ''));

	if ($comma === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(array(9, 85000, '0,085'), array(9, 85000, '0,085'), array(1, 8500, '0,0085'), array(109, 1085000, '1,085'), array(108500, null, '1.085,00'),
		array(850, null, '8,50'), array(125000, null, '1.250,00'), array(0, null, '0,00')), $comma);

	// What a box is filled with is read back as the same price.
	pg_assert_same(array(array(109, 1085000, '1.085'), array(108500, null, '1,085.00')), erp_fine_price_lines_form('1,234.56', array('1.085', '1,085')));
	pg_assert_same(array(array(126, 1255000, '1.255'), array(125, null, '1.25')), erp_fine_price_lines_form('1,234.56', array('1.255', '1.250'), 'KWD'));

	// Below one yen is normal trade.
	pg_assert_same(array(array(9, 85000, '0.085'), array(50, null, '0.50')), erp_fine_price_lines_form('1,234.56', array('0.085', '0.5'), 'JPY'));
}

function test_erp_fine_price_lines_form_refuses()
{
	$read = erp_fine_price_lines_form('1.234,56', array('0,08501', 'abc'));

	if ($read === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('Line 1: unit price: 0,08501 has more than 4 decimals. Enter the price of 100 or 1,000 and divide the quantity by it.', 'Line 1: enter the unit price as a number.'), $read);

	// Before the site's update has run nothing keeps the third decimal, a
	// lone point that is the site's own mark included.
	$sentence = ' has more than two decimals. Enter the price of 100 or 1,000 and divide the quantity by it.';
	pg_assert_same(array('Line 1: unit price: 0.085' . $sentence, 'Line 1: unit price: 1.085' . $sentence, array(850, null, '8.50')),
		erp_fine_price_lines_form('1,234.56', array('0.085', '1.085', '8.50'), 'EUR', false));
}

// Another price that rounds to the same hundredth is another draft; the
// digest of a draft without one is what it was.
function test_erp_fine_price_lines_draft_digest()
{
	$line = erp_fine_price_lines_words();
	$plain = array('unit_price_fine' => '0') + $line;
	$old = $line;
	unset($old['unit_price_fine']);

	pg_assert_same(erp_invoice_draft_digest(array(), array($old)), erp_invoice_draft_digest(array(), array($plain)));
	pg_assert_true(erp_invoice_draft_digest(array(), array($line)) !== erp_invoice_draft_digest(array(), array($plain)));
	pg_assert_true(erp_invoice_draft_digest(array(), array($line)) !== erp_invoice_draft_digest(array(), array(array('unit_price_fine' => 86000) + $line)));
	pg_assert_same(erp_invoice_draft_digest(array(), array($line)), erp_invoice_draft_digest(array(), array(array('unit_price_fine' => '85000') + $line)));
}

function test_erp_fine_price_lines_template()
{
	$text = erp_quote_template_encode(array(erp_fine_price_lines_words(), erp_fine_price_lines_words(array('unit_price' => 850, 'unit_price_fine' => 0))), 'EUR');
	$lines = erp_quote_template_lines($text);

	pg_assert_same(array(9, 85000), array($lines[0]['unit_price'], $lines[0]['unit_price_fine']));
	pg_assert_same(1, substr_count($text, 'unit_price_fine'));

	// Left empty in another currency, a price that rounds to 0 counted too.
	$tiny = array(erp_fine_price_lines_words(array('unit_price' => 0, 'unit_price_fine' => 4000)));
	$filled = erp_quote_template_fill_prices(array_merge($lines, $tiny), 'EUR', 'USD', 'EUR');
	pg_assert_same(3, $filled['emptied']);
	pg_assert_same('0', erp_price_exact($filled['lines'][0], 'unit_price'));
	pg_assert_same('0.004', erp_price_exact(erp_quote_template_fill_prices($tiny, 'EUR', 'EUR', 'EUR')['lines'][0], 'unit_price'));

	pg_assert_same('unit_price', erp_quote_template_line_refusal(erp_fine_price_lines_words(array('unit_price' => 0, 'unit_price_fine' => -4000)), 1)['name'] ?? '');
	pg_assert_same(null, erp_quote_template_line_refusal(erp_fine_price_lines_words(), 1));
}

function test_erp_fine_price_lines_purchase_order_invoice()
{
	$order = array('id' => 3, 'account_id' => 5, 'currency' => erp_base_currency(), 'notes' => '', 'full_number' => 'PO1', 'line_data' => json_encode(array(erp_fine_price_lines_words(array('source_line' => 'a1')))));
	$data = erp_purchase_order_invoice_data($order, array(array('remaining' => 1000)), 1);

	pg_assert_same('0.085', erp_price_exact($data['lines'][0], 'unit_price'));
	pg_assert_same(8500, erp_manual_lines_build($data['lines'])['lines'][0]['line_total']);
}

function test_erp_fine_price_lines_return()
{
	$parent = array('id' => 1, 'line_total' => 71655, 'discount_amount' => 0, 'tax_total' => 14331, 'returned_qty' => 0, 'remaining_qty' => 8430,
		'returned_line_total' => 0, 'returned_discount' => 0, 'returned_tax' => 0) + erp_fine_price_lines_words();
	$part = erp_return_build(array($parent), array(1 => 1000));

	pg_assert_same('', $part['error']);
	pg_assert_same(array(9, 85000, 8500, 1700), array($part['lines'][0]['unit_price'], $part['lines'][0]['unit_price_fine'], $part['lines'][0]['line_total'], $part['lines'][0]['tax_total']));

	$rest = erp_return_build(array(array('returned_qty' => 1000, 'remaining_qty' => 7430, 'returned_line_total' => 8500, 'returned_tax' => 1700) + $parent), array(1 => 7430));
	pg_assert_same(71655 - 8500, $rest['lines'][0]['line_total']);

	// Whole yen, rounded once on price x quantity.
	$yen = array('quantity' => 100, 'remaining_qty' => 100, 'unit_price' => 45, 'unit_price_fine' => 445000, 'line_total' => 4500, 'tax_total' => 900, 'money_step' => 100) + $parent;
	pg_assert_same(400, erp_return_build(array($yen), array(1 => 10))['lines'][0]['line_total'], '0.445 x 10 is 4');
	pg_assert_same(0, erp_return_build(array(array('unit_price' => 50, 'unit_price_fine' => 499600, 'line_total' => 5000) + $yen), array(1 => 1))['lines'][0]['line_total'], '0.4996 is 0, not 0.50 and then 1');
}

// A service that multiplies the two is sent figures that come to the line.
function test_erp_fine_price_lines_sent_to_a_service()
{
	mt_srand(20261226);

	for ($i = 0; $i < 500; $i++) {
		$fine = mt_rand(1, 99999) * 100;
		$price = erp_price_from_units($fine, 6);
		$line = array('quantity' => mt_rand(1, 90000000) / 10000, 'unit_price' => erp_price_pair($price)['price'], 'unit_price_fine' => erp_price_pair($price)['fine'], 'discount_amount' => 0);
		$line['line_total'] = erp_price_line_total($price, $line['quantity']);
		$sent = erp_line_at_its_price($line);
		pg_assert_same(intval($line['line_total']), intval(erp_line_total($sent['unit_price'], $sent['quantity'])) - $sent['discount_amount'], $price . ' x ' . $line['quantity']);
	}

	pg_assert_same(0, erp_line_at_its_price(array('quantity' => 0.5, 'unit_price' => 1, 'unit_price_fine' => 8500, 'line_total' => 0, 'discount_amount' => 0))['unit_price']);
}

function test_erp_fine_price_lines_zero_price_question()
{
	$lines = erp_zero_price_lines(array(array('product_id' => 5, 'line_total' => 0, 'unit_price' => 0, 'unit_price_fine' => 4000), array('product_id' => 6, 'line_total' => 0, 'unit_price' => 0)));
	pg_assert_same(array(0, 6), array_column($lines, 'product_id'));
}

// The editor's line, over the script's own functions.
function test_erp_fine_price_lines_editor()
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return;
	}

	$source = str_replace("\r", '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js'));
	$js = 'var window = globalThis, document = { addEventListener: function () {} };' . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_price_box.js')
		. "\nvar decimalMark = ',', decimalComma = true, priceMarks = { decimal: ',', thousands: '.', places: 4 };"
		. 'function currentCurrency() { return "EUR"; } function countsThousandths() { return false; } function currentStep() { return 1; } function withholdingShare() { return 0; }'
		. 'function field(row, name) { return row[name] === undefined ? null : { value: row[name] }; }';

	foreach (array('typedOk', 'parseDecimal', 'parseQuantity', 'decimalUnits', 'quantityRound', 'roundHalfAway', 'roundToStep', 'multiplyUnits', 'applyRate', 'typedPrice', 'priceLineTotal', 'priceInput', 'lineAmounts', 'lineFigures', 'formatPrice', 'typedHundredths') as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    }\n/s', $source, $match), $name);
		$js .= $match[0] ?? '';
	}

	$js .= 'var line = function (price, quantity) { var f = lineFigures({ unit_price: price, quantity: quantity, tax_rate: "20" }); return [f.lineTotal, f.isEmpty]; };'
		. 'console.log(JSON.stringify([line("0,085", "8430"), line("1,085", "2"), line("1.085", "2"), line("0,08501", "8430"), line("8,50", "2"), line("", ""),'
		. 'formatPrice(125000), formatPrice(1250), typedHundredths(""), typedHundredths("8,50"), typedHundredths("0,085") === 9]));';
	$file = (string) tempnam(sys_get_temp_dir(), 'pgfine');
	file_put_contents($file, $js);
	$answer = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	unlink($file);

	pg_assert_same('[[71655,false],[217,false],[217000,false],[0,true],[1700,false],[0,true],"1.250,00","12,50",null,850,false]', $answer);
}

// The posted rows, kept packed in the session, took the template's place.
function test_erp_fine_price_lines_template_fills_the_form()
{
	pg_assert_contains("\$liveform->assign_field_value('lines', \$display);\n            // The lines as they were posted (erp_invoice_form_take_packed())\n            // would take the template's place when the form is drawn.\n            \$liveform->assign_field_value('lines_packed', '');",
		(string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_quote.php'));
}

// Every write of a line and every copy of it takes both columns.
function test_erp_fine_price_lines_every_door()
{
	foreach (array(
		'includes/erp/invoice_manual.php' => 'erp_invoice_line_fine_price_sql($line)',
		'includes/erp/returns.php' => 'erp_invoice_line_fine_price_sql($line)',
		'includes/erp/invoice_recurring.php' => "erp_price_fine_of(\$row, 'unit_price')",
		'includes/erp/document.php' => "erp_price_out(erp_price_exact(\$row, 'unit_price'), \$currency)",
		'edit_erp_invoice.php' => "erp_price_out(erp_price_exact(\$line, 'unit_price')",
		'edit_erp_quote.php' => "erp_price_out(erp_price_exact(\$line, 'unit_price')",
		'edit_erp_purchase_order.php' => "erp_price_out(erp_price_exact(\$line, 'unit_price')",
		'erp_quote.php' => "erp_price_out(erp_price_exact(\$line, 'unit_price')",
		'add_erp_return.php' => "erp_price_out(erp_price_exact(\$line, 'unit_price')",
	) as $file => $call) {
		pg_assert_contains($call, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
