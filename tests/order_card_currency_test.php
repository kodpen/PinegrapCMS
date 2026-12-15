<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for gift cards and store credit in an order charged in another
 * currency (includes/fn/order_currency.php, store_credit_refunds.php): the
 * base balance is spent at the order's rate, a refund becomes credit at the
 * order's own rate, and an unknown rate gives and takes nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The base currency is spent one to one; another currency at its charged
// rate; a missing or zero rate is not known.
function test_order_card_rate()
{
	pg_assert_same(1.0, pg_order_card_rate(array('charged_currency' => '', 'charged_rate' => '0'), 'TRY'), 'base order');
	pg_assert_same(1.0, pg_order_card_rate(array(), 'TRY'), 'an order without the columns');
	pg_assert_same(1.0, pg_order_card_rate(array('charged_currency' => 'try', 'charged_rate' => '0'), 'TRY'), 'the base code');
	pg_assert_same(35.12345678, pg_order_card_rate(array('charged_currency' => 'EUR', 'charged_rate' => '35.12345678'), 'TRY'), 'the order rate');
	pg_assert_same(null, pg_order_card_rate(array('charged_currency' => 'EUR', 'charged_rate' => '0.00000000'), 'TRY'), 'rate 0');
	pg_assert_same(null, pg_order_card_rate(array('charged_currency' => 'EUR', 'charged_rate' => ''), 'TRY'), 'rate empty');
	pg_assert_same(null, pg_order_card_rate(array('charged_currency' => 'EUR'), 'TRY'), 'no rate');
}

// A base balance in the order's currency and back, rounded half away from
// zero; no known rate pays nothing and converts to nothing.
function test_order_card_conversions()
{
	pg_assert_same(12345, pg_order_card_from_base(12345, 1.0), 'base one to one');
	pg_assert_same(12345, pg_order_card_to_base(12345, 1.0), 'base one to one back');
	pg_assert_same(10000, pg_order_card_from_base(351235, 35.12345678), '3512.35 TRY is 100 EUR');
	pg_assert_same(351235, pg_order_card_to_base(10000, 35.12345678), '100 EUR is 3512.35 TRY');
	pg_assert_same(0, pg_order_card_from_base(351235, null), 'unknown rate pays nothing');
	pg_assert_same(null, pg_order_card_to_base(10000, null), 'unknown rate converts to nothing');
	pg_assert_same(0, pg_order_card_from_base(-500, 2.0), 'never below 0');
}

// A refund of 100 EUR given as credit is the base figure at the order's own
// rate, not 100 of the base; that credit pays 100 EUR again in a EUR cart at
// the same rate and takes the whole card.
function test_order_card_refund_of_100_eur_is_worth_100_eur_again()
{
	$rate = pg_order_card_rate(array('charged_currency' => 'EUR', 'charged_rate' => '35.12345678'), 'TRY');
	$credit = pg_credit_refund_card_base(10000, 10000, 0, $rate);

	pg_assert_same(351235, $credit, 'the card holds the base equivalent, not 10000');

	$pays = pg_gift_card_applied_discount(20000, 0, pg_order_card_from_base($credit, $rate), 0);
	pg_assert_same(10000, $pays['credit'], 'it pays 100 EUR of a 200 EUR cart');

	$take = pg_order_card_take(10000, $credit, $rate);
	pg_assert_same(array('order' => 10000, 'base' => 351235), $take, 'the redemption takes the whole card');
	pg_assert_same(10000, pg_order_card_given($take, 351235, $rate), 'and counts 100 EUR given');
}

// The bonus goes on the payment part in the order's currency, then the card
// is turned into base; an unknown rate writes no card.
function test_order_card_refund_bonus_and_unknown_rate()
{
	pg_assert_same(11000, pg_credit_refund_card_base(10000, 10000, 10, 1.0), 'base order as before');
	pg_assert_same(21200, pg_credit_refund_card_base(10000, 6000, 10, 2.0), 'bonus on the payment part, then the rate');
	pg_assert_same(null, pg_credit_refund_card_base(10000, 10000, 10, null), 'unknown rate refuses');
}

// A redemption asks each card for what its base balance covers of what is
// left; a card spent meanwhile gives what it holds, converted back.
function test_order_card_take_and_partial_give()
{
	pg_assert_same(array('order' => 3000, 'base' => 3000), pg_order_card_take(3000, 5000, 1.0), 'base: what is left');
	pg_assert_same(array('order' => 5000, 'base' => 5000), pg_order_card_take(8000, 5000, 1.0), 'base: the whole card');
	pg_assert_same(array('order' => 2500, 'base' => 5000), pg_order_card_take(8000, 5000, 2.0), 'the whole card at rate 2');
	pg_assert_same(array('order' => 1000, 'base' => 2000), pg_order_card_take(1000, 5000, 2.0), 'what is left at rate 2');
	pg_assert_same(array('order' => 0, 'base' => 0), pg_order_card_take(1000, 5000, null), 'unknown rate takes nothing');
	pg_assert_same(500, pg_order_card_given(array('order' => 1000, 'base' => 2000), 1000, 2.0), 'half the base gives half');
	pg_assert_same(0, pg_order_card_given(array('order' => 1000, 'base' => 2000), 0, 2.0), 'nothing taken gives nothing');
}

// A currency without decimals: the converted balance pays whole units only.
function test_order_card_whole_units()
{
	// 100.00 TRY at 0.21 TRY a yen is 476.19 yen, stored as 47619.
	$yen = pg_order_card_from_base(10000, 0.21);
	pg_assert_same(47619, $yen, 'converted in hundredths');
	pg_assert_same(47600, pg_gift_card_applied_discount(100000, 0, $yen, 0, 100)['credit'], 'taken down to 476 yen');

	$take = pg_order_card_take(47600, 10000, 0.21);
	pg_assert_same(array('order' => 47600, 'base' => 9996), $take, '476 yen takes 99.96 TRY');
}
