<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product's code (Product ID / SKU) on the saved lines of the
 * ERP line editor: two sizes of one product share a name, so a purchase
 * order, a draft or a quote opened again names the code under the product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

// The product codes erp_invoice_form_lines() gives its rows, over a products
// table that holds 7 and 8; 9 was deleted.
function erp_saved_line_code_test_rows($posted)
{
	$lines = array(array('product_id' => '7'), array('product_id' => '8'), array('product_id' => '9'), array('product_code' => 'TYPED'));

	return pg_test_php_run('$lines = ' . var_export($lines, true) . '; $posted = ' . ($posted ? 'true' : 'false') . ";\n"
		. "define('ERP_MANUAL_MAX_LINES', 200); define('ERP_INVOICE_FORM_BLANK_ROWS', 4);\n"
		. "function erp_source_line_read(\$text) { return array('key' => '', 'answer' => ''); }\n"
		. "function erp_price_exact(\$row, \$field) { return 0; }\nfunction erp_price_box_text(\$price) { return ''; }\n"
		. "function pg_request_row_values(\$row) { return \$row; }\nfunction erp_invoice_form_take_packed(\$form) {}\n"
		. "function db_items(\$sql) { return (strpos(\$sql, 'IN (7, 8, 9)') === false) ? array() : array(array('id' => '7', 'name' => 'PAINT-5'), array('id' => '8', 'name' => 'PAINT-10')); }\n"
		. "class form { public \$lines; function get_field_value(\$name) { return \$this->lines; } }\n"
		. pg_test_function_source('erp_line_product_codes') . "\n" . pg_test_function_source('erp_invoice_form_line') . "\n"
		. pg_test_function_source('erp_invoice_form_lines') . "\n"
		. '$form = new form(); $form->lines = $posted ? $lines : null;'
		. "echo json_encode(array_map(function (\$row) { return \$row['product_code'] ?? null; }, erp_invoice_form_lines(\$form, \$posted ? array() : \$lines)));");
}

function test_erp_saved_lines_know_their_products_code()
{
	foreach (array('stored' => false, 'given back refused' => true) as $what => $posted) {
		pg_assert_same(array('PAINT-5', 'PAINT-10', '', ''), erp_saved_line_code_test_rows($posted), $what . ': a deleted product has none, a code sent along is not taken');
	}
}

function test_erp_saved_line_carries_the_code_into_the_editor()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();
	$form = new liveform('erp_saved_line_code_test');
	$line = erp_invoice_form_line(array(), false);
	$with = erp_invoice_form_line_row($form, 0, array('product_code' => 'P"5<b>') + $line);
	$without = erp_invoice_form_line_row($form, 1, $line);

	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}

	pg_assert_contains(' data-erp-sku="' . h('P"5<b>') . '"', $with);
	pg_assert_true(strpos($without, 'data-erp-sku') === false, 'a line without a product carries no code');
}

// updateHint() of the editor under Node over rows with these data values;
// null without Node.
function erp_saved_line_code_test_hints(array $rows)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	pg_assert_true(preg_match('/\n    function updateHint\(row\) \{.*?\n    }\n/s', $source, $match) === 1, 'updateHint() is there');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = (string) @tempnam(sys_get_temp_dir(), 'pghint');
	file_put_contents($file, "var texts = { sku: 'SKU', stock: 'In stock: %', outOfStock: 'Out of stock', noStockTracking: 'Stock not tracked' };\n"
		. "function fill(text, value) { return text.replace('%', value); }\nfunction isPurchase() { return false; }\n"
		. "function parseQuantity(text) { return Number(text); }\nfunction field() { return { value: '1' }; }\n" . $match[0]
		. 'console.log(JSON.stringify(' . json_encode($rows) . ".map(function (data) { var hint = {};\n"
		. "updateHint({ dataset: data, querySelector: function (what) { return what === '[data-erp-product-hint]' ? hint : { value: '7' }; } });\n"
		. "return hint.textContent; })));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_erp_saved_line_names_the_code_and_no_stock_it_did_not_read()
{
	$hints = erp_saved_line_code_test_hints(array(
		array('erpSku' => 'PAINT-5'),
		array('erpSku' => 'PAINT-5', 'erpStock' => ''),
		array('erpSku' => 'PAINT-5', 'erpStock' => '3'),
		array('erpSku' => ''),
	));

	if ($hints === null) {
		return;
	}

	pg_assert_same(array('SKU: PAINT-5', "SKU: PAINT-5 \u{00b7} Stock not tracked", "SKU: PAINT-5 \u{00b7} In stock: 3", ''), $hints);
}

// The script writes the note when the page opens, not at the first key press.
function test_erp_saved_line_code_is_written_when_the_page_opens()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');

	pg_assert_true(preg_match('/data-erp-picked.*?if \(row\.dataset\.erpSku\) \{\s+updateHint\(row\);/s', $source) === 1);
}
