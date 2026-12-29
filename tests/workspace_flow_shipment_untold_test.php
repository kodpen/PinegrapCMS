<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shipment recorded with the customer's e-mail kept back: only
 * the Workspace's kept copy of the event says so, a flow an e-mail campaign
 * profile became does not start for it, and everybody else hears it as before.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');

function test_workspace_flow_shipment_untold_follows_the_shipping_email()
{
	pg_assert_false(pg_order_ship_untold(array('shipped' => true, 'new_tracking_number' => true), true), 'the e-mail goes');
	pg_assert_true(pg_order_ship_untold(array('shipped' => false, 'new_tracking_number' => true), true), 'an import with the switch off');
	pg_assert_true(pg_order_ship_untold(array('new_tracking_number' => true), true), 'a number corrected after the goods arrived');
	pg_assert_true(pg_order_ship_untold(array('shipped' => true, 'new_tracking_number' => true), false), 'the marketplace tells its own buyer');
}

function test_workspace_flow_shipment_untold_does_not_start_a_converted_flow()
{
	$drawn = array('type' => 'event', 'event' => 'order.shipped', 'untracked' => true);
	$converted = $drawn + array('profile_id' => 7, 'switched_at' => 1234);
	$told = array('id' => 7, 'ship_to_id' => 11, 'tracking_numbers' => array('1Z999AA10123456784'));
	$untold = $told + array('untold' => 1);

	pg_assert_true(ws_events_rule_matches($converted, 'order.shipped', $told));
	pg_assert_false(ws_events_rule_matches($converted, 'order.shipped', $untold), 'the profile sent nothing either');
	pg_assert_true(ws_events_rule_matches($drawn, 'order.shipped', $untold), 'a flow drawn by hand runs as it did');
	pg_assert_false(ws_starts_still_meant(array($converted), array('event' => 'order.shipped', 'payload' => $untold)));
	pg_assert_same(0, ws_flow_leave_rule(array(array('event' => 'order.shipped')), 'order.shipped', $untold), 'a leave rule hears it');
	pg_assert_false(ws_events_untracked($untold), 'waiting boxes and channels hear it');
}

// The mark goes into the kept copy alone: the webhook queue is handed the
// event's own data, the same bytes with and without it. pg_announce() itself
// runs, in a namespace whose recorders stand in for the kept copy and the queue.
function test_workspace_flow_shipment_untold_leaves_the_webhook_as_it_was()
{
	if (!function_exists('pg_untold_probe\\pg_announce')) {
		eval('namespace pg_untold_probe;'
			. ' class log { public static $seen = array(); }'
			. ' function ws_events_hushed($event) { return false; }'
			. ' function ws_direct_event_quiet($event, $data) { return false; }'
			. ' function pg_event_order_follow($event, array $data) { return $data; }'
			. ' function pg_event_record($event, $data) { log::$seen[] = array("kept", $data); }'
			. ' function pg_announce_listeners($event, $data) { log::$seen[] = array("listeners", $data); }'
			. ' function api_webhook_enqueue($event, $data, $recorded) { log::$seen[] = array("webhook", $data); return 1; }'
			. workspace_flow_shipment_untold_source('includes/fn/events.php', "\nfunction pg_announce(", "\n}\n"));
	}

	$data = array('id' => 7, 'order_number' => '1003', 'ship_to_id' => 11, 'tracking_numbers' => array('1Z'), 'parcels' => array());
	$heard = function ($options) use ($data) {
		\pg_untold_probe\log::$seen = array();
		\pg_untold_probe\pg_announce('order.shipped', $data, $options);

		return array_column(\pg_untold_probe\log::$seen, 1, 0);
	};

	$told = $heard(array());
	$untold = $heard(array('kept' => array('untold' => 1)));

	pg_assert_same(json_encode($data), json_encode($told['webhook']));
	pg_assert_same(json_encode($told['webhook']), json_encode($untold['webhook']), 'the webhook\'s body, byte for byte');
	pg_assert_same(json_encode($told['listeners']), json_encode($untold['listeners']), 'the listeners\' data');
	pg_assert_same($data, $told['kept'], 'a shipment the customer is told of carries no mark');
	pg_assert_same(1, $untold['kept']['untold']);

	$payload = array('id' => 7, 'ship_to_id' => 11, 'tracking_numbers' => array('1Z'));
	$names = function () { return ''; };

	pg_assert_same(
		json_encode(pg_event_workspace_payload('order.shipped', $payload, 'pg_contact_of_address', $names, $names)),
		json_encode(array_diff_key(pg_event_workspace_payload('order.shipped', $payload + array('untold' => 1), 'pg_contact_of_address', $names, $names), array('untold' => 1))),
		'nothing else of the copy changes');
}

function test_workspace_flow_shipment_untold_is_said_where_nobody_is_mailed()
{
	$save = workspace_flow_shipment_untold_source('update_order.php', "pg_announce('order.shipped'", ';');

	pg_assert_contains('pg_order_ship_untold($shipped_recipient, $mails_customer)', $save);
	pg_assert_contains('$shipped_payload, array(', $save, 'the event\'s data is handed on without the mark');
	pg_assert_contains("'kept' => array('untold' => 1)", workspace_flow_shipment_untold_source('shipworks.php', "pg_announce('order.shipped'", ';'), 'ShipWorks never mailed the customer');
}

// "Order Delivered" goes the same way: notify, which holds its e-mail back,
// marks the kept copy, and the converted flow alone stays out.
function test_workspace_flow_shipment_untold_holds_for_a_delivery()
{
	$drawn = array('type' => 'event', 'event' => 'order.delivered');
	$converted = $drawn + array('profile_id' => 8, 'switched_at' => 1234);
	$source = workspace_flow_shipment_untold_source('includes/fn/shipping.php', "pg_announce('order.delivered'", ';');
	$found = preg_match("/, array\\('kept' => (.+?)\\)\\);$/s", $source, $option);

	pg_assert_same(1, $found, 'the mark is an option, not part of the event\'s data');

	foreach (array(true, false) as $notify) {
		$kept = $found ? eval('$opts = array("notify" => $notify); return ' . $option[1] . ';') : array();
		$payload = array('id' => 7, 'ship_to_id' => 11, 'delivery_date' => '2026-12-24') + $kept;

		pg_assert_same($notify, ws_events_rule_matches($converted, 'order.delivered', $payload), 'the converted flow follows notify');
		pg_assert_true(ws_events_rule_matches($drawn, 'order.delivered', $payload), 'a flow drawn by hand starts either way');
	}
}

function test_workspace_flow_from_a_profile_tells_its_owner_of_failures_only()
{
	foreach (array('order_shipped', 'order_delivered', 'order_completed', 'custom_form_submitted') as $action) {
		$start = pg_profile_flow_start(array('action' => $action, 'action_item_id' => 5))['start'];
		$graph = ws_flow_graph_normalize(array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => $start))));

		pg_assert_same('failures', ws_flow_tell_of($graph), $action);
	}

	pg_assert_same('every', ws_flow_tell_of(ws_flow_graph_normalize(array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.shipped')))))), 'a flow drawn by hand');
}

function workspace_flow_shipment_untold_source($file, $from, $to)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, $from);

	return ($start === false) ? '' : substr($source, $start, strpos($source, $to, $start) + strlen($to) - $start);
}
