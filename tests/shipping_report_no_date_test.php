<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units of the Shipping Report whose address has no ship date
 * (pg_shipping_report_count(), pg_report_view_shipping_figures()): counted
 * in a column of their own, for each status, and no column without them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function shipping_report_no_date_line($product, $quantity, $shipped, $ship_date)
{
	return array(
		'quantity' => (string) $quantity,
		'shipped_quantity' => (string) $shipped,
		'product_id' => (string) $product,
		'product_name' => 'P' . $product,
		'live_product_id' => (string) $product,
		'name' => 'P' . $product,
		'short_description' => '',
		'ship_date' => $ship_date,
	);
}

function shipping_report_no_date_figures($totals, $dates, $products)
{
	$figures = array();

	foreach (pg_report_view_shipping_figures($totals, $dates, $products) as $figure) {
		$figures[$figure['label']] = $figure['text'];
	}

	return $figures;
}

// One line without a date among dated ones, partly sent, for each status.
function test_shipping_report_counts_a_line_without_a_date()
{
	$dates = array('2026-12-24', '2026-12-25');
	$lines = array(
		shipping_report_no_date_line(1, 5, 2, '0000-00-00'),
		shipping_report_no_date_line(1, 4, 1, '2026-12-20'),
		shipping_report_no_date_line(2, 6, 1, '2026-12-25'),
		shipping_report_no_date_line(2, 3, 1, '2027-01-05'),
	);
	$expected = array(
		'unshipped' => array('no_date' => 3, 'before' => 3, '2026-12-24' => 0, '2026-12-25' => 5, 'after' => 2, 'total' => 13),
		'shipped' => array('no_date' => 2, 'before' => 1, '2026-12-24' => 0, '2026-12-25' => 1, 'after' => 1, 'total' => 5),
		'any' => array('no_date' => 5, 'before' => 4, '2026-12-24' => 0, '2026-12-25' => 6, 'after' => 3, 'total' => 18),
	);

	foreach ($expected as $status => $row) {
		list($products, $totals) = pg_shipping_report_count($lines, $dates, $status);

		pg_assert_same($row, $totals, $status . ': the Grand Total row');
		pg_assert_same($row['no_date'], $products['1']['no_date'], $status . ': the product\'s own row');
		pg_assert_same(0, $products['2']['no_date'], $status . ': a product with dates alone');
		pg_assert_same($row['no_date'] + $row['before'], $products['1']['total'], $status . ': the product\'s Total holds them');

		$figures = shipping_report_no_date_figures($totals, $dates, 2);
		pg_assert_same(array('Products', 'No date', 'Before', 'In this period', 'After', 'Total'), array_keys($figures), $status);
		pg_assert_same($figures['Total'], pg_format_number($figures['No date'] + $figures['Before'] + $figures['In this period'] + $figures['After'], 0), $status . ': the figures add up');
	}
}

// Every address has a date: no units, no figure.
function test_shipping_report_without_undated_lines_has_no_column()
{
	$dates = array('2026-12-24', '2026-12-25');
	list($products, $totals) = pg_shipping_report_count(array(shipping_report_no_date_line(1, 4, 1, '2026-12-24')), $dates, 'any');

	pg_assert_same(0, $totals['no_date']);
	pg_assert_same(4, $products['1']['2026-12-24']);
	pg_assert_same(array('Products', 'Before', 'In this period', 'After', 'Total'), array_keys(shipping_report_no_date_figures($totals, $dates, 1)));
	pg_assert_same(array(array(), array()), pg_shipping_report_count(array(), $dates, 'any'), 'no line, the notice is drawn');
}

function test_shipping_report_column_of_a_ship_date()
{
	foreach (array('0000-00-00' => 'no_date', '' => 'no_date', '2026-12-23' => 'before', '2026-12-24' => '2026-12-24', '2026-12-25' => '2026-12-25', '2026-12-26' => 'after') as $date => $column) {
		pg_assert_same($column, pg_shipping_report_column($date, '2026-12-24', '2026-12-25'), $date);
	}

	pg_assert_same('no_date', pg_shipping_report_column(null, '2026-12-24', '2026-12-25'));
}

// The screen reads the lines without a date and draws the column, its line
// under the table and its heading only when there are units.
function test_shipping_report_screen_reads_lines_without_a_date()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_shipping_report.php');

	pg_assert_false(strpos($source . (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php'), "ship_tos.ship_date != '0000-00-00'") !== false, 'the query leaves no line out for its date');
	pg_assert_contains("\$has_no_date = ((\$totals['no_date'] ?? 0) > 0);", $source);
	pg_assert_contains("\$output_no_date_heading = '';\n\n    if (\$has_no_date) {", $source);
	pg_assert_contains("(\$has_no_date ? '<p class=\"pg-report-frame-note", $source);
}
