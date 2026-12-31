<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product's code (Product ID / SKU) under a line's name on the
 * ERP papers: when a line prints it, where it is read from, and that every
 * built-in template and the placeholder list of the settings screen name it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

function erp_line_product_code_template($name)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/' . $name . '.html');
}

// One line of a template's table, drawn with $line.
function erp_line_product_code_draw($name, $line)
{
	$data = array(
		'lines' => array($line + array('no' => 1, 'description' => 'Seal', 'quantity' => '2')),
		'label' => array(),
		'language' => 'en',
		'paper' => 'A4',
	);

	return erp_template_render(erp_line_product_code_template($name), $data);
}

function test_erp_line_code_is_printed_beside_a_name()
{
	pg_assert_same('AB-1200/3', erp_line_code_shown('AB-1200/3', 'Seal'), 'a name does not say the code');
	pg_assert_same('AB-1200/3', erp_line_code_shown(' AB-1200/3 ', 'Seal AB-1200/31'), 'a longer code in the name is another part');
	pg_assert_same('AB-1200/3', erp_line_code_shown('AB-1200/3', 'Seal XAB-1200/3'), 'a code that ends alike is another part');
	pg_assert_same('10', erp_line_code_shown('10', 'Bolt, pack of 10'), 'a number in the name is a size or a count, not the code');
	pg_assert_same('SEAL', erp_line_code_shown('SEAL', 'Seal 20 mm'), 'the word of the name is not the code');
}

function test_erp_line_code_is_not_printed_twice()
{
	pg_assert_same('', erp_line_code_shown('AB-1200/3', 'AB-1200/3'), 'a product without a name is named by its code');
	pg_assert_same('', erp_line_code_shown('ab-1200/3', ' AB-1200/3 '), 'the same code in other letters');
	pg_assert_same('', erp_line_code_shown('AB-1200/3', 'Seal (AB-1200/3)'), 'a code typed into the description');
	pg_assert_same('', erp_line_code_shown('AB-1200/3', 'AB-1200/3 - Seal'), 'a code in front of the name');
	pg_assert_same('', erp_line_code_shown('ÇELİK-1', 'Conta ÇELİK-1'), 'a code with letters outside English');
	pg_assert_same('', erp_line_code_shown('10', '10'), 'a number that is the whole description');
	pg_assert_same('', erp_line_code_shown('', 'Seal'), 'no code');
	pg_assert_same('', erp_line_code_shown('0', '0'), 'a code of zero that is the description');
}

function test_erp_line_code_stands_under_the_name_in_every_template()
{
	foreach (array('invoice_default', 'purchase_order', 'waybill_default') as $name) {
		$with = erp_line_product_code_draw($name, array('product_code' => 'AB-1200/3 <b>'));
		$without = erp_line_product_code_draw($name, array('product_code' => ''));

		pg_assert_true(preg_match('~<td>Seal<div class="muted"><span dir="ltr">AB-1200/3 &lt;b&gt;</span></div></td>~', $with) === 1, $name . ': the code under the name, escaped, read left to right');
		pg_assert_true(strpos($without, '<td>Seal</td>') !== false, $name . ': a line without a code has no empty line');
		pg_assert_true(preg_match('~\.lines \.muted \{[^}]*font-size: 8pt~', $with) === 1, $name . ': small type');
		pg_assert_true(preg_match('~\.lines td \{[^}]*overflow-wrap: anywhere~', $with) === 1, $name . ': a long code wraps');
	}
}

function test_erp_line_code_is_named_for_custom_templates()
{
	pg_assert_true(strpos(erp_line_product_code_template('invoice_default'), '.product_code') !== false, 'the invoice template lists the field');
	pg_assert_true(strpos(erp_line_product_code_template('waybill_default'), '.product_code') !== false, 'the delivery note template lists the field');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_settings.php');
	pg_assert_true(strpos($screen, "'product_code' => lang('Product ID / SKU')") !== false, 'the placeholder list names the field');
}

// Two tins of one paint share their name: what is refunded to the card and
// what comes back on a return invoice is chosen line by line.
function test_erp_line_code_tells_the_lines_of_a_refund_and_a_return_apart()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

	if (!defined('BASE_CURRENCY_SYMBOL')) {
		define('BASE_CURRENCY_SYMBOL', '$');
	}

	$line = array('description' => 'Wall paint', 'quantity' => 1, 'returned_qty' => 0, 'remaining_qty' => 1, 'unit_code' => 'C62',
		'unit_price' => 5000, 'line_total' => 5000, 'discount_amount' => 0, 'tax_rate' => 0, 'tax_total' => 0);
	$source = array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '', 'codes' => array(7 => 'PAINT-1', 8 => 'PAINT-10'),
		'lines' => array(array('id' => 100, 'product_id' => 7) + $line, array('id' => 101, 'product_id' => 8) + $line, array('id' => -1, 'product_id' => 0) + $line));
	$html = erp_order_refund_dialog($source, 7, 0, 15000);

	foreach (array('PAINT-1', 'PAINT-10') as $code) {
		pg_assert_same(1, substr_count($html, '<span dir="ltr">' . $code . '</span>'), 'the code under the name: ' . $code);
		pg_assert_same(1, substr_count($html, 'Wall paint (' . $code . ')"'), 'the code in the name of the box: ' . $code);
	}
	pg_assert_same(2, substr_count($html, '<span dir="ltr">'), 'a charge has no code');

	unset($source['codes']);
	pg_assert_true(strpos(erp_order_refund_dialog($source, 7, 0, 15000), '<span dir="ltr">') === false, 'no codes read');

	foreach (array('erp_order_refund_lines' => 'an order with an invoice', 'pg_order_refund_lines_own' => 'and without one') as $reader => $said) {
		pg_assert_contains("'codes' => erp_line_product_codes(", pg_test_function_source($reader), $said);
	}

	foreach (array('add_erp_return', 'edit_erp_purchase_order') as $screen) {
		pg_assert_true(preg_match('~erp_line_code_html\(\$\w*codes\[\(int\) \$\w+\[\'product_id\'\]\]~', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '.php')) === 1, $screen);
	}
}
