<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the values a flow started by a shipment gives its e-mail: whose
 * parcel it is (recipient_names) kept for the flow and not for the webhook,
 * the campaign's ^^tracking_numbers^^, the sentences in double square
 * brackets, and the "Order Shipped" profile of a new installation turned
 * into a flow.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_campaign.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');

// A parcel of a shop in the United States, as order.shipped announces it.
function workspace_flow_shipment_start_values_test_event($values = array())
{
	return $values + array('id' => 7, 'order_number' => '1001', 'ship_to_id' => 11, 'tracking_numbers' => array('1Z999AA10123456784'),
		'parcels' => array(array('number' => '1Z999AA10123456784')), 'tracking_numbers_text' => '1Z999AA10123456784', 'carrier_name' => 'UPS',
		'tracking_url' => 'https://www.ups.com/track?tracknum=1Z999AA10123456784', 'ship_date' => '2026-12-24');
}

// A text as a flow's e-mail box sends it: the event kept for the flow, the
// start's values of its run, the ^^fields^^ filled.
function workspace_flow_shipment_start_values_test_mail($text, $event, $payload, $names, $still_to_come = '')
{
	$kept = pg_event_workspace_payload($event, $payload, 'pg_contact_of_address', function ($ship_to_ids) use ($names) {
		return $names[$ship_to_ids[0]] ?? '';
	}, function () use ($still_to_come) {
		return $still_to_come;
	});
	$start = ws_step_trigger_values(array('trigger' => 'event', 'event' => $event, 'event_payload' => json_decode(json_encode($kept), true)), true);

	return replace_variables(array('content' => $text, 'fields' => ws_flow_mail_fields($start, null), 'format' => 'plain_text'));
}

// The profile as the converter reads it from the table, turned into a flow.
function workspace_flow_shipment_start_values_test_convert($profile)
{
	$profile = array('id' => 1, 'created_user_id' => 1) + $profile;
	$event = pg_profile_flow_event($profile['action']);

	return pg_profile_flow_convert(array(1 => $profile), array(
		'texts' => array(1 => array($profile['subject'], $profile['body'])), 'stats' => array(),
		'outputs' => array($event => array_column(ws_flow_trigger_outputs('event', array('event' => $event)), 'key')),
		'owners' => array(1 => array('id' => 1, 'name' => 'admin', 'changed' => false, 'reason' => '')),
		'limits' => array('delay_max' => WS_FLOW_DELAY_MAX, 'max_nodes' => WS_FLOW_MAX_NODES, 'starts_hourly' => 60, 'open_runs' => 500),
	));
}

function test_workspace_flow_shipment_start_values_are_offered()
{
	foreach (array('order.shipped', 'order.delivered') as $event) {
		$outputs = array_column(ws_flow_trigger_outputs('event', array('event' => $event)), 'label', 'key');

		pg_assert_same(lang('Recipient names (order to several addresses)'), $outputs['recipient_names'] ?? null, $event);
		pg_assert_false(isset($outputs['tracking_numbers']), $event . ': the numbers are offered once');
	}

	pg_assert_false(in_array('recipient_names', array_column(ws_flow_trigger_outputs('event', array('event' => 'order.created')), 'key'), true), 'another order event has no parcel');
}

function test_workspace_flow_shipment_start_values_kept_for_the_flow()
{
	$asked = array();
	$names_of = function ($ship_to_ids) use (&$asked) {
		$asked[] = $ship_to_ids;

		return 'Ava Miller';
	};
	$waits_of = function () {
		return '1 × Mug';
	};
	$payload = workspace_flow_shipment_start_values_test_event();

	foreach (array('order.shipped', 'order.delivered') as $event) {
		pg_assert_same($payload + array('recipient_names' => 'Ava Miller', 'still_to_come' => '1 × Mug'), pg_event_workspace_payload($event, $payload, 'pg_contact_of_address', $names_of, $waits_of), $event . ': the rest as announced');
	}

	pg_assert_same(array(array(11), array(11)), $asked, 'asked of the address the event is about');
	pg_assert_same(array('id' => 7), pg_event_workspace_payload('order.created', array('id' => 7), 'pg_contact_of_address', $names_of));
	pg_assert_same('', pg_event_workspace_payload('order.shipped', array('id' => 7, 'ship_to_id' => 0))['recipient_names'], 'a marketplace order with no address');
}

function test_workspace_flow_shipment_start_values_webhook_names_nobody()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');

	foreach (array('order.shipped', 'order.delivered') as $event) {
		pg_assert_false(strpos(json_encode(api_webhook_event_payloads()[$event]), 'recipient_names'), $event);
		pg_assert_false(strpos(json_encode(api_webhook_event_payloads()[$event]), 'still_to_come'), $event);
	}
}

function test_workspace_flow_shipment_start_values_fill_the_campaign_name()
{
	$fields = function ($start) {
		return array_column(ws_flow_mail_start_fields($start), 'data', 'name');
	};

	pg_assert_same('A1, A2', $fields(array('tracking_numbers_text' => 'A1, A2'))['tracking_numbers'] ?? null, 'a run\'s start value');
	pg_assert_same('A1, A2', $fields(array('tracking_numbers' => array('A1', 'A2'), 'tracking_numbers_text' => 'A1, A2'))['tracking_numbers'] ?? null, 'the list has no text of its own');
	pg_assert_same('', $fields(array('tracking_numbers_text' => ''))['tracking_numbers'] ?? null, 'empty, not missing: the brackets drop out');
	pg_assert_same('typed', $fields(array('tracking_numbers' => 'typed', 'tracking_numbers_text' => 'A1'))['tracking_numbers'], 'a value of that very name wins');
	pg_assert_false(isset($fields(array('order_number' => '1'))['tracking_numbers']), 'another start has none');

	pg_assert_same(array(), pg_profile_flow_fields_missing(array('tracking_numbers'), array('tracking_numbers_text')));
	pg_assert_same(array('tracking_numbers'), pg_profile_flow_fields_missing(array('tracking_numbers'), array('order_number')));
	pg_assert_same(array('pickup_place'), pg_profile_flow_fields_missing(array('pickup_place'), array('order_number', 'tracking_numbers_text')));
}

function test_workspace_flow_shipment_start_values_new_site_profile_converts()
{
	$sent = workspace_flow_shipment_start_values_test_event();
	$unnumbered = array('tracking_numbers' => array(), 'tracking_numbers_text' => '', 'tracking_url' => '') + $sent;
	$texts = array();

	foreach (array_keys(pg_software_languages()) as $language) {
		$texts[$language] = pg_install_order_shipped_profile($language, 'Shop', 'shop@example.com');
	}

	pg_assert_true(isset($texts['en'], $texts['tr']), 'English and Turkish are read');

	// A shop that rewrote the text in a language the panel is not offered in.
	$texts['ar'] = array('name' => 'تم الشحن', 'subject' => 'تم شحن طلبك ^^order_number^^',
		'body' => "مرحبا،\n\nتم شحن طلبك ^^order_number^^.[[\nإلى: ^^recipient_names^^||]][[\n\nرقم التتبع: ^^tracking_numbers^^||]]") + $texts['en'];

	foreach ($texts as $language => $profile) {
		$plan = workspace_flow_shipment_start_values_test_convert($profile);

		pg_assert_same(array(), $plan['left'], $language . ': nothing keeps it a profile');
		pg_assert_same(1, count($plan['flows']), $language);

		$body = $profile['body'];
		$campaign = function ($payload, $names, $still_to_come) use ($body) {
			return replace_variables(array('content' => $body, 'format' => 'plain_text', 'fields' => array(
				array('name' => 'order_number', 'data' => $payload['order_number']), array('name' => 'tracking_numbers', 'data' => $payload['tracking_numbers_text']),
				array('name' => 'tracking_url', 'data' => $payload['tracking_url']), array('name' => 'recipient_names', 'data' => $names),
				array('name' => 'still_to_come', 'data' => $still_to_come))));
		};

		foreach (array(array($sent, 'Ava Miller'), array($sent, ''), array($unnumbered, 'محمد علي'), array($unnumbered, '')) as $case) {
			$waits = ($case[1] !== '') ? '6 × Red wine' : '';
			$mail = workspace_flow_shipment_start_values_test_mail($body, 'order.shipped', $case[0], array(11 => $case[1], 12 => 'Somebody Else'), $waits);

			pg_assert_same($campaign($case[0], $case[1], $waits), $mail, $language . ': the flow says what the campaign said');
			pg_assert_same(0, preg_match('/\^\^|\[\[|\|\||\]\]/', $mail), $language . ': nothing is left unfilled');
			pg_assert_same($case[1] !== '', ($case[1] !== '') && (strpos($mail, $case[1]) !== false), $language . ': the recipient, when there are several');
		}
	}
}

// An event kept before the value existed: the start's outputs are all given,
// so the line drops out instead of being mailed with its brackets.
function test_workspace_flow_shipment_start_values_of_an_older_event()
{
	$start = ws_step_trigger_values(array('trigger' => 'event', 'event' => 'order.shipped', 'event_payload' => workspace_flow_shipment_start_values_test_event()), true);

	pg_assert_same('Sent.', replace_variables(array('content' => 'Sent.[[ For: ^^recipient_names^^||]]', 'fields' => ws_flow_mail_fields($start, null), 'format' => 'plain_text')));
}
