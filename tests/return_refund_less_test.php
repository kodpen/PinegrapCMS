<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The return invoice screen warns when the refund was smaller than the goods.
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

function test_return_refund_less_names_the_three_amounts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
	$money = function ($cents) {
		return '<' . $cents . '>';
	};
	$text = pg_return_refund_less_text(21650, 43300, $money);

	pg_assert_contains('<21650>', $text, 'what was refunded');
	pg_assert_contains('<43300>', $text, 'what the goods are worth');
	pg_assert_same('', pg_return_refund_less_text(43300, 43300, $money), 'the whole amount');
	pg_assert_same('', pg_return_refund_less_text(45000, 43300, $money), 'shipping given back too');
	pg_assert_same('', pg_return_refund_less_text(0, 43300, $money), 'the money went back from the order screen');

	$text = pg_return_refund_less_text(10000, 43300, $money);
	pg_assert_contains('<33300>', $text, 'what the store would owe');
}

// The words stand on the return invoice screen, where the quantities are.
function test_return_refund_less_is_said_on_the_return_invoice()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_same(1, preg_match("/new liveform\('add_erp_return'\);.*?go\(/s", $source, $hand_off), 'the hand-off');
	pg_assert_contains('pg_return_refund_less_text(', $hand_off[0]);
	pg_assert_contains('pg_return_refund_less_worth((array) $refund_asked)', $hand_off[0], 'what the return invoice credits');
	pg_assert_contains("in_array(0, \$erp['quantities'], true)", $hand_off[0], 'the lines of kept parts are handed over with 0');
}

// A part of a set that came back later has no quantity box on that screen.
function test_return_refund_less_asks_for_no_lower_quantity_of_parts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
	$money = function ($cents) {
		return '<' . $cents . '>';
	};

	pg_assert_contains('0.5', pg_return_refund_less_text(500, 1155, $money));
	$text = pg_return_refund_less_text(500, 1155, $money, true);
	pg_assert_same(false, strpos($text, '0.5'), 'nothing to lower');
	pg_assert_contains('<655>', $text);
	pg_assert_same('', pg_return_refund_less_text(1155, 1155, $money, true));
}

// 47.99 of goods, 35.98 paid by card and the rest by a gift card: the payment
// service gave back all it can, and 12.01 is still owed.
function test_return_refund_less_counts_what_a_gift_card_paid()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

	pg_assert_same(4799, pg_return_refund_less_worth(array('rest' => 4799, 'remaining' => 3598, 'suggested' => 3598, 'credit_remaining' => 9598)));
	pg_assert_same(3598, pg_return_refund_less_worth(array('rest' => 4799, 'remaining' => 3598, 'suggested' => 3598, 'credit_remaining' => 3598)), 'no more than the order holds');
	pg_assert_same(0, pg_return_refund_less_worth(array()));
}

// What is left to give after a refund for less: cents the rounding of pieces
// leaves are none, and no door gives more than the rest.
function test_return_rest_is_counted_and_held()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

	pg_assert_same(array(2165, 0, 3, 0, 300), array(pg_return_rest_counted(2165, 1), pg_return_rest_counted(2, 1), pg_return_rest_counted(3, 1),
		pg_return_rest_counted(200, 1, 100), pg_return_rest_counted(300, 1, 100)));

	$plan = array('order' => array('charged_currency' => ''), 'exchanged' => 0, 'given' => 2165, 'rest' => 2165, 'credit_remaining' => 7165, 'second' => true);
	pg_assert_same('', pg_return_rest_refusal($plan, 2165));
	pg_assert_true(pg_return_rest_refusal($plan, 2166) !== '');
	pg_assert_true(pg_return_rest_refusal($plan, 0) !== '', 'nothing is no second refund');
	pg_assert_same('', pg_return_rest_refusal(array('second' => false, 'given' => 0) + $plan, 9000), 'a first refund may hold the shipping too');
	pg_assert_same('', pg_return_rest_refusal(array(), 9000));
}

// The refund of a whole order gives the shipping back too, as the card says:
// the return invoice opens with that line as well, never with half of it.
function test_return_refund_more_takes_the_charges_it_covered()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

	$line = function ($id, $product_id, $quantity, $price, $tax, $left) {
		return array('id' => $id, 'line_no' => $id, 'product_id' => $product_id, 'description' => 'Line ' . $id, 'quantity' => $quantity, 'unit_code' => 'C62',
			'unit_price' => $price, 'discount_rate' => 0, 'discount_amount' => 0, 'tax_rate' => ($tax > 0) ? '8.250' : '0.000', 'tax_total' => $tax, 'tax2_rate' => 0,
			'tax2_amount' => 0, 'vat_exemption_code' => '', 'withholding_rate' => 0, 'withholding_code' => '', 'withholding_amount' => 0, 'line_total' => $price * $quantity,
			'gtip' => '', 'returned_qty' => $quantity - $left, 'returned_line_total' => $price * ($quantity - $left), 'returned_discount' => 0,
			'returned_tax' => ($left > 0) ? 0 : $tax, 'returned_withholding' => 0, 'returned_tax2' => 0, 'remaining_qty' => $left, 'money_step' => 1);
	};
	$source = function ($shipping_left, $surcharge_left = 0) use ($line) {
		return array('source' => 'invoice', 'invoice_id' => 1, 'step' => 1, 'left_out' => array(), 'lines' => array(
			$line(1, 7, 2, 1900, 314, 2), $line(2, 6, 1, 4900, 404, 1), $line(3, 0, 1, 1200, 0, $shipping_left), $line(4, 0, 1, 250, 0, $surcharge_left)));
	};
	$goods = array(1 => 2, 2 => 1);

	pg_assert_same($goods + array(3 => 1.0), pg_return_refund_more_quantities($source(1), $goods, 10618), 'the shipping was given back too');
	pg_assert_same($goods, pg_return_refund_more_quantities($source(1), $goods, 9418), 'the goods alone');
	pg_assert_same($goods, pg_return_refund_more_quantities($source(1), $goods, 10018), 'a part of it is no whole line');
	pg_assert_same($goods, pg_return_refund_more_quantities($source(0), $goods, 10618), 'it stands on an earlier return invoice');
	pg_assert_same($goods + array(4 => 1.0), pg_return_refund_more_quantities($source(1, 1), $goods, 9668), 'the surcharge alone');
	pg_assert_same($goods + array(3 => 1.0, 4 => 1.0), pg_return_refund_more_quantities($source(1, 1), $goods, 10868), 'both charges');
	pg_assert_same($goods, pg_return_refund_more_quantities(array('source' => 'order') + $source(1), $goods, 10618), 'an order without an invoice');
	pg_assert_same($goods, pg_return_refund_more_quantities(null, $goods, 10618));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php');
	pg_assert_contains('pg_return_refund_more_quantities(erp_order_refund_lines(', $screen, 'asked when the refund goes on to the return invoice');
}
