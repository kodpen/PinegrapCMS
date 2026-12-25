<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines of the built-in ERP document templates
 * (includes/erp/templates/): on a document of a hundred lines with names that
 * hold no space, the line number stays in one piece and the last amount
 * column stays on the paper. The PDF dompdf makes is read, since dompdf sizes
 * a table its own way.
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

/**
 * Every text drawn in a PDF of dompdf, with the point where it starts.
 *
 * @param string $pdf
 * @return array list of array(text, x)
 */
function erp_document_long_lines_texts($pdf)
{
	$texts = array();
	preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

	foreach ($streams[1] as $stream) {
		$body = @gzuncompress($stream);

		if (($body === false) || (strpos($body, ' Td') === false)) {
			continue;
		}

		preg_match_all('/([\d.]+) [\d.]+ Td.*?\[?\((.*?)(?<!\\\\)\)\]? TJ/s', $body, $found, PREG_SET_ORDER);

		foreach ($found as $text) {
			$texts[] = array(str_replace("\0", '', $text[2]), (float) $text[1]);
		}
	}

	return $texts;
}

/**
 * The texts of the PDF made from a rendered document.
 *
 * @param string $html
 * @return array
 */
function erp_document_long_lines_render($html)
{
	// The renderer's own steps, without the paper size it asks the database for.
	if (!defined('PG_API_ENTRY')) {
		define('PG_API_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php');

	$directory = sys_get_temp_dir() . '/pg_long_lines_' . getmypid();

	// One folder for every template: the fonts are read once. Emptied at the end.
	if (!is_dir($directory)) {
		mkdir($directory, 0755, true);
		register_shutdown_function(function () use ($directory) {
			array_map('unlink', (array) glob($directory . '/*'));
			@rmdir($directory);
		});
	}

	$options = new \Dompdf\Options();
	$options->setDefaultFont('DejaVu Sans');
	$options->setChroot(PG_FUNCTIONS_DIR);
	$options->setFontCache($directory);
	$options->setTempDir($directory);
	$options->setLogOutputFile('');

	$dompdf = new \Dompdf\Dompdf($options);
	$dompdf->loadHtml(erp_invoice_pdf_prepare_html($html), 'UTF-8');
	$dompdf->setPaper('A4', 'portrait');
	$dompdf->render();
	return erp_document_long_lines_texts($dompdf->output());
}

/**
 * The PDF texts of a built-in template drawn with two long lines.
 *
 * @param string $template file name without .html
 * @return array
 */
function erp_document_long_lines_draw($template)
{
	static $drawn = array();

	if (isset($drawn[$template])) {
		return $drawn[$template];
	}

	$lines = array();

	foreach (array(99, 100, 1000) as $no) {
		$lines[] = array(
			'no' => $no, 'description' => str_repeat('Donaudampfschifffahrt', 6), 'quantity' => '3',
			'unit' => 'Piece', 'unit_name' => 'Quadratmeter', 'unit_price' => '12.345,00', 'base' => '37.035,00',
			'tax_rate' => '%20', 'tax' => '7.407,00', 'total' => '44.442,00',
		);
	}

	$html = erp_template_render(
		file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/' . $template . '.html'),
		array('language' => 'en', 'lines' => $lines)
	);

	$drawn[$template] = erp_document_long_lines_render($html);

	return $drawn[$template];
}

function test_erp_document_long_lines_keep_the_number_whole()
{
	foreach (array('invoice_default', 'purchase_order', 'waybill_default') as $template) {
		$texts = array_column(erp_document_long_lines_draw($template), 0);

		pg_assert_true(in_array('99', $texts, true), $template . ': line 99');
		pg_assert_true(in_array('100', $texts, true), $template . ': line 100 in one piece');
		pg_assert_true(in_array('1000', $texts, true), $template . ': line 1000 in one piece');
	}
}

// The cell breaks a word anywhere for a long description; a unit is one word
// and moves under its figure whole.
function test_erp_document_long_lines_keep_the_unit_whole()
{
	foreach (array('invoice_default', 'purchase_order') as $template) {
		pg_assert_true(in_array('Quadratmeter', array_column(erp_document_long_lines_draw($template), 0), true), $template);
	}
}

function test_erp_document_long_lines_keep_the_total_on_the_paper()
{
	foreach (array('invoice_default', 'purchase_order') as $template) {
		$right = 0;

		foreach (erp_document_long_lines_draw($template) as $text) {
			if ($text[0] === '44.442,00') {
				$right = max($right, $text[1]);
			}
		}

		pg_assert_true($right > 0, $template . ': the total is drawn');
		// An A4 sheet is 595 points wide.
		pg_assert_true($right < 560, $template . ': the total starts on the paper, at ' . $right);
	}
}

// A delivery note's notes list the addresses its goods go to: an unbroken
// text wraps there too.
function test_erp_document_long_lines_wrap_the_delivery_notes()
{
	$template = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/waybill_default.html');

	pg_assert_same(1, preg_match('/\.notes \{[^}]*overflow-wrap: anywhere/', $template));
}

function erp_document_long_lines_line($unit_price, $discount, $base, $tax, $total)
{
	return array('no' => 1, 'description' => 'Paslanmaz havalandırma kanalı montajı', 'quantity' => '12', 'unit' => 'C62', 'unit_name' => 'adet',
		'unit_price' => $unit_price, 'discount' => $discount, 'has_discount' => ($discount !== ''), 'base' => $base, 'tax_rate' => '%20',
		'tax' => $tax, 'total' => $total);
}

function test_erp_document_long_lines_get_smaller_only_when_their_amounts_are_long()
{
	$small = erp_document_long_lines_line('₺101,25', '₺4,00', '₺4.062,66', '₺812,53', '₺4.875,19');
	$long = erp_document_long_lines_line('₺1.250.995,50', '₺1.125.895,95', '₺13.886.050,05', '₺2.777.210,01', '₺16.663.260,06');
	$longer = erp_document_long_lines_line('Rp1.250.995.500.000', 'Rp125.895.950.000', 'Rp13.886.050.050.000', 'Rp2.777.210.010.000', 'Rp16.663.260.060.000');

	pg_assert_same('', erp_document_lines_size(array()));
	pg_assert_same('', erp_document_lines_size(array($small)));
	pg_assert_same('small', erp_document_lines_size(array($small, $long)));
	pg_assert_same('smaller', erp_document_lines_size(array($longer, $small)));
}

// The first letter of the last column stands left of the paper's margin with
// room for the amount, and the description keeps whole words.
function test_erp_document_long_lines_keep_long_amounts_stay_on_the_paper()
{
	foreach (array('invoice_default', 'purchase_order') as $template) {
		foreach (array(
			array('₺1.250.995,50', '₺1.125.895,95', '₺13.886.050,05', '₺2.777.210,01', '₺16.663.260,06', 7),
			array('Rp1.250.995.500.000', 'Rp125.895.950.000', 'Rp13.886.050.050.000', 'Rp2.777.210.010.000', 'Rp16.663.260.060.000', 5.5),
		) as $amounts) {
			$size = array_pop($amounts);
			$lines = array(call_user_func_array('erp_document_long_lines_line', $amounts));
			$html = erp_template_render(file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/' . $template . '.html'),
				array('language' => 'tr', 'lines' => $lines, 'lines_size' => erp_document_lines_size($lines)));
			$texts = erp_document_long_lines_render($html);
			$found = null;
			$words = array();

			foreach ($texts as $text) {
				if (strpos(erp_document_long_lines_ascii($text[0]), substr($amounts[4], -12)) !== false) {
					$found = $text[1];
				}
				$words[] = trim(erp_document_long_lines_ascii($text[0]));
			}

			pg_assert_true($found !== null, $template . ': the total is drawn');
			// 595.28 pt of paper less the 14 mm margin; a digit is 0.636 em.
			pg_assert_true($found + strlen($amounts[4]) * 0.6 * $size <= 556 + 12, $template . ': ' . $found);
			pg_assert_true(strpos(implode(' ', $words), 'Paslanmaz') !== false, $template . ': the first word is whole');
		}
	}
}

function erp_document_long_lines_ascii($text)
{
	return preg_replace('/[^\x20-\x7e]/', '', (string) $text);
}
