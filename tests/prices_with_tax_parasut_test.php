<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose prices hold their tax (orders.prices_include_tax)
 * on its way to Paraşüt: a rate whose total no amount reaches with Paraşüt's
 * VAT goes the kurus lower that one does, the ERP's invoice and what a return
 * gives back stay what was paid; and for the affiliate's commission of such
 * an order, which is that of the same sale without the mark.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');

if (!defined('PARASUT_DEFAULT_PRODUCT_ID')) {
	define('PARASUT_DEFAULT_PRODUCT_ID', '9001');
}

// An order as the checkout places it, its lines given as price, pieces, rate.
function prices_with_tax_parasut_test_order($rows, $include = 1, $discount = 0, $charges = array())
{
	$lines = array();
	$items = array();

	foreach ($rows as $index => $row) {
		$lines[$index] = array('amount' => $row[0] * $row[1], 'rate' => $row[2], 'tax' => 0);
	}

	foreach (pg_order_line_taxes($lines, 1, $include) as $index => $tax) {
		$lines[$index]['tax'] = $tax;
		$items[] = array(
			'id' => 0, 'product_id' => 0, 'product_name' => 'Item ' . $index, 'short_description' => '', 'quantity' => $rows[$index][1], 'price' => $rows[$index][0],
			'tax_total' => $tax, 'tax_rate' => $rows[$index][2], 'product_tax_rate' => null, 'recurring_payment_period' => '', 'recurring_start_date' => '', 'product_start' => 0,
		);
	}

	$subtotal = array_sum(array_column($lines, 'amount'));
	$tax = ($discount > 0) ? pg_order_charged_tax($lines, $discount, 1, $include) : array_sum(array_column($lines, 'tax'));
	$charges = pg_order_charges_reachable($lines, $discount, $charges + array('shipping' => 0, 'surcharge' => 0), 1, $include);

	return array(array(
		'id' => 0, 'order_date' => mktime(12, 0, 0, 12, 25, 2026), 'subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax,
		'shipping' => $charges['shipping'], 'surcharge' => $charges['surcharge'], 'installment_charges' => 0, 'gift_card_discount' => 0,
		'total' => $subtotal - $discount + pg_order_tax_added($include, $tax) + $charges['shipping'] + $charges['surcharge'], 'prices_include_tax' => $include,
	), $items);
}

// What Paraşüt makes of the lines: each line's amount less its discount, the
// VAT of a rate on their sum, half up to the kurus.
function prices_with_tax_parasut_test_total($lines, $currency = 'TRY')
{
	$payload = erp_edoc_parasut_invoice_payload(array(
		'order_id' => 7, 'order_number' => '1180', 'order_date' => '2026-12-25', 'full_number' => '', 'issue_date' => '2026-12-25', 'due_date' => '2026-12-25',
		'currency' => $currency, 'exchange_rate' => ($currency === 'TRY') ? 0 : 41.5, 'notes' => '', 'stock_taken' => array(),
	), $lines, '55');
	pg_assert_false(isset($payload['error']), (string) ($payload['error'] ?? ''));
	$bases = array();

	foreach ($payload['data']['relationships']['details']['data'] as $detail) {
		$sent = $detail['attributes'];
		pg_assert_true(($sent['unit_price'] >= 0) && ($sent['discount_value'] >= 0), 'nothing below zero is sent');
		$rate = number_format((float) $sent['vat_rate'], 3, '.', '');
		$bases[$rate] = ($bases[$rate] ?? 0) + (int) round($sent['quantity'] * $sent['unit_price'] * 100) - (int) round($sent['discount_value'] * 100);
	}

	$total = 0;

	foreach ($bases as $rate => $base) {
		$total += $base + erp_apply_rate($base, (float) $rate);
	}

	return $total;
}

// 57.93 at 20% goes as 57.92; what the customer was charged stays on the
// totals, which name the kurus. Without the mark nothing is lowered.
function test_prices_with_tax_parasut_a_plain_order_goes_a_kurus_lower()
{
	foreach (array(
		'one line'                   => array(array(array(5793, 1, 20)), 1),
		'a gift line first'          => array(array(array(0, 1, 20), array(5793, 1, 20)), 1),
		'several pieces'             => array(array(array(1931, 3, 20)), 1),
		'three hundredths'           => array(array(array(1, 1, 20), array(1, 1, 20), array(1, 1, 20)), 1),
		'five hundredths at 10%'     => array(array(array(5, 1, 10)), 1),
		'two rates out of reach'     => array(array(array(5793, 1, 20), array(1105, 1, 10)), 2),
		'one of two rates'           => array(array(array(5793, 1, 20), array(1100, 1, 10)), 1),
		'a rate of nothing beside'   => array(array(array(5793, 1, 20), array(9999, 1, 0)), 1),
		'one hundredth'              => array(array(array(1, 1, 20)), 0),
		'a total that is reached'    => array(array(array(5792, 1, 20)), 0),
	) as $name => $case) {
		list($order, $items) = prices_with_tax_parasut_test_order($case[0]);
		$built = parasut_order_invoice_lines($order, $items, true, false);

		pg_assert_same($order['total'], $built['totals']['grand_total'], $name . ': the ERP\'s figure is the payment');
		pg_assert_same($order['total'], $built['expected'], $name);
		pg_assert_same($case[1], $built['totals']['rates_left'], $name . ': named');
		pg_assert_same(0, $built['totals']['charges_left'], $name . ': no charge was lowered');
		pg_assert_same($order['total'] - $case[1], $built['document'], $name);
		pg_assert_same('', parasut_order_invoice_refusal($built['lines'], 'TRY', '9001'), $name);
		pg_assert_same($built['document'], prices_with_tax_parasut_test_total($built['lines']), $name . ': Paraşüt\'s total');
		pg_assert_same($built['document'], prices_with_tax_parasut_test_total($built['lines'], 'EUR'), $name . ': in euro');
	}
}

// The kurus comes off the largest line of the rate, and the lines handed in
// are not touched, so a second send starts from the same figures.
function test_prices_with_tax_parasut_takes_it_off_the_largest_line()
{
	$lines = array(
		array('description' => 'a', 'quantity' => 1, 'unit_price' => 1000, 'line_total' => 1000, 'discount_amount' => 0, 'tax_rate' => '20.000', 'tax_total' => 200),
		array('description' => 'b', 'quantity' => 1, 'unit_price' => 3827, 'line_total' => 3827, 'discount_amount' => 0, 'tax_rate' => '20.000', 'tax_total' => 766),
		array('description' => 'c', 'quantity' => 1, 'unit_price' => 9000, 'line_total' => 9000, 'discount_amount' => 0, 'tax_rate' => '10.000', 'tax_total' => 900),
	);
	$before = $lines;
	$lowered = erp_edoc_parasut_lowered_lines($lines);

	pg_assert_same($before, $lines);
	pg_assert_same(1, $lowered['left']);
	pg_assert_same(array(0, 1, 0), array_column($lowered['lines'], 'discount_amount'));
	pg_assert_same($lowered, erp_edoc_parasut_lowered_lines($lines), 'the same again');
	pg_assert_same(0, erp_edoc_parasut_lowered_lines($lowered['lines'])['left'], 'and once only');
	pg_assert_same(array('lines' => array(), 'left' => 0), erp_edoc_parasut_lowered_lines(array()));
}

// A shop without the mark: an order's lines, its refusal and its figures are
// as they were.
function test_prices_with_tax_parasut_leaves_an_order_without_the_mark()
{
	mt_srand(20261225);

	for ($run = 0; $run < 300; $run++) {
		$rows = array();

		for ($count = mt_rand(1, 4); $count > 0; $count--) {
			$rows[] = array(mt_rand(1, 20000), mt_rand(1, 3), array(0, 1, 10, 20)[mt_rand(0, 3)]);
		}

		list($order, $items) = prices_with_tax_parasut_test_order($rows, 0, 0, array('shipping' => mt_rand(0, 3000)));
		$built = parasut_order_invoice_lines($order, $items, true, false);

		pg_assert_same(erp_order_lines($order, $items, true, true)['lines'], $built['lines'], 'run ' . $run);
		pg_assert_same(array(0, $order['total'], $order['total']), array($built['totals']['rates_left'], $built['document'], $built['expected']), 'run ' . $run);
	}

	// Figures of an order no rule settled: still refused.
	$line = array('description' => 'a', 'quantity' => 1, 'unit_price' => 4827, 'line_total' => 4827, 'discount_amount' => 0, 'tax_rate' => 20, 'tax_total' => 966);
	pg_assert_same(array('rate' => 20.0, 'total' => 5793, 'below' => 5792, 'above' => 5794), erp_edoc_parasut_vat_shift(array($line))['refusal']);
}

// The total Paraşüt answers is held to the lowered figure, and only to it.
function test_prices_with_tax_parasut_total_check()
{
	pg_assert_true(erp_edoc_parasut_total_check(array('net_total' => '57.92'), array('grand_total' => 5793, 'parasut_left' => 1))['ok']);
	pg_assert_false(erp_edoc_parasut_total_check(array('net_total' => '57.93'), array('grand_total' => 5793, 'parasut_left' => 1))['ok']);
	pg_assert_false(erp_edoc_parasut_total_check(array('net_total' => '57.92'), array('grand_total' => 5793))['ok'], 'any other invoice');
	pg_assert_same('', erp_edoc_parasut_left_text(5793, 0, 'TRY'));

	// The send lowers before it reads a legacy record, refuses or builds, and
	// the status question holds the record to the same figure.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');
	$send = substr($source, strpos($source, 'function erp_edoc_parasut_send_invoice('));
	$lowered = strpos($send, 'erp_edoc_parasut_lowered_lines(');
	pg_assert_true(($lowered !== false) && ($lowered < strpos($send, 'erp_edoc_parasut_legacy_invoice_check(')) && ($lowered < strpos($send, 'erp_edoc_parasut_total_refusal(')));
	$poll = substr($source, strpos($source, "\$document_reference = (array) (\$data['relationships']['active_e_document']"));
	pg_assert_true(strpos($poll, 'erp_edoc_parasut_invoice_left(') < strpos($poll, 'erp_edoc_parasut_total_check('));
}

// A return of the whole order, at once or piece by piece, gives back what was
// paid: it is built from the ERP's lines, which hold the payment.
function test_prices_with_tax_parasut_a_full_return_gives_back_what_was_paid()
{
	list($order, $items) = prices_with_tax_parasut_test_order(array(array(1931, 3, 20), array(1105, 1, 10)));
	$built = erp_order_lines($order, $items, true, true);
	$back = array_fill(0, count($built['lines']), array(0, 0, 0, 0));
	$left = function () use ($built, &$back) {
		$out = array();

		foreach ($built['lines'] as $index => $line) {
			$out[] = array('id' => $index + 1, 'returned_qty' => $back[$index][0], 'remaining_qty' => $line['quantity'] - $back[$index][0],
				'returned_line_total' => $back[$index][1], 'returned_discount' => $back[$index][2], 'returned_tax' => $back[$index][3], 'money_step' => 1) + $line;
		}

		return $out;
	};

	pg_assert_same(6898, $built['totals']['grand_total']);
	pg_assert_same(2, erp_edoc_parasut_lowered_lines($built['lines'])['left'], 'at Paraşüt 0.02 less');
	pg_assert_same(6898, erp_return_build($left(), array(1 => 3, 2 => 1))['totals']['grand_total'], 'all at once');

	foreach (array(1 => 1931, 2 => 1105) as $id => $price) {
		for ($count = $built['lines'][$id - 1]['quantity']; $count > 0; $count--) {
			$piece = erp_return_build($left(), array($id => 1));
			pg_assert_same($price, $piece['totals']['grand_total'], 'a piece gives back its price');
			$line = $piece['lines'][0];
			$back[$id - 1] = array($back[$id - 1][0] + 1, $back[$id - 1][1] + $line['line_total'], $back[$id - 1][2] + $line['discount_amount'], $back[$id - 1][3] + $line['tax_total']);
		}
	}
}

// One sale priced without its tax and with it: the same commission, with an
// order discount, a gift card, a limit of a product and a donation.
function test_prices_with_tax_commission_is_that_of_the_same_sale()
{
	$lines = function ($include) {
		$out = array();

		// net price, pieces, rate, limit, commissionable, donation
		foreach (array(array(10000, 2, 20, 0, 1), array(5000, 1, 10, 5, 1), array(3000, 1, 0, 0, 1), array(9000, 1, 20, 0, 0), array(2000, 1, 0, 0, 1, true)) as $row) {
			$tax = intdiv($row[0] * $row[1] * $row[2], 100);
			$out[] = array('commissionable' => (string) $row[4], 'commission_rate_limit' => (string) $row[3], 'quantity' => (string) $row[1],
				'price' => (string) ($row[0] + ($include ? intdiv($row[0] * $row[2], 100) : 0)), 'tax_total' => (string) $tax, 'donation' => !empty($row[5]));
		}

		return $out;
	};
	$subtotal = function ($lines) {
		return array_sum(array_map(function ($line) {
			return $line['price'] * $line['quantity'];
		}, $lines));
	};

	pg_assert_same(2750.0, pg_order_commission($lines(0), 10, 0, 39000, 0, 45300));
	pg_assert_same(2750.0, pg_order_commission($lines(1), 10, 0, $subtotal($lines(1)), 0, 45300, 1), 'the tax earns nothing');
	pg_assert_same(3175.0, pg_order_commission($lines(1), 10, 0, $subtotal($lines(1)), 0, 45300), 'an order without the mark is read as it was');
	pg_assert_same(1375.0, pg_order_commission($lines(1), 10, 0, $subtotal($lines(1)), 22650, 22650, 1), 'half paid by gift card');

	// A tenth off all but the donation, under either rule.
	pg_assert_same(2495.0, pg_order_commission($lines(0), 10, 3700, 39000, 0, 41000));
	pg_assert_same(2495.0, pg_order_commission($lines(1), 10, ($subtotal($lines(1)) - 2000) / 10, $subtotal($lines(1)), 0, 41000, 1));

	// The amount a recurring commission profile is made of.
	pg_assert_same(20000, pg_order_commission_amount($lines(1)[0], 1));
	pg_assert_same(24000, pg_order_commission_amount($lines(1)[0], 0));
	pg_assert_same(3000, pg_order_commission_amount(array('quantity' => '1', 'price' => '3000'), 1), 'a line that names no tax');
}

// Every door hands the order's own mark over.
function test_prices_with_tax_commission_follows_the_order_s_mark()
{
	$completion = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_contains("(int) \$order['total'] - (int) \$order['surcharge'], pg_order_include_tax(\$order_id))", $completion, 'a payment that completes the order');
	pg_assert_contains('pg_order_commission_base(pg_order_commission_amount($product, $include) *', $completion, 'a recurring profile');
	pg_assert_contains('$gift_card_discount, $total_without_surcharge, $include_tax);', pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php'), 'the checkout');
	pg_assert_contains('order_items.tax_total,', pg_order_lines_sql(), 'the lines are read with their tax');
}
