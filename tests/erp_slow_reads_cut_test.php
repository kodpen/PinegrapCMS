<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shorter reads of the Tax report, its workbook and a till's
 * Cash Book: every figure is compared with the way it was worked out before,
 * which stands here beside it. The report over a database, year against
 * months, is in tests/erp_on_behalf_reports_test.php; the receipt's open
 * invoices and the open documents are in tests/erp_held_deposit_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('PG_ERP_ENTRY' => true, 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap') as $erp_slow_reads_name => $erp_slow_reads_value) {
	if (!defined($erp_slow_reads_name)) {
		define($erp_slow_reads_name, $erp_slow_reads_value);
	}
}

require_once(__DIR__ . '/helpers/source_reader.php');
foreach (array('money', 'fx', 'withholding', 'returns', 'home_figures', 'accountant', 'vat_report', 'profit', 'till_form', 'till_book') as $erp_slow_reads_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_slow_reads_file . '.php');
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/xlsx_write.php');

// Lines of a document, some free, some with the second tax or withholding.
function erp_slow_reads_test_lines($count, $sign = 1)
{
	$lines = array();

	for ($i = 1; $i <= $count; $i++) {
		$net = ($i % 5 === 0) ? 0 : $sign * mt_rand(1, 99999);
		$tax2 = ($i % 3 === 0) ? (int) round($net * 0.02) : 0;
		$vat = (int) round($net * 0.2);
		$lines[] = array('id' => $i, 'line_total' => $net + 7, 'discount_amount' => 7, 'tax_rate' => 20, 'tax_total' => $vat + $tax2, 'tax2_rate' => $tax2 ? 2 : 0,
			'tax2_amount' => $tax2, 'withholding_code' => '', 'withholding_rate' => ($i % 2) ? 50 : 0, 'withholding_amount' => ($i % 2) ? (int) round($vat / 2) : 0);
	}

	return $lines;
}

function test_erp_slow_reads_a_documents_figures_in_one_pass()
{
	mt_srand(7);
	$base = erp_base_currency();

	foreach (array(array($base, '1'), array($base, '1.000000'), array('XEU', '1.1'), array('XEU', '0.0333'), array('XEU', '41.237'), array('XEU', '1'), array('XEU', '0')) as $money) {
		foreach (array(0, 1, 5, 40) as $count) {
			foreach (array(1, -1) as $sign) {
				$document = array('id' => 1, 'currency' => $money[0], 'exchange_rate' => $money[1], 'direction' => 'sales', 'grand_total' => 0, 'grand_total_base' => 0, 'withholding_total' => 0);
				$lines = erp_slow_reads_test_lines($count, $sign);
				$one = array(
					'net' => erp_vat_line_bases($document, $lines, function ($line) { return (int) $line['line_total'] - (int) $line['discount_amount']; }),
					'vat' => erp_vat_line_bases($document, $lines, function ($line) { return (int) $line['tax_total'] - (int) $line['tax2_amount']; }, 'vat'),
					'tax2' => erp_vat_line_bases($document, $lines, function ($line) { return (int) $line['tax2_amount']; }, 'tax2'),
					'withholding' => erp_vat_line_bases($document, $lines, function ($line) { return (int) $line['withholding_amount']; }, 'withholding'),
				);
				pg_assert_same($one, array_intersect_key(erp_vat_document_line_bases($document, $lines), $one), $count . ' lines in ' . $money[0] . ' at ' . $money[1]);
			}
		}
	}
}

// Returns whose own sums leave a part are passed over: the one that takes the
// rest is the one found by working out every one of them.
function test_erp_slow_reads_the_return_that_takes_the_rest()
{
	mt_srand(11);
	$found = 0;

	for ($round = 0; $round < 60; $round++) {
		$invoice = array('id' => 1, 'currency' => 'XEU', 'exchange_rate' => ($round % 2) ? '41.237' : '1.137', 'withholding_total' => 0, 'grand_total' => 0, 'grand_total_base' => 0);
		$left = erp_slow_reads_test_lines(mt_rand(1, 4));
		$lines = array(1 => $left);
		$returns = array();

		for ($id = 2; $id <= 5; $id++) {
			// The last return gives the rest back, on two rounds of three.
			$whole = ($id === 5) && ($round % 3 !== 0);

			foreach ($left as $index => $line) {
				$piece = $line;
				foreach (array('line_total', 'discount_amount', 'tax_total', 'tax2_amount', 'withholding_amount') as $column) {
					$piece[$column] = $whole ? $line[$column] : (int) floor($line[$column] / 3);
					$left[$index][$column] -= $piece[$column];
				}
				$lines[$id][] = $piece;
			}

			$returns[] = array('id' => $id) + $invoice;
		}

		$expected = null;
		foreach ($returns as $index => $return) {
			$state = erp_vat_left_of_invoice($invoice, array_slice($returns, 0, $index + 1), $lines, false);
			$open = array_filter(array_intersect_key($state['figures'], array('net_base' => 0, 'vat_base' => 0, 'tax2_base' => 0)));
			foreach (array_merge(array_values($state['vat']), array_values($state['on_behalf'])) as $row) {
				$open = $open + array_filter(array($row['net'], $row['tax_amount']));
			}
			if (($expected === null) && !$open) {
				$expected = (int) $return['id'];
			}
		}

		$found += ($expected !== null) ? 1 : 0;
		pg_assert_same($expected, erp_vat_return_rest($invoice, $returns, $lines)['id'] ?? null, 'round ' . $round);
	}

	pg_assert_true(($found >= 40) && ($found < 60), 'some are completed, some are not: ' . $found);
}

function test_erp_slow_reads_months_are_put_together()
{
	$parts = erp_vat_month_parts('2026-01-10', '2026-06-20');
	$months = array('2026-01' => 400, '2026-02' => 600, '2026-03' => 1, '2026-04' => 5000, '2026-06' => 1000);

	pg_assert_same(array(array('2026-01-10', '2026-02-28'), array('2026-03-01', '2026-03-31'), array('2026-04-01', '2026-04-30'), array('2026-05-01', '2026-06-20')),
		erp_vat_blocks($parts, $months, 1000), 'at most 1000 documents, a longer month alone, an empty one with the next');
	pg_assert_same(array(array('2026-01-10', '2026-06-20')), erp_vat_blocks($parts, array(), 1000), 'a period without documents is one block');
	pg_assert_same(array(), erp_vat_blocks(array(), array()));

	// No day is left out or read twice.
	mt_srand(3);
	for ($round = 0; $round < 40; $round++) {
		$counts = array();
		foreach ($parts as $part) {
			$counts[substr($part[0], 0, 7)] = mt_rand(0, 1500);
		}
		$blocks = erp_vat_blocks($parts, $counts, 1000);
		$day = '2026-01-10';
		foreach ($blocks as $block) {
			pg_assert_same($day, $block[0]);
			$day = date('Y-m-d', strtotime($block[1] . ' +1 day'));
		}
		pg_assert_same('2026-06-21', $day);
	}
}

// The clean text is what the character by character way leaves.
function test_erp_slow_reads_workbook_text()
{
	$texts = array('', 'Plain & <b>', 'Şişli, İzmir · Ω 漢字 😀', "a\tb\nc\r", "a\n", "bad\x01control\x1f", "null\x00", "\x7f", "cut\xc3", "\xff\xfe", "a\xef\xbf\xbeb", "a\xef\xbf\xbfb", "\xef\xbf\xbd", "\xed\xa0\x80", 0, 12.5, null);

	foreach ($texts as $text) {
		$value = (string) $text;
		if (preg_match('//u', $value) !== 1) {
			$before = mb_substitute_character();
			mb_substitute_character(0xFFFD);
			$value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
			mb_substitute_character($before);
		}
		$slow = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
		pg_assert_same($slow, pg_xlsx_clean_text($text), bin2hex((string) $text));
	}
}

function test_erp_slow_reads_how_many_movements_a_book_opens_with()
{
	foreach (array(0, 1, 200) as $count) {
		pg_assert_same(0, erp_till_book_shown(null, $count), $count . ' movements are all shown');
	}

	pg_assert_same(200, erp_till_book_shown(null, 201));
	pg_assert_same(1000, erp_till_book_shown('1000', 30000));
	pg_assert_same(0, erp_till_book_shown('1000', 1000));
	pg_assert_same(0, erp_till_book_shown('all', 30000));
	pg_assert_same(0, erp_till_book_shown(null, 30000, true), 'a period is shown whole');

	foreach (array('5', '-7', '1 OR 1', array('all'), '99999999999', '1.5', '') as $asked) {
		pg_assert_same(200, erp_till_book_shown($asked, 30000), 'not a number of movements: ' . json_encode($asked));
	}
}

// Whatever part is shown, each movement has the balance of the whole book.
function test_erp_slow_reads_a_part_of_the_book_has_the_whole_ones_balances()
{
	mt_srand(5);
	$movements = array();
	$sum = 0;

	for ($i = 1; $i <= 450; $i++) {
		$movements[] = array('id' => $i, 'direction' => mt_rand(0, 1) ? 'in' : 'out', 'amount' => mt_rand(1, 90000));
		$sum += (($movements[$i - 1]['direction'] === 'in') ? 1 : -1) * $movements[$i - 1]['amount'];
	}

	foreach (array(5000, 0, -7000) as $opening) {
		$whole = erp_till_book_rows($opening, $movements);

		foreach (array(1, 200, 449, 450) as $shown) {
			$latest = array_slice($movements, -$shown);
			$carried = erp_till_book_carried($opening, (string) $sum, $latest);
			$part = erp_till_book_rows($carried, $latest);

			pg_assert_same(($shown === 450) ? $opening : $whole['rows'][449 - $shown]['running'], $carried, 'the balance before the first row shown');
			pg_assert_same(array_slice($whole['rows'], -$shown), $part['rows']);
			pg_assert_same($whole['closing'], $part['closing']);
		}
	}
}

function test_erp_slow_reads_the_way_to_the_older_movements()
{
	pg_assert_same('', erp_till_book_tools_html(200, 0, 'edit_erp_till.php?id=7'), 'a whole book has none');

	$html = erp_till_book_tools_html(30000, 200, 'edit_erp_till.php?id=7');
	pg_assert_contains('href="edit_erp_till.php?id=7&amp;movements=1000#erp_till_older" data-erp-till-more="1000"', $html);
	pg_assert_contains('data-erp-till-more="all"', $html);
	pg_assert_contains('The latest 200 of 30,000 movements are shown', str_replace('.', ',', $html), 'says how many are shown');
	pg_assert_contains('class="erp-paper-off ', $html, 'not on the sheet');
	pg_assert_same(1, substr_count(erp_till_book_tools_html(900, 200, 'x?id=7'), '<a '), 'the next step would be all of them');
}

// A cash book on paper is whole: the script waits for the rest.
function test_erp_slow_reads_the_book_is_printed_whole()
{
	$print = (string) strstr((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_till_book.js'), "addEventListener('beforeprint'");
	pg_assert_contains('a[data-erp-till-more="all"]', $print);
	pg_assert_contains("request.open('GET', all.href, false);", $print);

	$till = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_till.php');
	pg_assert_contains("erp_till_book_shown(\$_GET['movements'] ?? null, \$movement_count, \$in_period)", $till);
	pg_assert_contains("erp_till_book_carried(\$start_balance, \$till_totals['total'], \$movements)", $till);
}
