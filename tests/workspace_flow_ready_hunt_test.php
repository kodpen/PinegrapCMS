<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: what the ready setups and the flow templates say and when they start,
 * as a run on a site showed it: a booking only asked for, a value the event
 * leaves empty, a stored code in a text, a shop that is off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_recipes_people_test.php');
require_once(__DIR__ . '/workspace_flow_templates_ways_test.php');

function flow_ready_hunt_test_recipe($key)
{
	return array_column(ws_flow_quick_recipes(array('me' => 5)), null, 'key')[$key];
}

// The texts of a setup's steps, or of a template's boxes, one after another.
function flow_ready_hunt_test_texts($boxes)
{
	$out = array();

	foreach ($boxes as $box) {
		$out = array_merge($out, array_filter(array_values(array_intersect_key($box['config'], array_flip(array('subject', 'body', 'title', 'description', 'text')))), 'is_string'));
	}

	return implode("\n", $out);
}

// booking.created also comes for a request that waits for the team: the guest
// was thanked for a booking nobody had confirmed.
function test_flow_ready_hunt_guest_is_told_of_a_confirmed_booking()
{
	$recipe = flow_ready_hunt_test_recipe('booking_tell');

	pg_assert_same(array('event:booking.confirmed'), $recipe['fits']);
	pg_assert_contains('{{trigger.start_text}}', $recipe['steps'][0]['config']['body']);
	pg_assert_contains('{{trigger.service_name}}', $recipe['steps'][0]['config']['body']);
	pg_assert_contains('the guest gets two', $recipe['help'], 'the site may send its own e-mail for a confirmed booking');

	$values = ws_step_trigger_values(array('trigger' => 'event', 'event' => 'booking.confirmed',
		'event_payload' => array('id' => 3, 'service_name' => 'Massage', 'start_at' => '2026-12-30T11:00:00Z')), true);

	pg_assert_same(pg_short_time_text(strtotime('2026-12-30T11:00:00Z')), $values['start_text']);
}

// A box left empty at a sign-up, a checkout or a form is kept as a refusal
// too: each new customer who ticked nothing opened a task per channel.
function test_flow_ready_hunt_an_empty_box_is_no_withdrawn_consent()
{
	$rows = flow_ready_hunt_test_recipe('consent_withdrawn')['only_when'];
	$left_out = array();

	foreach ($rows as $row) {
		if (($row['field'] === 'trigger.consent_source') && ($row['op'] === 'neq')) {
			$left_out[] = $row['value'];
		}
	}

	pg_assert_same(array('signup', 'checkout', 'form'), $left_out);
	pg_assert_same(array(), array_diff($left_out, pg_consent_log_sources()), 'sources the log writes');
	pg_assert_true(in_array(array('field' => 'trigger.consent_status', 'op' => 'eq', 'value' => 'refused'), $rows, true));
}

// The task of a shipment problem names the problem and the carrier as people
// read them, and says nothing of days the parcel has not travelled.
function test_flow_ready_hunt_shipment_problem_in_words()
{
	$text = flow_ways_test_boxes(flow_ways_test_marked()['shipment_problem'])['solve']['config']['description'];

	pg_assert_contains('{{trigger.kind_text}}', $text);
	pg_assert_contains('{{trigger.carrier_text|–}}', $text);
	pg_assert_contains('{{trigger.days_in_transit|–}}', $text);
	pg_assert_contains('{{trigger.number|–}}', $text);
	pg_assert_false(strpos($text, '{{trigger.carrier}}') !== false, 'not the stored code');
}

// Most who take a queue number are no contact: the task to get in touch
// carries the name, the phone and the e-mail the number was taken with.
function test_flow_ready_hunt_missed_number_says_who_to_reach()
{
	$recipe = flow_ready_hunt_test_recipe('queue_missed');
	$text = $recipe['steps'][0]['config']['description'];

	foreach (array('name', 'phone', 'email', 'place_name') as $value) {
		pg_assert_contains('{{trigger.' . $value . '|–}}', $text);
	}

	pg_assert_contains('{{record_link}}', $text);
	pg_assert_same('{{record}}' . "\n" . '{{record_link}}', flow_ready_hunt_test_recipe('restock')['steps'][0]['config']['description'], 'the others are as they were');
}

// "New order from trendyol": the code the site keeps, not the shop's name.
function test_flow_ready_hunt_marketplace_by_its_name()
{
	$text = flow_ready_hunt_test_recipe('marketplace_order')['steps'][0]['config']['text'];

	pg_assert_contains('{{trigger.provider_text}}', $text);
	pg_assert_false(strpos($text, '{{trigger.provider}}') !== false);
}

// No setup and no template prints a stored code of its event where the event
// gives the code's name.
function test_flow_ready_hunt_no_text_prints_a_stored_code()
{
	$outputs = ws_flow_event_outputs();
	$looked = 0;

	foreach (array_merge(ws_flow_quick_recipes(array('me' => 5)), array_values(flow_ways_test_marked())) as $entry) {
		$boxes = $entry['steps'] ?? $entry['graph']['nodes'];
		$starts = isset($entry['fits']) ? $entry['fits'] : array_map(function ($box) {
			return 'event:' . (string) ($box['config']['event'] ?? '');
		}, $boxes);

		foreach ($starts as $start) {
			$keys = array_column($outputs[substr($start, 6)] ?? array(), 'key');

			foreach ($keys as $key) {
				if (in_array($key . '_text', $keys, true)) {
					$looked++;
					pg_assert_same(0, preg_match('/\{\{trigger\.' . $key . '[}|]/', flow_ready_hunt_test_texts($boxes)), $entry['key'] . ' prints ' . $key);
				}
			}
		}
	}

	pg_assert_true($looked > 20);
}

// A volunteer shift may have no place: "Place: " with nothing after it in the
// volunteer's e-mail, and a sentence that ends in a comma.
function test_flow_ready_hunt_no_hole_where_a_shift_has_no_place()
{
	$texts = array('shift_open' => flow_ready_hunt_test_texts(flow_ways_test_boxes(flow_ways_test_marked()['shift_open'])));

	foreach (array('shift_short', 'shift_taken') as $key) {
		$texts[$key] = flow_ready_hunt_test_texts(flow_ready_hunt_test_recipe($key)['steps']);
	}

	foreach ($texts as $key => $text) {
		pg_assert_same(0, preg_match('/\{\{trigger\.place\}\}/', $text), $key);
		pg_assert_contains('{{trigger.place|', $text, $key);
	}
}

// Pinegrap AI and a connection name a setup and a template by the key alone:
// two of the same key, and the second is never reached.
function test_flow_ready_hunt_no_template_has_a_setups_key()
{
	$setups = array_column(ws_flow_quick_recipes(array('me' => 5)), 'key');
	$templates = array_keys(flow_ways_test_marked());

	pg_assert_same(array(), array_values(array_intersect($setups, $templates)));
	pg_assert_true(in_array('win_back', $setups, true) && in_array('win_back_steps', $templates, true));
}

// Reservations, form fees, applications, customer rhythm and referrals are
// events of the online store too: with the store off they said to update a
// site that was up to date.
function test_flow_ready_hunt_store_off_says_to_turn_the_store_on()
{
	$off = array('modules' => array('store' => false, 'erp' => true), 'site_events' => array(), 'events' => array());

	foreach (array('form.paid', 'application.scored', 'application.decided', 'calendar_event.reserved', 'calendar_event.reservation_moved', 'calendar_day.closed',
		'ticket.checked_in', 'customer.rhythm_stage_changed', 'customer.reorder_due', 'referral.rewarded', 'order.created') as $event) {
		$template = array('key' => 'x', 'category' => 'site', 'graph' => array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => $event))), 'edges' => array()));

		pg_assert_same('store', ws_flow_template_usable($template, $off)['code'], $event);
		pg_assert_same('update', ws_flow_template_usable($template, array('modules' => array('store' => true, 'erp' => true)) + $off)['code'], $event . ' with the store on');
	}

	$other = array('key' => 'x', 'category' => 'site', 'graph' => array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'booking.created'))), 'edges' => array()));

	pg_assert_same('update', ws_flow_template_usable($other, $off)['code'], 'bookings need no store');
}
