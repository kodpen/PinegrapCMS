<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The totals card of the invoice, quote and purchase order editors. The
 * minus in front of Discount and VAT withholding was printed in the page
 * outside the figure, so a document with no discount read "Discount
 * −0,00 TRY", and before the first count "−—". The editor now writes the
 * minus itself, only in front of a figure that is not zero: the rows carry
 * data-erp-total-subtracted and subtractedText() in
 * assets/js/erp_invoice_editor.js, run here under Node, adds the sign.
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

function erp_totals_minus_test_function()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');

	return preg_match('/\n    function subtractedText\(.*?\n    }\n/s', $source, $match) ? $match[0] : '';
}

// Runs subtractedText() under Node over each [kurus, text]; null without Node.
function erp_totals_minus_test_run(array $cases)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerp');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, erp_totals_minus_test_function() . "\n"
		. 'var cases = ' . json_encode($cases) . ";\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { return subtractedText(c[0], c[1]); })));' . "\n");

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$json = json_decode(implode("\n", $out), true);

	return is_array($json) ? $json : array();
}

function test_erp_totals_minus_function_exists()
{
	pg_assert_true(erp_totals_minus_test_function() !== '', 'the editor script has subtractedText()');
}

function test_erp_totals_minus_only_in_front_of_an_amount()
{
	$result = erp_totals_minus_test_run(array(
		array(0, '0,00 TRY'),
		array(1250, '12,50 TRY'),
	));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('0,00 TRY', "\u{2212}12,50 TRY"), $result, 'no minus before nothing, one before a discount');
}

function test_erp_totals_minus_not_printed_by_the_page()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');

	pg_assert_true(strpos($form, '&minus;<span data-erp-total=') === false, 'the page prints no minus of its own before a figure');
	pg_assert_contains('data-erp-total="discount_total" data-erp-total-subtracted', $form, 'Discount is marked as taken off');
	pg_assert_contains('data-erp-total="withholding_total" data-erp-total-subtracted', $form, 'VAT withholding is marked as taken off');
	pg_assert_contains("hasAttribute('data-erp-total-subtracted')", $script, 'the editor reads the mark');
}
