<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a move to another base currency leaves in the old base
 * (includes/fn/base_move_past.php): what a gift card had left after a past
 * use and a commission paid out before the move, as their readers print and
 * add them; a bundle part's cost, which the move converts; an order in a
 * contact's journey, printed in its own currency.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_erp.php');

// A shop that moved to euros from dollars at 0.5 on second 1000.
function base_move_past_test_move($new = 'EUR', $rate = '0.50000000')
{
	return array('finished' => 1010) + pg_base_move_record('USD', $new, $rate, 1000, array());
}

// The record counts only while the base is still the one it moved to.
function test_base_move_past_only_the_move_to_todays_base()
{
	$text = pg_base_move_encode(base_move_past_test_move());

	pg_assert_same('USD', pg_base_move_past_of($text, 'EUR')['old']);
	pg_assert_same(null, pg_base_move_past_of($text, 'TRY'), 'the base was changed again without a move');
	pg_assert_same(null, pg_base_move_past_of('', 'EUR'), 'no move');
	pg_assert_same(null, pg_base_move_past_of(null, 'EUR'), 'the read failed');
}

// $70.00 left after an order of before the move is 35.00 EUR, as the card
// itself was converted.
function test_base_move_past_card_left_in_todays_base()
{
	$move = base_move_past_test_move();

	pg_assert_same(3500, pg_base_move_past_card_base('7000', 1000, $move), 'the second of the move is before it');
	pg_assert_same(7000, pg_base_move_past_card_base('7000', 1001, $move), 'used after the move');
	pg_assert_same(7000, pg_base_move_past_card_base('7000', 900, null), 'no move');
	pg_assert_same(0, pg_base_move_past_card_base('0', 900, $move));
	pg_assert_same(1051000, pg_base_move_past_card_base('7001', 900, base_move_past_test_move('JPY', '150.12345678')), 'whole yen');
}

// The customer's page prints an order in its own currency.
function test_base_move_past_card_left_in_the_orders_currency()
{
	$move = base_move_past_test_move();

	pg_assert_same(7001, pg_base_move_past_card_order('7001', 900, 'USD', 0.5, $move), 'an order of the old base: the figure as it was, not there and back');
	pg_assert_same(160000, pg_base_move_past_card_order('4000', 900, 'TRY', 0.0125, $move), '$40.00 is 1,600.00 TRY');
	pg_assert_same(160000, pg_base_move_past_card_order('4000', 900, 'TRY', 0.025, null), 'a market order of a shop that never moved');
	pg_assert_same(4000, pg_base_move_past_card_order('4000', 1200, '', 1.0, $move), 'an order in the base');
	pg_assert_same(null, pg_base_move_past_card_order('4000', 900, 'TRY', null, $move), 'the rate is not known');
}

function test_base_move_past_commission()
{
	$move = base_move_past_test_move();
	$row = array('status' => 'paid', 'affiliate_code' => 'AFF1', 'amount' => '999', 'created_timestamp' => '800', 'last_modified_timestamp' => '900');

	pg_assert_same(true, pg_base_move_past_commission($row, $move), 'paid before the move: the move left it');
	pg_assert_same(500, pg_base_move_past_commission_base($row, $move));
	pg_assert_same(false, pg_base_move_past_commission(array('status' => 'payable') + $row, $move), 'converted');
	pg_assert_same(false, pg_base_move_past_commission(array('last_modified_timestamp' => '1500') + $row, $move), 'converted, then paid');
	pg_assert_same(false, pg_base_move_past_commission(array('created_timestamp' => '1500', 'last_modified_timestamp' => '1500') + $row, $move));
	pg_assert_same(false, pg_base_move_past_commission($row, null));
	pg_assert_same(999, pg_base_move_past_commission_base($row, null));

	$code = pg_referral_code_make(7, 'key');
	pg_assert_same(false, pg_base_move_past_commission(array('affiliate_code' => $code) + $row, $move), 'a referral reward was converted though it is paid');
}

// The sums of the screens count the same rows in the new base.
function test_base_move_past_commission_sum()
{
	pg_assert_same('commissions.amount', pg_base_move_past_commission_sql(null));

	$sql = pg_base_move_past_commission_sql(base_move_past_test_move());
	pg_assert_true(strpos($sql, "commissions.status = 'paid'") !== false);
	pg_assert_true(strpos($sql, "commissions.last_modified_timestamp <= 1000") !== false);
	pg_assert_true(strpos($sql, "commissions.amount * 0.50000000") !== false);

	$sql = pg_base_move_past_commission_sql(base_move_past_test_move('JPY', '150.00000000'));
	pg_assert_true(strpos($sql, '/ 100) * 100') !== false, 'whole yen');
}

// A set sold before the move and worked out after it reads its parts' costs.
function test_base_move_erp_converts_what_a_set_cost()
{
	$values = pg_base_move_erp_values('order_item_components', array('unit_cost' => '4001'), base_move_past_test_move());
	pg_assert_same(array('unit_cost' => 2001), $values['set']);

	$values = pg_base_move_erp_values('order_item_components', array('unit_cost' => '0'), base_move_past_test_move());
	pg_assert_same(array(), $values['set'], 'a part sold before it had a cost');

	pg_assert_true(isset(pg_base_move_erp_names()['order_item_components']), 'the Site Log can name it');
}

// What a part sold for and what was given up for a kept one are in the
// order's currency, as its lines: an order's amounts stay as they are.
function test_base_move_leaves_what_a_part_sold_for()
{
	$tables = pg_base_move_erp_tables();

	pg_assert_same(array('unit_cost'), $tables['order_item_components']['unit']);
	pg_assert_true(!isset($tables['order_return_item_parts']));
}

// An order of before the move is counted in whole units of a base without
// decimals, in PHP and in SQL alike.
function test_order_base_amount_in_a_base_without_decimals()
{
	$order = array('charged_currency' => 'USD', 'charged_rate' => '150.12345678');

	pg_assert_same(806200, pg_order_base_amount(5370, $order, 'JPY'), '$53.70 is 8,061.63 yen');
	pg_assert_same(-806200, pg_order_base_amount(-5370, $order, 'JPY'));
	pg_assert_same(806163, pg_order_base_amount(5370, $order, 'TRY'), 'hundredths elsewhere');
	pg_assert_contains('ROUND((orders.total) * orders.charged_rate / 100) * 100', pg_order_base_sql_build('orders.total', 'JPY', true));
	pg_assert_contains('ROUND((orders.total) * orders.charged_rate) ELSE 0', pg_order_base_sql_build('orders.total', 'TRY', true));
}
