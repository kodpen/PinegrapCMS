<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the named taxes as a page, a paper and a file print them: one line
 * a name with its rate, always coming to the tax they stand for, with a
 * discount, prices that hold their tax, an exempt line, goods of a zone
 * without names and a currency without cents; an order without names prints
 * its one line as before; a name typed by staff is escaped everywhere.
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

foreach (array('tax_inside', 'ecommerce', 'order_currency', 'tax_parts', 'tax_parts_order', 'tax_parts_lines', 'order_export') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

// The answers of the steps that print lines, each held against its tax.
function tax_parts_lines_run(array $case)
{
	$printed = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_parts_doors_run.php') . ' ' . escapeshellarg(json_encode($case + array('names' => array(1 => array('GST' => 5, 'QST' => 9.975))))) . ' 2>&1');
	$steps = json_decode($printed, true);
	pg_assert_true(is_array($steps), 'the run answers: ' . substr($printed, 0, 600));
	$answers = array();

	foreach ((array) $steps as $number => $step) {
		$answer = $step['answer'];

		if (isset($answer['lines'])) {
			if ($answer['lines']) {
				pg_assert_same($answer['tax'], array_sum(array_column($answer['lines'], 'amount')), 'step ' . $number . ': the lines come to the tax');
			}

			$answer = array($answer['tax'], array_map(function ($line) {
				return array($line['name'], $line['rate'], $line['amount']);
			}, $answer['lines']), 'queries' => $step['queries']);
		}

		$answers[] = $answer;
	}

	return $answers;
}

function tax_parts_lines_money($cents)
{
	return '$' . number_format($cents / 100, 2);
}

function test_tax_lines_of_a_cart_a_checkout_and_the_order_are_the_same()
{
	$answers = tax_parts_lines_run(array('lines' => array(1 => array(1, 1999, 2), 2 => array(1, 333)), 'steps' => array(
		array('cart', 500), array('checkout'), array('cart', 500), array('lines', 500), array('placed', array('discount' => 500, 'shipping' => 999)), array('lines'))));

	// 38.31 after the discount: 5.74 of tax.
	$expected = array(574, array(array('GST', '5.000', 192), array('QST', '9.975', 382)));

	foreach (array(0, 2, 3, 5) as $step) {
		pg_assert_same($expected, array($answers[$step][0], $answers[$step][1]), 'step ' . $step);
	}

	pg_assert_same(3, $answers[5]['queries'], 'a named order reads its names, its row and its lines');
}

function test_tax_lines_without_names_cost_one_query_and_print_nothing()
{
	$answers = tax_parts_lines_run(array('names' => array(), 'lines' => array(1 => array(1, 1999)), 'steps' => array(
		array('cart'), array('checkout'), array('lines', 0), array('placed', array()), array('lines'), array('list'))));

	foreach (array(0, 2, 4) as $step) {
		pg_assert_same(array(299, array(), 'queries' => 1), $answers[$step], 'step ' . $step);
	}

	pg_assert_same(null, $answers[5]);
}

function test_tax_lines_keep_the_names_of_the_day()
{
	$answers = tax_parts_lines_run(array('lines' => array(1 => array(1, 10000)), 'steps' => array(
		array('checkout'), array('placed', array()), array('sql', "UPDATE tax_zone_taxes SET name = 'TPS', rate = '7.000'"), array('lines'),
		array('sql', "UPDATE orders SET status = 'cancelled', refunded_amount = total, refund_status = 'refunded'"), array('lines'))));

	pg_assert_same(array(array('GST', '5.000'), array('QST', '9.975')), array_map(function ($line) {
		return array($line[0], $line[1]);
	}, $answers[3][1]), 'the names and rates of the sale');
	pg_assert_same($answers[3], $answers[5], 'a refund changes nothing of what was charged');
}

function test_tax_lines_prices_with_tax_yen_and_exempt()
{
	$inside = tax_parts_lines_run(array('include' => 1, 'lines' => array(1 => array(1, 1999, 2)), 'steps' => array(array('checkout'), array('placed', array('discount' => 300)), array('lines'))));
	pg_assert_same(482, $inside[2][0], 'the tax inside what is paid');
	pg_assert_same(2, count($inside[2][1]));

	$yen = tax_parts_lines_run(array('step' => 100, 'currency' => 'JPY', 'names' => array(1 => array('National' => 7.8, 'Local' => 2.2)), 'lines' => array(1 => array(1, 33300), 2 => array(1, 12300)),
		'steps' => array(array('checkout'), array('placed', array('discount' => 1100)), array('lines'))));

	foreach ($yen[2][1] as $line) {
		pg_assert_same(0, $line[2] % 100, 'whole yen');
	}

	$exempt = tax_parts_lines_run(array('exempt' => 1, 'lines' => array(1 => array(1, 1999)), 'steps' => array(array('checkout'), array('placed', array()), array('lines'))));
	pg_assert_same(array(0, array(), 'queries' => 0), $exempt[2], 'an order without tax names none');

	$partly = tax_parts_lines_run(array('exempt' => 1, 'certificates' => array(array('CA', 'ON')), 'ship_tos' => array(8 => array('CA', 'QC'), 9 => array('CA', 'ON')),
		'lines' => array(1 => array(1, 1999, 1, 8), 2 => array(1, 1999, 1, 9)), 'steps' => array(array('checkout'), array('placed', array()), array('lines'))));
	pg_assert_same(array(299, array('GST', 'QST')), array($partly[2][0], array_column($partly[2][1], 0)), 'the taxed line alone');
}

function test_tax_lines_goods_without_names_stand_last()
{
	$answers = tax_parts_lines_run(array('ship_tos' => array(8 => array('CA', 'ON'), 9 => array('CA', 'QC')), 'lines' => array(1 => array(1, 1000, 1, 8), 2 => array(1, 1000, 1, 9), 3 => array(2, 1000, 1, 9)),
		'steps' => array(array('checkout'), array('placed', array('discount' => 100)), array('lines'), array('list'))));

	pg_assert_same(array('GST', 'QST', 'GST', 'QST', ''), array_column($answers[2][1], 0), 'a product with a rate of its own has lines of its own');
	pg_assert_same('13.000', $answers[2][1][4][1]);

	$list = $answers[3];
	pg_assert_same($answers[2][0], array_sum(array_column($list['order'], 'amount')));
	pg_assert_same(array(2, 3), array_keys($list['sold']), 'lines with names alone');
	pg_assert_same(150, array_sum(array_column($list['sold'][2], 'amount')), 'as sold');
	pg_assert_true(array_sum(array_column($list['charged'][2], 'amount')) < 150, 'after the discount');
}

function test_tax_lines_sum_always_comes_to_the_tax()
{
	mt_srand(7);

	for ($i = 0; $i < 300; $i++) {
		$step = ($i % 3) ? 1 : 100;
		$lines = array();

		for ($n = mt_rand(1, 6); $n > 0; $n--) {
			$tax = mt_rand(0, 900) * $step;
			$lines[] = array('tax' => $tax, 'rate' => 14.975, 'parts' => ($n % 4) ? pg_tax_parts_split($tax, array(array('name' => 'GST', 'rate' => 5), array('name' => 'QST', 'rate' => 9.975)), null, $step) : array());
		}

		$tax = max(0, array_sum(array_column($lines, 'tax')) + mt_rand(-2, 2) * $step);
		$sum = pg_tax_lines_sum($lines, $tax, $step);
		pg_assert_true(!$sum || (array_sum(array_column($sum, 'amount')) === $tax), 'order ' . $i);
	}

	pg_assert_same(array(), pg_tax_lines_sum(array(array('tax' => 500, 'rate' => 20, 'parts' => array())), 500), 'no names');
}

function test_tax_lines_as_rows_and_under_an_amount()
{
	$gst = array('name' => 'GST', 'rate' => '5.000', 'amount' => 500);
	$qst = array('name' => 'QST', 'rate' => '9.975', 'amount' => 998);

	pg_assert_same(array(array('label' => 'Tax', 'label_html' => 'Tax', 'amount' => '$14.98')), pg_tax_rows(array(), 'Tax', '$14.98', 'tax_parts_lines_money'), 'no names: the one line');
	pg_assert_same('$14.98', pg_tax_lines_html(array(), '$14.98', 'tax_parts_lines_money'));

	$rows = pg_tax_rows(array($gst, $qst), 'Tax', '$14.98', 'tax_parts_lines_money');
	pg_assert_same(array('GST 5%', 'QST 9.975%', 'Tax'), array_column($rows, 'label'), 'the total stays under two names');
	pg_assert_same(array('$5.00', '$9.98', '$14.98'), array_column($rows, 'amount'));
	pg_assert_same(array(array('GST 5%', '$5.00 included')), array_map(function ($row) {
		return array($row['label'], $row['amount']);
	}, pg_tax_rows(array($gst), 'Tax', '$5.00 included', 'tax_parts_lines_money')), 'one name stands in place of the total');

	$html = pg_tax_lines_html(array($gst, $qst), '$14.98', 'tax_parts_lines_money');
	pg_assert_true(strpos($html, '$14.98') < strpos($html, 'GST 5%'));
	pg_assert_contains('$9.98', $html);
	pg_assert_same(1, substr_count(pg_tax_lines_html(array($gst), '$5.00', 'tax_parts_lines_money'), '$5.00'), 'one name repeats no amount');
}

function test_tax_lines_escape_a_typed_name()
{
	$line = array('name' => '<img src=x onerror=alert(1)>"', 'rate' => '5.000', 'amount' => 500);
	$html = pg_tax_lines_html(array($line, $line), '$10.00', 'tax_parts_lines_money') . implode('', array_column(pg_tax_rows(array($line, $line), 'Tax', '$10.00', 'tax_parts_lines_money'), 'label_html'));
	pg_assert_same(false, strpos($html, '<img'));
	pg_assert_contains('&lt;img', $html);

	foreach (array('=1+1', '+1', '-1', '@SUM(A1)') as $name) {
		$cell = csv_cell(pg_tax_lines_text(array(array('name' => $name) + $line)));
		pg_assert_same("'", $cell[0], $name . ' is no formula');
	}

	pg_assert_same('GST 5%: 5.00; Other tax: 0.10', pg_tax_lines_text(array(array('name' => 'GST') + $line, array('name' => '', 'rate' => '', 'amount' => 10))));
}

function test_tax_lines_in_the_export()
{
	pg_assert_same(array(), pg_order_export_tax_cell(false, array()), 'a file without names keeps its columns');
	pg_assert_same(array(''), pg_order_export_tax_cell(true, array()), 'an order without names beside one with them');
	pg_assert_same(array('GST 5%: 5.00'), pg_order_export_tax_cell(true, array(array('name' => 'GST', 'rate' => '5.000', 'amount' => 500))));
	pg_assert_same(false, pg_order_export_tax_named(array()));
}

function test_tax_lines_in_the_api()
{
	// null, not "Other tax": that is a word for a reader and changes with the language.
	pg_assert_same(array(array('name' => 'GST', 'rate' => 5.0, 'amount' => 500), array('name' => null, 'rate' => null, 'amount' => 10)),
		api_order_tax_lines_present(array(array('name' => 'GST', 'rate' => '5.000', 'amount' => 500), array('name' => '', 'rate' => '', 'amount' => 10))));
	$schema = api_order_schema();
	pg_assert_same(array(array('name' => 'string?', 'rate' => 'number?', 'amount' => 'integer')), $schema['tax_lines']);
	pg_assert_same($schema['tax_lines'], $schema['items'][0]['tax_lines']);
}

// One function says "Other tax", in the language of whoever reads.
function test_tax_lines_word_of_a_part_without_a_name()
{
	pg_assert_same(array('Other tax', 'QST'), array(pg_tax_part_name(''), pg_tax_part_name('QST')));

	$written = array();

	foreach (array('*.php', 'includes/*.php', 'includes/fn/*.php', 'includes/api/*.php', 'includes/api/*/*.php', 'includes/erp/*.php', 'includes/erp/*/*.php') as $files) {
		foreach (glob(PG_FUNCTIONS_DIR . '/' . $files) as $file) {
			if (strpos((string) file_get_contents($file), "'Other tax'") !== false) {
				$written[] = basename($file);
			}
		}
	}

	pg_assert_same(array('tax_parts_lines.php'), $written);
}

// Every place that prints an order's tax asks for its names.
function test_tax_lines_on_every_paper()
{
	foreach (array('get_order_receipt.php' => 2, 'get_view_order_screen_content.php' => 2, 'get_order_receipt_in_plain_text.php' => 1, 'order_invoice_print.php' => 1, 'print_order.php' => 1, 'view_order.php' => 1,
		'includes/fn/widgets.php' => 1, 'get_order_preview.php' => 1, 'get_express_order.php' => 1, 'includes/fn/cart_tax_inside.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_order_tax_lines('), $file);
	}
}

function test_tax_parts_lines_settled_in_a_currency_without_decimals()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');

	$lines = array(
		1 => array('amount' => 10000, 'rate' => '10.000', 'tax' => 1000, 'donation' => false, 'parts' => array()),
		2 => array('amount' => 20000, 'rate' => '10.000', 'tax' => 2000, 'donation' => false, 'parts' => array()),
	);
	// 50 yen off 100 and 200: 17 and 33, as the order's invoice shares them.
	$settled = pg_order_tax_lines_settled(array('discount' => 5000, 'tax' => 2500, 'prices_include_tax' => 0), $lines, 100);

	pg_assert_same(array(1 => 8300, 2 => 16700), array_map(function ($line) { return $line['amount']; }, $settled));
	pg_assert_same(2500, array_sum(array_column($settled, 'tax')));

	$cents = pg_order_tax_lines_settled(array('discount' => 5000, 'tax' => 2500, 'prices_include_tax' => 0), $lines, 1);
	pg_assert_same(array(1 => 8333, 2 => 16667), array_map(function ($line) { return $line['amount']; }, $cents), 'a currency with cents is shared to the cent');
}
