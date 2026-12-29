<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the named taxes of a tax zone and of an order
 * (includes/fn/tax_parts.php): a line's tax spread over two and three names,
 * at a product's own rate and at 0, in a currency without cents and in one
 * counted in thousandths, a refund's share, the reads and writes of the two
 * tables with and without them, and the schema step that creates them.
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

// A zone's taxes as pg_zone_taxes() gives them: name => rate.
function tax_parts_test_zone(array $rates)
{
	$taxes = array();

	foreach ($rates as $name => $rate) {
		$taxes[] = array('name' => $name, 'rate' => $rate);
	}

	return $taxes;
}

// name => value of one column of a split.
function tax_parts_test_column($parts, $column = 'amount')
{
	return array_column($parts, $column, 'name');
}

function tax_parts_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// What tests/helpers/tax_parts_tables_run.php saw, run once.
function tax_parts_test_tables()
{
	static $seen = null;

	if ($seen === null) {
		$seen = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_parts_tables_run.php')), true);
		$seen = is_array($seen) ? $seen : array();
	}

	return $seen;
}

function test_tax_parts_split_two_names()
{
	$quebec = tax_parts_test_zone(array('GST' => '5.000', 'QST' => '9.975'));

	// 100.00 at 14.975 is 14.98.
	$parts = pg_tax_parts_split(1498, $quebec, '14.975');

	pg_assert_same(array('GST' => 500, 'QST' => 998), tax_parts_test_column($parts), 'amounts');
	pg_assert_same(array('GST' => '5.000', 'QST' => '9.975'), tax_parts_test_column($parts, 'rate'), 'rates');
	pg_assert_same(array(0, 1), array_column($parts, 'position'), 'in the order of the zone');
}

function test_tax_parts_split_three_names()
{
	$zone = tax_parts_test_zone(array('CGST' => '14.000', 'SGST' => '14.000', 'Cess' => '12.000'));

	pg_assert_same(array('CGST' => 1400, 'SGST' => 1400, 'Cess' => 1200), tax_parts_test_column(pg_tax_parts_split(4000, $zone, '40')));

	// 100 over three equal names: the unit left over goes to the first.
	$equal = tax_parts_test_zone(array('A' => '1.000', 'B' => '1.000', 'C' => '1.000'));
	pg_assert_same(array('A' => 34, 'B' => 33, 'C' => 33), tax_parts_test_column(pg_tax_parts_split(100, $equal, '3')));
}

function test_tax_parts_split_always_adds_up()
{
	$zones = array(
		tax_parts_test_zone(array('GST' => '5.000', 'QST' => '9.975')),
		tax_parts_test_zone(array('State' => '6.250', 'County' => '0.250', 'City' => '1.125')),
	);

	foreach ($zones as $zone) {
		foreach (array(1, 100) as $step) {
			for ($units = -40; $units <= 40; $units++) {
				$tax = $units * $step;
				$parts = pg_tax_parts_split($tax, $zone, null, $step);

				if ((array_sum(array_column($parts, 'amount')) !== $tax) || array_filter(array_column($parts, 'amount'), function ($amount) use ($step) { return ($amount % $step) !== 0; })) {
					pg_assert_same($tax, array_column($parts, 'amount'), 'step ' . $step);
				}
			}
		}
	}

	pg_assert_same(1498, array_sum(array_column(pg_tax_parts_split(1498, $zones[1], '7.625'), 'amount')));
}

function test_tax_parts_split_at_a_products_own_rate()
{
	$zone = tax_parts_test_zone(array('CGST' => '9.000', 'SGST' => '9.000'));
	$parts = pg_tax_parts_split(1200, $zone, '12.000');

	pg_assert_same(array('CGST' => 600, 'SGST' => 600), tax_parts_test_column($parts), 'amounts');
	pg_assert_same(array('CGST' => '6.000', 'SGST' => '6.000'), tax_parts_test_column($parts, 'rate'), 'rates');

	// A rate its names cannot halve: the rates still add up to it.
	pg_assert_same(array('CGST' => '0.013', 'SGST' => '0.012'), tax_parts_test_column(pg_tax_parts_split(0, $zone, '0.025'), 'rate'));
}

function test_tax_parts_split_at_rate_zero()
{
	$parts = pg_tax_parts_split(0, tax_parts_test_zone(array('GST' => '5.000', 'QST' => '9.975')), '0');

	pg_assert_same(array('GST' => 0, 'QST' => 0), tax_parts_test_column($parts), 'amounts');
	pg_assert_same(array('GST' => '0.000', 'QST' => '0.000'), tax_parts_test_column($parts, 'rate'), 'rates');

	// A zone of 0 %, a product with a rate of its own: nothing to go by, so
	// the first name carries it and nothing is lost.
	$parts = pg_tax_parts_split(1200, tax_parts_test_zone(array('A' => '0.000', 'B' => '0.000')), '12');
	pg_assert_same(array('A' => 1200, 'B' => 0), tax_parts_test_column($parts));
	pg_assert_same(array('A' => '12.000', 'B' => '0.000'), tax_parts_test_column($parts, 'rate'));
}

function test_tax_parts_split_one_unit_that_does_not_divide()
{
	$zone = tax_parts_test_zone(array('CGST' => '9.000', 'SGST' => '9.000'));

	pg_assert_same(array('CGST' => 1, 'SGST' => 0), tax_parts_test_column(pg_tax_parts_split(1, $zone, '18')), 'charged');

	// What was charged to a name is given back to the same name.
	pg_assert_same(array('CGST' => -1, 'SGST' => 0), tax_parts_test_column(pg_tax_parts_split(-1, $zone, '18')), 'given back');
}

function test_tax_parts_split_in_other_currencies()
{
	$zone = tax_parts_test_zone(array('A' => '5.000', 'B' => '5.000'));

	// 101 yen, kept as hundredths: whole yen on each name.
	pg_assert_same(array('A' => 5100, 'B' => 5000), tax_parts_test_column(pg_tax_parts_split(10100, $zone, '10', pg_currency_minor_step('JPY'))), 'JPY');

	// Dinars are kept in hundredths like any other amount.
	pg_assert_same(array('A' => 51, 'B' => 50), tax_parts_test_column(pg_tax_parts_split(101, $zone, '10', pg_currency_minor_step('KWD'))), 'KWD');
}

function test_tax_parts_split_without_names()
{
	pg_assert_same(array(), pg_tax_parts_split(1498, array(), '14.975'));
}

function test_tax_parts_refund_takes_each_names_share()
{
	$parts = pg_tax_parts_split(1498, tax_parts_test_zone(array('GST' => '5.000', 'QST' => '9.975')), '14.975');

	pg_assert_same(array('GST' => 500, 'QST' => 998), tax_parts_test_column(pg_tax_parts_share($parts, 1498)), 'all of it');
	pg_assert_same(array('GST' => 250, 'QST' => 499), tax_parts_test_column(pg_tax_parts_share($parts, 749)), 'half of it');
	pg_assert_same(array('GST' => '5.000', 'QST' => '9.975'), tax_parts_test_column(pg_tax_parts_share($parts, 749), 'rate'), 'the rates sold at');
	pg_assert_same(array(), pg_tax_parts_share(array(), 749), 'an order without names');

	$yen = array(array('name' => 'A', 'rate' => '5.000', 'amount' => 5100), array('name' => 'B', 'rate' => '5.000', 'amount' => 5000));
	pg_assert_same(array('A' => 2600, 'B' => 2500), tax_parts_test_column(pg_tax_parts_share($yen, 5100, 100)), 'whole yen');
}

function test_tax_parts_refunds_in_pieces_never_give_a_name_more_than_it_took()
{
	$parts = array(
		array('name' => 'A', 'rate' => '2.000', 'amount' => 4),
		array('name' => 'B', 'rate' => '1.000', 'amount' => 2),
		array('name' => 'C', 'rate' => '0.500', 'amount' => 1),
	);
	$back = array('A' => 0, 'B' => 0, 'C' => 0);
	$earlier = array();

	for ($piece = 0; $piece < 7; $piece++) {
		foreach (tax_parts_test_column(pg_tax_parts_share($parts, 1, 1, $earlier)) as $name => $amount) {
			$back[$name] += $amount;
		}
		$earlier[] = 1;
	}

	pg_assert_same(array('A' => 4, 'B' => 2, 'C' => 1), $back);
	pg_assert_same(2, array_sum(array_column(pg_tax_parts_share($parts, 2, 1, $earlier), 'amount')), 'more than was left still adds up');
}

function test_tax_parts_rate_is_the_sum_of_the_names()
{
	pg_assert_same('14.975', pg_zone_taxes_rate(tax_parts_test_zone(array('GST' => '5', 'QST' => '9.975'))));
	pg_assert_same('0.300', pg_zone_taxes_rate(tax_parts_test_zone(array('A' => 0.1, 'B' => 0.2))));
	pg_assert_same('0.000', pg_zone_taxes_rate(array()));
}

function test_tax_parts_without_the_tables_nothing_changes()
{
	$seen = tax_parts_test_tables();

	pg_assert_same(array(), $seen['no tables']['zone'] ?? null, 'a zone has no names');
	pg_assert_same(array(), $seen['no tables']['order'] ?? null, 'an order has no parts');
	pg_assert_same(array(true, true, true, true), $seen['no tables']['writes'] ?? null, 'a write is no error');
	pg_assert_same(0, $seen['no tables']['statements'] ?? null, 'no statement reaches the database');
}

function test_tax_parts_are_kept_and_read_back()
{
	$seen = tax_parts_test_tables();

	pg_assert_same(array(array('name' => 'GST', 'rate' => '5.000'), array('name' => "Q'ST", 'rate' => '9.975')), $seen['zone'] ?? null, 'the taxes of the zone in their order');
	pg_assert_same(array(), $seen['zone one unnamed'] ?? null, 'one tax without a name is no row');
	pg_assert_same(array(array('GST', 1), array("Q'ST", 1)), $seen['other zone'] ?? null, 'another zone keeps its rows');

	pg_assert_same(array(
		array(null, 'GST', '5.000', 50, 0),
		array(null, "Q'ST", '9.975', 100, 1),
		array(7, 'GST', '5.000', 500, 0),
		array(7, "Q'ST", '9.975', 998, 1),
	), $seen['order'] ?? null, 'the charges and the line');
	pg_assert_same(array(array(null, 50), array(null, 100)), $seen['order line emptied'] ?? null, 'a line saved without parts has none');
	pg_assert_same(array(0, 1), $seen['order deleted'] ?? null, 'the order\'s rows go, another order\'s stay');
	pg_assert_same(0, $seen['zone deleted'] ?? null, 'the zone\'s rows go');
}

function test_tax_parts_rows_go_with_their_order_and_zone()
{
	pg_assert_same(1, substr_count(tax_parts_test_source('delete_order.php'), 'pg_order_tax_parts_delete($order[\'id\'])'), 'an order deleted');
	pg_assert_same(1, substr_count(tax_parts_test_source('includes/fn/local_order.php'), 'pg_order_tax_parts_delete($order_id)'), 'an unfinished order discarded');
	pg_assert_same(1, substr_count(tax_parts_test_source('includes/fn/store_zones.php'), 'pg_zone_taxes_delete($tax_zone_id)'), 'a zone deleted');
}

function test_tax_parts_step_creates_the_two_tables_in_one_shape()
{
	$source = tax_parts_test_source('includes/migrations/2026.11.0.php');
	$install = tax_parts_test_source('install/index.php');
	$baseline = tax_parts_test_source('includes/install/baseline.sql');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_named_taxes();"), 'called once');

	$columns = array(
		'tax_zone_taxes' => array('id', 'tax_zone_id', 'name', 'rate', 'position'),
		'order_tax_parts' => array('id', 'order_id', 'order_item_id', 'name', 'rate', 'amount', 'position'),
	);

	foreach ($columns as $table => $expected) {
		pg_assert_same(1, substr_count($install, "'" . $table . "'"), $table . ' on get_tables()');
		pg_assert_contains($table, pg_install_baseline_empty_tables(), $table . ' is empty on a new site');

		$shapes = array();

		foreach (array('step' => $source, 'baseline' => $baseline) as $place => $text) {
			preg_match('/CREATE TABLE `?' . $table . '`? \((.*?)\n\t?\) ENGINE=InnoDB/s', $text, $found);
			preg_match_all('/^\s*`?([a-z_]+)`? +(?:bigint|int|decimal|varchar|smallint)/mi', $found[1] ?? '', $names);
			$shapes[$place] = $names[1];
		}

		pg_assert_same($expected, $shapes['step'], $table . ' in the step');
		pg_assert_same($expected, $shapes['baseline'], $table . ' in the baseline');
	}
}
