<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a long table in a PDF (includes/fn/pdf_long_table.php): the rows a
 * page cannot hold are kept out of its layout, the PDF is byte for byte the
 * one dompdf draws by itself, and a page that took all the rows it was given
 * is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_options.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_rtl.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_long_table.php');

/**
 * Draw a document as the ERP does, with the rows held back or without.
 *
 * @return array  pdf (without its creation time and id), failed, most (the
 *                most rows held out of a page), pages
 */
function pdf_long_table_draw($body, $by_page, $html = '<html lang="en">')
{
	$html .= '<head><meta charset="utf-8"><style>@page{size:A5;margin:10mm} body{font-family:"DejaVu Sans";font-size:9pt} table{border-collapse:collapse;width:100%} th{background:#eee} td{border-bottom:1px solid #999;padding:3px}</style></head><body>' . $body . '</body></html>';
	$most = 0;
	$pages = 0;
	$state = null;
	$dompdf = new \Dompdf\Dompdf(pg_pdf_options($html, $hold));
	pg_pdf_rtl_prepare($dompdf, $html);

	if ($by_page) {
		$state = pg_pdf_long_table_prepare($dompdf);
	}

	$callbacks = array(array('event' => 'begin_page_render', 'f' => function () use (&$most, &$pages, $state) {
		$pages++;
		$most = max($most, $state ? count($state->held) : 0);
	}));

	foreach ($dompdf->getCallbacks() as $event => $functions) {
		foreach ($functions as $function) {
			$callbacks[] = array('event' => $event, 'f' => $function);
		}
	}

	$dompdf->setCallbacks($callbacks);
	$dompdf->loadHtml($html, 'UTF-8');
	$dompdf->render();

	return array(
		'pdf' => preg_replace('~/(CreationDate|ModDate) \(.*?\)|/ID ?\[.*?\]~s', '', $dompdf->output()),
		'failed' => $state ? pg_pdf_long_table_failed($state) : false,
		'most' => $most,
		'pages' => $pages,
	);
}

function pdf_long_table_rows($count, $text = 'Bank transfer')
{
	$rows = '';

	for ($i = 1; $i <= $count; $i++) {
		$rows .= '<tr><td>' . $i . '</td><td>' . str_repeat($text . ' ', ($i % 9 === 0) ? 14 : 1) . '</td><td>' . ($i * 1234) . '</td></tr>';
	}

	return $rows;
}

function test_pdf_long_table_same_bytes()
{
	$head = '<table><thead><tr><th>Date</th><th>Description</th><th>Amount</th></tr></thead><tbody>';
	$papers = array(
		'a long table with a repeated head' => array($head . pdf_long_table_rows(260) . '</tbody></table><p>after</p>', '<html lang="en">'),
		'right to left, mirrored' => array($head . pdf_long_table_rows(260, 'تحويل بنكي') . '</tbody></table><p>بعد</p>', '<html lang="ar" data-pg-mirror="1">'),
		'no head' => array('<p>before</p><table>' . pdf_long_table_rows(260, 'Ödeme ğüşıöç') . '</table>', '<html lang="tr">'),
	);

	foreach ($papers as $name => $paper) {
		$plain = pdf_long_table_draw($paper[0], false, $paper[1]);
		$held = pdf_long_table_draw($paper[0], true, $paper[1]);

		pg_assert_true($held['most'] > 50, $name . ': rows were held out of a page (' . $held['most'] . ')');
		pg_assert_same(false, $held['failed'], $name);
		pg_assert_same($plain['pages'], $held['pages'], $name . ': as many pages');
		pg_assert_true($plain['pdf'] === $held['pdf'], $name . ': the same PDF');
	}
}

function test_pdf_long_table_left_alone()
{
	$papers = array(
		'one page' => '<table>' . pdf_long_table_rows(5) . '</table>',
		'a foot' => '<table><tbody>' . pdf_long_table_rows(180) . '</tbody><tfoot><tr><td>a</td><td>b</td><td>c</td></tr></tfoot></table>',
		'a table in a table' => '<table><tr><td><table>' . pdf_long_table_rows(60) . '</table></td></tr></table>',
	);

	foreach ($papers as $name => $body) {
		$held = pdf_long_table_draw($body, true);

		pg_assert_same(0, $held['most'], $name . ': no row is held');
		pg_assert_same(false, $held['failed'], $name);
		pg_assert_true(pdf_long_table_draw($body, false)['pdf'] === $held['pdf'], $name . ': the same PDF');
	}
}

function test_pdf_long_table_told_when_a_page_took_all()
{
	// High rows on the first page, then hundreds a point high.
	$body = '<style>td{border:0;padding:0;font-size:1pt;line-height:1} .high td{padding:30pt 0}</style><table>';

	for ($i = 0; $i < 700; $i++) {
		$body .= '<tr' . (($i < 12) ? ' class="high"' : '') . '><td>' . $i . '</td></tr>';
	}

	$held = pdf_long_table_draw($body . '</table>', true);

	pg_assert_true($held['most'] > 0, 'rows were held');
	pg_assert_same(true, $held['failed'], 'the paper has to be drawn again');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
	pg_assert_true(strpos($source, 'pg_pdf_long_table_failed($rows)') !== false, 'the ERP papers ask it');
}

function test_pdf_long_table_rows_given()
{
	pg_assert_same(110, pg_pdf_long_table_rows_given(750.0, 15.0));
	pg_assert_same(112, pg_pdf_long_table_rows_given(750.5, 15.0), 'a part of a row counts as one');
}
