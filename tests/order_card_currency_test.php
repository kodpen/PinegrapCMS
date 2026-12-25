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

// A card never counts for more than it is worth: away from rate 1 its base
// balance is taken down to the order's minor unit, and the base taken for
// that part is never above the balance, so a refund of what it paid gives
// back no more than was taken.
function test_order_card_never_pays_more_than_it_holds()
{
	$rate = 35.12345678;

	pg_assert_same(44, pg_order_card_from_base(1563, $rate), '1563 base is 44.50 cents: 44, not 45');

	foreach (array(1, 17, 1563, 9999, 351234, 351235, 1000003) as $balance) {
		$paid = pg_order_card_from_base($balance, $rate);
		$taken = pg_order_card_take($paid, $balance, $rate)['base'];

		pg_assert_true($paid * $rate <= $balance + 1e-6, 'pays at most its worth: ' . $balance);
		pg_assert_true(pg_order_card_to_base($paid, $rate) <= $balance, 'takes at most the balance: ' . $balance);
		pg_assert_same($taken, pg_credit_refund_card_base($paid, 0, 0, $rate), 'a refund gives back what was taken: ' . $balance);
	}

	// A refund of any amount pays that amount again at the same rate.
	foreach (array(1, 99, 4450, 10000, 123457) as $amount) {
		pg_assert_same($amount, pg_order_card_from_base(pg_order_card_to_base($amount, $rate), $rate), 'round trip: ' . $amount);
	}
}

// The cancellation's REFUND ACTION REQUIRED line names what each card gave
// in the base currency, the money the cards hold, not the order's figure.
function test_order_card_refund_line_names_base_amounts()
{
	$cards = array(array('code' => 'ABCDEFGH1234', 'gift_card_id' => 7, 'amount' => 10000, 'givex' => 0));
	$line = pg_order_gift_card_refund_line('1187', $cards, 10000, 35.12345678);

	pg_assert_contains(pg_order_log_money(351235), $line, 'the card is named for 3512.35 of the base');
	pg_assert_same(false, strpos($line, pg_order_log_money(10000)) !== false, 'never the order figure as base');
	pg_assert_contains(pg_order_log_money(10000), pg_order_gift_card_refund_line('1187', $cards, 10000), 'a base order as before');
	pg_assert_same(351235, pg_order_card_amount_in_base(10000, array('charged_currency' => 'EUR', 'charged_rate' => '35.12345678')), 'one use in base');
	pg_assert_same(10000, pg_order_card_amount_in_base(10000, array('charged_currency' => '')), 'a base order as it is');
}

// View Order's and Print Order's Applied Gift Cards print what a card gave
// (applied_gift_cards.amount, the order's currency) with the order's symbol,
// as the totals' Gift Cards row does; the base symbol named 100 EUR as 100 of
// the base. The remaining balance stays in base, the money the card holds.
function test_order_screens_print_card_amount_in_order_currency()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("\$order_amount(\$applied_gift_card['amount'] / 100)", $source, $file . ': the amount in the order\'s currency');
		pg_assert_same(false, strpos($source, "pg_format_money(\$applied_gift_card['amount'] / 100, BASE_CURRENCY_SYMBOL)") !== false, $file . ': never with the base symbol');
		pg_assert_contains("pg_format_money(pg_base_move_past_card_base(\$applied_gift_card['new_balance'], \$order_placed_at, pg_base_move_past()) / 100, BASE_CURRENCY_SYMBOL)", $source, $file . ': the balance left in base');
	}
}
