<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP VAT report's figures by tax name
 * (includes/erp/vat_report_names.php): they come to the tax of the table by
 * rate to the cent, with rounding, returns, a second currency, prices with
 * tax inside, a second tax and a line paid on the customer's behalf.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('tax_inside', 'ecommerce', 'order_currency') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

foreach (array('money', 'fx', 'withholding', 'returns', 'accountant', 'vat_report', 'vat_report_names', 'document_taxes') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php');
}

// A sold line and the parts of its tax. $names: name => rate; empty for a
// line without names.
function erp_vat_names_test_line($id, $amount, array $names, $rate = null, array $more = array())
{
	$rate = $rate ?? array_sum($names);
	$tax = (int) round($amount * $rate / 100);

	if (!empty($more['inside'])) {
		$tax = $amount - (int) round($amount / (1 + $rate / 100));
		$amount -= $tax;
	}

	$line = array('id' => $id, 'product_id' => $id, 'description' => '', 'unit_code' => '', 'quantity' => 4, 'unit_price' => $amount / 4,
		'line_total' => $amount, 'discount_amount' => 0, 'tax_rate' => $rate, 'tax_total' => $tax + ($more['tax2'] ?? 0),
		'tax2_rate' => isset($more['tax2']) ? 1 : 0, 'tax2_amount' => $more['tax2'] ?? 0,
		'withholding_code' => '', 'withholding_rate' => 0, 'withholding_amount' => 0, 'on_behalf' => $more['on_behalf'] ?? 0);
	$taxes = array();

	foreach ($names as $name => $of_name) {
		$taxes[] = array('name' => $name, 'rate' => sprintf('%.3F', $of_name));
	}

	return array($line, ($taxes && ($line['tax_total'] !== 0)) ? pg_tax_parts_split($line['tax_total'], $taxes, $rate) : array());
}

function erp_vat_names_test_row($id, $type, array $lines, $currency, $rate)
{
	$total = 0;

	foreach ($lines as $line) {
		$total += $line['line_total'] - $line['discount_amount'] + $line['tax_total'];
	}

	return array('id' => $id, 'direction' => 'sales', 'doc_type' => $type, 'status' => 'issued', 'currency' => $currency, 'exchange_rate' => $rate,
		'withholding_total' => 0, 'grand_total' => $total, 'grand_total_base' => 0);
}

// An invoice and its returns as the ERP writes them; a step is line id =>
// quantity. The documents carry the rest of a completed foreign invoice.
function erp_vat_names_test_case(array $sold, array $steps = array(), $currency = '', $rate = 1)
{
	$currency = ($currency !== '') ? $currency : erp_base_currency();
	$lines = array(1 => array_column($sold, 0));
	$parts = array(1 => array());

	foreach ($sold as $pair) {
		if ($pair[1]) {
			$parts[1][$pair[0]['id']] = $pair[1];
		}
	}

	$documents = array(erp_vat_names_test_row(1, 'invoice', $lines[1], $currency, $rate));
	$back = array();
	$line_id = 100;

	foreach ($steps as $index => $step) {
		$id = $index + 2;
		$parents = array();

		foreach ($lines[1] as $line) {
			$given = $back[$line['id']] ?? array();
			$sum = function ($column) use ($given) {
				return array_sum(array_column($given, $column));
			};
			$parents[] = $line + array('returned_qty' => $sum('quantity'), 'remaining_qty' => $line['quantity'] - $sum('quantity'), 'returned_line_total' => $sum('line_total'),
				'returned_discount' => $sum('discount_amount'), 'returned_tax' => $sum('tax_total'), 'returned_tax2' => $sum('tax2_amount'), 'returned_withholding' => 0);
		}

		$lines[$id] = array();
		$parts[$id] = array();

		foreach (erp_return_build($parents, $step)['lines'] as $line) {
			$line['id'] = ++$line_id;
			$parent = $line['parent_line_id'];
			$earlier = array_merge(array(), ...array_column($back[$parent] ?? array(), 'parts'));
			$of_line = erp_return_line_taxes($parts[1][$parent] ?? array(), $earlier, $line['tax_total']);
			$back[$parent][] = $line + array('parts' => $of_line);
			$lines[$id][] = $line;

			if ($of_line) {
				$parts[$id][$line['id']] = $of_line;
			}
		}

		$documents[] = erp_vat_names_test_row($id, 'return', $lines[$id], $currency, $rate);
	}

	$rest = (count($documents) > 1) ? erp_vat_return_rest($documents[0], array_slice($documents, 1), $lines) : array();

	foreach ($documents as $index => $document) {
		if ($rest && ($rest['id'] === $document['id'])) {
			$documents[$index]['return_rest'] = $rest;
		}
	}

	return array('documents' => $documents, 'lines' => $lines, 'parts' => $parts);
}

// The rows by name, and the tax of the table by rate, sales less returns.
function erp_vat_names_test_report(array $case)
{
	$bucket = erp_vat_bucket();
	$rows = array();
	$by_rate = 0;

	foreach ($case['documents'] as $document) {
		erp_vat_add_document($bucket, ($document['doc_type'] === 'return') ? 'sales_return' : 'sales', $document, $case['lines'][$document['id']]);
	}

	foreach ($bucket['vat'] as $item) {
		$by_rate += (($item['key'] === 'sales') ? 1 : -1) * $item['tax_amount'];
	}

	erp_vat_names_add_documents($rows, $case['documents'], $case['lines'], $case['parts'], array_column($case['documents'], null, 'id'), $case['lines']);
	$by_name = array();

	foreach (erp_vat_names_rows($rows) as $row) {
		$by_name[] = array(erp_vat_names_label($row), $row['rate'], $row['net'], $row['tax_amount']);
	}

	return array('rows' => $by_name, 'by_rate' => $by_rate, 'by_name' => array_sum(array_column($by_name, 3)), 'all' => $rows);
}

function erp_vat_names_test_quebec()
{
	return array('GST' => 5, 'QST' => 9.975);
}

function test_erp_vat_names_a_row_a_name_and_one_without()
{
	$report = erp_vat_names_test_report(erp_vat_names_test_case(array(
		erp_vat_names_test_line(1, 10000, erp_vat_names_test_quebec()),
		erp_vat_names_test_line(2, 20000, array('CGST' => 9, 'SGST' => 9)),
		erp_vat_names_test_line(3, 5000, array(), 13),
		erp_vat_names_test_line(4, 7000, array(), 0),
	)));

	pg_assert_same(array(
		array('CGST', 9.0, 20000, 1800),
		array('GST', 5.0, 10000, 500),
		array('QST', 9.975, 10000, 998),
		array('SGST', 9.0, 20000, 1800),
		array('Taxes without a name', null, 5000, 650),
	), $report['rows']);
	pg_assert_same($report['by_rate'], $report['by_name']);
}

function test_erp_vat_names_nothing_without_a_name()
{
	$report = erp_vat_names_test_report(erp_vat_names_test_case(array(erp_vat_names_test_line(1, 10000, array(), 20))));

	pg_assert_same(array(), $report['rows']);
	pg_assert_same('', erp_vat_names_section(array(), 'strval'));
}

function test_erp_vat_names_a_return_is_taken_off()
{
	$report = erp_vat_names_test_report(erp_vat_names_test_case(array(erp_vat_names_test_line(1, 10000, erp_vat_names_test_quebec())), array(array(1 => 1))));

	pg_assert_same(array('GST', 5.0, 7500), array_slice($report['rows'][0], 0, 3));
	pg_assert_same(array('QST', 9.975, 7500), array_slice($report['rows'][1], 0, 3));
	pg_assert_same($report['by_rate'], $report['by_name']);
}

function test_erp_vat_names_a_line_paid_on_behalf_is_left_out()
{
	$report = erp_vat_names_test_report(erp_vat_names_test_case(array(
		erp_vat_names_test_line(1, 10000, array('GST' => 5)),
		erp_vat_names_test_line(2, 90000, array(), 0, array('on_behalf' => 1)),
	)));

	pg_assert_same(array(array('GST', 5.0, 10000, 500)), $report['rows']);
	pg_assert_same($report['by_rate'], $report['by_name']);
}

// Names that miss the line's tax are not printed on its papers: no name here.
function test_erp_vat_names_parts_that_miss_the_tax_count_without_a_name()
{
	$case = erp_vat_names_test_case(array(erp_vat_names_test_line(1, 10000, array('GST' => 5)), erp_vat_names_test_line(2, 10000, array('GST' => 5))));
	$case['parts'][1][2][0]['amount'] = 499;
	$report = erp_vat_names_test_report($case);

	pg_assert_same(array(array('GST', 5.0, 10000, 500), array('Taxes without a name', null, 10000, 500)), $report['rows']);
}

// Random invoices, prices with and without tax inside, at home and in another
// currency, given back in parts or whole: the two tables agree each time, and
// a whole return leaves nothing under any name.
function test_erp_vat_names_agree_with_the_table_by_rate()
{
	mt_srand(20906);
	$sets = array(erp_vat_names_test_quebec(), array('CGST' => 9, 'SGST' => 9), array('State' => 4, 'County' => 3, 'City' => 1.5), array('GST' => 5), array());

	for ($run = 0; $run < 400; $run++) {
		$sold = array();

		for ($id = 1; $id <= mt_rand(1, 4); $id++) {
			$names = $sets[mt_rand(0, 4)];
			$more = (mt_rand(0, 2) === 0) ? array('inside' => true) : array();

			if (!$names && (mt_rand(0, 1) === 1)) {
				$more['tax2'] = mt_rand(1, 90);
			}

			$sold[] = erp_vat_names_test_line($id, mt_rand(1, 40000), $names, $names ? null : 13, $more);
		}

		$whole = (mt_rand(0, 1) === 1);
		$ids = array_column(array_column($sold, 0), 'id');
		$steps = $whole ? array(array_fill_keys($ids, 1), array_fill_keys($ids, 1), array_fill_keys($ids, 2)) : ((mt_rand(0, 1) === 1) ? array(array_fill_keys($ids, 1)) : array());
		$foreign = (mt_rand(0, 1) === 1);
		$report = erp_vat_names_test_report(erp_vat_names_test_case($sold, $steps, $foreign ? 'XEU' : '', $foreign ? mt_rand(5000, 450000) / 10000 : 1));
		$sum = array_sum(array_column($report['all'], 'tax_amount'));

		if ($sum !== $report['by_rate']) {
			pg_assert_same($report['by_rate'], $sum, 'run ' . $run);

			return;
		}

		if ($whole && array_filter(array_column($report['all'], 'tax_amount'))) {
			pg_assert_same(array(), $report['all'], 'run ' . $run . ': something of a name is left');

			return;
		}
	}

	pg_assert_true(true);
}

function test_erp_vat_names_screen_workbook_and_api_carry_the_rows()
{
	$rows = array(array('name' => 'G<S>T', 'rate' => 5.0, 'net' => 10000, 'tax_amount' => 500), array('name' => '', 'rate' => null, 'net' => 200, 'tax_amount' => 26));
	$html = erp_vat_names_section($rows, function ($amount) {
		return '[' . $amount . ']';
	});
	$sheet = erp_vat_names_sheet($rows, function ($label, $width) {
		return array('label' => $label, 'type' => 'money', 'width' => $width);
	});

	pg_assert_contains('G&lt;S&gt;T', $html);
	pg_assert_contains('Taxes without a name', $html);
	pg_assert_contains('[526]', $html, 'the total tax');
	pg_assert_same(array(array('G<S>T', 5.0, 10000, 500), array('Taxes without a name', '', 200, 26)), $sheet['rows']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/vat_report.php');
	pg_assert_true(strpos($source, "\$sheets['names']") > strpos($source, "\$sheets['documents']"), 'the older sheets keep their places');
}
