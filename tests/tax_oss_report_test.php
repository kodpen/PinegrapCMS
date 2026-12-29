<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the one-stop-shop report (includes/fn/tax_oss_report.php): the member
 * state an order line is taxed in (pg_tax_line_country()), the state a line is
 * reported under with and without a stored one, the period, the groups by
 * state, supply and rate with the order discount shared out, the euro
 * conversion and the CSV rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_tax_oss_line_country()
{
	$day = '2026-11-27';

	pg_assert_same('DE', pg_tax_line_country(true, false, 'de', $day), 'a member state');
	pg_assert_same('GR', pg_tax_line_country(true, false, 'EL', $day), 'EL is Greece');
	pg_assert_same('', pg_tax_line_country(true, false, 'TR', $day), 'outside the EU');
	pg_assert_same('', pg_tax_line_country(true, false, '', $day), 'no country');
	pg_assert_same('', pg_tax_line_country(false, false, 'DE', $day), 'tax switched off');
	pg_assert_same('', pg_tax_line_country(true, '1', 'DE', $day), 'an exempt order');
}

function test_tax_oss_line_country_stored_or_apart()
{
	$day = '2026-11-27';

	pg_assert_same(array('country' => 'FR', 'stored' => true), pg_oss_line_country('FR', 0, '', 'DE', 0, $day), 'the stored state wins over the addresses');
	pg_assert_same(array('country' => '', 'stored' => true), pg_oss_line_country('', 3, 'FR', 'DE', 0, $day), 'a stored empty state is no state');
	pg_assert_same(array('country' => 'FR', 'stored' => false), pg_oss_line_country(null, 3, 'FR', 'DE', 0, $day), 'before the column: the recipient');
	pg_assert_same(array('country' => 'DE', 'stored' => false), pg_oss_line_country(null, 0, '', 'DE', 0, $day), 'before the column: the billing address');
	pg_assert_same(array('country' => '', 'stored' => false), pg_oss_line_country(null, 0, '', 'DE', 1, $day), 'an exempt order before the column');
	pg_assert_same(array('country' => '', 'stored' => false), pg_oss_line_country(null, 0, '', 'US', 0, $day), 'outside the EU before the column');
}

function test_tax_oss_period()
{
	$today = '2026-11-27';

	$quarter = pg_oss_period('quarter', '2026-Q3', $today);
	pg_assert_same(array('2026-07-01', '2026-09-30', ''), array($quarter['from'], $quarter['to'], $quarter['error']), 'the third quarter');

	$month = pg_oss_period('month', '2024-02', $today);
	pg_assert_same(array('2024-02-01', '2024-02-29', '2024-02'), array($month['from'], $month['to'], $month['value']), 'a leap February');

	$current = pg_oss_period('quarter', '', $today);
	pg_assert_same(array('2026-Q4', '2026-10-01', '2026-12-31', ''), array($current['value'], $current['from'], $current['to'], $current['error']), 'no value: the current quarter');

	$bad = pg_oss_period('month', '2026-13', $today);
	pg_assert_same('2026-11', $bad['value'], 'a month out of range: the current one');
	pg_assert_true($bad['error'] !== '', 'and an error');

	pg_assert_same('quarter', pg_oss_period('year', '2026', $today)['range'], 'an unknown range is a quarter');

	pg_assert_same(array('2026-Q4', '2026-Q3', '2026-Q2', '2026-Q1', '2025-Q4'), pg_oss_period_values('quarter', $today, 5), 'quarters newest first');
	pg_assert_same(array('2026-02', '2026-01', '2025-12'), pg_oss_period_values('month', '2026-02-10', 3), 'months across a year');
}

function test_tax_oss_report_groups()
{
	$order = array('id' => 7, 'discount' => 0, 'tax' => 3800 + 700 + 2000);
	$lines = array(
		1 => array('amount' => 20000, 'rate' => '19.000', 'tax' => 3800, 'quantity' => 2, 'alone' => false, 'country' => 'DE', 'stored' => true, 'goods' => true),
		2 => array('amount' => 10000, 'rate' => '7.000', 'tax' => 700, 'quantity' => 1, 'alone' => false, 'country' => 'DE', 'stored' => true, 'goods' => true),
		3 => array('amount' => 10000, 'rate' => '20.000', 'tax' => 2000, 'quantity' => 1, 'alone' => false, 'country' => 'FR', 'stored' => true, 'goods' => false),
		4 => array('amount' => 5000, 'rate' => '0.000', 'tax' => 0, 'quantity' => 1, 'alone' => false, 'country' => '', 'stored' => true, 'goods' => true),
		5 => array('amount' => 9000, 'rate' => '19.000', 'tax' => 1710, 'quantity' => 1, 'alone' => true, 'country' => 'DE', 'stored' => true, 'goods' => false),
	);

	$report = pg_oss_report_add(pg_oss_report_empty(), $order, $lines);
	$rows = pg_oss_report_rows($report['stored'], 1.0);

	pg_assert_same(3, count($rows['rows']), 'DE 7, DE 19, FR 20; no state and a later recurring line left out');
	pg_assert_same(array('DE', 'goods', 7.0, 10000, 700), array($rows['rows'][0]['country'], $rows['rows'][0]['supply'], $rows['rows'][0]['rate'], $rows['rows'][0]['taxable'], $rows['rows'][0]['tax']), 'lower rate first');
	pg_assert_same(array('FR', 'services', 20.0), array($rows['rows'][2]['country'], $rows['rows'][2]['supply'], $rows['rows'][2]['rate']), 'a service');
	pg_assert_same(40000, $rows['taxable'], 'taxable total');
	pg_assert_same(6500, $rows['tax'], 'tax total');
	pg_assert_same(array(), $report['apart'], 'nothing apart');
}

function test_tax_oss_report_discount_and_apart()
{
	// 10% off the order: each line's amount and tax lowered by its share.
	$order = array('id' => 8, 'discount' => 3000, 'tax' => 3420 + 1800);
	$lines = array(
		1 => array('amount' => 20000, 'rate' => '19.000', 'tax' => 3800, 'quantity' => 1, 'alone' => false, 'country' => 'DE', 'stored' => true, 'goods' => true),
		2 => array('amount' => 10000, 'rate' => null, 'tax' => 2000, 'quantity' => 1, 'alone' => false, 'country' => 'FR', 'stored' => false, 'goods' => true),
	);

	$report = pg_oss_report_add(pg_oss_report_empty(), $order, $lines);
	$stored = pg_oss_report_rows($report['stored'], 1.0);
	$apart = pg_oss_report_rows($report['apart'], 1.0);

	pg_assert_same(array(18000, 3420), array($stored['taxable'], $stored['tax']), 'stored: 2,000 off, tax at 19% of 18,000');
	pg_assert_same(1, count($apart['rows']), 'the line without a stored state is apart');
	pg_assert_same(array('FR', 20.0, 9000, 1800), array($apart['rows'][0]['country'], $apart['rows'][0]['rate'], $apart['taxable'], $apart['tax']), 'its rate from its tax, its share off');

	// Two orders in one group count two orders.
	$report = pg_oss_report_add($report, array('id' => 9, 'discount' => 0, 'tax' => 190), array(
		3 => array('amount' => 1000, 'rate' => '19.000', 'tax' => 190, 'quantity' => 1, 'alone' => false, 'country' => 'DE', 'stored' => true, 'goods' => true),
	));
	$stored = pg_oss_report_rows($report['stored'], 1.0);
	pg_assert_same(array(2, 2), array($stored['rows'][0]['lines'], $stored['rows'][0]['orders']), 'lines and orders');
}

function test_tax_oss_euro_and_csv()
{
	pg_assert_same(1000, pg_oss_to_euro(1000, 1.0), 'a euro store');
	pg_assert_same(2000, pg_oss_to_euro(100000, 50.0), '1,000.00 at 50 per euro');
	pg_assert_same(3, pg_oss_to_euro(5, 2.0), 'half away from zero');
	pg_assert_same(-3, pg_oss_to_euro(-5, 2.0), 'half away from zero below zero');
	pg_assert_same(0, pg_oss_to_euro(1000, 0), 'no rate');

	pg_assert_same('19', pg_oss_rate_text(19.0), 'whole rate');
	pg_assert_same('25.5', pg_oss_rate_text(25.5), 'decimal rate');
	pg_assert_same('0', pg_oss_rate_text(0), 'zero rate');
	pg_assert_same('12.34', pg_oss_amount_text(1234), 'amount');
	pg_assert_same('-0.05', pg_oss_amount_text(-5), 'negative amount');

	$labels = array('part' => 'Part', 'country' => 'Member state', 'supply' => 'Supply', 'rate' => 'Rate', 'taxable' => 'Taxable', 'tax' => 'VAT', 'lines' => 'Lines',
		'goods' => 'Goods', 'services' => 'Services', 'stored_part' => 'Stored', 'apart_part' => 'Apart');
	$stored = array('rows' => array(array('country' => 'DE', 'supply' => 'goods', 'rate' => 19.0, 'taxable' => 10000, 'tax' => 1900, 'lines' => 2, 'orders' => 1)));
	$apart = array('rows' => array(array('country' => 'FR', 'supply' => 'services', 'rate' => 20.0, 'taxable' => 500, 'tax' => 100, 'lines' => 1, 'orders' => 1)));
	$csv = pg_oss_report_csv_rows($stored, $apart, $labels);

	pg_assert_same(3, count($csv), 'heading and two rows');
	pg_assert_same(array('Stored', 'DE', 'Goods', '19', '100.00', '19.00', '2'), $csv[1], 'a stored row');
	pg_assert_same(array('Apart', 'FR', 'Services', '20', '5.00', '1.00', '1'), $csv[2], 'a row apart');
}

function test_tax_oss_order_in_base()
{
	// An order kept in euro in a lira store: its amounts are euro cents, put
	// in lira at the order's own rate before they are added to the groups.
	$order = array('id' => 10, 'discount' => 1000, 'tax' => 1710, 'charged_currency' => 'EUR', 'charged_rate' => '40.000000');
	$lines = array(
		1 => array('amount' => 10000, 'rate' => '19.000', 'tax' => 1710, 'quantity' => 1, 'alone' => false, 'country' => 'DE', 'stored' => true, 'goods' => true),
	);

	list($in_order, $in_lines) = pg_oss_order_in_base($order, $lines, 'TRY');
	pg_assert_same(array(40000, 68400), array($in_order['discount'], $in_order['tax']), 'the order discount and tax in lira');
	pg_assert_same(array(400000, 68400), array($in_lines[1]['amount'], $in_lines[1]['tax']), 'the line amount and tax in lira');
	pg_assert_same('19.000', $in_lines[1]['rate'], 'the rate stays');

	$report = pg_oss_report_add(pg_oss_report_empty(), $in_order, $in_lines);
	$rows = pg_oss_report_rows($report['stored'], 40.0);
	pg_assert_same(array(9000, 1710), array($rows['taxable'], $rows['tax']), 'back in euro at the same rate: the order\'s own figures');

	list($same_order, $same_lines) = pg_oss_order_in_base(array('discount' => 500, 'tax' => 190, 'charged_currency' => 'TRY', 'charged_rate' => '1'), $lines, 'TRY');
	pg_assert_same(array(500, 10000), array($same_order['discount'], $same_lines[1]['amount']), 'an order in the base currency stays as it is');

	list($plain_order) = pg_oss_order_in_base(array('discount' => 500, 'tax' => 190), $lines, 'TRY');
	pg_assert_same(500, $plain_order['discount'], 'an order without a charged currency is in base');
}

function test_tax_oss_line_rate_from_the_list()
{
	// A line without a stored rate: four at 1.50 in France on its reduced
	// 5.5% is 6.00 taxed 0.33. Its own tax is within the quantity's slack of
	// 6%, but the member state's listed rate fits it, so that is the rate.
	$order = array('id' => 11, 'discount' => 0, 'tax' => 33 + 204, 'day' => '2026-11-27');
	$lines = array(
		1 => array('amount' => 600, 'rate' => null, 'tax' => 33, 'quantity' => 4, 'alone' => false, 'country' => 'FR', 'stored' => false, 'goods' => true),
		2 => array('amount' => 800, 'rate' => null, 'tax' => 204, 'quantity' => 4, 'alone' => false, 'country' => 'FI', 'stored' => false, 'goods' => true),
	);

	$rows = pg_oss_report_rows(pg_oss_report_add(pg_oss_report_empty(), $order, $lines)['apart'], 1.0)['rows'];
	pg_assert_same(array('FI', 25.5), array($rows[0]['country'], $rows[0]['rate']), 'Finland\'s 25.5%, not 26%');
	pg_assert_same(array('FR', 5.5), array($rows[1]['country'], $rows[1]['rate']), 'France\'s reduced 5.5%, not 6%');

	pg_assert_same(5.5, pg_oss_line_rate(600, 33, 4, 'FR', '2026-11-27'), 'the reduced rate of the list');
	pg_assert_same(20.0, pg_oss_line_rate(10000, 2000, 1, 'FR', '2026-11-27'), 'the standard rate of the list');
	pg_assert_same(10.0, pg_oss_line_rate(10000, 1000, 1, 'FR', '2026-11-27'), 'a rate not on the list: the one its tax stands for');
	pg_assert_same(6.0, pg_oss_line_rate(600, 33, 4, 'FR', ''), 'no day: the one its tax stands for');
	pg_assert_same(16.0, pg_oss_line_rate(10000, 1600, 1, 'DE', '2020-08-01'), 'the rate of the order\'s day');
}

function test_tax_oss_line_goods()
{
	pg_assert_same(true, pg_oss_line_goods('1', 0), 'a shippable product');
	pg_assert_same(false, pg_oss_line_goods('0', 4), 'a product that is not shipped');
	// The product was deleted after the sale: its row is gone, so the line's
	// recipient tells, as only a shippable line is put under one.
	pg_assert_same(true, pg_oss_line_goods(null, 4), 'a deleted product with a recipient is goods');
	pg_assert_same(false, pg_oss_line_goods(null, 0), 'a deleted product without a recipient is a service');
}

// An empty period is a sentence under the frame's heading, not a row of the
// table: in a table wider than a phone the centred row scrolled with the
// columns and its sentence was cut at the screen's edge.
function test_oss_report_empty_period_is_no_table_row()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/oss_report.php');

	pg_assert_same(0, substr_count($source, 'colspan="6"'), 'no empty row spans the table');
	pg_assert_contains('<p class="text-center fg-secondary py-7 px-5 mb-0">\' . lang(\'No sales to EU buyers in this period.\')', $source, 'the empty period is a paragraph of the frame');
}

// The screen writes its figures in the panel's separators, as every panel
// figure is written: "1,234.56" on a Turkish panel read as one lira and a
// bit. The CSV keeps the plain decimal (pg_oss_amount_text()).
function test_oss_report_screen_figures_use_the_panel_separators()
{
	$turkish = array('decimal' => ',', 'thousands' => '.');

	pg_assert_same('1.234,56', pg_oss_money_text(123456, $turkish), 'Turkish money');
	pg_assert_same('1,234.56', pg_oss_money_text(123456, array('decimal' => '.', 'thousands' => ',')), 'English money');
	pg_assert_same('-0,05', pg_oss_money_text(-5, $turkish), 'a negative amount');
	pg_assert_same(array('124.070', '19,99', '4,500'), array(pg_oss_money_text(12407000, $turkish, 'JPY'), pg_oss_money_text(1999, $turkish, 'JPY'), pg_oss_money_text(450, $turkish, 'KWD')), 'yen have no hundredths, a stored fraction is shown, a dinar has three');
	pg_assert_contains('pg_number_separators(), $currency)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/tax_report.php'), 'the tax report names its currency');
	pg_assert_same('5,5%', pg_oss_rate_label(5.5, ','), 'a fractional rate in the panel decimal');
	pg_assert_same('20%', pg_oss_rate_label(20, ','), 'a whole rate');
	pg_assert_same('12.34', pg_oss_amount_text(1234), 'the CSV stays plain');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/oss_report.php');
	pg_assert_same(0, substr_count($source, 'number_format($cents'), 'the screen does not write money in fixed separators');
	pg_assert_contains('pg_oss_rate_label($row[\'rate\']', $source, 'the screen writes the rate as the panel writes rates');
}

// A member state is named in the panel's language, as the tax zone pickers
// and the country lists name it (pg_geo_country_label()): a Turkish panel
// listed "Germany" and "France" from the countries table's English names.
function test_oss_report_names_member_states_in_the_panel_language()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/oss_report.php');

	pg_assert_contains("pg_geo_country_label(\$names[\$row['country']] ?? '', \$row['country'])", $source, 'the screen names a state through the panel label');
}

// The report of a quarter of 2026 over these orders of 100.00 sold to Germany at 19 %.
function tax_oss_quarter($quarter, array $orders, array $refunds = array())
{
	$case = array('oss' => true, 'zone' => 'Europe/Berlin', 'orders' => array(), 'order_items' => array(), 'products' => array(array('id' => 1), array('id' => 2, 'selection_type' => 'donation')), 'order_refunds' => $refunds)
		+ array_intersect_key(pg_oss_period('quarter', '2026-Q' . $quarter, '2026-12-01'), array('from' => true, 'to' => true));

	foreach ($orders as $key => $order) {
		$day = (new DateTime($order['day'] . ' 12:00', new DateTimeZone('Europe/Berlin')))->getTimestamp();
		unset($order['day']);
		$case['orders'][] = $order + array('id' => $key + 1, 'order_date' => $day, 'billing_country' => 'DE', 'tax' => 1900, 'total' => 11900);
		$case['order_items'][] = array('id' => $key + 1, 'order_id' => $key + 1, 'price' => 10000, 'tax_total' => 1900, 'tax_rate' => '19.000', 'tax_country' => 'DE');
	}

	$printed = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_report_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$answer = json_decode($printed, true);
	pg_assert_true(is_array($answer), 'the run answers: ' . substr($printed, 0, 600));

	return $answer;
}

function test_tax_oss_filed_quarter_keeps_an_order_refunded_later()
{
	$other = array('day' => '2026-02-10');
	$sold = array('day' => '2026-03-20');
	$before = tax_oss_quarter(1, array($other, $sold));
	pg_assert_same(array(20000, 3800), array($before['stored']['taxable'], $before['stored']['tax']));

	// A full refund cancels the order; the money went back in the second quarter.
	$refund = array(array('order_id' => 2, 'amount_cents' => 11900, 'created_at' => '2026-05-04 10:00:00'));
	$refunded = array($other, array('status' => 'cancelled') + $sold);
	pg_assert_same($before['stored'], tax_oss_quarter(1, $refunded, $refund)['stored'], 'the filed quarter is as it was');
	pg_assert_same(array(), tax_oss_quarter(2, $refunded, $refund)['stored']['rows'], 'and the order is in no other quarter');

	// A payment voided at the cancellation leaves only the order's own mark.
	$marked = array($other, array('status' => 'cancelled', 'refund_status' => 'refunded') + $sold);
	pg_assert_same($before['stored'], tax_oss_quarter(1, $marked)['stored']);

	// Cancelled, and its money still waits to be given back.
	$waiting = array($other, array('status' => 'cancelled', 'refund_status' => 'manual_required') + $sold);
	pg_assert_same($before['stored'], tax_oss_quarter(1, $waiting)['stored']);
}

function test_tax_oss_order_cancelled_with_nothing_given_back_is_in_no_quarter()
{
	$orders = array(array('day' => '2026-03-20', 'status' => 'cancelled'), array('day' => '2026-03-21', 'status' => 'incomplete'));

	foreach (array(1, 2) as $quarter) {
		pg_assert_same(array(), tax_oss_quarter($quarter, $orders)['stored']['rows']);
	}

	// Store credit points taken back write a row of no money.
	pg_assert_same(array(), tax_oss_quarter(1, $orders, array(array('order_id' => 1, 'amount_cents' => 0, 'created_at' => '2026-05-04 10:00:00')))['stored']['rows']);
}

function test_tax_oss_reads_no_query_an_order()
{
	$count = function ($orders) {
		$case = array('oss' => true, 'from' => '2026-01-01', 'to' => '2026-03-31', 'products' => array(array('id' => 2, 'selection_type' => 'donation')));

		for ($id = 1; $id <= $orders; $id++) {
			$case['orders'][] = array('id' => $id, 'order_date' => strtotime('2026-02-10 12:00:00 UTC') + $id, 'discount' => 1000, 'tax' => 1710, 'billing_country' => 'DE');
			$case['order_items'][] = array('id' => $id, 'order_id' => $id, 'product_id' => 2, 'price' => 10000, 'tax_total' => 1900, 'tax_rate' => '19.000', 'tax_country' => 'DE');
		}

		$printed = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_report_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
		$answer = json_decode($printed, true);
		pg_assert_true(is_array($answer), 'the run answers: ' . substr($printed, 0, 600));
		pg_assert_same($orders, $answer['stored']['rows'][0]['lines'] ?? null);

		return $answer['queries'];
	};

	// A donation's order was read again by itself.
	pg_assert_same($count(1), $count(12));
}
