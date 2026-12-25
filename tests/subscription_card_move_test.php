<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a running subscription that changes its payment service with a
 * new card (includes/fn/subscription_card_move.php): who can take it over,
 * the page opened at the new service, the one switch that only the service's
 * own "saved" makes, an abandoned page, an answer that comes twice or late, a
 * payment still open at the old service, the old card, and both services'
 * card page (stand-ins, no request leaves).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
require_once(__DIR__ . '/payment_iyzico_test.php');
require_once(__DIR__ . '/payment_stripe_test.php');

function subscription_card_move_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'driver' => 'iyzico',
		'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => '1900000000', 'retry_count' => '0', 'card_last4' => '0008', 'card_ref' => 'sealed:ukey-1|ctok-1',
	), $over);
}

// One subscription, its events and what the services were asked, in memory.
function subscription_card_move_test_shop(array $row = array(), array $over = array())
{
	$shop = new stdClass();
	$shop->row = subscription_card_move_test_row($row);
	$shop->events = array();
	$shop->calls = array();
	$shop->to = 'stripe';
	$shop->result = array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_New|pm_New', 'card_last4' => '4242');
	$shop->page = array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://checkout.stripe.com/c/1', 'state' => array('page' => 'cs_1'));
	$shop->note = null;
	$shop->shared = false;
	$shop->locked = true;
	$shop->missing = array();
	$shop->io = array_merge(array(
		'read' => function ($id) use ($shop) { return $shop->row; },
		'move_to' => function ($row) use ($shop) { return ($shop->to === $row['driver']) ? '' : $shop->to; },
		'sent_open' => function ($id) use ($shop) { return $shop->note; },
		'seal' => function ($plain) { return 'sealed:' . $plain; },
		'open' => function ($sealed) { return (string) substr($sealed, 7); },
		'elsewhere' => function ($row) { return array(); },
		'return_to' => function ($id) { return 'https://shop.example/subscription_card.php?s=7&r=1'; },
		'keys_missing' => function ($driver) use ($shop) { return in_array($driver, $shop->missing, true); },
		'first_order' => function ($row) { return array('order' => array('id' => 501, 'billing_email_address' => 'buyer@example.com')); },
		'moves' => function ($id) use ($shop) { return array_reverse($shop->events); },
		'event' => function ($id, $kind, $detail) use ($shop) {
			$event = count($shop->events) + 1;
			$shop->events[] = array('id' => (string) $event, 'kind' => $kind, 'detail' => $detail, 'created_at' => (string) time());
			return $event;
		},
		'call' => function ($driver, $operation, $row) use ($shop) {
			$shop->calls[] = $driver . ' ' . $operation . ' ' . $row['card_ref'];
			$shop->sent = $row;
			return ($operation === 'subscription_cancel') ? array('success' => true) : $shop->page;
		},
		'card_result' => function ($driver, $row, $page) use ($shop) {
			$shop->calls[] = $driver . ' result ' . $page;
			return $shop->result;
		},
		'card_shared' => function ($row) use ($shop) { return $shop->shared; },
		'lock' => function ($id, $wait = 0) use ($shop) { return $shop->locked; },
		'unlock' => function ($id) {},
		'log' => function ($line) use ($shop) { $shop->calls[] = 'log'; },
		'move' => function ($row, $driver, $card_ref, $last4) use ($shop) {
			$shop->row = array('driver' => $driver, 'card_ref' => $card_ref, 'card_last4' => $last4) + $shop->row;
			return true;
		},
	), $over);

	return $shop;
}

function subscription_card_move_test_kinds($shop)
{
	return array_column($shop->events, 'kind');
}

// iyzico to Stripe, and back: driver and card change, everything else stays.
function test_subscription_card_move_changes_service_and_card_only()
{
	foreach (array(array('iyzico', 'stripe'), array('stripe', 'iyzico')) as $way) {
		$shop = subscription_card_move_test_shop(array('driver' => $way[0], 'status' => 'past_due', 'retry_count' => '2'));
		$shop->to = $way[1];
		$before = $shop->row;

		$opened = pg_subscription_customer_action(17, 7, 'update_card', 'https://shop.example/account', $shop->io);

		pg_assert_same('redirect', $opened['result']);
		pg_assert_same($way[1] . ' new_card ', $shop->calls[0], 'the service of now, without the old one\'s card');
		pg_assert_same('https://shop.example/subscription_card.php?s=7&r=1', $shop->sent['return_url'], 'back to the page that asks the service');
		pg_assert_same('buyer@example.com', $shop->sent['order']['billing_email_address']);
		pg_assert_same($before, $shop->row, 'opening the page changes nothing');

		pg_assert_same('moved', pg_subscription_card_move_settle(7, $shop->io));
		pg_assert_same(array('driver' => $way[1], 'card_ref' => 'sealed:cus_New|pm_New', 'card_last4' => '4242') + $before, $shop->row, 'date, tries, status and price stay');
		pg_assert_same(array('card_move_opened', 'card_moved'), subscription_card_move_test_kinds($shop));
		pg_assert_same($way[0] . ' > ' . $way[1], $shop->events[1]['detail']);
		pg_assert_same($way[0] . ' subscription_cancel ', (string) substr(end($shop->calls), 0, strlen($way[0]) + 21), 'the old service forgets the old card');
	}
}

function test_subscription_card_move_same_service_updates_as_before()
{
	$shop = subscription_card_move_test_shop();
	$shop->to = 'iyzico';

	pg_assert_same('redirect', pg_subscription_card_open($shop->row, 'https://shop.example/account', $shop->io)['result']);
	pg_assert_contains('iyzico update_card', $shop->calls[0]);
	pg_assert_same('https://shop.example/account', $shop->sent['return_url']);
	pg_assert_same(array('card_update_opened'), subscription_card_move_test_kinds($shop));
	$shop->events = array();
	pg_assert_same('none', pg_subscription_card_move_settle(7, $shop->io), 'nothing to settle');
}

// Left, refused, or not answered: the old card goes on.
function test_subscription_card_move_without_a_saved_card()
{
	foreach (array('none' => array('success' => true, 'status' => 'none'), 'waiting' => array('success' => false)) as $expected => $result) {
		$shop = subscription_card_move_test_shop();
		$before = $shop->row;
		pg_subscription_card_open($shop->row, '', $shop->io);
		$shop->result = $result;

		pg_assert_same($expected, pg_subscription_card_move_settle(7, $shop->io));
		pg_assert_same($before, $shop->row);
		pg_assert_same(array('card_move_opened'), subscription_card_move_test_kinds($shop), 'a later answer can still move it');

		$shop->result = array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_New|pm_New', 'card_last4' => '4242');
		pg_assert_same('moved', pg_subscription_card_move_settle(7, $shop->io), 'the answer that comes late');
	}
}

function test_subscription_card_move_answer_twice()
{
	$shop = subscription_card_move_test_shop();
	pg_subscription_card_open($shop->row, '', $shop->io);
	pg_subscription_card_move_settle(7, $shop->io);
	$calls = count($shop->calls);

	pg_assert_same('moved', pg_subscription_card_move_settle(7, $shop->io), 'the page opened again says the same');
	pg_assert_same($calls, count($shop->calls), 'no service is asked');
	pg_assert_same('moved', pg_subscription_card_move_take(7, 1, 'stripe', $shop->result, 0, $shop->io), 'the message beside the return finds it settled');
	pg_assert_same(array('card_move_opened', 'card_moved'), subscription_card_move_test_kinds($shop));
}

// A charge that may have gone out is settled where it was sent.
function test_subscription_card_move_waits_for_an_open_payment()
{
	$note = array('detail' => '7-1900000000-0-501', 'created_at' => '1', 'amount' => '1');
	$parts = pg_subscription_renewal_reference_parts(pg_subscription_renewal_reference(subscription_card_move_test_row(), array('id' => 501, 'reference_code' => 'AB')));
	$note['detail'] = pg_subscription_renewal_reference(subscription_card_move_test_row(), array('id' => 501, 'reference_code' => 'AB'));
	pg_assert_same(1900000000, $parts['next_charge_at']);

	foreach (array(array(array('next_charge_at' => '0'), null), array(array(), $note)) as $case) {
		$shop = subscription_card_move_test_shop($case[0]);
		$shop->note = $case[1];
		pg_assert_same('busy', pg_subscription_card_open($shop->row, '', $shop->io)['result']);
		pg_assert_same(array(), $shop->calls, 'no page is opened');

		// The renewal went out while the customer was on the page.
		$shop = subscription_card_move_test_shop();
		pg_subscription_card_open($shop->row, '', $shop->io);
		$shop->row = array_merge($shop->row, $case[0]);
		$shop->note = $case[1];
		pg_assert_same('busy', pg_subscription_card_move_settle(7, $shop->io));
		pg_assert_same('iyzico', $shop->row['driver']);
		pg_assert_same('stripe subscription_cancel cus_New|pm_New', end($shop->calls), 'the unused card is not kept');
		pg_assert_same('busy', pg_subscription_card_move_settle(7, $shop->io), 'and is not taken later behind the customer');
	}

	$shop = subscription_card_move_test_shop();
	pg_subscription_card_open($shop->row, '', $shop->io);
	$shop->locked = false;
	pg_assert_same('waiting', pg_subscription_card_move_settle(7, $shop->io), 'a renewal runs now');
	pg_assert_same('iyzico', $shop->row['driver']);
}

function test_subscription_card_move_dropped_when_it_no_longer_fits()
{
	$shop = subscription_card_move_test_shop();
	pg_subscription_card_open($shop->row, '', $shop->io);
	$shop->to = 'iyzico';
	pg_assert_same('service', pg_subscription_card_move_settle(7, $shop->io), 'the store went back to the old service');
	pg_assert_same('iyzico', $shop->row['driver']);

	$shop = subscription_card_move_test_shop();
	pg_subscription_card_open($shop->row, '', $shop->io);
	$shop->row['status'] = 'cancelled';
	pg_assert_same('closed', pg_subscription_card_move_settle(7, $shop->io));
	pg_assert_same('sealed:ukey-1|ctok-1', $shop->row['card_ref']);
}

function test_subscription_card_move_keeps_a_card_another_subscription_uses()
{
	$shop = subscription_card_move_test_shop();
	$shop->shared = true;
	pg_subscription_card_open($shop->row, '', $shop->io);
	pg_assert_same('moved', pg_subscription_card_move_settle(7, $shop->io));
	pg_assert_same(array('stripe new_card ', 'stripe result cs_1'), $shop->calls);
}

// Keys the new service refuses: the old one is asked; without its keys the
// customer is told plainly.
function test_subscription_card_move_falls_back_to_the_old_service()
{
	$refused = array('success' => false, 'raw' => array('keys' => 'refused'));
	$shop = subscription_card_move_test_shop();
	$page = $shop->page;
	$shop->io['call'] = function ($driver, $operation, $row) use ($shop, $refused, $page) {
		$shop->calls[] = $driver . ' ' . $operation;
		return ($driver === 'stripe') ? $refused : $page;
	};
	pg_assert_same('redirect', pg_subscription_card_open($shop->row, '', $shop->io)['result']);
	pg_assert_same(array('stripe new_card', 'iyzico update_card'), $shop->calls);

	$shop->missing = array('iyzico');
	pg_assert_same('shop', pg_subscription_card_open($shop->row, '', $shop->io)['result']);

	$shop = subscription_card_move_test_shop();
	$shop->missing = array('iyzico');
	pg_assert_false(pg_subscription_card_page_closed($shop->row, $shop->io), 'the new service is enough');
	$shop->to = '';
	pg_assert_true(pg_subscription_card_page_closed($shop->row, $shop->io));

	$shop = subscription_card_move_test_shop();
	$shop->page = array('success' => false);
	pg_assert_same('failed', pg_subscription_card_open($shop->row, '', $shop->io)['result']);
	pg_assert_same(array(), $shop->events);

	$shop = subscription_card_move_test_shop(array(), array('event' => function () { return 0; }));
	pg_assert_same('failed', pg_subscription_card_open($shop->row, '', $shop->io)['result'], 'nobody is sent to a page the store does not remember');
}

// Money the old service reports after the move is not passed over in silence.
function test_subscription_card_move_late_payment_of_the_old_service()
{
	foreach (array('unrecorded' => true, 'nothing' => false) as $expected => $came) {
		pg_assert_same($expected, pg_subscription_renewal_confirmed('iyzico', 7, array('transaction_id' => '90001', 'amount' => 17688), 1000, array(
			'lock' => function () { return true; },
			'unlock' => function () {},
			'read' => function () { return subscription_card_move_test_row(array('driver' => 'stripe')); },
			'recorded' => function () { return false; },
			'came_from' => function () use ($came) { return $came; },
		)));
	}
}

function test_subscription_card_move_decide()
{
	$row = subscription_card_move_test_row();
	$service = array('recurring' => 'store', 'new_card' => true, 'keys_missing' => false, 'takes_currency' => true);

	pg_assert_same('stripe', pg_subscription_card_move_decide($row, 'stripe', $service));
	pg_assert_same('', pg_subscription_card_move_decide($row, 'iyzico', $service));
	pg_assert_same('', pg_subscription_card_move_decide($row, '', $service));

	foreach (array('recurring' => '', 'new_card' => false, 'keys_missing' => true, 'takes_currency' => false) as $name => $value) {
		pg_assert_same('', pg_subscription_card_move_decide($row, 'stripe', array($name => $value) + $service), $name);
	}

	foreach (array('stripe' => true, 'iyzico' => true, 'paypal' => false, 'paytr' => false, 'pay_with_iyzico' => false) as $driver => $can) {
		pg_assert_same($can, pg_payment_can($driver, 'new_card') && pg_payment_can($driver, 'new_card_result'), $driver);
	}

	pg_assert_true(pg_subscription_card_service_takes('iyzico', 'EUR'));
	pg_assert_false(pg_subscription_card_service_takes('iyzico', 'SEK'));
	pg_assert_true(pg_subscription_card_service_takes('stripe', 'SEK'));
}

function test_subscription_card_move_history()
{
	pg_assert_same('Before: iyzico, now: Stripe', pg_subscription_operator_event_detail('card_moved', 'iyzico > stripe', 'strval'));
	pg_assert_same('Customer', pg_subscription_operator_event_detail('card_move_opened', 'pgenc2:AAAA', 'strval'), 'the page\'s name is not shown');
	pg_assert_same('Moved to another payment service', pg_subscription_operator_event_label('card_moved'));
	pg_assert_same('New card saved', pg_subscription_customer_event_label('card_moved'));

	$events = array(array('kind' => 'renewed', 'detail' => '', 'created_at' => '9'), array('kind' => 'card_moved', 'detail' => 'iyzico > stripe', 'created_at' => '5'));
	pg_assert_same(array('from' => 'iyzico', 'at' => 5), pg_subscription_card_moved_from(array('driver' => 'stripe'), $events));
	pg_assert_same(null, pg_subscription_card_moved_from(array('driver' => 'stripe'), array($events[0])));

	pg_assert_same('stripe', pg_subscription_webhook_data(array('driver' => 'stripe'), 0, 'renewed', 'active', 0)['payment_service']);
}

/* ---------------------------------------------------------------------------
   Stripe
   --------------------------------------------------------------------------- */

function subscription_card_move_test_session(array $intent = array(), $subscription_id = '7')
{
	return array(200, array('id' => 'cs_test_1', 'metadata' => array('subscription_id' => $subscription_id), 'setup_intent' => $intent + array(
		'id' => 'seti_1', 'status' => 'succeeded', 'usage' => 'off_session', 'customer' => 'cus_New',
		'payment_method' => array('id' => 'pm_New', 'card' => array('last4' => '4242')))));
}

function test_subscription_card_move_stripe_page()
{
	$http = payment_stripe_test_http(array(
		'POST /v1/customers' => array(200, array('id' => 'cus_New')),
		'POST /v1/checkout/sessions' => array(200, array('id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/1')),
	));
	$row = subscription_card_move_test_row(array('card_ref' => '', 'order' => payment_stripe_test_order(), 'return_url' => 'https://shop.example/back'));
	$answer = pg_payment_answer('new_card', pg_payment_stripe_new_card_with($row, payment_stripe_test_settings(), $http));
	$params = payment_stripe_test_calls()[1]['params'];

	pg_assert_same('redirect', $answer['status']);
	pg_assert_same('cs_test_1', $answer['state']['page']);
	pg_assert_same('setup', $params['mode'], 'nothing is charged');
	pg_assert_same('cus_New', $params['customer']);
	pg_assert_same(array('card'), $params['payment_method_types']);
	pg_assert_same('7', $params['setup_intent_data']['metadata']['subscription_id']);
	pg_assert_same('ayse@example.com', payment_stripe_test_calls()[0]['params']['email']);

	$refused = pg_payment_answer('new_card', pg_payment_stripe_new_card_with($row, payment_stripe_test_settings(), payment_stripe_test_http(array(
		'POST /v1/customers' => array(401, array('error' => array('message' => 'Invalid API Key')))))));
	pg_assert_false($refused['success']);
	pg_assert_same('refused', $refused['raw']['keys']);
	pg_assert_false($refused['unclear']);
}

function test_subscription_card_move_stripe_result()
{
	$ask = function ($answer) {
		return pg_payment_answer('new_card_result', pg_payment_stripe_new_card_result_with(subscription_card_move_test_row(), 'cs_test_1',
			payment_stripe_test_settings(), payment_stripe_test_http(($answer === null) ? array() : array('GET /v1/checkout/sessions/cs_test_1' => $answer))));
	};

	$saved = $ask(subscription_card_move_test_session());
	pg_assert_same(array('saved', 'cus_New|pm_New', '4242'), array($saved['status'], $saved['card_ref'], $saved['card_last4']));
	pg_assert_same('none', $ask(subscription_card_move_test_session(array('status' => 'requires_payment_method')))['status'], 'left or refused');
	pg_assert_same('none', $ask(subscription_card_move_test_session(array('usage' => 'on_session')))['status'], 'not kept for later charges');
	pg_assert_same('none', $ask(subscription_card_move_test_session(array(), '8'))['status'], 'another subscription\'s page');
	pg_assert_same('none', $ask(array(404, array('error' => array('code' => 'resource_missing', 'message' => 'No such session'))))['status']);
	pg_assert_false($ask(null)['success'], 'not reached: ask again');
}

function test_subscription_card_move_stripe_message()
{
	$notify = function ($metadata) {
		$body = json_encode(array('type' => 'setup_intent.succeeded', 'data' => array('object' => array('id' => 'seti_1', 'status' => 'succeeded',
			'usage' => 'off_session', 'customer' => 'cus_New', 'payment_method' => 'pm_New', 'metadata' => $metadata))));

		return pg_payment_answer('notify', pg_payment_stripe_notify_with(array('stripe-signature' => 't=1000,v1=' . hash_hmac('sha256', '1000.' . $body, 'whsec_1')),
			$body, payment_stripe_test_settings(array('webhook_secret' => 'whsec_1')), 1000));
	};

	$answer = $notify(array('subscription_id' => '7', 'new_card' => '1'));
	pg_assert_true($answer['success']);
	pg_assert_same(7, $answer['raw']['new_card']);
	pg_assert_false(isset($answer['raw']['subscription_id']), 'not taken for a renewal');
	pg_assert_true($notify(array('subscription_id' => '7'))['raw']['ignored'], 'the same service\'s card page stays unused');
}

/* ---------------------------------------------------------------------------
   iyzico
   --------------------------------------------------------------------------- */

function test_subscription_card_move_iyzico_page()
{
	$http = payment_iyzico_test_http(array('/v1/card-management/pages' => payment_iyzico_test_success(array('token' => 'page-1', 'cardPageUrl' => 'https://cpp.iyzipay.com/1'))));
	$row = subscription_card_move_test_row(array('card_ref' => '', 'order' => payment_iyzico_test_order(), 'return_url' => 'https://shop.example/back'));
	$answer = pg_payment_answer('new_card', pg_payment_iyzico_new_card_with($row, payment_iyzico_test_settings()));
	$body = $http->posts[0]['body'];

	pg_assert_same('page-1', $answer['state']['page']);
	pg_assert_false(array_key_exists('cardUserKey', $body), 'a customer iyzico does not know');
	pg_assert_same('ayse@example.com', $body['email']);
	pg_assert_same('https://shop.example/back', $body['callbackUrl']);
	pg_assert_true($body['validateNewCard']);

	payment_iyzico_test_http(array('/v1/card-management/pages' => payment_iyzico_test_success(array('cardPageUrl' => 'https://cpp.iyzipay.com/1'))));
	pg_assert_false(pg_payment_answer('new_card', pg_payment_iyzico_new_card_with($row, payment_iyzico_test_settings()))['success'], 'a page nobody could ask about');
}

function test_subscription_card_move_iyzico_result()
{
	$ask = function ($cards, $elsewhere = array(), $external_id = 'subscription-7') {
		$http = payment_iyzico_test_http(array('/v1/card-management/pages/page-1/cards' => is_array($cards) ? payment_iyzico_test_success(array(
			'externalId' => $external_id, 'cardUserKey' => 'ukey-9', 'cardDetails' => $cards)) : ''));

		return pg_payment_answer('new_card_result', pg_payment_iyzico_new_card_result_with(subscription_card_move_test_row(array('cards_elsewhere' => $elsewhere)), 'page-1', payment_iyzico_test_settings()))
			+ array('asked' => count($http->posts));
	};
	$one = array('cardToken' => 'ctok-9', 'lastFourDigits' => '0016');
	$two = array('cardToken' => 'ctok-8', 'lastFourDigits' => '0008');

	$saved = $ask(array($one));
	pg_assert_same(array('saved', 'ukey-9|ctok-9', '0016', 1), array($saved['status'], $saved['card_ref'], $saved['card_last4'], $saved['asked']));
	pg_assert_same('none', $ask(array())['status'], 'the page was left');
	pg_assert_same('none', $ask(array($one), array(), 'subscription-8')['status']);
	pg_assert_same('ukey-9|ctok-9', $ask(array($two, $one))['card_ref'], 'a wallet of its own: every card was entered for it');
	pg_assert_same('ukey-9|ctok-9', $ask(array($two, $one), array('ukey-9|ctok-8'))['card_ref'], 'another subscription\'s card is not taken');
	pg_assert_same('none', $ask(array($two, $one), array('ukey-9|ctok-7'))['status'], 'no card is guessed in a shared wallet');
	pg_assert_same('none', $ask(array($two, $one), array(''))['status']);
	pg_assert_false($ask(null)['success'], 'no answer');
	pg_assert_false($ask(null)['unclear']);

	$http = payment_iyzico_test_http(array('/v1/card-management/pages/page-1/cards' => array('status' => 'failure', 'errorCode' => '1000', 'errorMessage' => 'Invalid signature')));
	pg_assert_false(pg_payment_answer('new_card_result', pg_payment_iyzico_new_card_result_with(subscription_card_move_test_row(), 'page-1', payment_iyzico_test_settings()))['success']);
	pg_assert_same(2, count($http->posts), 'the other way of signing is tried once');
}
