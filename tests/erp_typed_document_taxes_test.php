<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of the taxes of an ERP document typed by hand
 * (erp_typed_tax_parts(), erp_typed_tax_parts_save() in
 * includes/erp/document_taxes.php): which lines are named, by which zone, and
 * that a line's parts come to its tax.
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

foreach (array('money', 'products', 'withholding', 'invoice_manual', 'document_taxes') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php');
}

function erp_typed_taxes_quebec()
{
	return array(array('name' => 'GST', 'rate' => '5.000'), array('name' => 'QST', 'rate' => '9.975'));
}

// A built line: [rate, tax] and what else it holds.
function erp_typed_taxes_line($rate, $tax, array $more = array())
{
	return $more + array('product_id' => 0, 'tax_rate' => $rate, 'tax_total' => $tax, 'tax2_rate' => 0.0);
}

// What the saves leave in the table.
function erp_typed_taxes_saved(array $saves)
{
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_typed_tax_parts_run.php') . ' ' . escapeshellarg(json_encode($saves)) . ' 2>&1');
	$answers = json_decode($text, true);
	pg_assert_true(is_array($answers), $text);

	return (array) $answers;
}

function test_typed_lines_are_named_by_the_rate_of_their_zone()
{
	$parts = erp_typed_tax_parts(array(4 => erp_typed_taxes_line('14.975', 1498), 9 => erp_typed_taxes_line(14.975, 1)), erp_typed_taxes_quebec(), array(0 => 14.975));

	pg_assert_same(array(4, 9), array_keys($parts));
	pg_assert_same(array(array('name' => 'GST', 'rate' => '5.000', 'amount' => 500, 'position' => 0), array('name' => 'QST', 'rate' => '9.975', 'amount' => 998, 'position' => 1)), $parts[4]);
	pg_assert_same(1, array_sum(array_column($parts[9], 'amount')));
}

function test_typed_lines_without_names()
{
	$none = function (array $line, $names = null) {
		return erp_typed_tax_parts(array($line), $names ?? erp_typed_taxes_quebec(), array(0 => 14.975, 7 => 5.0));
	};

	pg_assert_same(array(), $none(erp_typed_taxes_line(10, 1000)), 'a rate typed by hand');
	pg_assert_same(array(), $none(erp_typed_taxes_line(5, 500)), 'the rate of one name alone');
	pg_assert_same(array(), $none(erp_typed_taxes_line(14.975, 1498), array()), 'a zone without names');
	pg_assert_same(array(), $none(erp_typed_taxes_line(14.975, 2198, array('tax2_rate' => 7))), 'a second tax');
	pg_assert_same(array(), $none(erp_typed_taxes_line(0, 0)), 'no tax');
	pg_assert_same(array(), $none(erp_typed_taxes_line(8, 800, array('product_id' => 7))), 'a product\'s rate changed by hand');
}

// As an order's line: the product's rate split in the zone's proportions.
function test_a_product_with_a_rate_of_its_own_is_split_as_on_an_order()
{
	$names = array(array('name' => 'CGST', 'rate' => '9.000'), array('name' => 'SGST', 'rate' => '9.000'));
	$parts = erp_typed_tax_parts(array(erp_typed_taxes_line('5.000', 501, array('product_id' => 7))), $names, array(0 => 18.0, 7 => '5.000'));

	pg_assert_same(array(array('name' => 'CGST', 'rate' => '2.500', 'amount' => 251, 'position' => 0), array('name' => 'SGST', 'rate' => '2.500', 'amount' => 250, 'position' => 1)), $parts[0]);
	pg_assert_same(pg_tax_parts_split(501, $names, '5.000'), $parts[0]);
}

// The lines as the save builds them, in cents and in yen, with a discount
// and with a withholding: the parts add up and the lines are not touched.
function test_the_parts_come_to_the_tax_of_built_lines()
{
	foreach (array(1, 100) as $step) {
		$typed = array();

		foreach (array(3333, 1999, 101, 70000, 1) as $index => $price) {
			$typed[] = array('description' => 'Item', 'quantity' => $index + 1, 'unit_price' => $price * $step, 'tax_rate' => 14.975, 'discount_rate' => $index * 7)
				+ (($index === 3) ? array('withholding_code' => '999', 'withholding_rate' => 50) : array());
		}

		$built = erp_manual_lines_build($typed, $step);
		pg_assert_same('', $built['error']);
		$parts = erp_typed_tax_parts($built['lines'], erp_typed_taxes_quebec(), array(0 => 14.975), $step);

		foreach ($built['lines'] as $index => $line) {
			pg_assert_same((int) $line['tax_total'], array_sum(array_column($parts[$index] ?? array(), 'amount')), 'step ' . $step . ', line ' . $index);

			foreach ($parts[$index] ?? array() as $part) {
				pg_assert_same(0, $part['amount'] % $step);
			}
		}

		pg_assert_same((int) $built['totals']['tax_total'], array_sum(array_column(erp_document_taxes($parts, $built['totals']['tax_total']), 'amount')));
	}
}

function test_a_document_with_one_rate_typed_by_hand_prints_one_tax()
{
	$lines = array(erp_typed_taxes_line(14.975, 1498), erp_typed_taxes_line(10, 1000));

	pg_assert_same(array(), erp_document_taxes(erp_typed_tax_parts($lines, erp_typed_taxes_quebec(), array(0 => 14.975)), 2498));
}

function test_two_part_returns_of_a_typed_line_come_to_it()
{
	$sold = erp_typed_tax_parts(array(erp_typed_taxes_line(14.975, 1499)), erp_typed_taxes_quebec(), array(0 => 14.975))[0];
	$first = erp_return_line_taxes($sold, array(), 500);
	$second = erp_return_line_taxes($sold, $first, 999);

	pg_assert_same(500, array_sum(array_column($first, 'amount')));
	pg_assert_same(999, array_sum(array_column($second, 'amount')));

	foreach ($sold as $position => $part) {
		pg_assert_same($part['amount'], $first[$position]['amount'] + $second[$position]['amount'], $part['name']);
	}
}

function test_the_zone_is_the_one_the_rate_was_offered_from()
{
	$quebec = array('GST 5.000: 500', 'QST 9.975: 998');
	$cases = array(
		'Quebec' => array(1, 14.975, $quebec),
		'Ontario, a zone without names' => array(2, 13.0, array()),
		'no account' => array(0, 14.975, $quebec),
		'no country on the card: the store' => array(4, 14.975, $quebec),
		'the store\'s country, no state: the store' => array(5, 14.975, $quebec),
		'a state the site does not know' => array(6, 0.0, array()),
		'abroad' => array(7, 0.0, array()),
		'a state of no zone' => array(8, 0.0, array()),
	);
	$saves = array();

	foreach ($cases as $case) {
		$saves[] = array(count($saves) + 1, 'sales', $case[0], 'CAD', array(array(1, 14.975, 1498)));
	}

	$answers = erp_typed_taxes_saved($saves);

	foreach (array_keys($cases) as $index => $name) {
		pg_assert_same(true, $answers[$index]['done'], $name);
		pg_assert_same($cases[$name][1], (float) $answers[$index]['rate'], $name . ', the rate');
		pg_assert_same(array($cases[$name][2]), $answers[$index]['lines'], $name);
	}
}

function test_what_a_save_writes()
{
	$answers = erp_typed_taxes_saved(array(
		array(1, 'sales', 1, 'CAD', array(array(1, 14.975, 1498), array(0, 14.975, 3), array(2, 5, 500), array(0, 7, 700), array(0, 14.975, 2198, 7))),
		array(1, 'sales', 1, 'CAD', array(array(1, 14.975, 1498))),
		array(2, 'sales', 1, 'CAD', array(array(1, 14.975, 1498))),
		array(3, 'purchase', 1, 'CAD', array(array(1, 14.975, 1498))),
		array(4, 'sales', 3, 'JPY', array(array(2, 5, 700), array(1, 18, 1800))),
		array(1, 'sales', 2, 'CAD', array(array(1, 13, 1300))),
	));

	pg_assert_same(array(array('GST 5.000: 500', 'QST 9.975: 998'), array('GST 5.000: 1', 'QST 9.975: 2'), array('GST 1.669: 167', 'QST 3.331: 333'), array(), array()), $answers[0]['lines']);
	pg_assert_same(array(array('GST 5.000: 500', 'QST 9.975: 998')), $answers[1]['lines'], 'saved again');
	pg_assert_same(2, $answers[1]['rows'], 'the rows of the save before are gone');
	pg_assert_same($answers[1]['lines'], $answers[2]['lines'], 'a copy or a repeat, typed anew');
	pg_assert_same(array(array()), $answers[3]['lines'], 'a supplier\'s bill');
	pg_assert_same(array(array('CGST 2.500: 400', 'SGST 2.500: 300'), array('CGST 9.000: 900', 'SGST 9.000: 900')), $answers[4]['lines'], 'whole yen');
	pg_assert_same(array(array()), $answers[5]['lines'], 'the draft moved to a zone without names');
}

// One door for the form, the copy, the API and the repeat, inside its
// transaction; an issued document's names are written by nothing else.
function test_the_draft_save_writes_the_names_with_the_lines()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
	$save = substr($source, (int) strpos($source, 'function erp_invoice_draft_save('));
	$save = substr($save, 0, (int) strpos($save, "\n}\n"));
	$lines = strpos($save, 'INSERT INTO erp_invoice_items');
	$names = strpos($save, 'erp_typed_tax_parts_save(');

	pg_assert_true(($lines !== false) && ($names > $lines) && (strpos($save, 'erp_tx_commit()') > $names), 'lines, names, commit');
	pg_assert_same(2, substr_count($source, 'erp_typed_tax_parts_save('), 'the save, and an issue that comes to another tax');
	pg_assert_contains('if ($tax_changed && (!erp_document_tax_parts_delete($invoice_id)', $source);
}
