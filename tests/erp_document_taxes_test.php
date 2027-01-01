<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of an ERP document's taxes
 * (includes/erp/document_taxes.php): the parts of an order's invoice lines,
 * what a return takes of them, and the rows a paper prints. After every step
 * a line's parts must come to its tax, and the lines themselves must be what
 * erp_order_lines() and erp_return_build() made without names.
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

foreach (array('tax_inside', 'ecommerce', 'order_currency', 'order_discount_donation', 'charges_untaxed') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

foreach (array('money', 'order_bridge', 'returns', 'products', 'document', 'document_taxes') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php');
}

function erp_doc_taxes_named(array $names)
{
	$taxes = array();

	foreach ($names as $name => $rate) {
		$taxes[] = array('name' => $name, 'rate' => sprintf('%.3F', $rate));
	}

	return $taxes;
}

// An order as the checkout leaves it, its parts and its invoice's lines.
// $goods: [price, quantity, names (name => rate; empty for a zone without
// names), rate of its own or null].
function erp_doc_taxes_order(array $goods, array $more = array(), $currency = 'CAD')
{
	$step = pg_currency_minor_step($currency);
	$include = !empty($more['prices_include_tax']);
	$items = array();
	$charged = array();

	foreach ($goods as $index => $good) {
		$rate = $good[3] ?? array_sum($good[2]);
		$charged[$index] = array('amount' => $good[0] * $good[1], 'rate' => $rate);
		$items[$index] = array('id' => $index + 1, 'product_id' => 7, 'product_name' => 'Item', 'short_description' => '', 'quantity' => $good[1], 'price' => $good[0],
			'tax_rate' => sprintf('%.3F', $rate), 'product_tax_rate' => null, 'ship_to_id' => 0);
	}

	$parts = array();

	foreach (pg_tax_lines_by_rule($include, $charged, $step) as $index => $tax) {
		$items[$index]['tax_total'] = $tax;
		$charged[$index]['tax'] = $tax;

		foreach (pg_tax_parts_split($tax, erp_doc_taxes_named($goods[$index][2]), $charged[$index]['rate'], $step) as $part) {
			$parts[] = array('order_item_id' => $index + 1) + $part;
		}
	}

	$order = $more + array('id' => 0, 'discount' => 0, 'shipping' => 0, 'surcharge' => 0, 'installment_charges' => 0, 'currency_code' => $currency);
	$discounted = array_map(function ($line) { return array('amount' => $line['amount'], 'rate' => $line['rate']); }, $charged);

	if ($order['discount'] > 0) {
		foreach (pg_order_discount_shares($order['discount'], $charged, $step) as $index => $share) {
			$discounted[$index]['amount'] -= $share;
		}
	}

	$order['tax'] = array_sum(pg_tax_lines_by_rule($include, $discounted, $step));
	$built = erp_order_lines($order, $items, true, true);

	return array('parts' => $parts, 'built' => $built, 'step' => $step, 'taxes' => erp_order_invoice_taxes($parts, $built['lines'], $step));
}

function erp_doc_taxes_add_up(array $lines, array $taxes, $step, $what)
{
	foreach ($lines as $index => $line) {
		$sum = array_sum(array_column($taxes[$index] ?? array(), 'amount'));

		if (($sum !== (int) $line['tax_total']) || array_filter(array_column($taxes[$index] ?? array(), 'amount'), function ($amount) use ($step) { return ($amount % $step) !== 0; })) {
			pg_assert_same((int) $line['tax_total'], $sum, $what . ', line ' . $index . ' ' . json_encode($taxes[$index] ?? array()));

			return false;
		}
	}

	return true;
}

function erp_doc_taxes_quebec()
{
	return array('GST' => 5, 'QST' => 9.975);
}

function test_order_invoice_names_the_taxes_of_its_lines_and_charges()
{
	$sale = erp_doc_taxes_order(array(array(10000, 1, erp_doc_taxes_quebec())), array('discount' => 1000, 'shipping' => 1000));

	pg_assert_same(array(1348, 130), array_column($sale['built']['lines'], 'tax_total'));
	pg_assert_same(array(450, 898), array_column($sale['taxes'][0], 'amount'));
	pg_assert_same(array(43, 87), array_column($sale['taxes'][1], 'amount'));
	pg_assert_same(array(
		array('name' => 'GST', 'rate' => '5.000', 'amount' => 493),
		array('name' => 'QST', 'rate' => '9.975', 'amount' => 985),
	), erp_document_taxes($sale['taxes'], $sale['built']['totals']['tax_total']));
}

function test_an_order_without_names_gives_none()
{
	$sale = erp_doc_taxes_order(array(array(10000, 1, array(), 20)), array('shipping' => 1000));

	pg_assert_same(array(), $sale['taxes']);
	pg_assert_same(array(), erp_document_taxes(array(), 2167));
}

function test_two_zones_one_without_names_carry_an_empty_name()
{
	$sale = erp_doc_taxes_order(array(array(5000, 1, erp_doc_taxes_quebec()), array(5000, 1, array(), 13), array(2000, 1, array('GST' => 0), 0)), array('shipping' => 1500));

	erp_doc_taxes_add_up($sale['built']['lines'], $sale['taxes'], 1, 'two zones');
	pg_assert_same(array(array('name' => '', 'rate' => '13.000', 'amount' => 650)), array_map(function ($part) {
		return array('name' => $part['name'], 'rate' => $part['rate'], 'amount' => $part['amount']);
	}, $sale['taxes'][1]));
	pg_assert_false(isset($sale['taxes'][2]), 'a line without tax has no part');
	pg_assert_same(array('GST', 'QST', ''), array_column(erp_document_taxes($sale['taxes'], $sale['built']['totals']['tax_total']), 'name'));
}

function test_the_names_read_as_on_the_order()
{
	$taxes = erp_document_taxes(array(
		1 => array(array('name' => '', 'rate' => '13.000', 'amount' => 650)),
		2 => array(array('name' => 'GST', 'rate' => '5.000', 'amount' => 250), array('name' => 'Levy', 'rate' => '0.000', 'amount' => 0)),
	), 900);

	pg_assert_same(array('GST 5%', 'Other tax 13%'), array_map('pg_tax_line_name', $taxes));
}

function test_two_zones_of_one_rate_share_a_charge_by_their_goods()
{
	$sale = erp_doc_taxes_order(array(array(3000, 1, array('A' => 6, 'B' => 4)), array(6000, 1, array('C' => 10))), array('shipping' => 1100, 'surcharge' => 333));

	pg_assert_same(4, count($sale['built']['lines']));
	erp_doc_taxes_add_up($sale['built']['lines'], $sale['taxes'], 1, 'one rate, two zones');
	pg_assert_same(array('A', 'B', 'C'), array_column($sale['taxes'][2], 'name'));
}

function test_parts_that_miss_the_documents_tax_are_not_printed()
{
	pg_assert_same(array(), erp_document_taxes(array(5 => array(array('name' => 'GST', 'rate' => '5.000', 'amount' => 100))), 101));
}

// The order's own figure of its charges (pg_order_charge_tax_parts()) and the
// invoice's lines of them hold the same names and amounts.
function test_random_orders_keep_every_line_and_the_orders_own_charges()
{
	mt_srand(20906);
	$zones = array(erp_doc_taxes_quebec(), array('CGST' => 9, 'SGST' => 9), array('State' => 4, 'County' => 3, 'City' => 1.5), array('HST' => 13), array());

	for ($run = 0; $run < 400; $run++) {
		$currency = ($run % 4 === 0) ? 'JPY' : 'CAD';
		$unit = ($currency === 'JPY') ? 100 : 1;
		$goods = array();

		for ($line = mt_rand(1, 5); $line > 0; $line--) {
			$names = $zones[mt_rand(0, 4)];
			$goods[] = array(mt_rand(50, 9000) * $unit, mt_rand(1, 4), $names, (!$names || (mt_rand(0, 4) === 0)) ? 12 : null);
		}

		$total = array_sum(array_map(function ($good) { return $good[0] * $good[1]; }, $goods));
		$sale = erp_doc_taxes_order($goods, array(
			'discount' => mt_rand(0, 1) * (int) (round($total * mt_rand(1, 60) / 100 / $unit) * $unit),
			'shipping' => mt_rand(0, 1) * mt_rand(1, 2000) * $unit,
			'surcharge' => mt_rand(0, 1) * mt_rand(1, 500) * $unit,
			'prices_include_tax' => ($run % 3 === 0) ? 1 : 0,
		), $currency);

		if (!$sale['parts']) {
			pg_assert_same(array(), $sale['taxes']);
			continue;
		}

		if (!erp_doc_taxes_add_up($sale['built']['lines'], $sale['taxes'], $sale['step'], 'run ' . $run)) {
			return;
		}

		$lines = $sale['built']['lines'];
		$goods_lines = array();
		$charge_taxes = array();
		$of_charges = array();

		foreach ($lines as $index => $line) {
			$key = number_format($line['tax_rate'], 3, '.', '');

			if (isset($line['order_item_id'])) {
				$goods_lines[] = array('amount' => $line['line_total'] - $line['discount_amount'], 'rate' => $line['tax_rate'], 'parts' => array_values(array_filter($sale['parts'], function ($part) use ($line) {
					return $part['order_item_id'] === $line['order_item_id'];
				})));
			} elseif ($line['tax_total'] > 0) {
				$charge_taxes[$key] = ($charge_taxes[$key] ?? 0) + $line['tax_total'];

				foreach ($sale['taxes'][$index] as $part) {
					$of_charges[$part['name'] . '/' . $part['rate']] = ($of_charges[$part['name'] . '/' . $part['rate']] ?? 0) + $part['amount'];
				}
			}
		}

		$kept = array();

		foreach (pg_order_charge_tax_parts($charge_taxes, $goods_lines, $sale['step']) as $part) {
			$kept[$part['name'] . '/' . $part['rate']] = $part['amount'];
		}

		ksort($kept);
		ksort($of_charges);

		if ($kept !== $of_charges) {
			pg_assert_same($kept, $of_charges, 'run ' . $run . ', the charges');

			return;
		}
	}

	pg_assert_true(true);
}

function erp_doc_taxes_parents(array $sale)
{
	$parents = array();

	foreach ($sale['built']['lines'] as $index => $line) {
		$parents[$index + 1] = array('id' => $index + 1, 'remaining_qty' => (float) $line['quantity'], 'returned_qty' => 0.0, 'money_step' => $sale['step'],
			'returned_line_total' => 0, 'returned_discount' => 0, 'returned_tax' => 0) + $line;
	}

	return $parents;
}

function test_a_whole_return_gives_every_name_back()
{
	$sale = erp_doc_taxes_order(array(array(3333, 3, erp_doc_taxes_quebec())), array('discount' => 777, 'shipping' => 1000));
	$back = erp_return_build(erp_doc_taxes_parents($sale), array(1 => 3, 2 => 1));

	foreach ($back['lines'] as $index => $line) {
		pg_assert_same(array_column($sale['taxes'][$index], 'amount'), array_column(erp_return_line_taxes($sale['taxes'][$index], array(), $line['tax_total']), 'amount'));
	}
}

// Pieces of random size, one of them cancelled on the way and given back
// again: the names end with what they were charged.
function test_returns_in_parts_add_up_to_the_line()
{
	mt_srand(9975);

	foreach (array('CAD', 'JPY') as $currency) {
		for ($run = 0; $run < 120; $run++) {
			$quantity = mt_rand(2, 7);
			$sale = erp_doc_taxes_order(array(array(mt_rand(1, 3000) * (($currency === 'JPY') ? 100 : 1), $quantity, ($run % 2) ? erp_doc_taxes_quebec() : array('State' => 4, 'County' => 3, 'City' => 1.5))),
				array('prices_include_tax' => ($run % 3 === 0) ? 1 : 0), $currency);
			$parents = erp_doc_taxes_parents($sale);
			$standing = array();
			$cancelled = false;

			while ($parents[1]['remaining_qty'] > 0) {
				$back = erp_return_build($parents, array(1 => mt_rand(1, (int) $parents[1]['remaining_qty'])));
				$line = $back['lines'][0];
				$earlier = $standing ? array_merge(...array_column($standing, 'parts')) : array();
				$parts = erp_return_line_taxes($sale['taxes'][0] ?? array(), $earlier, $line['tax_total'], $sale['step']);

				if (array_sum(array_column($parts, 'amount')) !== $line['tax_total']) {
					pg_assert_same($line['tax_total'], array_sum(array_column($parts, 'amount')), $currency . ' run ' . $run);

					return;
				}

				$standing[] = array('line' => $line, 'parts' => $parts);

				if (!$cancelled && (count($standing) === 2)) {
					array_shift($standing);
					$cancelled = true;
				}

				foreach (array('returned_qty' => 'quantity', 'returned_line_total' => 'line_total', 'returned_discount' => 'discount_amount', 'returned_tax' => 'tax_total') as $to => $from) {
					$parents[1][$to] = array_sum(array_column(array_column($standing, 'line'), $from));
				}

				$parents[1]['remaining_qty'] = $quantity - $parents[1]['returned_qty'];
			}

			$left = erp_tax_parts_less($sale['taxes'][0] ?? array(), array_merge(...array_column($standing, 'parts')));

			if (array_filter(array_column($left, 'amount'))) {
				pg_assert_same(array(), $left, $currency . ' run ' . $run . ': something of a name is left');

				return;
			}
		}
	}

	pg_assert_true(true);
}

function test_a_document_sold_without_names_is_returned_without()
{
	pg_assert_same(array(), erp_return_line_taxes(array(), array(), 500));
}

function test_the_template_prints_a_row_a_name_and_an_older_one_its_one_row()
{
	$data = function (array $taxes, $one) {
		return array('label' => array('vat_total' => 'Tax'), 'totals' => array('taxes' => $taxes, 'has_one_tax' => $one, 'tax_total' => '14.78', 'subtotal' => '1'));
	};
	$two = array(array('tax_label' => 'GST 5%', 'tax_amount' => '4.93'), array('tax_label' => '<QST> 9.975%', 'tax_amount' => '9.85'));
	$rows = function ($template, $data) {
		preg_match_all('~<tr><td>([^<]*)</td><td class="v">([^<]*)</td></tr>~', erp_template_render($template, $data), $found);

		return array_values(array_filter(array_map(null, $found[1], $found[2]), function ($row) { return in_array($row[1], array('4.93', '9.85', '14.78'), true); }));
	};
	$template = erp_invoice_default_template();

	pg_assert_same(array(array('GST 5%', '4.93'), array('&lt;QST&gt; 9.975%', '9.85'), array('Tax', '14.78')), $rows($template, $data($two, false)));
	pg_assert_same(array(array('HST 13%', '14.78')), $rows($template, $data(array(array('tax_label' => 'HST 13%', 'tax_amount' => '14.78')), true)));
	pg_assert_same(array(array('Tax', '14.78')), $rows($template, $data(array(), false)), 'no names');
	pg_assert_same(array(array('Tax', '14.78')), $rows($template, array('label' => array('vat_total' => 'Tax'), 'totals' => array('tax_total' => '14.78'))), 'data that knows no names');
	pg_assert_same(array(array('Tax', '14.78')), $rows('<tr><td>{{label.vat_total}}</td><td class="v">{{totals.tax_total}}</td></tr>', $data($two, false)), 'a template of the shop');
}

// One module holds the table, and nothing that builds what leaves for an
// accounting service or an e-document asks it.
function test_only_the_module_reads_the_table()
{
	$files = array();
	$asking = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'includes/migrations/') === 0)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (strpos($source, 'erp_invoice_tax_parts') !== false) {
			$files[] = $path;
		}

		if ((strpos($source, 'erp_document_tax') !== false) && (preg_match('~/edoc/|parasut|accounting_sync~', $path) === 1)) {
			$asking[] = $path;
		}
	}

	pg_assert_same(array('includes/erp/document_taxes.php'), $files);
	pg_assert_same(array(), $asking);
}

function test_the_writers_keep_the_parts_in_their_transaction()
{
	foreach (array('order_bridge' => '$posted = erp_account_post(array(', 'returns' => '$posted = erp_account_post(array(') as $file => $after) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php');
		$saved = strpos($source, 'erp_document_tax_parts_save(');
		pg_assert_true(($saved !== false) && ($saved < strpos($source, $after, $saved)), $file);
	}

	$manual = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
	pg_assert_same(substr_count($manual, 'DELETE FROM erp_invoice_items'), preg_match_all('/DELETE FROM erp_invoice_items[^;{]*erp_document_tax_parts_delete\(\$invoice_id\)/', $manual));
}
