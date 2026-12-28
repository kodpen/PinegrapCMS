<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order that completes while or after the shop moves to another
 * base currency (includes/fn/base_move_in_flight.php): a request that began
 * before the move, a payment asked before it and answered after it, and the
 * orders that keep what they have.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

// A shop that moved from USD to EUR at 0.8 on second 1000.
function base_move_in_flight_test_move(array $more = array())
{
	return $more + pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
}

// A cart sent to pay 100.00.
function base_move_in_flight_test_cart(array $more = array())
{
	return $more + array('id' => '7', 'status' => 'incomplete', 'transaction_id' => 'pi_1', 'total' => '10000', 'charged_currency' => '');
}

function base_move_in_flight_test_message(array $more = array())
{
	return $more + array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 10000, 'installments' => 0, 'raw' => array('currency' => 'USD'));
}

// The source of one function.
function base_move_in_flight_test_body($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	$start = (int) strpos($source, "\nfunction " . $name . '(');

	return substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

// A request that began before the move writes the old currency and the rate of the move.
function test_base_move_in_flight_request_before_the_move()
{
	$old = array('charged_currency' => 'USD', 'charged_rate' => '0.80000000');

	pg_assert_same($old, pg_base_move_request_values('', 'USD', base_move_in_flight_test_move(), 990));
	pg_assert_same($old, pg_base_move_request_values('', 'usd', base_move_in_flight_test_move(), 1001), 'between the move\'s opening and the save of the base');
	pg_assert_same($old, pg_base_move_request_values('', 'USD', base_move_in_flight_test_move(array('finished' => 1010)), 990), 'the job was faster than the payment service');
}

// A request of the new base, or of a shop that does not move, writes nothing.
function test_base_move_in_flight_request_of_the_new_base()
{
	pg_assert_same(array(), pg_base_move_request_values('', 'EUR', base_move_in_flight_test_move(), 1001));
	pg_assert_same(array(), pg_base_move_request_values('', 'USD', null, 1001), 'no move');
	pg_assert_same(array(), pg_base_move_request_values('', 'USD', base_move_in_flight_test_move(array('finished' => 1010)), 2000), 'an old move, and the base was set back by hand since');
	pg_assert_same(array(), pg_base_move_request_values('', '', base_move_in_flight_test_move(), 990), 'a shop without a base');
}

// An order that names its currency keeps it: a market's, or one the job wrote.
function test_base_move_in_flight_named_currency_stays()
{
	pg_assert_same(array(), pg_base_move_request_values('TRY', 'USD', base_move_in_flight_test_move(), 990));
	pg_assert_same(array(), pg_base_move_request_values('USD', 'USD', base_move_in_flight_test_move(), 990));
	pg_assert_same(array(), pg_base_move_asked_values('TRY', 'TRY', 'EUR', base_move_in_flight_test_move()));
	pg_assert_same(array(), pg_base_move_asked_values('TRY', 'USD', 'EUR', base_move_in_flight_test_move()), 'a payment of another currency is not its own');
}

// A payment asked before the move and answered after it says the order is in the old currency.
function test_base_move_in_flight_payment_asked_before()
{
	$old = array('charged_currency' => 'USD', 'charged_rate' => '0.80000000');

	pg_assert_same($old, pg_base_move_asked_values('', 'USD', 'EUR', base_move_in_flight_test_move()));
	pg_assert_same($old, pg_base_move_asked_values('', 'usd', 'EUR', base_move_in_flight_test_move(array('finished' => 1010))), 'a cart the job did not know of');
	pg_assert_same(array(), pg_base_move_asked_values('', 'EUR', 'EUR', base_move_in_flight_test_move()), 'asked after the move');
	pg_assert_same(array(), pg_base_move_asked_values('', 'GBP', 'EUR', base_move_in_flight_test_move()), 'neither currency');
	pg_assert_same(array(), pg_base_move_asked_values('', '', 'EUR', base_move_in_flight_test_move()), 'a payment that names none');
	pg_assert_same(array(), pg_base_move_asked_values('', 'USD', 'EUR', null), 'no move');
	pg_assert_same(array(), pg_base_move_asked_values('', 'USD', 'TRY', base_move_in_flight_test_move(array('finished' => 1010))), 'the base is neither: not this move');
}

// A cart the job took for one paying in the old currency, whose payment was asked in the new.
function test_base_move_in_flight_payment_asked_after()
{
	pg_assert_same(array('charged_currency' => 'EUR', 'charged_rate' => '1.00000000'), pg_base_move_asked_values('USD', 'EUR', 'EUR', base_move_in_flight_test_move()));
	pg_assert_same(array(), pg_base_move_asked_values('USD', 'USD', 'EUR', base_move_in_flight_test_move()), 'asked in the old one: as the job wrote it');
}

// The service's message completes a cart in the currency it was asked in.
function test_base_move_in_flight_message()
{
	$move = base_move_in_flight_test_move();
	$cart = base_move_in_flight_test_cart();
	$old = array('charged_currency' => 'USD', 'charged_rate' => '0.80000000');

	pg_assert_same(false, pg_payment_notify_matches_order(base_move_in_flight_test_message(), $cart, 'EUR'), 'read in the new base it is no payment of the order');
	pg_assert_same($old, pg_base_move_message_values(base_move_in_flight_test_message(), $cart, 'EUR', $move));

	foreach (array(
		'another amount' => array(array('amount' => 9999), array()),
		'another payment' => array(array('transaction_id' => 'pi_2'), array()),
		'not a payment taken' => array(array('status' => 'refunded'), array()),
		'not successful' => array(array('success' => false), array()),
		'a placed order' => array(array(), array('status' => 'complete')),
		'no currency' => array(array('raw' => array()), array()),
	) as $what => $case) {
		pg_assert_same(array(), pg_base_move_message_values(base_move_in_flight_test_message($case[0]), base_move_in_flight_test_cart($case[1]), 'EUR', $move), $what);
	}

	pg_assert_same(array(), pg_base_move_message_values(base_move_in_flight_test_message(), null, 'EUR', $move), 'no order');
}

// What a driver keeps for the visitor's return names the currency the payment was asked in.
function test_base_move_in_flight_state_currency()
{
	$state = array('payment_intent' => 'pi_1');

	pg_assert_same($state + array('currency' => 'USD'), pg_payment_state_currency($state, array('charged_currency' => ''), 'USD'));
	pg_assert_same($state + array('currency' => 'TRY'), pg_payment_state_currency($state, array('charged_currency' => 'TRY'), 'USD'), 'a market\'s order');
	pg_assert_same(array('currency' => 'USD'), pg_payment_state_currency(array('currency' => 'USD'), array('charged_currency' => ''), 'EUR'), 'a return that waits on keeps the first one');
	pg_assert_same(array(), pg_payment_state_currency(array(), array('charged_currency' => ''), 'USD'), 'nothing is waited for');
	pg_assert_same($state, pg_payment_state_currency($state, null, ''), 'no base');
	pg_assert_same(array(), pg_payment_return_currency(array('id' => 7, 'charged_currency' => ''), $state), 'a payment started before the state named one');
}

// Where the rule is asked, and who never asks it.
function test_base_move_in_flight_callers()
{
	$source = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	};

	$completion = $source('/includes/fn/order_completion.php');
	$body = substr($completion, (int) strpos($completion, "\nfunction pg_order_complete("));
	$added = strpos($body, 'pg_base_move_completion_values($order_id, ');

	pg_assert_true(($added !== false) && ($added < strpos($body, 'pg_order_complete_query(')), 'written by the statement that completes the order');
	pg_assert_contains("if (empty(\$context['renewal'])) {", substr($body, 0, (int) $added), 'a renewal keeps the currency it was written with');
	pg_assert_contains("'renewal'        => true", $source('/includes/fn/subscription_renewal.php'));

	$query = pg_order_complete_query(7, array('total' => 100, 'charged_currency' => 'USD', 'charged_rate' => '0.80000000'));
	pg_assert_same(array("UPDATE orders SET total = ?, charged_currency = ?, charged_rate = ?, status = 'complete' WHERE id = ? AND status = 'incomplete'", array('100', 'USD', '0.80000000', 7)), array($query['sql'], $query['params']));

	$callback = $source('/includes/payments/callback.php');
	$kept = strpos($callback, 'pg_base_move_message_order($answer, $order)');
	pg_assert_true(($kept !== false) && ($kept < strpos($callback, '$outcome = pg_payment_notify_outcome(')), 'before the message is compared with the order');

	// A counter sale and an API order (one function), and a marketplace
	// order, complete by themselves.
	foreach (array('/includes/fn/local_order.php', '/includes/api/outbound/orders.php') as $file) {
		pg_assert_same(false, strpos($source($file), 'pg_order_complete($'), $file);
		pg_assert_same(false, strpos($source($file), 'base_move_in_flight'), $file);
	}
	pg_assert_contains('pg_local_order_complete(', $source('/includes/api/resources/orders_create.php'));
}

// The commission of an order a request of the old base completes is written in the new one.
function test_base_move_in_flight_commission()
{
	$order = array('charged_currency' => 'USD', 'charged_rate' => '0.80000000');

	pg_assert_same(500, pg_order_commission_base(500.0, $order, 'USD'), 'the base as the request read it');
	pg_assert_same(400, pg_order_commission_base(500.0, $order, 'EUR'), 'the base the shop moved to');

	$body = base_move_in_flight_test_body('/includes/fn/order_completion.php', 'pg_order_complete_commission');
	pg_assert_contains("\$base = (\$old === null) ? null : \$old['new'];", $body);
	pg_assert_same(2, substr_count($body, '$charged, $base);'), 'the commission and the recurring profile');
}

// A payment's answer brings its cards to the new base before it reads what the cart remembers of them.
function test_base_move_in_flight_cards_converted_before_they_are_read()
{
	$body = base_move_in_flight_test_body('/includes/fn/order_completion.php', 'pg_order_complete_gift_cards');
	$rate = strpos($body, 'pg_order_card_rate_for($order_id)');

	pg_assert_true(($rate !== false) && ($rate < strpos($body, 'FROM applied_gift_cards')), 'the rate is asked first');
	pg_assert_same(1, substr_count($body, 'pg_order_card_rate_for('), 'once');
}

// Renewals write a recurring commission's amount: only once the profiles are in the new base.
function test_base_move_in_flight_renewals_wait_for_the_profiles()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');

	pg_assert_same(1, preg_match("/if \\(pg_base_move_settle\\('recurring_commission_profiles'\\)\\) \\{\\s+(?:\\\$renewals = )?pg_subscription_renewals_run\\(time\\(\\)\\);\\s+\\}/", $job));

	$body = base_move_in_flight_test_body('/includes/fn/subscription_renewal.php', 'pg_subscription_renewal_commission_write');
	$settled = strpos($body, "pg_base_move_settle('recurring_commission_profiles', null, true);");
	pg_assert_true(($settled !== false) && ($settled < strpos($body, 'FROM recurring_commission_profiles')), 'a renewal the payment service confirms later');
}

// A market's cart in GBP, sealed at 1.25 USD.
function base_move_in_flight_test_market(array $more = array())
{
	return $more + array('id' => '7', 'status' => 'incomplete', 'order_date' => '900', 'charged_currency' => 'GBP', 'charged_rate' => '1.25000000');
}

// The move while its orders' part reads the carts: ids below $before are still to read.
function base_move_in_flight_test_reading($before, array $more = array())
{
	return $more + array('places' => array('orders' => array('stage' => 'carts', 'before' => $before, 'top' => 50)), 'done' => array('balances' => array(), 'catalogue' => array(), 'settings' => array())) + base_move_in_flight_test_move();
}

// A rate is multiplied only when it was surely sealed against the old base and is still that one.
function test_base_move_in_flight_market_rate_sealed_against_the_old_base()
{
	$move = base_move_in_flight_test_move();
	$cart = base_move_in_flight_test_market();
	$note = array('base' => 'USD', 'rate' => '1.25000000');

	pg_assert_same('old', pg_base_move_market_sealed($cart, $note, $move, 'USD', 990, false), 'a request of the old base');
	pg_assert_same('old', pg_base_move_market_sealed($cart, $note, $move, 'EUR', 1005, false), 'a payment\'s answer, before the job reached the cart');
	pg_assert_same('old', pg_base_move_market_sealed($cart, $note, base_move_in_flight_test_move(array('finished' => 1010)), 'EUR', 2000, null), 'the rate itself says that nobody wrote it since');
}

// Sealed again by the job, or sealed against the new base: the rate stays.
function test_base_move_in_flight_market_rate_sealed_against_the_new_base()
{
	$move = base_move_in_flight_test_move();
	$job = base_move_in_flight_test_market(array('charged_rate' => '1.00000000'));

	pg_assert_same('new', pg_base_move_market_sealed($job, array('base' => 'USD', 'rate' => '1.25000000'), $move, 'EUR', 1005, true), 'the job wrote today\'s rate');
	pg_assert_same('new', pg_base_move_market_sealed($job, array('base' => 'USD', 'rate' => '1.25000000'), $move, 'USD', 990, true), 'also when the request is of the old base');
	pg_assert_same('new', pg_base_move_market_sealed($job, array('base' => 'EUR', 'rate' => '1.00000000'), $move, 'EUR', 1005, false), 'a payment begun after the save');
}

// What cannot be told is not guessed.
function test_base_move_in_flight_market_rate_that_cannot_be_told()
{
	$move = base_move_in_flight_test_move();
	$cart = base_move_in_flight_test_market();

	pg_assert_same('unknown', pg_base_move_market_sealed($cart, null, $move, 'EUR', 1005, false), 'no note, a request of the new base');
	pg_assert_same('unknown', pg_base_move_market_sealed($cart, null, $move, 'USD', 990, false), 'no note, a request of the old base');
	pg_assert_same('unknown', pg_base_move_market_sealed($cart, null, $move, 'EUR', 1005, true), 'no note, also when the job was there');
	pg_assert_same('unknown', pg_base_move_market_sealed($cart, array('base' => 'USD', 'rate' => '1.25'), $move, 'EUR', 1005, false), 'the rate is compared as text');
	pg_assert_same('unknown', pg_base_move_market_sealed($cart, array('base' => '', 'rate' => '1.25000000'), $move, 'USD', 990, false), 'sealed while the base was saved');
	pg_assert_same('unknown', pg_base_move_market_sealed($cart, array('base' => 'USD', 'rate' => '1.24000000'), $move, 'EUR', 1005, false), 'another rate than the noted one, not by the job');
}

// Orders and requests the move says nothing of.
function test_base_move_in_flight_market_rate_not_asked()
{
	$move = base_move_in_flight_test_move();
	$note = array('base' => 'USD', 'rate' => '1.25000000');

	foreach (array('', 'USD', 'EUR') as $code) {
		pg_assert_same('', pg_base_move_market_sealed(base_move_in_flight_test_market(array('charged_currency' => $code)), $note, $move, 'USD', 990, false), 'no third currency: ' . $code);
	}

	pg_assert_same('', pg_base_move_market_sealed(base_move_in_flight_test_market(array('charged_rate' => '0.00000000')), $note, $move, 'USD', 990, false), 'a rate never known stays 0');
	pg_assert_same('', pg_base_move_market_sealed(base_move_in_flight_test_market(array('status' => 'complete')), $note, $move, 'USD', 990, false), 'placed');
	pg_assert_same('', pg_base_move_market_sealed(base_move_in_flight_test_market(array('order_date' => '1011')), null, base_move_in_flight_test_move(array('finished' => 1010)), 'EUR', 2000, null), 'begun after the whole move');
	pg_assert_same('', pg_base_move_market_sealed(base_move_in_flight_test_market(), $note, null, 'USD', 990, false), 'no move');
	pg_assert_same('', pg_base_move_market_sealed(base_move_in_flight_test_market(), $note, $move, 'TRY', 1005, false), 'the base is neither');
	pg_assert_same('', pg_base_move_market_sealed(base_move_in_flight_test_market(), $note, base_move_in_flight_test_move(array('finished' => 1010)), 'USD', 2000, false), 'the base was set back by hand since');
}

// Where the job stands, by its record.
function test_base_move_in_flight_cart_reached()
{
	$cart = base_move_in_flight_test_market();
	$write = function ($was, $set, $table = 'orders') {
		return array('batch' => array('writes' => array(array('table' => $table, 'ids' => array(7), 'was' => array('charged_rate' => $was), 'set' => array('charged_rate' => $set)))));
	};

	pg_assert_same(false, pg_base_move_cart_reached(base_move_in_flight_test_reading(8), $cart), 'not yet');
	pg_assert_same(true, pg_base_move_cart_reached(base_move_in_flight_test_reading(7), $cart), 'the last id read');
	pg_assert_same(true, pg_base_move_cart_reached(array('places' => array('orders' => array('stage' => 'placed', 'before' => 50, 'top' => 50))) + base_move_in_flight_test_reading(8), $cart), 'the carts are through');
	pg_assert_same(null, pg_base_move_cart_reached(base_move_in_flight_test_reading(8), base_move_in_flight_test_market(array('id' => '50'))), 'made after the move was opened: the job never comes');
	pg_assert_same(false, pg_base_move_cart_reached(base_move_in_flight_test_reading(8, $write('1.25', '1.00')), $cart), 'planned, not written');
	pg_assert_same(true, pg_base_move_cart_reached(base_move_in_flight_test_reading(8, $write('1.30', '1.25')), $cart), 'written, the record not moved on');
	pg_assert_same(null, pg_base_move_cart_reached(base_move_in_flight_test_reading(8, $write('1.30', '1.00')), $cart), 'neither');
	pg_assert_same(null, pg_base_move_cart_reached(base_move_in_flight_test_reading(7, array('again' => array(7))), $cart), 'to be planned again');
	pg_assert_same(false, pg_base_move_cart_reached(array('done' => array()) + base_move_in_flight_test_reading(8, $write('1.25', '1.00', 'gift_cards')), $cart), 'a card of the same id');

	$through = base_move_in_flight_test_move(array('finished' => 1010));
	pg_assert_same(true, pg_base_move_cart_reached($through, $cart), 'through');
	pg_assert_same(null, pg_base_move_cart_reached($through, base_move_in_flight_test_market(array('order_date' => '1005'))), 'begun while the job ran');
}

// What the completion writes: the job's own rule for the rate, and never twice.
function test_base_move_in_flight_market_values()
{
	$move = base_move_in_flight_test_move();
	$cart = base_move_in_flight_test_market();

	pg_assert_same(array('charged_rate' => '1.00000000'), pg_base_move_market_values('old', $cart, $move, 1005, true));
	pg_assert_same(array(), pg_base_move_market_values('new', $cart, $move, 1005, true));
	pg_assert_same(array('charged_rate' => '0.00000000'), pg_base_move_market_values('unknown', $cart, $move, 1005, true));
	pg_assert_same(array(), pg_base_move_market_values('', $cart, $move, 990, true));
	pg_assert_same(array('charged_rate' => '0.00000000'), pg_base_move_market_values('old', base_move_in_flight_test_market(array('charged_rate' => '0.00000001')), base_move_in_flight_test_move(array('rate' => '0.00100000')), 1005, true), 'one the column cannot keep');

	// An order dated up to the move's second is an old one to the job, which would rebase it again.
	pg_assert_same(array('charged_rate' => '1.00000000', 'order_date' => 1001), pg_base_move_market_values('old', $cart, $move, 1000, true));
	pg_assert_same(array('order_date' => 1001), pg_base_move_market_values('new', $cart, $move, 995, true));
	$values = pg_base_move_market_values('old', $cart, $move, 995, true);
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_orders.php');
	pg_assert_same(null, pg_base_move_order_values(array('status' => 'complete', 'type' => 'online', 'currency_code' => 'GBP') + $values + $cart, $move), 'the job leaves it');

	// The new base is not written yet, and may never be: left to the job.
	$opened = base_move_in_flight_test_reading(50);
	pg_assert_same(array('order_date' => 1000), pg_base_move_market_values('old', $cart, $opened, 1001, false));
	pg_assert_same(array(), pg_base_move_market_values('old', $cart, $opened, 999, false));
	pg_assert_same(1, count(pg_base_move_market_values('old', base_move_in_flight_test_market(array('id' => '60')), $opened, 1001, false)), 'one the job never reads is written here');
}

// The checkout notes the base only when the rate is surely the one of that base.
function test_base_move_in_flight_sealed_note()
{
	pg_assert_same('USD', pg_base_move_sealed_base('usd', 'USD', 0.8, '0.80000000'));
	pg_assert_same('', pg_base_move_sealed_base('USD', 'EUR', 0.8, '1.00000000'), 'saved since the request began');
	pg_assert_same('', pg_base_move_sealed_base('EUR', 'EUR', 0.8, '1.00000000'), 'the rates are being rebased');
	pg_assert_same('', pg_base_move_sealed_base('USD', null, 0.8, 0.8));

	$note = array('order_id' => 7, 'base' => 'USD', 'rate' => '1.25000000');
	$json = pg_order_legal_acceptance_json(array('contract'), '192.0.2.1', 'Browser', 900, 'tr', true);
	$kept = pg_base_move_sealed_json($json, $note, 7);

	pg_assert_same($json, pg_base_move_sealed_json($json, null, 7), 'no market');
	pg_assert_same($json, pg_base_move_sealed_json($json, $note, 8), 'another order\'s');
	pg_assert_same(null, pg_base_move_sealed_json(null, $note, 7));
	pg_assert_same(pg_order_legal_acceptance_read($json, '', 900, array('tr')), pg_order_legal_acceptance_read($kept, '', 900, array('tr')), 'the acceptance reads the same');

	$sealed = array('base' => 'USD', 'rate' => '1.25000000');
	pg_assert_same($sealed, pg_base_move_sealed_note(7, null, $kept), 'a message has no session');
	pg_assert_same($sealed, pg_base_move_sealed_note(7, $note, null));
	pg_assert_same($sealed, pg_base_move_sealed_note(7, array('order_id' => 8, 'base' => 'EUR', 'rate' => '1') , $kept), 'the session holds another cart');
	pg_assert_same(null, pg_base_move_sealed_note(7, null, $json), 'a payment begun before the note');
	pg_assert_same(null, pg_base_move_sealed_note(7, null, null), 'no column, or erased');

	foreach (array('{"sealed":', '[]', '{"sealed":"USD"}', '{"sealed":{"base":"USD"}}', '{"sealed":{"base":"USD","rate":1.25}}', '{"sealed":{"base":null,"rate":null}}') as $broken) {
		pg_assert_same(null, pg_base_move_sealed_note(7, null, $broken), $broken);
	}

	// The proof of acceptance the documents are stored with never has it.
	pg_assert_same(array('types', 'ip', 'user_agent', 'at', 'language', 'shown', 'source'), array_keys(pg_order_legal_acceptance_read($kept, '', 900, array('tr'))));

	pg_assert_same($json, pg_base_move_sealed_strip($kept), 'the data export prints the acceptance as it was given');
	pg_assert_same($json, pg_base_move_sealed_strip($json));
	pg_assert_same(null, pg_base_move_sealed_strip(null));
	pg_assert_contains('pg_base_move_sealed_strip($row[\'legal_acceptance\'])', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php'));
}

// A market's order in the new base: its commission and its visit read the new rate in both kinds of request.
function test_base_move_in_flight_market_commission_and_visit()
{
	$order = array('charged_currency' => 'GBP', 'charged_rate' => '1.00000000');

	pg_assert_same(500, pg_order_commission_base(500.0, $order, 'EUR'));

	$body = base_move_in_flight_test_body('/includes/fn/order_completion.php', 'pg_order_complete');
	pg_assert_contains("\$charged, (\$moved === null) ? null : \$moved['new']),", $body, 'the visit\'s total');
	pg_assert_true(strpos($body, 'pg_base_move_completed_log(') > strpos($body, 'mysqli_affected_rows('), 'only the request that completed the order logs it');
}

// A cart whose figures were written in the old base is priced again before a payment is asked for it.
function test_base_move_in_flight_cart_stale()
{
	$move = base_move_in_flight_test_move();
	$through = base_move_in_flight_test_move(array('finished' => 1010));
	$old = array('order_id' => 7, 'base' => 'USD', 'move' => 0);
	$new = array('order_id' => 7, 'base' => 'EUR', 'move' => 1000);

	pg_assert_same(true, pg_base_move_cart_stale($old, 7, 900, $move, 'EUR'));
	pg_assert_same(true, pg_base_move_cart_stale($old, 7, 900, $through, 'EUR'), 'a preview left open until after the move');
	pg_assert_same(false, pg_base_move_cart_stale($new, 7, 900, $move, 'EUR'), 'priced again since');
	pg_assert_same(true, pg_base_move_cart_stale(array('move' => 500) + $new, 7, 900, $move, 'EUR'), 'the base went and came back');
	pg_assert_same(false, pg_base_move_cart_stale($old, 7, 900, $move, 'USD'), 'a request of the old base');
	pg_assert_same(false, pg_base_move_cart_stale($old, 7, 900, null, 'EUR'), 'no move');
	pg_assert_same(true, pg_base_move_cart_stale(null, 7, 900, $through, 'EUR'), 'no note: an older cart');
	pg_assert_same(true, pg_base_move_cart_stale(null, 7, 1005, $move, 'EUR'), 'no note: begun while the job runs');
	pg_assert_same(false, pg_base_move_cart_stale(null, 7, 1011, $through, 'EUR'), 'no note: begun after the move');
	pg_assert_same(true, pg_base_move_cart_stale(array('order_id' => 8, 'base' => 'EUR'), 7, 900, $through, 'EUR'), 'the note of another cart');
}

// A renewal confirmed later writes nothing while the profiles hold their old amounts.
function test_base_move_in_flight_late_renewal_waits()
{
	$body = base_move_in_flight_test_body('/includes/fn/subscription_renewal.php', 'pg_subscription_renewal_confirmed');
	$asked = strpos($body, "\$io['settled']");

	pg_assert_true(($asked !== false) && ($asked < strpos($body, "\$io['save']")), 'asked before the row moves');
	pg_assert_contains("pg_payment_callback_answer((\$result === 'busy') ? 503 : 200", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php'), 'the service sends the message again');
}

// The preview and the express order ask before a payment, a payment's return never.
function test_base_move_in_flight_submit_asks_before_the_payment()
{
	$submit = pg_test_checkout_source('submit_order.php');
	$asked = strpos($submit, 'if (!$payment_returned && pg_base_move_cart_confirm(');

	pg_assert_true(($asked !== false) && ($asked < strpos($submit, "pg_payment_call(\$payment_driver, 'authorize'")), 'before the payment');
	pg_assert_true($asked < strpos($submit, 'pg_sms_code_verify('), 'before a texted code is used up');
	pg_assert_contains("'legal_acceptance' => pg_base_move_sealed_json(", $submit, 'the note a message reads');
	pg_assert_contains("\$_SESSION['ecommerce']['sealed_rate'] = array(", base_move_in_flight_test_body('/includes/fn/market_cart.php', 'pg_market_cart_seal'));
	pg_assert_contains('pg_base_move_cart_behind($order_id)', base_move_in_flight_test_body('/includes/fn/market_cart.php', 'pg_market_cart_sync'), 'every page that prices the cart');
}
