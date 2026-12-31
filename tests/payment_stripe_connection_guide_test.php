<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what Stripe's page on Connections shows to fill it in: the
 * fields in the Dashboard's order, the mode read from a key's prefix, the
 * API keys and Webhooks links for that mode, the webhook events (the same
 * list notify() acts on) and the link that opens the Dashboard's form with
 * them ticked; and the general guide hook every driver goes through.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');

function payment_stripe_connection_guide_test_settings($publishable, $secret)
{
	return array(
		'values'   => ($publishable === '') ? array() : array('publishable_key' => $publishable),
		'secrets'  => ($secret === '') ? array() : array('secret_key' => $secret),
		'readable' => true,
		'enabled'  => false,
		'exists'   => true,
	);
}

// The walk in the Dashboard: the webhook destination first (its signing
// secret exists only after it), then the two keys of the API keys page.
function test_payment_stripe_connection_guide_field_order()
{
	$keys = array();

	foreach (pg_payment_fields_part(pg_payment_fields('stripe'), 'keys') as $field) {
		$keys[] = $field['name'];
	}

	pg_assert_same(array('webhook_secret', 'publishable_key', 'secret_key'), $keys);

	$help = array();

	foreach (pg_payment_fields('stripe') as $field) {
		$help[$field['name']] = $field['help'];
	}

	pg_assert_contains('Signing secret', $help['webhook_secret'], 'Stripe\'s own label');
	pg_assert_contains('API keys › Publishable key', $help['publishable_key']);
	pg_assert_contains('API keys › Secret key', $help['secret_key']);
}

function test_payment_stripe_connection_guide_key_mode()
{
	pg_assert_same('test', pg_payment_stripe_key_mode('pk_test_1', ''));
	pg_assert_same('live', pg_payment_stripe_key_mode('pk_live_1', 'sk_test_2'), 'the publishable key decides first');
	pg_assert_same('test', pg_payment_stripe_key_mode('', 'sk_test_2'));
	pg_assert_same('live', pg_payment_stripe_key_mode('', 'rk_live_2'), 'a restricted key');
	pg_assert_same('live', pg_payment_stripe_key_mode('pk_other', ' sk_live_2'), 'a key without a mode is passed over');
	pg_assert_same('', pg_payment_stripe_key_mode('', ''));
	pg_assert_same('', pg_payment_stripe_key_mode('xpk_test_1', 'sk_test'));
}

function test_payment_stripe_connection_guide_portals_follow_the_mode()
{
	$urls = function ($guide) {
		$list = array();

		foreach ($guide['portals'] as $portal) {
			$list[$portal['label']] = $portal['url'];
		}

		return $list;
	};

	$test = pg_payment_stripe_guide(payment_stripe_connection_guide_test_settings('pk_test_1', 'sk_test_2'));
	pg_assert_same(array('API keys' => 'https://dashboard.stripe.com/test/apikeys', 'Webhooks' => 'https://dashboard.stripe.com/test/workbench/webhooks'), $urls($test));
	pg_assert_contains('saved test keys', $test['note']);

	$live = pg_payment_stripe_guide(payment_stripe_connection_guide_test_settings('pk_live_1', 'sk_live_2'));
	pg_assert_same(array('API keys' => 'https://dashboard.stripe.com/apikeys', 'Webhooks' => 'https://dashboard.stripe.com/workbench/webhooks'), $urls($live));
	pg_assert_contains('saved live keys', $live['note']);

	// No keys yet: the test pages, and the note says how the live ones read.
	$none = pg_payment_stripe_guide(payment_stripe_connection_guide_test_settings('', ''));
	pg_assert_same($urls($test), $urls($none));
	pg_assert_contains('without /test', $none['note']);
}

function test_payment_stripe_connection_guide_webhook_link_carries_the_events()
{
	$events = pg_payment_stripe_webhook_events();
	pg_assert_same(array('payment_intent.succeeded', 'payment_intent.amount_capturable_updated', 'payment_intent.payment_failed', 'setup_intent.succeeded', 'charge.refunded', 'charge.dispute.created', 'refund.failed'), $events);

	$test = pg_payment_stripe_guide(payment_stripe_connection_guide_test_settings('pk_test_1', ''));
	pg_assert_same($events, $test['webhook']['events']);
	pg_assert_same('https://dashboard.stripe.com/test/workbench/webhooks/create?events=payment_intent.succeeded,payment_intent.amount_capturable_updated,payment_intent.payment_failed,setup_intent.succeeded,charge.refunded,charge.dispute.created,refund.failed', $test['webhook']['link']['url']);
	pg_assert_contains('Add destination', $test['webhook']['steps']);

	// The buttons in the order Stripe's form shows them, and the way back into
	// a destination that misses an event.
	$at = 0;

	foreach (array('press Continue, choose Webhook endpoint and press Continue', 'Endpoint URL', 'Create destination') as $part) {
		$found = strpos($test['webhook']['steps'], $part);
		pg_assert_true(($found !== false) && ($found > $at), $part . ' stands in its place');
		$at = (int) $found;
	}

	pg_assert_contains('Edit destination', $test['webhook']['existing']);
	pg_assert_contains('Save destination', pg_payment_driver_guide('stripe', payment_stripe_connection_guide_test_settings('', ''))['webhook']['existing'], 'the hook hands it on');

	$live = pg_payment_stripe_guide(payment_stripe_connection_guide_test_settings('pk_live_1', ''));
	pg_assert_same('https://dashboard.stripe.com/workbench/webhooks/create?events=' . implode(',', $events), $live['webhook']['link']['url']);
}

// The help and notify() read one list: every event notify() has a case for
// is listed, nothing else is, and an event outside it is acknowledged unused.
function test_payment_stripe_connection_guide_events_match_notify()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
	$start = strpos($source, 'function pg_payment_stripe_notify_with(');
	pg_assert_true($start !== false);
	$end = strpos($source, "\nfunction ", $start + 10);
	$body = substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);

	preg_match_all("/case '([a-z_.]+\\.[a-z_.]+)':/", $body, $cases);
	$listed = pg_payment_stripe_webhook_events();
	$found = array_values(array_unique($cases[1]));
	sort($listed);
	sort($found);
	pg_assert_same($listed, $found, 'the switch of notify() and the list');

	$event = json_encode(array('id' => 'evt_1', 'type' => 'payment_intent.created', 'data' => array('object' => array('id' => 'pi_1', 'metadata' => array('order_id' => '5')))));
	$now = 1760950000;
	$secret = 'whsec_guide';
	$header = 't=' . $now . ',v1=' . hash_hmac('sha256', $now . '.' . $event, $secret);
	$answer = pg_payment_stripe_notify_with(array('stripe-signature' => $header), $event, array('webhook_secret' => $secret, 'currency' => 'try'), $now);
	pg_assert_true(!empty($answer['raw']['ignored']), 'an event not in the list');
}

function test_payment_stripe_connection_guide_driver_hook()
{
	$stripe = pg_payment_driver_guide('stripe', payment_stripe_connection_guide_test_settings('pk_live_1', ''));
	pg_assert_same(2, count($stripe['portals']));
	pg_assert_same(7, count($stripe['webhook']['events']));

	// A driver without the function keeps its one portal link.
	$paypal = pg_payment_driver_guide('paypal', payment_stripe_connection_guide_test_settings('', ''));
	pg_assert_same(array(), $paypal['portals']);
	pg_assert_same('', $paypal['note']);
	pg_assert_same(null, $paypal['webhook']['link']);
	pg_assert_same('', $paypal['webhook']['existing']);
}

function test_payment_stripe_connection_guide_normalize()
{
	$guide = pg_payment_driver_guide_normalize(array(
		'note'    => '  Test pages. ',
		'portals' => array(
			array('label' => 'Keys', 'url' => 'https://example.com/keys'),
			array('label' => 'Bad', 'url' => 'http://example.com/'),
			array('label' => '', 'url' => 'https://example.com/'),
			array('label' => 'Quote', 'url' => 'https://example.com/"x'),
			'not a link',
		),
		'webhook' => array(
			'steps'  => ' Steps. ',
			'events' => array('charge.refunded', 'Charge.Refunded', 'no_dot', '<b>.x', 5),
			'link'   => array('label' => 'Open', 'url' => 'javascript:alert(1)'),
		),
	));

	pg_assert_same(array(array('label' => 'Keys', 'url' => 'https://example.com/keys')), $guide['portals']);
	pg_assert_same('Test pages.', $guide['note']);
	pg_assert_same('Steps.', $guide['webhook']['steps']);
	pg_assert_same(array('charge.refunded'), $guide['webhook']['events']);
	pg_assert_same(null, $guide['webhook']['link']);

	$no_links = pg_payment_driver_guide_normalize(array('note' => 'Alone', 'portals' => array()));
	pg_assert_same('', $no_links['note'], 'a note goes only with its links');
	pg_assert_same(array(), pg_payment_driver_guide_normalize('x')['portals']);
}

// A key typed into the wrong box is refused before it is kept: a secret key
// in Publishable Key would be printed on every checkout page.
function test_payment_stripe_connection_keys_refused_by_prefix()
{
	$definition = pg_payment_driver('stripe');
	$fields = pg_payment_fields_part(pg_payment_fields('stripe'), 'keys');
	$stored = payment_stripe_connection_guide_test_settings('', '');
	$post = function ($typed) {
		$post = array('payment_stripe__present' => '1');

		foreach ($typed as $name => $value) {
			$post['payment_stripe__' . $name] = $value;
		}

		return $post;
	};

	$wrong = pg_payment_settings_decide($definition, $fields, $post(array(
		'publishable_key' => 'sk_live_51AbC',
		'secret_key'      => 'pk_live_51AbC',
		'webhook_secret'  => 'sk_live_51AbC',
	)), $stored, true);
	pg_assert_true(isset($wrong['marks']['payment_stripe__publishable_key']), 'a secret key in Publishable Key is refused');
	pg_assert_true(isset($wrong['marks']['payment_stripe__secret_key']), 'a publishable key in Secret Key is refused');
	pg_assert_true(isset($wrong['marks']['payment_stripe__webhook_secret']), 'a key in Webhook Signing Secret is refused');

	$right = pg_payment_settings_decide($definition, $fields, $post(array(
		'publishable_key' => ' pk_test_51AbC ',
		'secret_key'      => 'rk_test_51AbC',
		'webhook_secret'  => 'whsec_AbC',
	)), $stored, true);
	pg_assert_same(array(), $right['marks'], 'keys of their own kind save');

	$kept = pg_payment_settings_decide($definition, $fields, $post(array('publishable_key' => 'old_key', 'secret_key' => '')),
		payment_stripe_connection_guide_test_settings('old_key', 'sk_live_1'), true);
	pg_assert_same(array(), $kept['marks'], 'a key saved before is not refused while it is left as it was');
}
