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

// 93.30 paid, 65.00 of it paid back by hand: the payment service gives 28.30
// at most; a refund recorded as made another way is not held to that.
function test_return_first_refund_is_held_to_what_is_left_by_the_service()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

	$plan = array('order' => array('charged_currency' => ''), 'driver' => 'stripe', 'second' => false, 'exchanged' => 0, 'given' => 0, 'rest' => 4330,
		'remaining' => 9330, 'gift_card_owed' => 0, 'credit_remaining' => 9330, 'service_left' => 2830, 'paid_by_hand' => 6500);
	$record = 'If that payment is the record of this refund, do not refund through the payment service: record the refund as made another way.';

	pg_assert_same('', pg_return_rest_refusal($plan, 2830, 'driver'));
	$more = pg_return_rest_refusal($plan, 2831, 'driver');
	pg_assert_contains('$65.00 of this order was paid back by hand, so the payment service can give back at most $28.30.', $more);
	pg_assert_contains($record . ' If it was recorded by mistake, cancel that payment first.', $more);
	pg_assert_same('', pg_return_rest_refusal($plan, 4330, 'manual'), 'nothing goes out through the service');
	pg_assert_contains('nothing is left to give back through the payment service', pg_return_rest_refusal(array('service_left' => 0, 'paid_by_hand' => 9330) + $plan, 1, 'driver'));

	// The question names the sum under the ceiling too, and only then.
	pg_assert_same('$21.65 of this order was paid back by hand. ' . $record, pg_return_service_warning(array('service_left' => 7165, 'paid_by_hand' => 2165) + $plan));
	pg_assert_same(array('', '', ''), array(pg_return_service_warning(array('paid_by_hand' => 0) + $plan), pg_return_service_warning(array('driver' => '') + $plan), pg_return_service_warning(array())));
	$button = pg_return_refund_button_html(array('driver', 'manual'), 'driver', 'Look first.');
	pg_assert_contains('data-confirm-content="Look first. The refund will be made', $button);
	pg_assert_same(1, substr_count($button, '"question":"Look first. '), 'the other ways ask as ever');

	pg_assert_same(array(2830, 2830, 9330), array(pg_return_refund_plan_for($plan, 'driver')['remaining'], pg_return_refund_plan_for($plan, 'driver')['credit_remaining'], pg_return_refund_plan_for($plan, 'manual')['remaining']));
	pg_assert_true(pg_return_refund_completes_order(pg_return_refund_plan_for($plan, 'driver'), array('payment' => 2830, 'gift_card' => 0)), 'the last of the money');
}

// Store credit gives what is left and the gift card part, with a payment
// service or without one; no payment by hand can be its record.
function test_return_store_credit_is_held_to_what_is_left()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

	$plan = array('order' => array('charged_currency' => ''), 'driver' => '', 'second' => false, 'exchanged' => 0, 'given' => 0, 'rest' => 9330,
		'remaining' => 9330, 'gift_card_owed' => 0, 'credit_remaining' => 9330, 'service_left' => 9330, 'paid_by_hand' => null, 'credit_left' => 7165, 'credit_by_hand' => 2165);

	pg_assert_same('', pg_return_rest_refusal($plan, 7165, 'credit'));
	$more = pg_return_rest_refusal($plan, 7166, 'credit');
	pg_assert_contains('$21.65', $more);
	pg_assert_contains('At most $71.65 can be given as store credit. If it was recorded by mistake, cancel that payment first.', $more);
	pg_assert_same(false, strpos($more, 'record of this refund'), 'nothing is asked about the payment');
	pg_assert_same($more, pg_return_rest_refusal(array('driver' => 'stripe', 'service_left' => 7165, 'paid_by_hand' => 2165) + $plan, 7166, 'credit'), 'a payment service changes nothing');
	pg_assert_same('', pg_return_rest_refusal($plan, 9330, 'manual'), 'a refund made another way is only recorded');

	$all = array('credit_left' => 0, 'credit_by_hand' => 9330) + $plan;
	pg_assert_contains('Nothing is left to give as store credit.', pg_return_rest_refusal($all, 1, 'credit'));
	pg_assert_same('', pg_return_rest_refusal(array('gift_card_owed' => 1500) + $all, 1500, 'credit'), 'what a gift card paid goes back all the same');
	pg_assert_contains('At most $15.00', pg_return_rest_refusal(array('gift_card_owed' => 1500) + $all, 1501, 'credit'));
	pg_assert_same('', pg_return_rest_refusal(array('credit_left' => 9330, 'credit_by_hand' => 0) + $plan, 99999, 'credit'), 'nothing by hand: refused where it was');

	$for = pg_return_refund_plan_for(array('gift_card_owed' => 1500) + $plan, 'credit');
	pg_assert_same(array(7165, 8665), array($for['remaining'], $for['credit_remaining']));
	pg_assert_same(array('payment' => 0, 'gift_card' => 1500), pg_return_refund_split('credit', 1500, pg_return_refund_plan_for(array('gift_card_owed' => 1500) + $all, 'credit')['remaining'], 1500), 'booked as the gift card part, without the bonus');
	pg_assert_true(pg_return_refund_completes_order(pg_return_refund_plan_for($plan, 'credit'), array('payment' => 7165, 'gift_card' => 0)), 'the last of the money');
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
