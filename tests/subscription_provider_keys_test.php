<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the subscriptions of a payment service this site has no working
 * keys of: a due renewal waits as it is and is charged for one period once
 * the keys are back, a bank's refusal stays the customer's, the staff alert
 * and the Payment Methods card name the service, and the customer who wants
 * to change the card is told to contact the shop.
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

function provider_keys_test_row($id, array $over = array())
{
	return array_merge(array(
		'id' => (string) $id, 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => '', 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

// Stand-ins for the database and the payment service. $missing holds the
// drivers without keys, $answers what each driver's charge answers.
function provider_keys_test_io(array &$rows, array &$calls, array &$missing, array &$answers)
{
	return array(
		'lock' => function ($id, $wait = 0) {
			return true;
		},
		'unlock' => function ($id) use (&$calls) {
			$calls[] = array('unlock', $id);
		},
		'read' => function ($id) use (&$rows) {
			return $rows[$id];
		},
		'due' => function ($now, $after_at, $after_id, $count) use (&$rows) {
			$due = array_filter($rows, function ($row) use ($now, $after_at, $after_id) {
				$at = (int) $row['next_charge_at'];

				return pg_subscription_renewal_is_due($row, $now) && (($at > $after_at) || (($at === $after_at) && ((int) $row['id'] > $after_id)));
			});
			usort($due, function ($a, $b) {
				return array((int) $a['next_charge_at'], (int) $a['id']) <=> array((int) $b['next_charge_at'], (int) $b['id']);
			});

			return array_slice($due, 0, $count);
		},
		'unreadable' => function ($stored) {
			return $stored === 'lost';
		},
		'keys_missing' => function ($driver) use (&$missing) {
			return in_array($driver, $missing, true);
		},
		'first_order' => function ($row) {
			return array(
				'order' => array('id' => '501', 'billing_email_address' => 'a@example.com'),
				'item'  => array('id' => '9001', 'ship_to_id' => '0', 'product_id' => '44', 'product_name' => 'Box', 'quantity' => '1', 'price' => '14990'),
			);
		},
		'charge' => function ($driver, $driver_row) use (&$calls, &$answers) {
			$calls[] = array('charge', (int) $driver_row['id']);

			return $answers[$driver];
		},
		'seal' => function ($token) {
			return 'sealed:' . $token;
		},
		'save' => function ($row, $plan) use (&$rows, &$calls) {
			$calls[] = array('save', (int) $row['id']);
			$rows[$row['id']] = array_merge($rows[$row['id']], $plan['fields'], ($plan['status'] !== '') ? array('status' => $plan['status']) : array());

			return true;
		},
		'write_order' => function () {
			return 880;
		},
		'log' => function ($message) use (&$calls) {
			$calls[] = array('log', $message);
		},
		'event' => function ($id, $kind) use (&$calls) {
			$calls[] = array('event', $kind);

			return 900;
		},
		'mail' => function ($id, $event_id, $event) use (&$calls) {
			$calls[] = array('mail', $event);
		},
	);
}

function provider_keys_test_of(array $calls, $name)
{
	return array_column(array_filter($calls, function ($call) use ($name) {
		return $call[0] === $name;
	}), 1);
}

function provider_keys_test_paid()
{
	return array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 17688);
}

function test_provider_keys_missing_leaves_the_renewal_as_it_is()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);

	foreach (array(array(), array('status' => 'past_due', 'retry_count' => '3')) as $over) {
		$rows = array(7 => provider_keys_test_row(7, $over));
		$before = $rows;
		$calls = array();
		$missing = array('stripe');
		$answers = array('stripe' => array('success' => false, 'error' => 'This payment method is not available.'));
		$io = provider_keys_test_io($rows, $calls, $missing, $answers);

		// Past the whole 1/3/7 ladder.
		for ($day = 0; $day < 15; $day++) {
			pg_assert_same('waiting', pg_subscription_renewal_run_row(7, $now + $day * 86400, $io));
		}

		pg_assert_same($before, $rows, 'status, tries and date stay');
		pg_assert_same(array_fill(0, 15, array('unlock', 7)), $calls, 'no charge, save, event or mail; the lock is let go');
	}
}

function test_provider_keys_back_charge_one_period()
{
	// Seven weeks without keys: two monthly dates passed.
	$now = mktime(10, 0, 0, 5, 20, 2027);
	$rows = array(7 => provider_keys_test_row(7), 8 => provider_keys_test_row(8, array('status' => 'past_due', 'retry_count' => '1')));
	$calls = array();
	$missing = array('stripe');
	$answers = array('stripe' => provider_keys_test_paid());
	$io = provider_keys_test_io($rows, $calls, $missing, $answers);

	$counts = pg_subscription_renewals_charge_due($now, 200, $io);
	pg_assert_same(2, $counts['waiting']);
	pg_assert_same(array('stripe' => array('missing' => 2)), $counts['waits']);
	pg_assert_same(array(), provider_keys_test_of($calls, 'charge'));

	$missing = array();
	pg_assert_same(2, pg_subscription_renewals_charge_due($now + 86400, 200, $io)['paid']);
	pg_assert_same(0, pg_subscription_renewals_charge_due($now + 2 * 86400, 200, $io)['done'], 'nothing is due the day after');
	pg_assert_same(array(7, 8), provider_keys_test_of($calls, 'charge'), 'each once, not once a missed month');
	pg_assert_same('2027-05-31', date('Y-m-d', (int) $rows[7]['next_charge_at']), 'the series goes on');
	pg_assert_same(array('active', 0), array($rows[8]['status'], $rows[8]['retry_count']), 'one in Payment due from before is active again');
}

function test_provider_keys_missing_and_cancelled_meanwhile_is_never_charged()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$rows = array(7 => provider_keys_test_row(7, array('status' => 'cancelled')), 8 => provider_keys_test_row(8, array('status' => 'paused')));
	$calls = array();
	$missing = array();
	$answers = array('stripe' => provider_keys_test_paid());
	$io = provider_keys_test_io($rows, $calls, $missing, $answers);

	pg_assert_same(0, pg_subscription_renewals_charge_due($now, 200, $io)['done']);
	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, $now, $io), 'also when it was listed before the cancel');
	pg_assert_same(array(), provider_keys_test_of($calls, 'charge'));
}

function test_provider_keys_missing_hold_only_their_own_service()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$rows = array(
		1 => provider_keys_test_row(1),
		2 => provider_keys_test_row(2, array('driver' => 'iyzico')),
		3 => provider_keys_test_row(3, array('driver' => 'iyzico', 'card_ref' => 'lost')),
	);
	$calls = array();
	$missing = array('stripe');
	$answers = array('stripe' => provider_keys_test_paid(), 'iyzico' => provider_keys_test_paid());
	$counts = pg_subscription_renewals_charge_due($now, 1, provider_keys_test_io($rows, $calls, $missing, $answers));

	pg_assert_same(array(2), provider_keys_test_of($calls, 'charge'));
	pg_assert_same(array('stripe' => array('missing' => 1), '' => array('card' => 1)), $counts['waits']);
}

function test_provider_keys_refused_wait_and_are_asked_once_a_run()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$rows = array();

	for ($id = 1; $id <= 30; $id++) {
		$rows[$id] = provider_keys_test_row($id, array('driver' => 'iyzico'));
	}

	$rows[31] = provider_keys_test_row(31, array('next_charge_at' => (string) mktime(11, 0, 0, 3, 31, 2027)));
	$before = $rows;
	$calls = array();
	$missing = array();
	$answers = array('iyzico' => array('success' => false, 'raw' => array('code' => '1001', 'keys' => 'refused')), 'stripe' => provider_keys_test_paid());
	$counts = pg_subscription_renewals_charge_due($now, 1, provider_keys_test_io($rows, $calls, $missing, $answers));

	pg_assert_same(array('iyzico' => array('refused' => 30)), $counts['waits']);
	pg_assert_same(array(1, 31), provider_keys_test_of($calls, 'charge'), 'iyzico is asked once; a waiting row takes no place of the limit');
	pg_assert_same(array(31), provider_keys_test_of($calls, 'save'));
	pg_assert_same(array('renewed'), provider_keys_test_of($calls, 'mail'), 'nobody is told of the thirty');
	unset($rows[31], $before[31]);
	pg_assert_same($before, $rows);
}

function test_provider_keys_of_the_test_mode_hold_the_live_rows_alone()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$rows = array(1 => provider_keys_test_row(1), 2 => provider_keys_test_row(2));
	$calls = array();
	$missing = array();
	$answers = array('stripe' => null);
	$io = provider_keys_test_io($rows, $calls, $missing, $answers);
	$io['charge'] = function ($driver, $driver_row) use (&$calls) {
		$calls[] = array('charge', (int) $driver_row['id']);

		return ((int) $driver_row['id'] === 1) ? array('success' => false, 'raw' => array('keys' => 'mode')) : provider_keys_test_paid();
	};
	$counts = pg_subscription_renewals_charge_due($now, 200, $io);

	pg_assert_same(array('stripe' => array('refused' => 1)), $counts['waits']);
	pg_assert_same(1, $counts['paid'], 'a subscription made in the test mode is still charged');
}

function test_provider_keys_a_bank_refusal_stays_the_customers()
{
	$rows = array(7 => provider_keys_test_row(7));
	$calls = array();
	$missing = array();
	$answers = array('stripe' => array('success' => false, 'charge' => 'refused', 'error' => 'Declined', 'raw' => array('code' => 'card_declined')));

	pg_assert_same('failed', pg_subscription_renewal_run_row(7, mktime(10, 0, 0, 4, 1, 2027), provider_keys_test_io($rows, $calls, $missing, $answers)));
	pg_assert_same(array('past_due', 1), array($rows[7]['status'], $rows[7]['retry_count']));
	pg_assert_same(array('renewal_failed'), provider_keys_test_of($calls, 'mail'));

	pg_assert_same('', pg_subscription_renewal_keys_refused(array('success' => false, 'unclear' => true, 'raw' => array('keys' => 'refused'))), 'an unclear answer is never one about the keys');
	pg_assert_same('', pg_subscription_renewal_keys_refused(array('success' => true, 'raw' => array('keys' => 'refused'))));
	pg_assert_same('', pg_subscription_renewal_keys_refused(array('success' => false, 'raw' => array('keys' => 'other'))));
	pg_assert_same('', pg_subscription_renewal_keys_refused(null));
}

function test_provider_keys_needed_by_each_service()
{
	$fields = pg_payment_fields('stripe');
	$secret = array('secret_key' => 'sk_live_1');
	$public = array('publishable_key' => 'pk_live_1');

	pg_assert_false(pg_subscription_renewal_fields_missing('stripe', $fields, array('values' => $public, 'secrets' => $secret)));
	pg_assert_false(pg_subscription_renewal_fields_missing('stripe', $fields, array('values' => array(), 'secrets' => $secret)), 'the publishable key draws the checkout alone');
	pg_assert_true(pg_subscription_renewal_fields_missing('stripe', $fields, array('values' => $public, 'secrets' => array())), 'removed, or not opened by the site\'s key');
	pg_assert_true(pg_subscription_renewal_fields_missing('stripe', $fields, array('values' => $public, 'secrets' => array('webhook_secret' => 'whsec_1'))));

	$own = pg_payment_fields_normalize(array(
		array('name' => 'merchant', 'label' => 'Merchant', 'required' => true),
		array('name' => 'token', 'type' => 'secret', 'label' => 'Token', 'required' => true),
	));
	pg_assert_true(pg_subscription_renewal_fields_missing('addon', $own, array('values' => array(), 'secrets' => array('token' => 't'))), 'an add-on needs every key it requires');
	pg_assert_false(pg_subscription_renewal_fields_missing('addon', $own, array('values' => array('merchant' => 'm'), 'secrets' => array('token' => 't'))));

	pg_assert_true(pg_subscription_renewal_keys_missing('no_such_driver'), 'an add-on that is gone');
	pg_assert_true(pg_subscription_renewal_keys_missing(''));
	pg_assert_true(pg_subscription_renewal_keys_missing('iyzico'), 'the runner has no iyzico keys');
	pg_assert_same('pg_subscription_renewal_keys_missing', pg_subscription_renewal_io()['keys_missing']);
	pg_assert_same('pg_subscription_renewal_keys_missing', pg_subscription_customer_io()['keys_missing']);
	pg_assert_contains('driver', pg_subscription_renewal_due_sql(), 'the run reads the service');
	pg_assert_contains('s.driver', pg_subscription_price_notice_sql());
}

function test_provider_keys_stripe_answers()
{
	$call = function ($status, $code, $message, $body = null) {
		return array('status' => $status, 'code' => $code, 'message' => $message, 'body' => ($body === null) ? array('error' => array('message' => $message)) : $body);
	};

	pg_assert_same(array('keys' => 'refused'), pg_payment_stripe_keys_raw($call(401, '', 'Invalid API Key provided: sk_live_***')));
	pg_assert_same(array('keys' => 'refused'), pg_payment_stripe_keys_raw($call(403, '', 'The provided key does not have the required permissions.')));
	pg_assert_same(array(), pg_payment_stripe_keys_raw($call(403, '', '', array())), 'a proxy on the way, not Stripe');
	pg_assert_same(array('keys' => 'mode'), pg_payment_stripe_keys_raw($call(400, 'resource_missing', 'No such customer: \'cus_1\'; a similar object exists in live mode, but a test mode key was used to make this request.')));
	pg_assert_same(array(), pg_payment_stripe_keys_raw($call(400, 'resource_missing', 'No such customer: \'cus_1\'; a similar object exists in test mode, but a live mode key was used to make this request.')), 'a subscription left from a trial ends as before');
	pg_assert_same(array(), pg_payment_stripe_keys_raw($call(400, 'resource_missing', 'No such customer: \'cus_1\'')), 'deleted, or another account: not certain');
	pg_assert_same(array(), pg_payment_stripe_keys_raw($call(402, 'insufficient_funds', 'Your card has insufficient funds.')));
}

function test_provider_keys_reach_the_drivers_answers()
{
	$settings = array('secret_key' => 'sk_live_1', 'currency' => 'try', 'locale' => 'en', 'methods' => array(), 'link' => false);
	$row = array('id' => 7, 'card_ref' => 'cus_Q1a|pm_1Old', 'amount' => 9900, 'currency' => 'TRY', 'next_charge_at' => 1793000000, 'retry_count' => 0, 'return_url' => 'https://shop.example/');
	$http = function () {
		return array('status' => 401, 'body' => array('error' => array('type' => 'invalid_request_error', 'message' => 'Invalid API Key provided')));
	};

	pg_assert_same('refused', pg_subscription_renewal_keys_refused(pg_payment_answer('charge_renewal', pg_payment_stripe_charge_renewal_with($row, $settings, $http))));
	pg_assert_same('refused', pg_subscription_renewal_keys_refused(pg_payment_answer('update_card', pg_payment_stripe_update_card_with($row, $settings, $http, 1793000000))));

	foreach (array('1000', '1001', '1006', '1009') as $code) {
		pg_assert_same('refused', pg_subscription_renewal_keys_refused(pg_payment_answer('charge_renewal', pg_payment_iyzico_refusal('failure', $code, 'x'))), $code);
	}

	foreach (array('10051', '10005', '3005', '3006', '1', '1401', 'curl_6', '') as $code) {
		pg_assert_same(array(), pg_payment_iyzico_keys_raw($code), 'not about the keys: ' . $code);
	}
}

function test_provider_keys_alert_names_the_service()
{
	$turkish = array();

	foreach (array('s', 'n') as $shard) {
		$turkish += (array) json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/' . $shard . '.json'), true);
	}

	foreach (array('missing', 'refused') as $reason) {
		$line = pg_subscription_renewals_waiting_line(12345, $reason, 'iyzico');
		pg_assert_contains('12345', $line);
		pg_assert_contains('iyzico', $line);
		pg_assert_same($line, pg_ops_alert_clean_detail($line), 'fits the alert: ' . $reason);
	}

	$gone = pg_subscription_renewals_waiting_line(12345, 'missing', 'some_addon');
	pg_assert_contains('some_addon', $gone);
	pg_assert_same($gone, pg_ops_alert_clean_detail($gone));

	$found = 0;

	foreach ($turkish as $english => $text) {
		if (strpos($english, 'Subscriptions waiting for their renewal:') === 0) {
			$found++;
			pg_assert_true(mb_strlen(str_replace(array('{var:1}', '{var:2}'), array('12345', 'some_addon (kurulu değil)'), $text), 'UTF-8') <= 250, $text);
		}
	}

	pg_assert_same(7, $found);
}

function test_provider_keys_card_page_sends_the_customer_to_the_shop()
{
	$row = provider_keys_test_row(7, array('status' => 'past_due'));
	$asked = 0;
	$io = array(
		'read' => function () use ($row) {
			return $row;
		},
		'keys_missing' => function ($driver) {
			return $driver === 'stripe';
		},
		'call' => function () use (&$asked) {
			$asked++;

			return array('success' => false, 'raw' => array('keys' => 'refused'));
		},
	);

	pg_assert_same('shop', pg_subscription_customer_action(17, 7, 'update_card', '', $io)['result']);
	pg_assert_same(0, $asked, 'the service is not asked');

	unset($io['keys_missing']);
	pg_assert_same('shop', pg_subscription_customer_action(17, 7, 'update_card', '', $io)['result'], 'the service refuses the keys');

	$io['call'] = function () {
		return array('success' => false, 'raw' => array('code' => 'unreached'));
	};
	pg_assert_same('failed', pg_subscription_customer_action(17, 7, 'update_card', '', $io)['result'], 'any other failure may pass');

	foreach (array('subscription_action.php', 'subscription_card.php') as $page) {
		pg_assert_contains("case 'shop':", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $page), $page);
	}
}

function test_provider_keys_payment_card_names_who_stays_behind()
{
	$running = function ($driver) {
		return array('iyzico' => 12, 'stripe' => 1)[$driver] ?? 0;
	};
	$stripe = pg_payment_driver('stripe')['gateway'];
	$html = pg_subscription_left_drivers_html($stripe, $running);

	pg_assert_contains('<div class="form-text" data-pg-gateway-left="Iyzipay">12 running subscriptions are still charged through iyzico. Keep its keys until they have ended or moved.</div>', $html);
	pg_assert_contains('data-pg-gateway-left="' . $stripe . '" style="display: none">1 running subscription is still charged through Stripe. Keep its keys until it has ended or moved.', $html);
	pg_assert_same('', pg_subscription_left_drivers_html($stripe, function () {
		return 0;
	}));
	pg_assert_contains('[data-pg-gateway-left]', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'));
}

function test_provider_keys_list_names_and_filters_by_the_service()
{
	pg_assert_same('iyzico', pg_subscription_driver_name('iyzico'));
	pg_assert_same('Stripe', pg_subscription_driver_name('stripe'));
	pg_assert_same('some_addon (not installed)', pg_subscription_driver_name('some_addon'));
	pg_assert_same('', pg_subscription_driver_name(''));

	pg_assert_same(array('' => 'All payment services', 'iyzico' => 'iyzico', 'stripe' => 'Stripe'), pg_subscription_operator_driver_options('', array('stripe', 'iyzico')));
	pg_assert_same(array('', 'stripe'), array_keys(pg_subscription_operator_driver_options('stripe', array())), 'the chosen one stays a choice');

	pg_assert_same('stripe', pg_subscription_operator_filter(array('driver' => 'stripe'))['driver']);
	pg_assert_same(pg_subscription_operator_filter(array()), pg_subscription_operator_filter(array('driver' => "x' OR 1")), 'no service filters nothing');
	pg_assert_false(isset(pg_subscription_operator_filter(array('driver' => array('stripe')))['driver']));
	pg_assert_same("(s.driver = 'stripe')", pg_subscription_operator_where(pg_subscription_operator_filter(array('driver' => 'stripe'))));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_contains("'service' => array('heading' => lang('Payment service'))", $screen);
	pg_assert_false(strpos($screen, "h((string) \$row['driver'])"), 'the internal key is not shown');
}
