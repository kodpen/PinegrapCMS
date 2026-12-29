<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list of hours that goes with an invoice made from a
 * channel's time (includes/erp/hours_list.php): its rows, its sum against the
 * invoice, and what is kept of staff's choice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/source_line.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');

function pg_test_hours_entry($id, $task_id, $user_id, $minutes, $day = '2026-12-01', $note = '')
{
	return array('id' => $id, 'task_id' => $task_id, 'user_id' => $user_id, 'minutes' => $minutes, 'worked_on' => $day, 'note' => $note);
}

function pg_test_hours_line($key, $quantity, $price, $step = 1, $over = array())
{
	return array_merge(array('source_line' => $key, 'quantity' => (string) $quantity, 'unit_code' => 'HUR', 'unit_price' => $price,
		'line_total' => pg_round_to_step(erp_line_total($price, $quantity), $step), 'discount_amount' => 0), $over);
}

function pg_test_hours_sum($list)
{
	return array_sum(array_column($list['rows'], 'amount')) + $list['adjusted'] - $list['discount'];
}

function test_erp_hours_list_is_day_by_day_and_sums_to_the_lines()
{
	$list = erp_hours_list_rows(
		array(pg_test_hours_entry(1, 5, 7, 90, '2026-12-03', 'Statement of claim'), pg_test_hours_entry(2, 5, 8, 15, '2026-12-01'), pg_test_hours_entry(3, 6, 7, 60, '2026-12-02')),
		array(pg_test_hours_line('task5', 1.75, 24000), pg_test_hours_line('task6', 1, 24000), pg_test_hours_line('', 1, 5000, 1, array('unit_code' => 'C62')))
	);

	pg_assert_same('', $list['error']);
	pg_assert_same(array(2, 3, 1), array_column($list['rows'], 'id'));
	pg_assert_same(array(6000, 24000, 36000), array_column($list['rows'], 'amount'));
	pg_assert_same(array('240', '240', '240'), array_column($list['rows'], 'rate'));
	pg_assert_same(66000, $list['amount'], 'the court fee is not hours');
	pg_assert_same(165, $list['minutes']);
	pg_assert_same(0, $list['adjusted']);
	pg_assert_true($list['hourly']);
}

// A price of the line finer than a hundredth is the rate the hours are worked
// out and printed with, not its rounded column.
function test_erp_hours_list_reads_the_exact_price()
{
	$line = pg_test_hours_line('task5', 1000, 100, 1, array('unit_price_fine' => '1004500', 'line_total' => 100450));
	$list = erp_hours_list_rows(array(pg_test_hours_entry(1, 5, 7, 120000)), array($line));

	pg_assert_same('', $list['error']);
	pg_assert_same(array('1.0045'), array_column($list['rows'], 'rate'));
	pg_assert_same(-100450, $list['adjusted'], '2,000 hours were worked, 1,000 stand on the line');
	pg_assert_same(100450, pg_test_hours_sum($list));

	$other = array('unit_price_fine' => '0') + $line;
	pg_assert_false(erp_hours_list_rows(array(pg_test_hours_entry(1, 5, 7, 120000)), array($line, $other))['hourly'], 'two rates on one line are no hourly rate');
	pg_assert_contains('erp_price_out($row[\'rate\']', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php'));
}

// Minutes, a currency without decimals and thousands of odd entries: the
// list's sum is the lines' sum to the last unit.
function test_erp_hours_list_rounds_to_the_invoice()
{
	mt_srand(7);

	foreach (array(1, 100) as $step) {
		foreach (range(1, 300) as $round) {
			$entries = array();
			$totals = array();

			foreach (range(1, mt_rand(1, 25)) as $id) {
				$entry = pg_test_hours_entry($id, mt_rand(1, 3), 7, mt_rand(1, 700));
				$entries[] = $entry;
				$totals[$entry['task_id']] = ($totals[$entry['task_id']] ?? 0) + $entry['minutes'];
			}

			$lines = array();
			$price = mt_rand(1, 900) * 100 + (($step === 1) ? mt_rand(0, 99) : 0);

			foreach ($totals as $task_id => $minutes) {
				$lines[] = pg_test_hours_line('task' . $task_id, ws_task_time_hours($minutes), $price, $step);
			}

			$list = erp_hours_list_rows($entries, $lines, $step);

			pg_assert_same((int) array_sum(array_column($lines, 'line_total')), (int) $list['amount']);
			pg_assert_same((int) $list['amount'], (int) pg_test_hours_sum($list));
			pg_assert_same(0, $list['adjusted'], 'nothing was changed on the lines');
			pg_assert_same(0, $list['adjusted_minutes']);

			foreach ($list['rows'] as $row) {
				pg_assert_same(0, $row['amount'] % $step);
				// A line's hours have four places, so a high rate moves it a little more.
				pg_assert_true(abs($row['amount'] - $price * $row['minutes'] / 60) <= 2 * $step + $price * 0.00005, 'a row is its hours at its rate');
			}
		}
	}
}

// Twenty minutes and four hours at 240.00 come to 1,039.99 on the invoice.
function test_erp_hours_list_shows_the_cent_the_invoice_has()
{
	$list = erp_hours_list_rows(array(pg_test_hours_entry(1, 5, 7, 20), pg_test_hours_entry(2, 5, 7, 240)), array(pg_test_hours_line('task5', 4.3333, 24000)));

	pg_assert_same(103999, $list['amount']);
	pg_assert_same(103999, pg_test_hours_sum($list));
	pg_assert_same(260, $list['minutes']);
}

function test_erp_hours_list_each_person_at_their_rate()
{
	$list = erp_hours_list_rows(
		array(pg_test_hours_entry(1, 5, 7, 60), pg_test_hours_entry(2, 5, 8, 30)),
		array(pg_test_hours_line(ws_task_time_line_key(5, 7), 1, 24000), pg_test_hours_line(ws_task_time_line_key(5, 8), 0.5, 9000))
	);

	pg_assert_same(array('240', '90'), array_column($list['rows'], 'rate'));
	pg_assert_same(array(24000, 4500), array_column($list['rows'], 'amount'));
}

// Hours cut on the draft as a courtesy, a discount and a changed price.
function test_erp_hours_list_says_what_was_changed_on_the_line()
{
	$list = erp_hours_list_rows(array(pg_test_hours_entry(1, 5, 7, 480)), array(pg_test_hours_line('task5', 7.5, 20000, 1, array('discount_amount' => 15000))));

	pg_assert_same(160000, $list['rows'][0]['amount'], 'eight hours were worked');
	pg_assert_same(-10000, $list['adjusted']);
	pg_assert_same(-30, $list['adjusted_minutes']);
	pg_assert_same(15000, $list['discount']);
	pg_assert_same(135000, $list['amount']);
	pg_assert_same(450, $list['minutes']);
	pg_assert_same(135000, pg_test_hours_sum($list));

	pg_assert_same('180', erp_hours_list_rows(array(pg_test_hours_entry(1, 5, 7, 60)), array(pg_test_hours_line('task5', 1, 18000)))['rows'][0]['rate']);
}

function test_erp_hours_list_is_refused_where_it_could_not_agree()
{
	$entries = array(pg_test_hours_entry(1, 5, 7, 60));

	pg_assert_same('none', erp_hours_list_rows($entries, array(pg_test_hours_line('', 1, 100)))['error'], 'no line names a task');
	pg_assert_same('none', erp_hours_list_rows(array(), array(pg_test_hours_line('ab12', 1, 100)))['error']);
	pg_assert_same('untied', erp_hours_list_rows($entries, array(pg_test_hours_line('task5', 1, 100), pg_test_hours_line('task6', 1, 100)))['error'], 'hours whose tie was undone');

	$day = erp_hours_list_rows($entries, array(pg_test_hours_line('task5', 1, 80000, 1, array('unit_code' => 'DAY'))));
	pg_assert_same('', $day['error']);
	pg_assert_true(!$day['hourly'], 'a line no longer billed by the hour has no hourly rate');
	pg_assert_same(60, $day['minutes']);
}

// Time whose line was taken off is not billed, so it is not listed.
function test_erp_hours_list_leaves_out_time_without_a_line()
{
	$list = erp_hours_list_rows(array(pg_test_hours_entry(1, 5, 7, 60), pg_test_hours_entry(2, 6, 7, 60)), array(pg_test_hours_line('task5', 1, 100)));

	pg_assert_same(array(1), array_column($list['rows'], 'id'));
	pg_assert_same(60, $list['minutes']);
}

function test_erp_hours_list_time_is_written_exactly()
{
	pg_assert_same('0:20', erp_hours_list_time(20));
	pg_assert_same('4:20', erp_hours_list_time(260));
	pg_assert_same('120:05', erp_hours_list_time(7205));
	pg_assert_same('-0:30', erp_hours_list_time(-30));
}

function test_erp_hours_list_keeps_the_choice_beside_the_file()
{
	foreach (array(array(false, false, true), array(true, false, false), array(true, true, true)) as $choice) {
		$options = array('names' => $choice[0], 'rates' => $choice[1], 'draft' => $choice[2]);

		pg_assert_same($options, erp_hours_list_options_read(erp_hours_list_options_text($options)));
	}

	pg_assert_same(array('names' => false, 'rates' => false, 'draft' => false), erp_hours_list_options_read(''));
}

// The paper is the customer's: every word on it is in every language pack.
function test_erp_hours_list_words_are_in_every_language_pack()
{
	$source = pg_test_function_source('erp_hours_list_labels');
	preg_match_all("/lang\\('([^']+)'\\)/", $source, $found);
	pg_assert_true(count($found[1]) >= 8);

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/*', GLOB_ONLYDIR) as $folder) {
		$map = pg_test_language_map(basename($folder));

		foreach ($found[1] as $text) {
			pg_assert_true(isset($map[$text]), basename($folder) . ': ' . $text);
		}
	}
}

// Without the choice neither a name nor a rate is anywhere in the paper.
function test_erp_hours_list_prints_only_what_was_chosen()
{
	$list = erp_hours_list_rows(array(pg_test_hours_entry(1, 5, 7, 90, '2026-12-03', 'Claim <b>drafted</b>'), pg_test_hours_entry(2, 5, 7, 30)), array(pg_test_hours_line('task5', 2, 24000)));
	$document = array('seller' => array('title' => 'Office'), 'account' => array('title' => 'Client'), 'totals' => array(), 'label' => array(),
		'invoice' => array('full_number' => 'LAW1'), 'language' => 'en', 'paper' => 'A4');
	$invoice = array('currency' => '', 'subtotal' => 48000, 'discount_total' => 0, 'tax_total' => 9120, 'withholding_total' => 0, 'grand_total' => 57120);
	$draw = function ($names, $rates) use ($list, $document, $invoice) {
		return erp_template_render(erp_hours_list_template(''), erp_hours_list_view($document, $list, array(7 => 'Ada Lovelace'), $invoice, array('names' => $names, 'rates' => $rates)));
	};

	$plain = $draw(false, false);
	pg_assert_true(strpos($plain, 'Ada Lovelace') === false);
	pg_assert_true(strpos($plain, '240.00') === false);
	pg_assert_true(strpos($plain, '480.00') === false, 'nor an amount');
	pg_assert_contains('Claim &lt;b&gt;drafted&lt;/b&gt;', $plain);
	pg_assert_contains('1:30', $plain);
	pg_assert_contains('2:00', $plain);
	pg_assert_contains('LAW1', $plain);

	$whole = $draw(true, true);
	pg_assert_contains('Ada Lovelace', $whole);
	pg_assert_contains('240.00', $whole);
	pg_assert_contains('480.00', $whole);
	pg_assert_contains('571.20', $whole, 'the invoice\'s own total');
	pg_assert_true(strpos($whole, '{{') === false);
}

// The list says the same taxes as the invoice it goes with.
function test_erp_hours_list_names_the_second_tax_apart()
{
	$list = erp_hours_list_rows(array(pg_test_hours_entry(1, 4, 2, 95, '2026-12-28')), array(pg_test_hours_line('task4', '1.5833', 250000)));
	$document = array('label' => array('vat_total' => 'Calculated VAT', 'tax2' => 'Bar levy', 'grand_total' => 'Grand Total'));
	$invoice = array('currency' => '', 'subtotal' => 395825, 'discount_total' => 0, 'tax_total' => 98957, 'tax2_total' => 19792, 'withholding_total' => 0, 'grand_total' => 494782);
	$totals = function ($invoice) use ($list, $document) {
		return array_column(erp_hours_list_view($document, $list, array(), $invoice, array('names' => false, 'rates' => true))['invoice_totals'], 'amount', 'caption');
	};
	$money = function ($amount) {
		return erp_money_out_currency($amount, '');
	};

	pg_assert_same(array('Calculated VAT' => $money(79165), 'Bar levy' => $money(19792), 'Grand Total' => $money(494782)), $totals($invoice), 'Each tax stands alone, as on the invoice');

	unset($invoice['tax2_total']);
	pg_assert_same(array('Calculated VAT' => $money(98957), 'Grand Total' => $money(494782)), $totals($invoice), 'One tax has one row');
}

// A design saved before the list was there gets its link beside the PDF's.
function test_erp_hours_list_has_a_link_on_my_invoices()
{
	$tree = array('type' => 'root', 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'a', 'cssClass' => 'btn', 'text' => 'PDF', '_bindings' => array('href' => '__invoice_pdf_url')), 'children' => array())));
	$drawn = _pg_acct_invoices_hours_link($tree);

	pg_assert_same(2, count($drawn['children']));
	pg_assert_same('__invoice_hours_url', $drawn['children'][1]['props']['_bindings']['href']);
	pg_assert_same('btn', $drawn['children'][1]['props']['cssClass']);
	pg_assert_same($drawn, _pg_acct_invoices_hours_link($drawn), 'once');
}
