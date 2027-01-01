<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for values the outgoing webhook bodies carry that the field list of
 * an event (api_webhook_event_payloads()) promises: an order.shipped ship
 * date is a day or null, never an empty text, and the stock writers' source
 * keys an inventory.changed subscriber may meet are all named.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');

function test_webhook_payload_values_ship_date_is_a_day_or_null()
{
	pg_assert_same('2026-11-17', pg_shipment_event_ship_date('2026-11-17'), 'a day');
	pg_assert_same('2026-11-17', pg_shipment_event_ship_date('2026-11-17 00:00:00'), 'a datetime gives its day');
	pg_assert_same(null, pg_shipment_event_ship_date(''), 'a date cleared on the order screen');
	pg_assert_same(null, pg_shipment_event_ship_date('0000-00-00'), 'the empty DATE');
	pg_assert_same(null, pg_shipment_event_ship_date(null), 'no date');
	pg_assert_same(null, pg_shipment_event_ship_date('2026-02-30'), 'not a day');
}

// Every source a site writer hands pg_product_stock_changed(): the checkout
// and the counter sale, a cancel's put-back (cancel, or marketplace for a
// cancellation a marketplace poll made), the restore's take-again and the
// screens (panel), the barcode screens, the bulk edits and a bundle's save.
function test_webhook_payload_values_inventory_sources_are_named()
{
	$payloads = api_webhook_event_payloads();
	$meaning = $payloads['inventory.changed']['fields']['source'][1];

	foreach (array('checkout', 'local_sale', 'cancel', 'marketplace', 'panel', 'barcode', 'bulk_edit', 'bundle') as $source) {
		pg_assert_true(preg_match('/\b' . $source . '\b/', $meaning) === 1, 'inventory.changed source names ' . $source);
	}
}

// order.created carries order_number as a string from every path: the web
// checkout read it from the counter table (an integer for a shop's very
// first order) and the counter sale cast it to an integer.
function test_webhook_payload_values_order_created_number_is_a_string()
{
	$calls = 0;

	foreach (array('includes/fn/order_completion.php', 'includes/fn/local_order.php') as $file) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		if (!preg_match_all('/pg_announce\(\'order\.created\',\s*array\((.*?)\)\s*(,|\);)/s', $code, $matches)) {
			continue;
		}

		foreach ($matches[1] as $payload) {
			$calls++;
			pg_assert_true(preg_match('/\'order_number\'\s*=>\s*\(string\)\s*\$/', $payload) === 1, $file . ': order.created sends order_number as a string');
		}
	}

	pg_assert_same(2, $calls, 'both order.created announcements are read');
}

// A sample names a next charge exactly where the code sends one for that move:
// a paused subscription keeps its date.
function test_webhook_payload_values_subscription_samples_name_the_date_the_code_sends()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_operator.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');

	$payloads = api_webhook_event_payloads();

	foreach (array('subscription.renewed', 'subscription.cancelled', 'subscription.paused', 'subscription.resumed') as $event) {
		$sample = $payloads[$event]['sample'];
		$row = array('id' => 56, 'status' => $sample['status'], 'retry_count' => $sample['retry_count'], 'next_charge_at' => gmmktime(8, 0, 0, 12, 17, 2026));
		$sent = pg_subscription_webhook_data($row, 884, $sample['kind'], $sample['previous_status'], 0, gmmktime(8, 0, 0, 11, 17, 2026));

		pg_assert_same($sent['next_charge_at'], $sample['next_charge_at'], $event . ' sample');
	}
}

// Runs a refused, a confirm-first or a paid renewal through the plan that
// writes the row, and hands back what the event then sends.
function _wpv_test_renewal($status, $retry_count, $outcome, $last = false)
{
	$now = gmmktime(8, 0, 0, 11, 17, 2026);
	$row = array('id' => 56, 'status' => $status, 'retry_count' => $retry_count, 'next_charge_at' => $now,
		'created_at' => gmmktime(8, 0, 0, 10, 17, 2026), 'period' => 'monthly', 'cancelled_at' => 0, 'ended_at' => 0);
	$plan = pg_subscription_renewal_plan($row, $outcome, array(), $now, array(), $last);

	pg_assert_same(($outcome === 'paid') ? 'subscription.renewed' : 'subscription.failed',
		pg_subscription_webhook_event($plan['event'], $status, pg_subscription_renewal_status_after($row, $plan)), $outcome . ' event');

	$after = array_merge($row, $plan['fields'], array('status' => pg_subscription_renewal_status_after($row, $plan)));

	return pg_subscription_webhook_data($after, 884, $plan['event'], $status, 0);
}

function test_webhook_payload_values_failed_subscription_says_the_status_the_code_writes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_operator.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');

	$first = _wpv_test_renewal('active', 0, 'failed');
	pg_assert_same('past_due', $first['status'], 'the first refusal');
	pg_assert_same('past_due', _wpv_test_renewal('past_due', 1, 'failed')['status'], 'a later retry');
	pg_assert_same('past_due', _wpv_test_renewal('past_due', 2, 'failed')['status'], 'the retry before the last');
	pg_assert_same('ended', _wpv_test_renewal('past_due', 3, 'failed')['status'], 'the last retry');
	pg_assert_same('past_due', _wpv_test_renewal('active', 0, 'confirm')['status'], 'the customer has to confirm');
	pg_assert_same('active', _wpv_test_renewal('past_due', 1, 'paid')['status'], 'a paid retry');
	pg_assert_same('ended', _wpv_test_renewal('active', 0, 'paid', true)['status'], 'the last payment of a fixed number');

	$payloads = api_webhook_event_payloads();
	$sample = $payloads['subscription.failed']['sample'];

	foreach (array('status', 'previous_status', 'kind', 'order_id', 'retry_count', 'next_charge_at') as $field) {
		pg_assert_same($first[$field], $sample[$field], 'subscription.failed sample: ' . $field . ' of a first refusal');
	}

	$meaning = $payloads['subscription.failed']['fields']['status'][1];

	foreach (array('active', 'past_due', 'paused', 'cancelled', 'ended') as $status) {
		pg_assert_true(preg_match('/\b' . $status . '\b/', $meaning) === 1, 'the status field names ' . $status);
	}
}

// Every sample's status is one the code can write for that event, and the
// field's meaning names it.
function test_webhook_payload_values_sample_statuses_are_ones_the_event_can_send()
{
	$can = array(
		'subscription.renewed'      => array('status', array('active', 'ended')),
		'subscription.failed'       => array('status', array('past_due', 'ended')),
		'subscription.cancelled'    => array('status', array('cancelled')),
		'subscription.paused'       => array('status', array('paused')),
		'subscription.resumed'      => array('status', array('active')),
		'subscription.skipped'      => array('status', array('active')),
		'subscription.skip_taken_back' => array('status', array('active')),
		'order.status_changed'      => array('status', array('complete', 'exported')),
		'order.cancelled'           => array('refund_status', array('', 'refunded', 'manual_required')),
		'order.return.requested'    => array('status', array('requested')),
		'order.return.approved'     => array('status', array('approved')),
		'order.return.received'     => array('status', array('received')),
		'order.return.refunded'     => array('status', array('refunded')),
		'order.withdrawal.received' => array('status', array('received')),
		'order.withdrawal.handled'  => array('status', array('handled')),
		'order.withdrawal.refused'  => array('status', array('refused')),
		'order.proof.sent'          => array('state', array('sent')),
		'order.proof.approved'      => array('state', array('approved')),
		'order.proof.changes_requested' => array('state', array('changes')),
		'cart_quote.created'        => array('status', array('open')),
		'cart_quote.applied'        => array('status', array('open')),
		'cart_quote.ordered'        => array('status', array('ordered')),
		'cart_quote.cancelled'      => array('status', array('cancelled')),
		'booking.created'           => array('status', array('requested', 'confirmed')),
		'booking.confirmed'         => array('status', array('confirmed')),
		'booking.rescheduled'       => array('status', array('requested', 'confirmed')),
		'booking.cancelled'         => array('status', array('cancelled')),
		'booking.completed'         => array('status', array('done')),
		'queue.joined'              => array('state', array('waiting')),
		'queue.called'              => array('state', array('called')),
		'queue.served'              => array('state', array('served')),
		'queue.no_show'             => array('state', array('no_show')),
		'commission.status_changed' => array('status', array('pending', 'payable', 'ineligible', 'paid')),
		'product.review.created'    => array('status', array('published', 'pending', 'scheduled')),
	);
	$payloads = api_webhook_event_payloads();

	foreach ($can as $event => $rule) {
		list($field, $values) = $rule;
		$value = $payloads[$event]['sample'][$field];

		pg_assert_true(in_array($value, $values, true), $event . ' sample ' . $field . ': ' . $value);

		foreach (array_filter($values, 'strlen') as $name) {
			pg_assert_true(preg_match('/\b' . $name . '\b/', $payloads[$event]['fields'][$field][1]) === 1, $event . ' ' . $field . ' names ' . $name);
		}
	}

	// Statuses no announcement carries are not promised.
	foreach (array(
		array('order.status_changed', 'status', 'exported or cancelled'),
		array('order.cancelled', 'refund_status', 'pending'),
		array('order.cancelled', 'refund_status', 'failed'),
		array('cart_quote.created', 'status', 'expired'),
		array('booking.created', 'status', 'no_show'),
	) as $gone) {
		pg_assert_true(strpos($payloads[$gone[0]]['fields'][$gone[1]][1], $gone[2]) === false, $gone[0] . ' ' . $gone[1] . ' does not name ' . $gone[2]);
	}
}

// A number is announced as it is recorded (pg_shipment_record() writes
// created); an arrival after its parcels are marked delivered. An applied
// quote already holds its cart.
function test_webhook_payload_values_parcel_and_quote_samples_fit_their_moment()
{
	$payloads = api_webhook_event_payloads();
	$shipped = $payloads['order.shipped']['sample']['parcels'][0];
	$delivered = $payloads['order.delivered']['sample']['parcels'][0];

	pg_assert_same('created', $shipped['status'], 'a number just recorded');
	pg_assert_same(null, $shipped['delivered_at'], 'has not arrived');
	pg_assert_same('delivered', $delivered['status'], 'an arrived parcel');
	pg_assert_same($payloads['order.delivered']['sample']['delivery_date'], substr((string) $delivered['delivered_at'], 0, 10), 'arrived on the delivery date');
	pg_assert_true($payloads['cart_quote.applied']['sample']['order_id'] > 0, 'an applied quote names its cart');
	pg_assert_same(0, $payloads['cart_quote.created']['sample']['order_id'], 'a new quote has none');
	pg_assert_same('online', $payloads['shipment.problem']['sample']['order_type'], 'an order type the store stores');
}

// The catalogue says the same as the fields: a refund without a clear answer
// is announced when it is settled, and the exports, which mark many orders at
// once, announce nothing.
function test_webhook_payload_values_catalogue_says_what_is_sent()
{
	$events = api_webhook_core_events();

	pg_assert_contains('so unclear is always false', $events['order.return.refunded']);
	pg_assert_contains('Always false', api_webhook_event_payloads()['order.return.refunded']['fields']['unclear'][1]);

	pg_assert_false(strpos(pg_test_function_source('pg_order_export_done'), 'pg_announce(') !== false, 'an export announces nothing');
	pg_assert_contains('not an export of the orders list', $events['order.status_changed']);
}
