<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines paid on the customer's behalf on the printed document:
 * they come last under a label and a subtotal of their own, the group is not
 * torn from its subtotal by the end of a page, a document without one prints
 * as before, and a template that knows nothing of them loses no line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf_paper.php');

function erp_on_behalf_paper_money($amount)
{
	return number_format($amount / 100, 2, '.', '');
}

/**
 * Printed lines and their rows from [name, net, discount, tax, marked].
 */
function erp_on_behalf_paper_lines($list)
{
	$lines = array();
	$rows = array();

	foreach ($list as $index => $line) {
		$rows[] = array('line_total' => $line[1], 'discount_amount' => $line[2], 'tax_total' => $line[3], 'on_behalf' => $line[4]);
		$lines[] = array('no' => $index + 1, 'description' => $line[0], 'total' => erp_on_behalf_paper_money($line[1] - $line[2] + $line[3]));
	}

	return array($lines, $rows);
}

function erp_on_behalf_paper_mixed()
{
	return erp_on_behalf_paper_lines(array(
		array('Courtfee', 50000, 0, 0, 1), array('Advice', 150066, 15007, 27012, 0),
		array('Notary', 12345, 617, 0, 1), array('Travel', 9999, 0, 1000, 0),
	));
}

function erp_on_behalf_paper_template()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/invoice_default.html');
}

function erp_on_behalf_paper_html($lines, $rows)
{
	$grouped = erp_on_behalf_paper($lines, $rows, 'erp_on_behalf_paper_money');

	return erp_template_render(erp_on_behalf_paper_template(), array('language' => 'en', 'paper' => 'A4',
		'label' => array('on_behalf' => 'Passed on', 'subtotal' => 'Subtotal'),
		'lines' => $grouped['lines'], 'on_behalf' => $grouped['group']));
}

function test_erp_on_behalf_paper_puts_the_marked_lines_last_with_their_sum()
{
	list($lines, $rows) = erp_on_behalf_paper_mixed();
	$paper = erp_on_behalf_paper($lines, $rows, 'erp_on_behalf_paper_money');

	pg_assert_same(array(2, 4, 1, 3), array_column($paper['lines'], 'no'));
	pg_assert_same(array('count' => 2, 'base' => '617.28', 'tax' => '0.00', 'total' => '617.28'), $paper['group']);
	pg_assert_same($lines[1], $paper['lines'][0]);
	pg_assert_same(array(true, false), array_column($paper['lines'], 'on_behalf_first'));
	pg_assert_same(array(false, true), array_column($paper['lines'], 'on_behalf_last'));
}

// A purchase line keeps the supplier's tax, so the subtotal carries it.
function test_erp_on_behalf_paper_subtotal_holds_the_tax()
{
	list($lines, $rows) = erp_on_behalf_paper_lines(array(array('Portfee', 50000, 0, 10000, 1)));
	$paper = erp_on_behalf_paper($lines, $rows, 'erp_on_behalf_paper_money');

	pg_assert_same(array('500.00', '100.00', '600.00'), array($paper['group']['base'], $paper['group']['tax'], $paper['group']['total']));
}

function test_erp_on_behalf_paper_without_a_mark_changes_nothing()
{
	list($lines, $rows) = erp_on_behalf_paper_lines(array(array('Advice', 100, 0, 20, 0), array('Travel', 200, 0, 40, 0)));
	$paper = erp_on_behalf_paper($lines, $rows, 'erp_on_behalf_paper_money');

	pg_assert_same($lines, $paper['lines']);
	pg_assert_same(array(), $paper['group']);

	// The template's own additions print nothing, not even their note.
	$html = erp_on_behalf_paper_html($lines, $rows);
	pg_assert_same(false, strpos($html, 'behalf'));
	pg_assert_same(false, strpos($html, 'page-break-after'));
	pg_assert_same(false, strpos($html, 'Passed on'));
	pg_assert_contains("-->\n<html", str_replace("\r\n", "\n", $html));
}

// A long group may go over the page, but its last line stays with the sum.
function test_erp_on_behalf_paper_keeps_a_short_group_in_one_piece()
{
	foreach (array(ERP_ON_BEHALF_TOGETHER => ERP_ON_BEHALF_TOGETHER, ERP_ON_BEHALF_TOGETHER + 1 => 1) as $count => $kept) {
		list($lines, $rows) = erp_on_behalf_paper_lines(array_fill(0, $count, array('Duty', 100, 0, 0, 1)));
		$paper = erp_on_behalf_paper($lines, $rows, 'erp_on_behalf_paper_money');

		pg_assert_same($kept, count(array_filter(array_column($paper['lines'], 'keep_next'))), $count . ' lines');
		pg_assert_same(true, $paper['lines'][$count - 1]['keep_next']);
	}
}

function test_erp_on_behalf_paper_template_prints_label_and_subtotal_once()
{
	list($lines, $rows) = erp_on_behalf_paper_mixed();
	$html = erp_on_behalf_paper_html($lines, $rows);
	$places = array();

	foreach (array('Advice', 'Travel', '<b>Passed on</b>', 'Courtfee', 'Notary', '<b>Passed on &ndash; Subtotal</b>', '<b>617.28</b>') as $text) {
		$places[] = strpos($html, $text);
	}

	$sorted = $places;
	sort($sorted);
	pg_assert_same(false, in_array(false, $places, true));
	pg_assert_same($sorted, $places);
	pg_assert_same(1, substr_count($html, '<b>Passed on</b>'));
	pg_assert_same(1, substr_count($html, '<b>Passed on &ndash; Subtotal</b>'));
}

function test_erp_on_behalf_paper_older_template_keeps_every_line()
{
	list($lines, $rows) = erp_on_behalf_paper_mixed();
	$paper = erp_on_behalf_paper($lines, $rows, 'erp_on_behalf_paper_money');

	pg_assert_same('2 Advice;4 Travel;1 Courtfee;3 Notary;', erp_template_render('{{#lines}}{{no}} {{description}};{{/lines}}',
		array('lines' => $paper['lines'], 'on_behalf' => $paper['group'])));
}

/**
 * The words on each page of the PDF made from a document, a string a page.
 */
function erp_on_behalf_paper_pages($html)
{
	if (!defined('PG_API_ENTRY')) {
		define('PG_API_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php');

	$directory = sys_get_temp_dir() . '/pg_on_behalf_paper_' . getmypid();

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

	$pages = array();
	preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $dompdf->output(), $streams);

	foreach ($streams[1] as $stream) {
		$body = @gzuncompress($stream);

		if (($body !== false) && (strpos($body, ' Td') !== false)) {
			preg_match_all('/\((.*?)(?<!\\\\)\)/s', $body, $texts);
			$pages[] = str_replace("\0", '', implode(' ', $texts[1]));
		}
	}

	return $pages;
}

// Wherever the first page ends, the whole group is on one page.
function test_erp_on_behalf_paper_page_never_tears_the_group()
{
	$moved = 0;

	foreach (array(26, 28, 30) as $own) {
		$list = array_fill(0, $own, array('Service', 1000, 0, 0, 0));
		foreach (array('Alpha', 'Bravo', 'Delta', 'Gamma') as $name) {
			$list[] = array($name, 2000, 0, 0, 1);
		}

		list($lines, $rows) = erp_on_behalf_paper_lines($list);
		$pages = erp_on_behalf_paper_pages(erp_on_behalf_paper_html($lines, $rows));
		$holding = array();

		foreach (array('Passed', 'Alpha', 'Bravo', 'Delta', 'Gamma', '80.00') as $text) {
			foreach ($pages as $number => $page) {
				if (strpos($page, $text) !== false) {
					$holding[$number] = true;
				}
			}
		}

		pg_assert_same(1, count($holding), $own . ' lines before the group');
		$moved += (count($pages) > 1) ? 1 : 0;
	}

	pg_assert_true($moved > 0, 'a page ended in one of them');
}

// Both mails say the part passed on right above the total.
function test_erp_on_behalf_paper_mails_say_it_above_the_total()
{
	foreach (array('mail' => 'erp_mail_invoice_html', 'quotes' => 'erp_quote_mail_html') as $file => $function) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php');
		$body = substr($source, (int) strpos($source, 'function ' . $function . '('));
		$mark = strpos($body, "lang('Paid on the customer\\'s behalf')");
		$total = strpos($body, "lang('Total')");

		pg_assert_true(($mark !== false) && ($total !== false) && ($mark < $total), $function);
	}
}
